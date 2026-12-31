#define _GNU_SOURCE 1

#include <webkit2/webkit2.h>
#include <json-glib/json-glib.h>
#include <gio/gunixinputstream.h>
#include <fcntl.h>
#include <stdlib.h>
#include <sys/stat.h>
#include <unistd.h>
#include <stdint.h>
#include <string.h>

_Static_assert(sizeof(void *) == 8 && sizeof(gsize) == 8, "WebKitGTK 4.1 Linux LP64 target");

/* The transport queue owns only copies of values supplied by WebKit callbacks. */
static _Thread_local uint64_t attached_views;

int64_t scpp_webview_host_attached(void) {
    return attached_views != 0;
}

struct scpp_webview_event {
    struct scpp_webview_event *next;
    int64_t order;
    int64_t kind;
    char *uri;
    char *message;
    int64_t request;
    char *command;
    char *payload;
};

struct scpp_webview_signals {
    struct scpp_webview_event *first;
    struct scpp_webview_event *last;
    gboolean app_page;
    gboolean attached;
};

static char *capture_text(const char *text) {
    if (!text) text = "";
    const size_t size = strlen(text) + 1;
    char *copy = g_try_malloc(size);
    if (copy) memcpy(copy, text, size);
    return copy;
}

void scpp_webview_host_event_drop(struct scpp_webview_event *event) {
    g_free(event->uri);
    g_free(event->message);
    g_free(event->command);
    g_free(event->payload);
    g_free(event);
}

static void release_signals(gpointer data) {
    struct scpp_webview_signals *signals = data;
    while (signals->first) {
        struct scpp_webview_event *event = signals->first;
        signals->first = event->next;
        scpp_webview_host_event_drop(event);
    }
    g_free(signals);
}

extern int64_t scpp_ui_host_event_order(void);

static struct scpp_webview_event *capture(WebKitWebView *view, int64_t kind, const char *message) {
    struct scpp_webview_event *event = g_try_new0(struct scpp_webview_event, 1);
    if (!event) return NULL;
    event->order = scpp_ui_host_event_order();
    event->kind = kind;
    event->uri = capture_text(webkit_web_view_get_uri(view));
    event->message = capture_text(message);
    if (!event->uri || !event->message) {
        scpp_webview_host_event_drop(event);
        return NULL;
    }
    return event;
}

static void enqueue(struct scpp_webview_signals *signals, struct scpp_webview_event *event) {
    if (!event) return;
    if (signals->last) signals->last->next = event;
    else signals->first = event;
    signals->last = event;
}

static void changed(WebKitWebView *view, WebKitLoadEvent phase, gpointer data) {
    if (phase == WEBKIT_LOAD_STARTED) enqueue(data, capture(view, 1, NULL));
    if (phase == WEBKIT_LOAD_FINISHED) enqueue(data, capture(view, 2, NULL));
}

static gboolean failed(WebKitWebView *view, WebKitLoadEvent phase, const char *uri, GError *error, gpointer data) {
    (void)phase;
    (void)uri;
    enqueue(data, capture(view, 3, error->message));
    return TRUE;
}

static const char app_uri[] = "scpp-app://app/";
static const char app_csp[] = "default-src 'self'; script-src 'self' 'unsafe-inline'; "
    "style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-src 'none'; "
    "object-src 'none'; base-uri 'none'; form-action 'none'";

static const char bridge[] =
    "(()=>{const pending=new Map();let id=0;"
    "Object.defineProperty(window,'scpp',{value:Object.freeze({invoke(command,payload){"
    "return new Promise((resolve,reject)=>{const n=++id;const msg=JSON.stringify({id:n,command,payload});"
    "pending.set(n,[resolve,reject]);window.webkit.messageHandlers.scpp.postMessage(msg);});}})});"
    "Object.defineProperty(window,'__scppReply',{value:(id,ok,value)=>{"
    "const item=pending.get(id);if(item){pending.delete(id);item[ok?0:1](value);}}});})();";

static gboolean navigation(WebKitWebView *view, WebKitPolicyDecision *decision,
                           WebKitPolicyDecisionType type, gpointer data) {
    (void)view;
    const struct scpp_webview_signals *signals = data;
    if (type == WEBKIT_POLICY_DECISION_TYPE_RESPONSE) return FALSE;
    WebKitNavigationAction *action =
        webkit_navigation_policy_decision_get_navigation_action(WEBKIT_NAVIGATION_POLICY_DECISION(decision));
    const char *uri = webkit_uri_request_get_uri(webkit_navigation_action_get_request(action));
    if (type != WEBKIT_POLICY_DECISION_TYPE_NEW_WINDOW_ACTION && uri) {
        const gboolean allowed = signals->app_page
            ? g_str_has_prefix(uri, app_uri) || g_str_equal(uri, "about:blank")
            : g_str_has_prefix(uri, "https://") || g_str_has_prefix(uri, "http://");
        if (allowed) return FALSE;
    }
    webkit_policy_decision_ignore(decision);
    return TRUE;
}

struct scpp_webview_assets {
    int directory;
    char *root;
};

static void release_assets(gpointer data) {
    struct scpp_webview_assets *assets = data;
    if (!assets) return;
    (void)close(assets->directory);
    g_free(assets->root);
    g_free(assets);
}

/* Resolve the preview's in-root symlinks, then reopen the canonical components
 * from the pinned directory. Each component refuses a symlink during open. */
static int open_asset(const struct scpp_webview_assets *assets, const char *path, int access) {
    if (!assets || !path || path[0] != '/') return -1;
    g_autofree char *location = g_strconcat(assets->root, path, NULL);
    char *resolved = realpath(location, NULL);
    if (!resolved) return -1;
    const size_t size = strlen(assets->root);
    const char *relative = NULL;
    if (size == 1 && assets->root[0] == '/') relative = resolved + 1;
    else if (strncmp(resolved, assets->root, size) == 0 && resolved[size] == '/') relative = resolved + size + 1;
    g_auto(GStrv) parts = relative && relative[0] ? g_strsplit(relative, "/", -1) : NULL;
    free(resolved);
    if (!parts) return -1;
    int directory = openat(assets->directory, ".", O_PATH | O_DIRECTORY | O_CLOEXEC);
    if (directory < 0) return -1;
    for (size_t index = 0; parts[index]; ++index) {
        const gboolean final = !parts[index + 1];
        const int flags = O_CLOEXEC | O_NOFOLLOW | (final ? access : (O_PATH | O_DIRECTORY));
        const int opened = openat(directory, parts[index], flags);
        (void)close(directory);
        if (opened < 0) return -1;
        if (final) {
            struct stat status;
            if (fstat(opened, &status) == 0 && S_ISREG(status.st_mode)) return opened;
            (void)close(opened);
            return -1;
        }
        directory = opened;
    }
    (void)close(directory);
    return -1;
}

static void asset_request(WebKitURISchemeRequest *request, gpointer data) {
    const char *uri = webkit_uri_scheme_request_get_uri(request);
    const char *path = webkit_uri_scheme_request_get_path(request);
    if (uri && g_str_has_prefix(uri, app_uri) && path) {
        g_autofree char *decoded = g_uri_unescape_string(path, NULL);
        const int source = open_asset(data, decoded, O_RDONLY | O_NONBLOCK);
        if (source >= 0) {
            g_autoptr(GInputStream) stream = g_unix_input_stream_new(source, TRUE);
            g_autofree char *type = g_content_type_guess(decoded, NULL, 0, NULL);
            g_autofree char *mime = g_content_type_get_mime_type(type);
            webkit_uri_scheme_request_finish(request, stream, -1, mime);
            return;
        }
    }
    g_autoptr(GError) error = g_error_new_literal(G_IO_ERROR, G_IO_ERROR_NOT_FOUND, "App asset unavailable");
    webkit_uri_scheme_request_finish_error(request, error);
}

static gboolean json_type(JsonNode *node, GType type) {
    return node && JSON_NODE_HOLDS_VALUE(node) && json_node_get_value_type(node) == type;
}

static void app_message(WebKitUserContentManager *manager, WebKitJavascriptResult *result, gpointer data) {
    (void)manager;
    WebKitWebView *view = data;
    JSCValue *value = webkit_javascript_result_get_js_value(result);
    if (!jsc_value_is_string(value)) return;
    g_autoptr(GBytes) bytes = jsc_value_to_string_as_bytes(value);
    gsize size = 0;
    const char *text = g_bytes_get_data(bytes, &size);
    if (!size || size > G_MAXSSIZE || memchr(text, '\0', size)) return;
    g_autoptr(JsonParser) parser = json_parser_new();
    if (!json_parser_load_from_data(parser, text, (gssize)size, NULL)) return;
    JsonNode *root = json_parser_get_root(parser);
    if (!root || !JSON_NODE_HOLDS_OBJECT(root)) return;
    JsonObject *object = json_node_get_object(root);
    JsonNode *id = json_object_get_member(object, "id");
    JsonNode *command = json_object_get_member(object, "command");
    JsonNode *payload = json_object_get_member(object, "payload");
    if (!json_type(id, G_TYPE_INT64) || json_node_get_int(id) <= 0 || !json_type(command, G_TYPE_STRING) || !payload) return;
    g_autofree char *message = g_try_malloc(size + 1);
    if (!message) return;
    memcpy(message, text, size);
    message[size] = '\0';
    struct scpp_webview_event *event = capture(view, 4, message);
    if (!event) return;
    event->request = json_node_get_int(id);
    event->command = capture_text(json_node_get_string(command));
    event->payload = json_to_string(payload, FALSE);
    if (!event->command || !event->payload) {
        scpp_webview_host_event_drop(event);
        return;
    }
    enqueue(g_object_get_data(G_OBJECT(view), "scpp-webview-signals"), event);
}

static WebKitWebView *stage_view(gboolean app_page, struct scpp_webview_assets *assets) {
    g_autoptr(WebKitWebContext) context = webkit_web_context_new_ephemeral();
    g_autoptr(WebKitUserContentManager) manager = webkit_user_content_manager_new();
    struct scpp_webview_signals *signals = g_try_new0(struct scpp_webview_signals, 1);
    if (!signals) {
        release_assets(assets);
        return NULL;
    }
    signals->app_page = app_page;
    if (app_page) {
        webkit_web_context_register_uri_scheme(context, "scpp-app", asset_request, assets, release_assets);
        webkit_security_manager_register_uri_scheme_as_secure(webkit_web_context_get_security_manager(context), "scpp-app");
        WebKitUserScript *script = webkit_user_script_new(bridge, WEBKIT_USER_CONTENT_INJECT_TOP_FRAME,
                                                         WEBKIT_USER_SCRIPT_INJECT_AT_DOCUMENT_START, NULL, NULL);
        webkit_user_content_manager_add_script(manager, script);
        webkit_user_script_unref(script);
    }
    WebKitWebView *view = g_object_new(WEBKIT_TYPE_WEB_VIEW,
        "web-context", context, "user-content-manager", manager,
        "default-content-security-policy", app_page ? app_csp : NULL, NULL);
    if (!view) {
        g_free(signals);
        return NULL;
    }
    g_object_ref_sink(view);
    g_object_set_data_full(G_OBJECT(view), "scpp-webview-signals", signals, release_signals);
    g_signal_connect(view, "load-changed", G_CALLBACK(changed), signals);
    g_signal_connect(view, "load-failed", G_CALLBACK(failed), signals);
    g_signal_connect(view, "decide-policy", G_CALLBACK(navigation), signals);
    if (app_page) {
        g_signal_connect(manager, "script-message-received::scpp", G_CALLBACK(app_message), view);
        if (!webkit_user_content_manager_register_script_message_handler(manager, "scpp")) {
            g_signal_handlers_disconnect_by_data(manager, view);
            gtk_widget_destroy(GTK_WIDGET(view));
            g_object_unref(view);
            return NULL;
        }
    }
    return view;
}

WebKitWebView *scpp_webview_host_stage_website(void) { return stage_view(FALSE, NULL); }
WebKitWebView *scpp_webview_host_stage_html(void) { return stage_view(TRUE, NULL); }

WebKitWebView *scpp_webview_host_stage_folder(const char *folder) {
    const int directory = open(folder, O_PATH | O_DIRECTORY | O_CLOEXEC);
    if (directory < 0) return NULL;
    struct scpp_webview_assets *assets = g_try_new0(struct scpp_webview_assets, 1);
    if (!assets) {
        (void)close(directory);
        return NULL;
    }
    assets->directory = directory;
    g_autofree char *proc = g_strdup_printf("/proc/self/fd/%d", directory);
    assets->root = g_file_read_link(proc, NULL);
    const int index = assets->root ? open_asset(assets, "/index.html", O_PATH) : -1;
    if (index < 0) {
        release_assets(assets);
        return NULL;
    }
    (void)close(index);
    return stage_view(TRUE, assets);
}

void scpp_webview_host_load_folder(WebKitWebView *view) {
    webkit_web_view_load_uri(view, "scpp-app://app/index.html");
}

int64_t scpp_webview_host_attach(GtkWidget *window, WebKitWebView *view) {
    if (gtk_widget_in_destruction(window) || gtk_bin_get_child(GTK_BIN(window))) return 0;
    struct scpp_webview_signals *signals = g_object_get_data(G_OBJECT(view), "scpp-webview-signals");
    if (!signals || signals->attached) return 0;
    gtk_container_add(GTK_CONTAINER(window), GTK_WIDGET(view));
    signals->attached = TRUE;
    ++attached_views;
    gtk_widget_show(GTK_WIDGET(view));
    return 1;
}

struct scpp_ui_widget;
extern GtkWidget *scpp_ui_host_native_window(struct scpp_ui_widget *window);

int64_t scpp_webview_host_attach_ui(struct scpp_ui_widget *window, WebKitWebView *view) {
    GtkWidget *widget = scpp_ui_host_native_window(window);
    return widget ? scpp_webview_host_attach(widget, view) : 0;
}

void scpp_webview_host_load_uri(WebKitWebView *view, const char *uri) {
    webkit_web_view_load_uri(view, uri);
}

struct scpp_webview_event *scpp_webview_host_event_take(WebKitWebView *view) {
    struct scpp_webview_signals *signals = g_object_get_data(G_OBJECT(view), "scpp-webview-signals");
    struct scpp_webview_event *event = signals->first;
    if (!event) return NULL;
    signals->first = event->next;
    if (!signals->first) signals->last = NULL;
    event->next = NULL;
    return event;
}

int64_t scpp_webview_host_event_order(const struct scpp_webview_event *event) { return event->order; }
int64_t scpp_webview_host_event_kind(const struct scpp_webview_event *event) { return event->kind; }
const char *scpp_webview_host_event_uri(const struct scpp_webview_event *event) { return event->uri; }
const char *scpp_webview_host_event_message(const struct scpp_webview_event *event) { return event->message; }

void scpp_webview_host_load_html(WebKitWebView *view, const char *html) {
    webkit_web_view_load_html(view, html, app_uri);
}

void scpp_webview_host_evaluate(WebKitWebView *view, const char *script, int64_t size) {
    webkit_web_view_evaluate_javascript(view, script, size, NULL, NULL, NULL, NULL, NULL);
}

int64_t scpp_webview_host_event_request(const struct scpp_webview_event *event) { return event->request; }
const char *scpp_webview_host_event_command(const struct scpp_webview_event *event) { return event->command ? event->command : ""; }
const char *scpp_webview_host_event_payload(const struct scpp_webview_event *event) { return event->payload ? event->payload : "null"; }

char *scpp_webview_host_normalize_json(const char *text, int64_t size) {
    if (size <= 0 || memchr(text, '\0', (size_t)size) || !g_utf8_validate(text, size, NULL)) return NULL;
    g_autoptr(JsonParser) parser = json_parser_new();
    if (!json_parser_load_from_data(parser, text, size, NULL)) return NULL;
    JsonNode *root = json_parser_get_root(parser);
    return root ? json_to_string(root, FALSE) : NULL;
}

char *scpp_webview_host_error_json(const char *code, const char *message) {
    g_autoptr(JsonNode) node = json_node_new(JSON_NODE_OBJECT);
    JsonObject *object = json_object_new();
    json_node_take_object(node, object);
    json_object_set_string_member(object, "code", code);
    json_object_set_string_member(object, "message", message);
    return json_to_string(node, FALSE);
}

void scpp_webview_host_text_drop(char *text) { g_free(text); }

void scpp_webview_host_reply(WebKitWebView *view, int64_t request, int64_t ok, const char *serialized) {
    GVariantBuilder args;
    g_variant_builder_init(&args, G_VARIANT_TYPE_VARDICT);
    g_variant_builder_add(&args, "{sv}", "request", g_variant_new_double((double)request));
    g_variant_builder_add(&args, "{sv}", "ok", g_variant_new_double(ok != 0 ? 1.0 : 0.0));
    g_variant_builder_add(&args, "{sv}", "serialized", g_variant_new_string(serialized));
    g_autoptr(GVariant) input = g_variant_ref_sink(g_variant_builder_end(&args));
    webkit_web_view_call_async_javascript_function(view, "window.__scppReply(request, ok !== 0, JSON.parse(serialized));", -1,
                                                    input, NULL, NULL, NULL, NULL, NULL);
}

void scpp_webview_host_drop(WebKitWebView *view) {
    struct scpp_webview_signals *signals = g_object_get_data(G_OBJECT(view), "scpp-webview-signals");
    if (signals->attached) --attached_views;
    g_signal_handlers_disconnect_by_data(view, signals);
    if (signals->app_page) g_signal_handlers_disconnect_by_data(webkit_web_view_get_user_content_manager(view), view);
    gtk_widget_destroy(GTK_WIDGET(view));
    g_object_unref(view);
}
