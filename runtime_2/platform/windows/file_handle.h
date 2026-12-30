#ifndef SCPP_WINDOWS_FILE_HANDLE_H
#define SCPP_WINDOWS_FILE_HANDLE_H

#include "path.h"

#if !__STDC_HOSTED__
typedef void *HANDLE;
#define INVALID_HANDLE_VALUE ((HANDLE)(intptr_t)-1)
#define FILE_READ_ATTRIBUTES 0x80
#define FILE_SHARE_READ 1
#define FILE_SHARE_WRITE 2
#define FILE_SHARE_DELETE 4
#define OPEN_EXISTING 3
#define FILE_FLAG_BACKUP_SEMANTICS 0x02000000
#define FILE_FLAG_OPEN_REPARSE_POINT 0x00200000
#define FILE_ATTRIBUTE_DIRECTORY 0x10
#define FILE_ATTRIBUTE_DEVICE 0x40
#define FILE_ATTRIBUTE_REPARSE_POINT 0x400
#define IO_REPARSE_TAG_SYMLINK 0xa000000cUL
#define ERROR_ARITHMETIC_OVERFLOW 534
typedef enum { FileDispositionInfo = 4, FileAttributeTagInfo = 9, FileFullDirectoryInfo = 14, FileIdInfo = 18 } FILE_INFO_BY_HANDLE_CLASS;
typedef struct { DWORD FileAttributes, ReparseTag; } FILE_ATTRIBUTE_TAG_INFO;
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
__declspec(dllimport) BOOL __stdcall GetFileInformationByHandleEx(HANDLE, FILE_INFO_BY_HANDLE_CLASS, void *, DWORD);
__declspec(dllimport) BOOL __stdcall CloseHandle(HANDLE);
#endif

_Static_assert(sizeof(BY_HANDLE_FILE_INFORMATION) == 52 && _Alignof(BY_HANDLE_FILE_INFORMATION) == 4 &&
               offsetof(BY_HANDLE_FILE_INFORMATION, ftLastWriteTime) == 20 &&
               offsetof(BY_HANDLE_FILE_INFORMATION, nFileSizeHigh) == 32 &&
               offsetof(BY_HANDLE_FILE_INFORMATION, nFileSizeLow) == 36, "Win32 file information ABI");
_Static_assert(FILE_READ_ATTRIBUTES == 128 && FILE_FLAG_BACKUP_SEMANTICS == 0x02000000 &&
               (FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE) == 7 && OPEN_EXISTING == 3,
               "following metadata lookup");

_Static_assert(sizeof(FILE_ATTRIBUTE_TAG_INFO) == 8 && offsetof(FILE_ATTRIBUTE_TAG_INFO, ReparseTag) == 4 &&
               FileAttributeTagInfo == 9 && IO_REPARSE_TAG_SYMLINK == 0xa000000cUL &&
               FILE_FLAG_OPEN_REPARSE_POINT == 0x00200000 && FILE_ATTRIBUTE_REPARSE_POINT == 0x400 &&
               FILE_ATTRIBUTE_DIRECTORY == 0x10 && FILE_ATTRIBUTE_DEVICE == 0x40, "Win32 entry metadata ABI");

enum { KIND_OTHER, KIND_REGULAR, KIND_DIRECTORY, KIND_SYMLINK };

// Read kind, size and whole seconds from a previously opened handle.
static inline DWORD win_file_measure(HANDLE file, BOOL no_follow, uint32_t *kind, int64_t *mtime, int64_t *size)
{
    BY_HANDLE_FILE_INFORMATION info;
    if (!GetFileInformationByHandle(file, &info)) return GetLastError();
    DWORD tag = 0;
    if (no_follow && (info.dwFileAttributes & FILE_ATTRIBUTE_REPARSE_POINT)) {
        FILE_ATTRIBUTE_TAG_INFO entry;
        if (!GetFileInformationByHandleEx(file, FileAttributeTagInfo, &entry, sizeof entry)) return GetLastError();
        tag = entry.ReparseTag;
    }
    uint64_t length = ((uint64_t)info.nFileSizeHigh << 32) | info.nFileSizeLow;
    if (length > INT64_MAX) return ERROR_ARITHMETIC_OVERFLOW;
    uint64_t ticks = ((uint64_t)info.ftLastWriteTime.dwHighDateTime << 32) | info.ftLastWriteTime.dwLowDateTime;
    *kind = tag == IO_REPARSE_TAG_SYMLINK ? KIND_SYMLINK :
            info.dwFileAttributes & FILE_ATTRIBUTE_DIRECTORY ? KIND_DIRECTORY :
            info.dwFileAttributes & FILE_ATTRIBUTE_DEVICE ? KIND_OTHER : KIND_REGULAR;
    // Divide before shifting epochs so subsecond instants before 1970 round down.
    *mtime = (int64_t)(ticks / UINT64_C(10000000)) - INT64_C(11644473600);
    *size = (int64_t)length;
    return ERROR_SUCCESS;
}

#endif
