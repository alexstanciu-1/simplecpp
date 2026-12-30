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
typedef enum { FileAttributeTagInfo = 9 } FILE_INFO_BY_HANDLE_CLASS;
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

// Borrow a UTF-8 span and three disjoint outputs. Only entry inspection opens
// the final reparse point itself. A junction has a different tag from a symlink.
uint32_t scpp_windows_file_status(const char *path, uint64_t bytes, uint32_t no_follow,
                                  uint32_t *kind, int64_t *mtime, int64_t *size)
{
    if (no_follow > 1 || !kind || !mtime || !size || mtime == size ||
        (uintptr_t)kind - (uintptr_t)mtime < sizeof *mtime ||
        (uintptr_t)kind - (uintptr_t)size < sizeof *size)
        return ERROR_INVALID_PARAMETER;
    DWORD flags = FILE_FLAG_BACKUP_SEMANTICS;
    if (no_follow) flags |= FILE_FLAG_OPEN_REPARSE_POINT;
    DWORD tag = 0;
    win_path name;
    DWORD error = win_path_prepare(&name, path, bytes);
    BY_HANDLE_FILE_INFORMATION info;
    if (!error) {
        HANDLE file = CreateFileW(name.text, FILE_READ_ATTRIBUTES, FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE,
                                  NULL, OPEN_EXISTING, flags, NULL);
        if (file == INVALID_HANDLE_VALUE) error = GetLastError();
        else {
            if (!GetFileInformationByHandle(file, &info)) error = GetLastError();
            else if (no_follow && (info.dwFileAttributes & FILE_ATTRIBUTE_REPARSE_POINT)) {
                FILE_ATTRIBUTE_TAG_INFO entry;
                if (!GetFileInformationByHandleEx(file, FileAttributeTagInfo, &entry, sizeof entry))
                    error = GetLastError();
                else tag = entry.ReparseTag;
            }
            if (!CloseHandle(file) && !error) error = GetLastError();
        }
    }
    win_path_release(&name);
    if (error) return error;
    uint64_t length = ((uint64_t)info.nFileSizeHigh << 32) | info.nFileSizeLow;
    if (length > INT64_MAX) return ERROR_ARITHMETIC_OVERFLOW;
    uint64_t ticks = ((uint64_t)info.ftLastWriteTime.dwHighDateTime << 32) | info.ftLastWriteTime.dwLowDateTime;
    // Publish only after successful observation, range validation and close.
    *kind = tag == IO_REPARSE_TAG_SYMLINK ? KIND_SYMLINK :
            info.dwFileAttributes & FILE_ATTRIBUTE_DIRECTORY ? KIND_DIRECTORY :
            info.dwFileAttributes & FILE_ATTRIBUTE_DEVICE ? KIND_OTHER : KIND_REGULAR;
    // Divide before shifting epochs so subsecond instants before 1970 round down.
    *mtime = (int64_t)(ticks / UINT64_C(10000000)) - INT64_C(11644473600);
    *size = (int64_t)length;
    return ERROR_SUCCESS;
}

uint32_t scpp_windows_file_stamp(const char *path, uint64_t bytes, int64_t *mtime, int64_t *size)
{
    uint32_t kind;
    return scpp_windows_file_status(path, bytes, 0, &kind, mtime, size);
}
