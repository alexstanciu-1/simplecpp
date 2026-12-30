#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <stdint.h>
#include <wchar.h>

int64_t scpp_ui_host_initialize(void);
int64_t scpp_ui_host_owner(void);
int64_t scpp_ui_host_title_valid(const char *, int64_t);
void *scpp_ui_host_window(const char *, int64_t, int64_t);
HWND scpp_ui_host_native_window(void *);
void scpp_ui_host_show(void *);
void scpp_ui_host_close(void *);
int64_t scpp_ui_host_closed_at(void *);
void scpp_ui_host_drop(void *);
void scpp_ui_host_poll(void);

static DWORD WINAPI other_thread(void *argument)
{
    (void)argument;
    return scpp_ui_host_initialize() || scpp_ui_host_owner();
}

int main(void)
{
    if (scpp_ui_host_owner() || !scpp_ui_host_initialize() || !scpp_ui_host_initialize()) return 1;
    HANDLE worker = CreateThread(NULL, 0, other_thread, NULL, 0, NULL);
    DWORD code;
    if (!worker || WaitForSingleObject(worker, 3000) != WAIT_OBJECT_0 ||
        !GetExitCodeThread(worker, &code) || code || !CloseHandle(worker)) return 2;
    if (!scpp_ui_host_title_valid("", 0) || scpp_ui_host_title_valid("a\0b", 3)
        || scpp_ui_host_title_valid("\xc0\x80", 2) || scpp_ui_host_title_valid("x", -1)) return 3;
    void *first = scpp_ui_host_window("hello \xf0\x9f\x98\x80", 240, 150);
    void *second = scpp_ui_host_window("second", 120, 80);
    if (!first || !second) return 4;
    HWND hwnd = scpp_ui_host_native_window(first);
    WCHAR title[32];
    if (!IsWindow(hwnd) || IsWindowVisible(hwnd) || GetWindowTextW(hwnd, title, 32) != 8
        || wcscmp(title, L"hello \U0001f600")) return 5;
    if (!PostMessageW(hwnd, WM_CLOSE, 0, 0)) return 6;
    for (int i = 0; i < 128 && !scpp_ui_host_closed_at(first); ++i) scpp_ui_host_poll();
    int64_t order = scpp_ui_host_closed_at(first);
    if (!order || IsWindow(hwnd) || scpp_ui_host_native_window(first) || scpp_ui_host_closed_at(second)) return 7;
    scpp_ui_host_close(first);
    scpp_ui_host_close(second);
    if (scpp_ui_host_closed_at(first) != order || scpp_ui_host_closed_at(second) <= order) return 8;
    scpp_ui_host_drop(first);
    scpp_ui_host_drop(second);
    void *live = scpp_ui_host_window("unshown", 120, 80);
    if (!live) return 9;
    hwnd = scpp_ui_host_native_window(live);
    scpp_ui_host_drop(live);
    return IsWindow(hwnd) ? 10 : 0;
}
