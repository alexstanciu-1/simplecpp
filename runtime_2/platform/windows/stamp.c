#include "path.h"

#if __STDC_HOSTED__
#include <stdlib.h>
#else
typedef void *HANDLE;
#define INVALID_HANDLE_VALUE ((HANDLE)(intptr_t)-1)
#define FILE_READ_ATTRIBUTES 0x80
#define FILE_SHARE_READ 1
#define FILE_SHARE_WRITE 2
#define FILE_SHARE_DELETE 4
#define OPEN_EXISTING 3
#define FILE_FLAG_BACKUP_SEMANTICS 0x02000000
#define ERROR_NOT_ENOUGH_MEMORY 8
#define ERROR_ARITHMETIC_OVERFLOW 534
typedef struct { DWORD dwLowDateTime, dwHighDateTime; } FILETIME;
typedef struct _BY_HANDLE_FILE_INFORMATION {
    DWORD dwFileAttributes;
    FILETIME ftCreationTime, ftLastAccessTime, ftLastWriteTime;
    DWORD dwVolumeSerialNumber, nFileSizeHigh, nFileSizeLow, nNumberOfLinks, nFileIndexHigh, nFileIndexLow;
} BY_HANDLE_FILE_INFORMATION;
struct _SECURITY_ATTRIBUTES;
__declspec(dllimport) HANDLE __stdcall CreateFileW(const WCHAR *, DWORD, DWORD, struct _SECURITY_ATTRIBUTES *,
                                                  DWORD, DWORD, HANDLE);
__declspec(dllimport) BOOL __stdcall GetFileInformationByHandle(HANDLE, BY_HANDLE_FILE_INFORMATION *);
__declspec(dllimport) BOOL __stdcall CloseHandle(HANDLE);
void *malloc(size_t);
void free(void *);
#endif

_Static_assert(sizeof(BY_HANDLE_FILE_INFORMATION) == 52 && _Alignof(BY_HANDLE_FILE_INFORMATION) == 4 &&
               offsetof(BY_HANDLE_FILE_INFORMATION, ftLastWriteTime) == 20 &&
               offsetof(BY_HANDLE_FILE_INFORMATION, nFileSizeHigh) == 32 &&
               offsetof(BY_HANDLE_FILE_INFORMATION, nFileSizeLow) == 36, "Win32 file information ABI");
_Static_assert(FILE_READ_ATTRIBUTES == 128 && FILE_FLAG_BACKUP_SEMANTICS == 0x02000000 &&
               (FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE) == 7 && OPEN_EXISTING == 3,
               "following metadata lookup");

// Borrow one UTF-8 span. Zero indicates success, otherwise return the original Win32 code.
// Publish both fields together only after the handle has closed successfully.
uint32_t scpp_windows_file_stamp(const char *path, uint64_t bytes, int64_t *mtime, int64_t *size)
{
    if (!mtime || !size || mtime == size) return ERROR_INVALID_PARAMETER;
    WCHAR local[260];
    WCHAR *name = local;
    uint64_t needed;
    DWORD error = win_path_in(path, bytes, local, sizeof local / sizeof *local, &needed);
    if (error == ERROR_INSUFFICIENT_BUFFER) {
        if (needed > 32767) return ERROR_FILENAME_EXCED_RANGE;
        name = malloc((size_t)needed * sizeof *name);
        if (!name) return ERROR_NOT_ENOUGH_MEMORY;
        error = win_path_in(path, bytes, name, needed, &needed);
    }
    BY_HANDLE_FILE_INFORMATION info;
    if (!error) {
        HANDLE file = CreateFileW(name, FILE_READ_ATTRIBUTES, FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE,
                                  NULL, OPEN_EXISTING, FILE_FLAG_BACKUP_SEMANTICS, NULL);
        if (file == INVALID_HANDLE_VALUE) error = GetLastError();
        else {
            if (!GetFileInformationByHandle(file, &info)) error = GetLastError();
            if (!CloseHandle(file) && !error) error = GetLastError();
        }
    }
    if (name != local) free(name);
    if (error) return error;
    uint64_t length = ((uint64_t)info.nFileSizeHigh << 32) | info.nFileSizeLow;
    if (length > INT64_MAX) return ERROR_ARITHMETIC_OVERFLOW;
    uint64_t ticks = ((uint64_t)info.ftLastWriteTime.dwHighDateTime << 32) | info.ftLastWriteTime.dwLowDateTime;
    // Divide before shifting epochs so subsecond instants before 1970 round down.
    *mtime = (int64_t)(ticks / UINT64_C(10000000)) - INT64_C(11644473600);
    *size = (int64_t)length;
    return ERROR_SUCCESS;
}
