#define COBJMACROS
#include <windows.h>
#include <commctrl.h>
#include <WebView2.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <wchar.h>
#include "webview_json.h"
#include "webview_assets.h"
#include "webview_profile.h"

extern HWND scpp_ui_host_native_window(void *);
extern void scpp_ui_host_require_owner(void);
extern int64_t scpp_ui_host_event_order(void);

static const WCHAR bridge[] =
    L"(()=>{if(window!==top||location.origin!=='https://scpp-app.invalid')return;"
    L"const pending=new Map();let id=0;const host=window.chrome.webview;"
    L"host.addEventListener('message',e=>{const {id,ok,value}=e.data;const item=pending.get(id);"
    L"if(item){pending.delete(id);item[ok?0:1](value);}});"
    L"Object.defineProperty(window,'scpp',{value:Object.freeze({invoke(command,payload){"
    L"return new Promise((resolve,reject)=>{const n=++id;const msg=JSON.stringify({id:n,command,payload});"
    L"pending.set(n,[resolve,reject]);host.postMessage(msg);});}})});})();";

struct observation {
    struct observation *next;
    int64_t order, kind, request;
    char *uri, *message, *command, *payload;
};

struct page {
    LONG references;
    BOOL app, closed, attached, completed;
    HRESULT result;
    HANDLE folder;
    HWND hwnd;
    char *html;
    ICoreWebView2Environment *environment;
    ICoreWebView2Controller *controller;
    ICoreWebView2 *view;
    EventRegistrationToken started, finished, popup, resource, message;
    struct observation *first, *last;
};

static _Thread_local int64_t attachments;
static _Thread_local BOOL initialized;
static _Thread_local unsigned long profile_id;

int64_t scpp_webview_host_attached(void)
{
    if (attachments) return 1;
    LPWSTR version = NULL;
    HRESULT status = GetAvailableCoreWebView2BrowserVersionString(NULL, &version);
    BOOL ready = SUCCEEDED(status) && version && *version;
    CoTaskMemFree(version);
    return ready ? 0 : -1;
}

static void release_page(struct page *page)
{
    if (!InterlockedDecrement(&page->references)) free(page);
}

// Each COM callback retains only the native page. Late completions observe
// closed before using any toolkit resource or producing another event.
#define CALLBACK_TYPE(name, type, first, second) \
    struct name##_callback { type api; LONG refs; struct page *page; }; \
    static ULONG STDMETHODCALLTYPE name##_retain(type *self) { \
        return (ULONG)InterlockedIncrement(&((struct name##_callback *)self)->refs); \
    } \
    static ULONG STDMETHODCALLTYPE name##_release(type *self) { \
        struct name##_callback *callback = (void *)self; \
        LONG refs = InterlockedDecrement(&callback->refs); \
        if (!refs) { release_page(callback->page); free(callback); } \
        return (ULONG)refs; \
    } \
    static HRESULT STDMETHODCALLTYPE name##_query(type *self, REFIID iid, void **out) { \
        if (!out) return E_POINTER; \
        *out = NULL; \
        if (!IsEqualIID(iid, &IID_IUnknown) && !IsEqualIID(iid, &IID_##type)) return E_NOINTERFACE; \
        name##_retain(self); *out = self; return S_OK; \
    } \
    static HRESULT name##_run(struct page *page, first a, second b); \
    static HRESULT STDMETHODCALLTYPE name##_invoke(type *self, first a, second b) { \
        struct page *page = ((struct name##_callback *)self)->page; \
        return page->closed ? S_OK : name##_run(page, a, b); \
    } \
    static type *name##_new(struct page *page) { \
        static type##Vtbl table = {name##_query, name##_retain, name##_release, name##_invoke}; \
        struct name##_callback *callback = calloc(1, sizeof(*callback)); \
        if (!callback) return NULL; \
        InterlockedIncrement(&page->references); \
        callback->api.lpVtbl = &table; callback->refs = 1; callback->page = page; \
        return &callback->api; \
    }

CALLBACK_TYPE(environment, ICoreWebView2CreateCoreWebView2EnvironmentCompletedHandler, HRESULT, ICoreWebView2Environment *)
CALLBACK_TYPE(controller, ICoreWebView2CreateCoreWebView2ControllerCompletedHandler, HRESULT, ICoreWebView2Controller *)
CALLBACK_TYPE(script, ICoreWebView2AddScriptToExecuteOnDocumentCreatedCompletedHandler, HRESULT, LPCWSTR)
CALLBACK_TYPE(started, ICoreWebView2NavigationStartingEventHandler, ICoreWebView2 *, ICoreWebView2NavigationStartingEventArgs *)
CALLBACK_TYPE(finished, ICoreWebView2NavigationCompletedEventHandler, ICoreWebView2 *, ICoreWebView2NavigationCompletedEventArgs *)
CALLBACK_TYPE(popup, ICoreWebView2NewWindowRequestedEventHandler, ICoreWebView2 *, ICoreWebView2NewWindowRequestedEventArgs *)
CALLBACK_TYPE(resource, ICoreWebView2WebResourceRequestedEventHandler, ICoreWebView2 *, ICoreWebView2WebResourceRequestedEventArgs *)
CALLBACK_TYPE(message, ICoreWebView2WebMessageReceivedEventHandler, ICoreWebView2 *, ICoreWebView2WebMessageReceivedEventArgs *)

static HRESULT complete(struct page *page, HRESULT result)
{
    page->result = result;
    page->completed = TRUE;
    return S_OK;
}

static HRESULT environment_run(struct page *page, HRESULT status, ICoreWebView2Environment *env)
{
    if (SUCCEEDED(status) && env) {
        env->lpVtbl->AddRef(env);
        page->environment = env;
    }
    return complete(page, status);
}

static HRESULT controller_run(struct page *page, HRESULT status, ICoreWebView2Controller *host)
{
    if (SUCCEEDED(status) && host) {
        host->lpVtbl->AddRef(host);
        page->controller = host;
        status = host->lpVtbl->get_CoreWebView2(host, &page->view);
    }
    return complete(page, status);
}

static HRESULT script_run(struct page *page, HRESULT status, LPCWSTR id)
{
    return complete(page, id ? status : E_FAIL);
}

static BOOL wait_setup(struct page *page, HRESULT status)
{
    if (FAILED(status)) return FALSE;
    ULONGLONG until = GetTickCount64() + 15000;
    while (!page->completed) {
        if (GetTickCount64() >= until || !IsWindow(page->hwnd)) return FALSE;
        MSG msg;
        if (PeekMessageW(&msg, NULL, 0, 0, PM_REMOVE)) {
            if (msg.message == WM_QUIT) { PostQuitMessage((int)msg.wParam); return FALSE; }
            TranslateMessage(&msg);
            DispatchMessageW(&msg);
        } else if (MsgWaitForMultipleObjectsEx(0, NULL, 50, QS_ALLINPUT, MWMO_INPUTAVAILABLE) == WAIT_FAILED) return FALSE;
    }
    page->completed = FALSE;
    return SUCCEEDED(page->result) && IsWindow(page->hwnd);
}

static struct observation *observe(struct page *page, int64_t kind, const WCHAR *uri, const WCHAR *message)
{
    struct observation *event = calloc(1, sizeof(*event));
    if (!event) return NULL;
    event->uri = utf8(uri ? uri : L"");
    event->message = utf8(message ? message : L"");
    if (!event->uri || !event->message) {
        free(event->uri); free(event->message); free(event);
        return NULL;
    }
    event->kind = kind;
    event->order = scpp_ui_host_event_order();
    if (page->last) page->last->next = event;
    else page->first = event;
    page->last = event;
    return event;
}

static HRESULT started_run(struct page *page, ICoreWebView2 *view, ICoreWebView2NavigationStartingEventArgs *args)
{
    LPWSTR uri = NULL;
    args->lpVtbl->get_Uri(args, &uri);
    BOOL allow = view == page->view && uri && (page->app ? app_url(uri) :
        (!_wcsnicmp(uri, L"https://", 8) || !_wcsnicmp(uri, L"http://", 7)));
    if (allow) observe(page, 1, uri, NULL);
    else args->lpVtbl->put_Cancel(args, TRUE);
    CoTaskMemFree(uri);
    return S_OK;
}

static HRESULT finished_run(struct page *page, ICoreWebView2 *view, ICoreWebView2NavigationCompletedEventArgs *args)
{
    BOOL success = FALSE;
    LPWSTR uri = NULL;
    args->lpVtbl->get_IsSuccess(args, &success);
    view->lpVtbl->get_Source(view, &uri);
    observe(page, success ? 2 : 3, uri, success ? NULL : L"WebView2 navigation failed");
    CoTaskMemFree(uri);
    return S_OK;
}

static HRESULT popup_run(struct page *page, ICoreWebView2 *view, ICoreWebView2NewWindowRequestedEventArgs *args)
{
    (void)page; (void)view;
    return args->lpVtbl->put_Handled(args, TRUE);
}

static HRESULT resource_run(struct page *page, ICoreWebView2 *view, ICoreWebView2WebResourceRequestedEventArgs *args)
{
    if (!page->app || view != page->view) return E_ACCESSDENIED;
    return serve_asset(page->environment, args, page->folder, page->html);
}

static HRESULT message_run(struct page *page, ICoreWebView2 *view, ICoreWebView2WebMessageReceivedEventArgs *args)
{
    if (!page->app || view != page->view) return S_OK;
    LPWSTR uri = NULL, text = NULL;
    json_value *input = NULL, *payload = NULL;
    json_object *object = NULL;
    HSTRING id = NULL, key = NULL, data = NULL, command = NULL;
    double number = 0;
    if (FAILED(args->lpVtbl->get_Source(args, &uri)) || !app_url(uri)
        || FAILED(args->lpVtbl->TryGetWebMessageAsString(args, &text))) goto done;
    input = json_read(text, FALSE);
    if (!input || FAILED(input->lpVtbl->GetObject(input, &object))) goto done;
    id = string_of(L"id"); key = string_of(L"command"); data = string_of(L"payload");
    if (FAILED(object->lpVtbl->GetNamedNumber(object, id, &number)) || !(number > 0 && number <= 9007199254740991.0)
        || (double)(int64_t)number != number || FAILED(object->lpVtbl->GetNamedString(object, key, &command))
        || FAILED(object->lpVtbl->GetNamedValue(object, data, &payload))) goto done;
    UINT32 length = 0;
    const WCHAR *name = WindowsGetStringRawBuffer(command, &length);
    if (wcslen(name) == length) {
        char *label = utf8(name);
        char *serialized = json_write(payload);
        payload = NULL;
        struct observation *event = label && serialized ? observe(page, 4, uri, text) : NULL;
        if (event) {
            event->command = label;
            event->payload = serialized;
            event->request = (int64_t)number;
        } else { free(label); free(serialized); }
    }
done:
    WindowsDeleteString(id); WindowsDeleteString(key); WindowsDeleteString(data); WindowsDeleteString(command);
    if (payload) payload->lpVtbl->Release(payload);
    if (object) object->lpVtbl->Release(object);
    if (input) input->lpVtbl->Release(input);
    CoTaskMemFree(uri); CoTaskMemFree(text);
    return S_OK;
}

struct observation *scpp_webview_host_event_take(struct page *page)
{
    struct observation *event = page->first;
    if (event) {
        page->first = event->next;
        if (!page->first) page->last = NULL;
        event->next = NULL;
    }
    return event;
}

int64_t scpp_webview_host_event_order(struct observation *event) { return event->order; }
int64_t scpp_webview_host_event_kind(struct observation *event) { return event->kind; }
int64_t scpp_webview_host_event_request(struct observation *event) { return event->request; }
const char *scpp_webview_host_event_uri(struct observation *event) { return event->uri; }
const char *scpp_webview_host_event_message(struct observation *event) { return event->message; }
const char *scpp_webview_host_event_command(struct observation *event) { return event->command; }
const char *scpp_webview_host_event_payload(struct observation *event) { return event->payload; }

void scpp_webview_host_event_drop(struct observation *event)
{
    free(event->uri); free(event->message); free(event->command); free(event->payload); free(event);
}

static void end_apartment(void)
{
    if (initialized) RoUninitialize();
    retire_profile();
}

static struct page *stage(BOOL app, HANDLE folder)
{
    scpp_ui_host_require_owner();
    if (!initialized) {
        if (FAILED(RoInitialize(RO_INIT_SINGLETHREADED))) return NULL;
        if (atexit(end_apartment)) { RoUninitialize(); return NULL; }
        initialized = TRUE;
    }
    struct page *page = calloc(1, sizeof(*page));
    if (page) {
        page->references = 1;
        page->app = app;
        page->folder = folder;
    }
    return page;
}

void *scpp_webview_host_stage_html(void) { return stage(TRUE, INVALID_HANDLE_VALUE); }
void *scpp_webview_host_stage_website(void) { return stage(FALSE, INVALID_HANDLE_VALUE); }

void *scpp_webview_host_stage_folder(const char *folder)
{
    HANDLE root = app_directory(folder);
    if (root == INVALID_HANDLE_VALUE) return NULL;
    struct page *page = stage(TRUE, root);
    if (!page) CloseHandle(root);
    return page;
}

static BOOL create_controller(struct page *page)
{
    const WCHAR *path;
    if (!user_data_folder(&path)) return FALSE;
    ICoreWebView2CreateCoreWebView2EnvironmentCompletedHandler *env = environment_new(page);
    if (!env) return FALSE;
    HRESULT status = CreateCoreWebView2EnvironmentWithOptions(NULL, path, NULL, env);
    environment_release(env);
    if (!wait_setup(page, status) || !page->environment) return FALSE;
    ICoreWebView2Environment10 *factory = NULL;
    ICoreWebView2ControllerOptions *options = NULL;
    if (FAILED(page->environment->lpVtbl->QueryInterface(page->environment, &IID_ICoreWebView2Environment10,
        (void **)&factory))) return FALSE;
    status = factory->lpVtbl->CreateCoreWebView2ControllerOptions(factory, &options);
    if (SUCCEEDED(status)) {
        WCHAR name[48];
        swprintf_s(name, ARRAYSIZE(name), L"Page%lu", ++profile_id);
        status = options->lpVtbl->put_ProfileName(options, name);
        if (SUCCEEDED(status)) status = options->lpVtbl->put_IsInPrivateModeEnabled(options, TRUE);
        if (SUCCEEDED(status)) {
            ICoreWebView2CreateCoreWebView2ControllerCompletedHandler *callback = controller_new(page);
            status = callback ? factory->lpVtbl->CreateCoreWebView2ControllerWithOptions(factory,
                page->hwnd, options, callback) : E_OUTOFMEMORY;
            if (callback) controller_release(callback);
        }
        options->lpVtbl->Release(options);
    }
    factory->lpVtbl->Release(factory);
    if (!wait_setup(page, status) || !page->view) return FALSE;
    remember_browser(page->view);
    return TRUE;
}

static void resize(struct page *page)
{
    RECT bounds;
    if (page->controller && GetClientRect(page->hwnd, &bounds)) page->controller->lpVtbl->put_Bounds(page->controller, bounds);
}

static LRESULT CALLBACK window_events(HWND hwnd, UINT message, WPARAM wparam, LPARAM lparam,
                                      UINT_PTR id, DWORD_PTR data)
{
    struct page *page = (void *)data;
    if (message == WM_SIZE) resize(page);
    if (message == WM_DESTROY) {
        RemoveWindowSubclass(hwnd, window_events, id);
        page->hwnd = NULL;
        page->closed = TRUE;
        if (page->attached) { --attachments; page->attached = FALSE; }
        page->controller->lpVtbl->Close(page->controller);
    }
    return DefSubclassProc(hwnd, message, wparam, lparam);
}

#define REGISTER(name, event, type) do { \
    type *callback = name##_new(page); \
    if (!callback) return 0; \
    HRESULT added = view->lpVtbl->add_##event(view, callback, &page->name); \
    name##_release(callback); \
    if (FAILED(added)) return 0; \
} while (0)

int64_t scpp_webview_host_attach_ui(void *window, struct page *page)
{
    HWND hwnd = scpp_ui_host_native_window(window);
    if (!hwnd || page->hwnd || page->closed) return 0;
    page->hwnd = hwnd;
    if (!create_controller(page)) return 0;
    ICoreWebView2 *view = page->view;
    ICoreWebView2Settings *settings = NULL;
    if (FAILED(view->lpVtbl->get_Settings(view, &settings))) return 0;
    BOOL valid = SUCCEEDED(settings->lpVtbl->put_IsWebMessageEnabled(settings, page->app))
        && SUCCEEDED(settings->lpVtbl->put_AreHostObjectsAllowed(settings, FALSE))
        && SUCCEEDED(settings->lpVtbl->put_AreDevToolsEnabled(settings, FALSE))
        && SUCCEEDED(settings->lpVtbl->put_AreDefaultContextMenusEnabled(settings, FALSE))
        && SUCCEEDED(settings->lpVtbl->put_AreDefaultScriptDialogsEnabled(settings, FALSE));
    settings->lpVtbl->Release(settings);
    if (!valid) return 0;
    REGISTER(started, NavigationStarting, ICoreWebView2NavigationStartingEventHandler);
    REGISTER(finished, NavigationCompleted, ICoreWebView2NavigationCompletedEventHandler);
    REGISTER(popup, NewWindowRequested, ICoreWebView2NewWindowRequestedEventHandler);
    if (page->app) {
        if (FAILED(view->lpVtbl->AddWebResourceRequestedFilter(view, L"*", COREWEBVIEW2_WEB_RESOURCE_CONTEXT_ALL))) return 0;
        REGISTER(resource, WebResourceRequested, ICoreWebView2WebResourceRequestedEventHandler);
        REGISTER(message, WebMessageReceived, ICoreWebView2WebMessageReceivedEventHandler);
        ICoreWebView2AddScriptToExecuteOnDocumentCreatedCompletedHandler *callback = script_new(page);
        if (!callback) return 0;
        HRESULT status = view->lpVtbl->AddScriptToExecuteOnDocumentCreated(view, bridge, callback);
        script_release(callback);
        if (!wait_setup(page, status)) return 0;
    }
    resize(page);
    if (FAILED(page->controller->lpVtbl->put_IsVisible(page->controller, TRUE))
        || !SetWindowSubclass(hwnd, window_events, (UINT_PTR)page, (DWORD_PTR)page)) return 0;
    page->attached = TRUE;
    ++attachments;
    return 1;
}

void scpp_webview_host_load_uri(struct page *page, const char *uri)
{
    WCHAR *url = wide(uri, -1);
    if (!url || FAILED(page->view->lpVtbl->Navigate(page->view, url))) observe(page, 3, url, L"Invalid URL");
    free(url);
}

void scpp_webview_host_load_folder(struct page *page)
{
    if (FAILED(page->view->lpVtbl->Navigate(page->view, APP_INDEX))) observe(page, 3, APP_INDEX, L"Cannot load application");
}

void scpp_webview_host_load_html(struct page *page, const char *html)
{
    page->html = _strdup(html);
    if (page->html) scpp_webview_host_load_folder(page);
    else observe(page, 3, APP_INDEX, L"Cannot load HTML");
}

void scpp_webview_host_evaluate(struct page *page, const char *script, int64_t length)
{
    if (!page->app || length < 0 || length > INT_MAX) return;
    WCHAR *text = wide(script, (int)length);
    if (text) page->view->lpVtbl->ExecuteScript(page->view, text, NULL);
    free(text);
}

void scpp_webview_host_reply(struct page *page, int64_t request, int64_t ok, const char *serialized)
{
    if (!page->app) return;
    size_t size = strlen(serialized) + 96;
    char *message = malloc(size);
    if (!message) return;
    snprintf(message, size, "{\"id\":%lld,\"ok\":%s,\"value\":%s}", (long long)request, ok ? "true" : "false", serialized);
    WCHAR *json = wide(message, -1);
    if (json) page->view->lpVtbl->PostWebMessageAsJson(page->view, json);
    free(json);
    free(message);
}

void scpp_webview_host_drop(struct page *page)
{
    scpp_ui_host_require_owner();
    page->closed = TRUE;
    if (page->attached) {
        RemoveWindowSubclass(page->hwnd, window_events, (UINT_PTR)page);
        --attachments;
    }
    ICoreWebView2 *view = page->view;
    if (view) {
        view->lpVtbl->remove_NavigationStarting(view, page->started);
        view->lpVtbl->remove_NavigationCompleted(view, page->finished);
        view->lpVtbl->remove_NewWindowRequested(view, page->popup);
        if (page->app) {
            view->lpVtbl->remove_WebResourceRequested(view, page->resource);
            view->lpVtbl->remove_WebMessageReceived(view, page->message);
        }
        view->lpVtbl->Release(view);
    }
    if (page->controller) {
        page->controller->lpVtbl->Close(page->controller);
        page->controller->lpVtbl->Release(page->controller);
    }
    if (page->environment) page->environment->lpVtbl->Release(page->environment);
    if (page->folder != INVALID_HANDLE_VALUE) CloseHandle(page->folder);
    free(page->html);
    while (page->first) scpp_webview_host_event_drop(scpp_webview_host_event_take(page));
    release_page(page);
}
