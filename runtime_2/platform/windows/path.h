#ifndef SCPP_WINDOWS_PATH_H
#define SCPP_WINDOWS_PATH_H

#include <limits.h>
#include <stddef.h>
#include <stdint.h>

#if !defined(_WIN64) || !defined(_M_X64)
#error Expected Windows x64
#endif

#if __STDC_HOSTED__
#ifndef WIN32_LEAN_AND_MEAN
#define WIN32_LEAN_AND_MEAN
#endif
#include <windows.h>
#include <stdlib.h>
#else
// The WSL publisher targets Win64 without an installed Windows SDK.
typedef unsigned long DWORD;
typedef int BOOL;
typedef wchar_t WCHAR;
#define CP_UTF8 65001
#define MB_ERR_INVALID_CHARS 8
#define WC_ERR_INVALID_CHARS 128
#define ERROR_SUCCESS 0
#define ERROR_NOT_ENOUGH_MEMORY 8
void *malloc(size_t);
void free(void *);
#define ERROR_INVALID_PARAMETER 87
#define ERROR_INSUFFICIENT_BUFFER 122
#define ERROR_INVALID_NAME 123
#define ERROR_FILENAME_EXCED_RANGE 206
__declspec(dllimport) DWORD __stdcall GetLastError(void);
__declspec(dllimport) int __stdcall MultiByteToWideChar(unsigned, DWORD, const char *, int, WCHAR *, int);
__declspec(dllimport) int __stdcall WideCharToMultiByte(unsigned, DWORD, const WCHAR *, int, char *, int,
                                                       const char *, BOOL *);
#endif

_Static_assert(sizeof(WCHAR) == 2 && sizeof(DWORD) == 4 && CP_UTF8 == 65001 &&
               MB_ERR_INVALID_CHARS == 8 && WC_ERR_INVALID_CHARS == 128, "Win32 Unicode ABI");

// Preserve namespace syntax. Ordinary UNC paths still use portable separators.
static inline BOOL namespace_path(const WCHAR *path, uint64_t count)
{
    return count >= 4 && path[0] == L'\\' && path[1] == L'\\' &&
        (path[2] == L'?' || path[2] == L'.') && path[3] == L'\\';
}

// Borrow both buffers for the call. A zero capacity queries the required
// units including the terminator. Return zero or the original Win32 error.
static inline DWORD win_path_in(const char *source, uint64_t bytes, WCHAR *out, uint64_t capacity, uint64_t *needed)
{
    if (!source || !needed || (capacity && !out)) return ERROR_INVALID_PARAMETER;
    if (bytes > INT_MAX) return ERROR_FILENAME_EXCED_RANGE;
    if (!bytes) return ERROR_INVALID_NAME;
    for (uint64_t i = 0; i < bytes; ++i) if (!source[i]) return ERROR_INVALID_NAME;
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

typedef struct {
    WCHAR local[260];
    WCHAR *text;
} win_path;

// Always release the conversion buffer, including after a failed second conversion.
static inline DWORD win_path_prepare(win_path *name, const char *path, uint64_t bytes)
{
    name->text = name->local;
    uint64_t needed = 0;
    DWORD error = win_path_in(path, bytes, name->local, sizeof name->local / sizeof(WCHAR), &needed);
    if (error != ERROR_INSUFFICIENT_BUFFER || !needed) return error;
    if (needed > 32767) return ERROR_FILENAME_EXCED_RANGE;
    name->text = malloc((size_t)needed * sizeof(WCHAR));
    if (!name->text) return ERROR_NOT_ENOUGH_MEMORY;
    return win_path_in(path, bytes, name->text, needed, &needed);
}

static inline void win_path_release(win_path *name)
{
    if (name->text != name->local) free(name->text);
}

static inline DWORD win_path_out(const WCHAR *source, uint64_t units, char *out, uint64_t capacity, uint64_t *needed)
{
    if (!source || !needed || (capacity && !out)) return ERROR_INVALID_PARAMETER;
    if (units > INT_MAX) return ERROR_FILENAME_EXCED_RANGE;
    if (!units) return ERROR_INVALID_NAME;
    for (uint64_t i = 0; i < units; ++i) if (!source[i]) return ERROR_INVALID_NAME;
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

#endif
