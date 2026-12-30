#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <stddef.h>
#include <stdint.h>

_Static_assert(sizeof(void *) == 8 && sizeof(size_t) == 8 && sizeof(long) == 4, "LLP64");
_Static_assert(sizeof(WCHAR) == 2 && sizeof(DWORD) == 4 && sizeof(HANDLE) == 8, "Win32");
_Static_assert(sizeof(FILE_ID_INFO) == 24 && _Alignof(FILE_ID_INFO) == 8 &&
               offsetof(FILE_ID_INFO, FileId) == 8, "file identity");
_Static_assert(sizeof(OVERLAPPED) == 32 && offsetof(OVERLAPPED, hEvent) == 24, "lock range");
_Static_assert(sizeof(FILETIME) == 8 && _Alignof(FILETIME) == 4, "file time");

int64_t probe(int64_t *out, int64_t first, double fraction, int32_t narrow, int64_t last)
{
    if (fraction != 1.25 || narrow != -13) return 0;
    *out = last;
    return first;
}
