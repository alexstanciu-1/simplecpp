#define COBJMACROS
#include <windows.h>
#include <WebView2.h>
#include <stdio.h>

int main(void)
{
    HRESULT hr = CoInitializeEx(NULL, COINIT_APARTMENTTHREADED);
    if (FAILED(hr)) return 1;
    HWND window = CreateWindowExW(0, L"STATIC", L"scpp", 0, 0, 0, 1, 1,
                                  HWND_MESSAGE, NULL, GetModuleHandleW(NULL), NULL);
    int status = 2;
    if (window) {
        LPWSTR version = NULL;
        hr = GetAvailableCoreWebView2BrowserVersionString(NULL, &version);
        if (SUCCEEDED(hr) && version && *version) {
            wprintf(L"PASS message-only HWND, STA, WebView2 runtime %ls\n", version);
            status = 0;
        } else {
            fprintf(stderr, "WebView2 runtime query HRESULT 0x%08lx\n", (unsigned long)hr);
            status = 3;
        }
        CoTaskMemFree(version);
        if (!DestroyWindow(window)) status = 4;
    }
    CoUninitialize();
    return status;
}
