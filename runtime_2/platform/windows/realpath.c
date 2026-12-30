#include "file_handle.h"

#if __STDC_HOSTED__
#include <string.h>
#else
size_t strlen(const char *);
__declspec(dllimport) DWORD __stdcall GetFinalPathNameByHandleW(HANDLE, WCHAR *, DWORD, DWORD);
__declspec(dllimport) void __stdcall SetLastError(DWORD);
#endif

// GetFinalPathNameByHandleW returns a namespace prefix even for ordinary DOS names.
static WCHAR *ordinary_path(WCHAR *path, DWORD *length)
{
    if (!namespace_path(path, *length)) return path;
    if (*length >= 7 && path[5] == L':' && path[6] == L'\\') {
        *length -= 4;
        return path + 4;
    }
    if (*length >= 8 && path[4] == L'U' && path[5] == L'N' && path[6] == L'C' && path[7] == L'\\') {
        path[6] = L'\\';
        *length -= 6;
        return path + 6;
    }
    return path;
}

// Caller passes NULL for storage and frees the returned C string with the same CRT.
char *scpp_windows_realpath(const char *path, char *storage)
{
    if (storage || !path) {
        SetLastError(ERROR_INVALID_PARAMETER);
        return NULL;
    }
    win_path name;
    DWORD error = win_path_prepare(&name, path, strlen(path));
    char *result = NULL;
    if (!error) {
        HANDLE file = CreateFileW(name.text, FILE_READ_ATTRIBUTES, FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE,
                                  NULL, OPEN_EXISTING, FILE_FLAG_BACKUP_SEMANTICS, NULL);
        if (file == INVALID_HANDLE_VALUE) error = GetLastError();
        else {
            DWORD capacity = GetFinalPathNameByHandleW(file, NULL, 0, 0);
            WCHAR *buffer = NULL;
            if (!capacity) error = GetLastError();
            else if (capacity > 32768) error = ERROR_FILENAME_EXCED_RANGE;
            else if (!(buffer = malloc((size_t)capacity * sizeof *buffer))) error = ERROR_NOT_ENOUGH_MEMORY;
            else {
                DWORD length = GetFinalPathNameByHandleW(file, buffer, capacity, 0);
                if (!length) error = GetLastError();
                else if (length >= capacity) error = ERROR_INSUFFICIENT_BUFFER;
                else {
                    WCHAR *resolved = namespace_path(name.text, strlen(path)) ? buffer : ordinary_path(buffer, &length);
                    uint64_t bytes;
                    error = win_path_out(resolved, length, NULL, 0, &bytes);
                    if (!error) {
                        result = malloc((size_t)bytes);
                        if (!result) error = ERROR_NOT_ENOUGH_MEMORY;
                        else error = win_path_out(resolved, length, result, bytes, &bytes);
                    }
                }
            }
            free(buffer);
            if (!CloseHandle(file) && !error) error = GetLastError();
        }
    }
    win_path_release(&name);
    if (error) {
        free(result);
        SetLastError(error);
        return NULL;
    }
    return result;
}
