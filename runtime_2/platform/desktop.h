// The linked provider reports view ownership on the current UI thread.
// A capability query must not load a UI toolkit or initialize a display.
#if defined(SCPP_WITH_WEBVIEW) && (defined(__APPLE__) || defined(__linux__))
#if defined(__APPLE__)
// A static archive has no dylib to supply an absent weak import. The
// WebView object supplies the strong definition when it is linked.
__attribute__((weak, noinline)) int64_t scpp_webview_host_attached(void) { return 0; }
#else
extern int64_t scpp_webview_host_attached(void) __attribute__((weak));
extern char *getenv(const char *);
#endif
#endif

#if defined(SCPP_WITH_WEBVIEW) && defined(_WIN32)
extern int64_t scpp_webview_host_attached(void);
int64_t scpp_platform_no_view(void) { return 0; }
#pragma comment(linker, "/alternatename:scpp_webview_host_attached=scpp_platform_no_view")
#endif

__attribute__((visibility("hidden"))) int64_t scpp_platform_webview(void)
{
#if !defined(SCPP_WITH_WEBVIEW)
    return -2;
#elif defined(_WIN32) || defined(__APPLE__)
    return scpp_webview_host_attached();
#elif defined(__linux__)
    if (scpp_webview_host_attached && scpp_webview_host_attached()) return 1;
    const char *x11 = getenv("DISPLAY");
    const char *wayland = getenv("WAYLAND_DISPLAY");
    if ((!x11 || !*x11) && (!wayland || !*wayland)) return -1;
    return 0;
#else
    return -1;
#endif
}

_Static_assert(_Generic(&scpp_platform_webview, int64_t (*)(void): 1, default: 0), "WebView observation ABI");
