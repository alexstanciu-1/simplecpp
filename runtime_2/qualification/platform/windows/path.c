#include "path.h"
#include <limits.h>
#include <string.h>
#include <wchar.h>

// Preserve namespace syntax. Ordinary UNC paths still use portable separators.
static BOOL namespace_path(const WCHAR *path, uint64_t count)
{
    return count >= 4 && path[0] == L'\\' && path[1] == L'\\' &&
        (path[2] == L'?' || path[2] == L'.') && path[3] == L'\\';
}

DWORD win_path_in(const char *source, uint64_t bytes, WCHAR *out, uint64_t capacity, uint64_t *needed)
{
    if (!source || !needed || (capacity && !out)) return ERROR_INVALID_PARAMETER;
    if (bytes > INT_MAX) return ERROR_FILENAME_EXCED_RANGE;
    if (!bytes || memchr(source, 0, (size_t)bytes)) return ERROR_INVALID_NAME;
    int count = MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, source, (int)bytes, NULL, 0);
    if (!count) return GetLastError();
    *needed = (uint64_t)count + 1;
    if (!capacity) return ERROR_SUCCESS;
    if (capacity < *needed) return ERROR_INSUFFICIENT_BUFFER;
    if (!MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, source, (int)bytes, out, count))
        return GetLastError();
    out[count] = 0;
    if (!namespace_path(out, count)) {
        for (int i = 0; i < count; ++i) if (out[i] == L'/') out[i] = L'\\';
    }
    return ERROR_SUCCESS;
}

DWORD win_path_out(const WCHAR *source, uint64_t units, char *out, uint64_t capacity, uint64_t *needed)
{
    if (!source || !needed || (capacity && !out)) return ERROR_INVALID_PARAMETER;
    if (units > INT_MAX) return ERROR_FILENAME_EXCED_RANGE;
    if (!units || wmemchr(source, 0, (size_t)units)) return ERROR_INVALID_NAME;
    int count = WideCharToMultiByte(CP_UTF8, WC_ERR_INVALID_CHARS, source, (int)units, NULL, 0, NULL, NULL);
    if (!count) return GetLastError();
    *needed = (uint64_t)count + 1;
    if (!capacity) return ERROR_SUCCESS;
    if (capacity < *needed) return ERROR_INSUFFICIENT_BUFFER;
    if (!WideCharToMultiByte(CP_UTF8, WC_ERR_INVALID_CHARS, source, (int)units, out, count, NULL, NULL))
        return GetLastError();
    out[count] = 0;
    if (!namespace_path(source, units)) {
        for (int i = 0; i < count; ++i) if (out[i] == '\\') out[i] = '/';
    }
    return ERROR_SUCCESS;
}
