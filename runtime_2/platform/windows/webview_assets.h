#ifndef SCPP_WEBVIEW_ASSETS_H
#define SCPP_WEBVIEW_ASSETS_H

#include <shlwapi.h>
#include "path.h"

#define APP_ORIGIN L"https://scpp-app.invalid/"
#define APP_INDEX APP_ORIGIN L"index.html"

static int app_url(const WCHAR *url)
{
    return url && !wcsncmp(url, APP_ORIGIN, ARRAYSIZE(APP_ORIGIN) - 1);
}

static WCHAR *final_path(HANDLE file)
{
    DWORD count = GetFinalPathNameByHandleW(file, NULL, 0, FILE_NAME_NORMALIZED);
    if (!count) return NULL;
    WCHAR *name = malloc((size_t)count * sizeof(WCHAR));
    if (!name) return NULL;
    DWORD size = GetFinalPathNameByHandleW(file, name, count, FILE_NAME_NORMALIZED);
    if (size && size < count) return name;
    free(name);
    return NULL;
}

// Validate containment against the same open handle used for the read. The
// root remains pinned against renames for the lifetime of the app page.
static HANDLE asset(HANDLE root, const WCHAR *relative)
{
    if (!*relative || wcspbrk(relative, L":\\") || *relative == L'/') return INVALID_HANDLE_VALUE;
    WCHAR *folder = final_path(root);
    if (!folder) return INVALID_HANDLE_VALUE;
    size_t base = wcslen(folder), size = wcslen(relative);
    WCHAR *name = malloc((base + size + 2) * sizeof(WCHAR));
    if (!name) { free(folder); return INVALID_HANDLE_VALUE; }
    memcpy(name, folder, base * sizeof(WCHAR));
    free(folder);
    if (name[base - 1] != L'\\') name[base++] = L'\\';
    memcpy(name + base, relative, (size + 1) * sizeof(WCHAR));
    for (WCHAR *at = name + base; *at; ++at) if (*at == L'/') *at = L'\\';
    HANDLE file = CreateFileW(name, GENERIC_READ, FILE_SHARE_READ, NULL, OPEN_EXISTING, FILE_FLAG_SEQUENTIAL_SCAN, NULL);
    if (file != INVALID_HANDLE_VALUE) {
        WCHAR *resolved = final_path(file);
        if (!resolved || wcsncmp(resolved, name, base) || GetFileType(file) != FILE_TYPE_DISK) {
            CloseHandle(file);
            file = INVALID_HANDLE_VALUE;
        }
        free(resolved);
    }
    free(name);
    return file;
}

static HANDLE app_directory(const char *path)
{
    win_path name;
    DWORD status = win_path_prepare(&name, path, strlen(path));
    HANDLE root = status ? INVALID_HANDLE_VALUE : CreateFileW(name.text, FILE_READ_ATTRIBUTES,
        FILE_SHARE_READ | FILE_SHARE_WRITE, NULL, OPEN_EXISTING, FILE_FLAG_BACKUP_SEMANTICS, NULL);
    win_path_release(&name);
    if (root == INVALID_HANDLE_VALUE) return root;
    HANDLE index = asset(root, L"index.html");
    if (index == INVALID_HANDLE_VALUE) {
        CloseHandle(root);
        return INVALID_HANDLE_VALUE;
    }
    CloseHandle(index);
    return root;
}

static IStream *read_asset(HANDLE root, const WCHAR *relative)
{
    HANDLE file = asset(root, relative);
    if (file == INVALID_HANDLE_VALUE) return NULL;
    LARGE_INTEGER size;
    IStream *stream = NULL;
    if (GetFileSizeEx(file, &size) && size.QuadPart >= 0 && size.QuadPart <= UINT_MAX) {
        DWORD count = (DWORD)size.QuadPart, read = 0;
        BYTE *bytes = malloc((size_t)count + 1);
        if (bytes && ReadFile(file, bytes, count, &read, NULL) && read == count) stream = SHCreateMemStream(bytes, count);
        free(bytes);
    }
    CloseHandle(file);
    return stream;
}

static const WCHAR *mime_type(const WCHAR *name)
{
    static const struct { const WCHAR *ext; const WCHAR *mime; } types[] = {
        {L".html", L"text/html"}, {L".htm", L"text/html"}, {L".js", L"text/javascript"},
        {L".mjs", L"text/javascript"}, {L".css", L"text/css"}, {L".json", L"application/json"},
        {L".svg", L"image/svg+xml"}, {L".png", L"image/png"}, {L".jpg", L"image/jpeg"},
        {L".jpeg", L"image/jpeg"}, {L".gif", L"image/gif"}, {L".webp", L"image/webp"},
        {L".woff", L"font/woff"}, {L".woff2", L"font/woff2"}, {L".wasm", L"application/wasm"},
    };
    const WCHAR *ext = wcsrchr(name, L'.');
    if (ext) for (size_t i = 0; i < ARRAYSIZE(types); ++i) {
        if (!_wcsicmp(ext, types[i].ext)) return types[i].mime;
    }
    return L"application/octet-stream";
}

static HRESULT serve_asset(ICoreWebView2Environment *environment, ICoreWebView2WebResourceRequestedEventArgs *args,
                           HANDLE directory, const char *html)
{
    ICoreWebView2WebResourceRequest *request = NULL;
    LPWSTR url = NULL;
    if (SUCCEEDED(args->lpVtbl->get_Request(args, &request))) {
        request->lpVtbl->get_Uri(request, &url);
        request->lpVtbl->Release(request);
    }
    IStream *stream = NULL;
    const WCHAR *mime = L"text/plain";
    if (app_url(url)) {
        WCHAR *name = url + ARRAYSIZE(APP_ORIGIN) - 1;
        name[wcscspn(name, L"?#")] = 0;
        if (!wcsstr(name, L"%00") && SUCCEEDED(UrlUnescapeW(name, NULL, NULL, URL_UNESCAPE_INPLACE | URL_UNESCAPE_AS_UTF8))) {
            if (directory != INVALID_HANDLE_VALUE) stream = read_asset(directory, name);
            else if (html && !wcscmp(name, L"index.html") && strlen(html) <= UINT_MAX)
                stream = SHCreateMemStream((const BYTE *)html, (UINT)strlen(html));
            mime = mime_type(name);
        }
    }
    CoTaskMemFree(url);
    WCHAR headers[512];
    swprintf_s(headers, ARRAYSIZE(headers), L"Content-Type: %ls\r\nCache-Control: no-store\r\n"
        L"X-Content-Type-Options: nosniff\r\nContent-Security-Policy: default-src 'self'; "
        L"script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; "
        L"frame-src 'none'; object-src 'none'; base-uri 'none'; form-action 'none'; worker-src 'none'", mime);
    ICoreWebView2WebResourceResponse *response = NULL;
    HRESULT status = environment->lpVtbl->CreateWebResourceResponse(environment, stream, stream ? 200 : 404,
        stream ? L"OK" : L"Not Found", headers, &response);
    if (stream) IStream_Release(stream);
    if (SUCCEEDED(status)) {
        status = args->lpVtbl->put_Response(args, response);
        response->lpVtbl->Release(response);
    }
    return status;
}
#endif
