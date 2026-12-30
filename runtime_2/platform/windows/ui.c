#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <limits.h>
#include <stdint.h>
#include <stdlib.h>
#include <string.h>

_Static_assert(sizeof(HWND) == 8 && sizeof(LONG_PTR) == 8, "Win64 window handles");

static INIT_ONCE init_once = INIT_ONCE_STATIC_INIT;
static _Thread_local int owner;
static int64_t event_order;
static const WCHAR class_name[] = L"SimpleCpp.Runtime2.Window";

struct scpp_ui_widget {
    HWND handle;
    int64_t closed_at;
};

int64_t scpp_ui_host_owner(void)
{
    return owner;
}

void scpp_ui_host_require_owner(void)
{
    if (!owner) abort();
}

int64_t scpp_ui_host_event_order(void)
{
    scpp_ui_host_require_owner();
    if (event_order == INT64_MAX) abort();
    return ++event_order;
}

static LRESULT CALLBACK receive(HWND hwnd, UINT message, WPARAM wparam, LPARAM lparam)
{
    struct scpp_ui_widget *state = (void *)GetWindowLongPtrW(hwnd, GWLP_USERDATA);
    if (message == WM_NCCREATE) {
        state = ((CREATESTRUCTW *)lparam)->lpCreateParams;
        SetLastError(ERROR_SUCCESS);
        if (!SetWindowLongPtrW(hwnd, GWLP_USERDATA, (LONG_PTR)state) && GetLastError()) return FALSE;
        state->handle = hwnd;
    } else if (message == WM_NCDESTROY && state) {
        SetWindowLongPtrW(hwnd, GWLP_USERDATA, 0);
        state->handle = NULL;
        state->closed_at = scpp_ui_host_event_order();
    }
    return DefWindowProcW(hwnd, message, wparam, lparam);
}

static BOOL CALLBACK initialize(PINIT_ONCE once, PVOID parameter, PVOID *context)
{
    (void)once;
    (void)parameter;
    (void)context;
    WNDCLASSEXW type = {
        .cbSize = sizeof(type), .lpfnWndProc = receive, .hInstance = GetModuleHandleW(NULL),
        .hCursor = LoadCursorW(NULL, MAKEINTRESOURCEW(32512)), .hbrBackground = (HBRUSH)(COLOR_WINDOW + 1),
        .lpszClassName = class_name,
    };
    if (!RegisterClassExW(&type)) return FALSE;
    owner = 1;
    return TRUE;
}

int64_t scpp_ui_host_initialize(void)
{
    return InitOnceExecuteOnce(&init_once, initialize, NULL, NULL) && owner;
}

int64_t scpp_ui_host_title_valid(const char *text, int64_t length)
{
    if (length < 0 || length > INT_MAX || memchr(text, 0, (size_t)length)) return 0;
    return !length || MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, text, (int)length, NULL, 0) > 0;
}

void *scpp_ui_host_window(const char *title, int64_t width, int64_t height)
{
    scpp_ui_host_require_owner();
    if (width <= 0 || height <= 0 || width > INT_MAX || height > INT_MAX) return NULL;
    RECT frame = {0};
    if (!AdjustWindowRectEx(&frame, WS_OVERLAPPEDWINDOW, FALSE, 0)) return NULL;
    width += frame.right - frame.left;
    height += frame.bottom - frame.top;
    if (width > INT_MAX || height > INT_MAX) return NULL;
    int units = MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, title, -1, NULL, 0);
    if (!units) return NULL;
    WCHAR *name = malloc((size_t)units * sizeof(WCHAR));
    if (!name || !MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, title, -1, name, units)) {
        free(name);
        return NULL;
    }
    struct scpp_ui_widget *state = calloc(1, sizeof(*state));
    if (state && !CreateWindowExW(0, class_name, name, WS_OVERLAPPEDWINDOW,
        CW_USEDEFAULT, CW_USEDEFAULT, (int)width, (int)height, NULL, NULL, GetModuleHandleW(NULL), state)) {
        free(state);
        state = NULL;
    }
    free(name);
    return state;
}

HWND scpp_ui_host_native_window(struct scpp_ui_widget *state)
{
    scpp_ui_host_require_owner();
    return state ? state->handle : NULL;
}

void scpp_ui_host_show(struct scpp_ui_widget *state)
{
    HWND window = scpp_ui_host_native_window(state);
    if (window) ShowWindow(window, SW_SHOWNOACTIVATE);
}

void scpp_ui_host_close(struct scpp_ui_widget *state)
{
    HWND window = scpp_ui_host_native_window(state);
    if (window && !DestroyWindow(window)) abort();
}

int64_t scpp_ui_host_closed_at(const struct scpp_ui_widget *state)
{
    scpp_ui_host_require_owner();
    return state->closed_at;
}

void scpp_ui_host_drop(struct scpp_ui_widget *state)
{
    scpp_ui_host_close(state);
    free(state);
}

void scpp_ui_host_poll(void)
{
    scpp_ui_host_require_owner();
    MSG message;
    if (PeekMessageW(&message, NULL, 0, 0, PM_REMOVE)) {
        if (message.message == WM_QUIT) {
            PostQuitMessage((int)message.wParam);
            return;
        }
        TranslateMessage(&message);
        DispatchMessageW(&message);
    }
}
