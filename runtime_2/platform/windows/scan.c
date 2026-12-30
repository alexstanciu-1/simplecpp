#include "file_handle.h"

#if __STDC_HOSTED__
#include <errno.h>
#include <string.h>
#else
#define FILE_LIST_DIRECTORY 1
#define ERROR_DIRECTORY 267
#define ERROR_NO_MORE_FILES 18
#define ERROR_INVALID_DATA 13
#define EIO 5
#define ENOMEM 12
typedef struct {
    DWORD NextEntryOffset, FileIndex;
    int64_t CreationTime, LastAccessTime, LastWriteTime, ChangeTime, EndOfFile, AllocationSize;
    DWORD FileAttributes, FileNameLength, EaSize;
    WCHAR FileName[1];
} FILE_FULL_DIR_INFO;
int *_errno(void);
#define errno (*_errno())
size_t strlen(const char *);
__declspec(dllimport) void __stdcall SetLastError(DWORD);
#endif

// Keep the Win32 batch and one borrowed, bounded UTF-8 name alive until next/close.
typedef struct {
    uint16_t bytes;
    char name[3 * 260 + 1];
} scan_record;

typedef struct {
    HANDLE directory;
    size_t next;
    _Alignas(8) unsigned char page[8192];
    scan_record record;
} scan_cursor;

_Static_assert(FileFullDirectoryInfo == 14 && FILE_LIST_DIRECTORY == 1 &&
               offsetof(FILE_FULL_DIR_INFO, FileNameLength) == 60 &&
               offsetof(FILE_FULL_DIR_INFO, FileName) == 68 && _Alignof(FILE_FULL_DIR_INFO) == 8,
               "Windows directory information ABI");
_Static_assert(offsetof(scan_record, bytes) == 0 && offsetof(scan_record, name) == 2 &&
               _Alignof(scan_record) == 2 && sizeof(int) == 4 && _Alignof(int) == 4, "scan bridge ABI");

static void *scan_error(DWORD error)
{
    errno = error == ERROR_NOT_ENOUGH_MEMORY ? ENOMEM : EIO;
    SetLastError(error);
    return NULL;
}

scan_cursor *scpp_windows_scan_open(const char *path)
{
    win_path name;
    DWORD error = win_path_prepare(&name, path, path ? strlen(path) : 0);
    HANDLE directory = INVALID_HANDLE_VALUE;
    scan_cursor *cursor = NULL;
    if (!error) {
        directory = CreateFileW(name.text, FILE_LIST_DIRECTORY | FILE_READ_ATTRIBUTES,
                                FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE, NULL,
                                OPEN_EXISTING, FILE_FLAG_BACKUP_SEMANTICS, NULL);
        if (directory == INVALID_HANDLE_VALUE) error = GetLastError();
        else {
            BY_HANDLE_FILE_INFORMATION info;
            if (!GetFileInformationByHandle(directory, &info)) error = GetLastError();
            else if (!(info.dwFileAttributes & FILE_ATTRIBUTE_DIRECTORY)) error = ERROR_DIRECTORY;
            else if (!(cursor = malloc(sizeof *cursor))) error = ERROR_NOT_ENOUGH_MEMORY;
        }
    }
    win_path_release(&name);
    if (error) {
        if (directory != INVALID_HANDLE_VALUE) CloseHandle(directory);
        return scan_error(error);
    }
    cursor->directory = directory;
    cursor->next = 0;
    return cursor;
}

scan_record *scpp_windows_scan_next(scan_cursor *cursor)
{
    if (!cursor) return scan_error(ERROR_INVALID_PARAMETER);
    if (!cursor->next && !GetFileInformationByHandleEx(cursor->directory, FileFullDirectoryInfo,
                                                       cursor->page, sizeof cursor->page)) {
        DWORD error = GetLastError();
        if (error != ERROR_NO_MORE_FILES) return scan_error(error);
        errno = 0;
        return NULL;
    }
    const size_t header = offsetof(FILE_FULL_DIR_INFO, FileName);
    size_t available = sizeof cursor->page - cursor->next;
    const FILE_FULL_DIR_INFO *entry = (const FILE_FULL_DIR_INFO *)(cursor->page + cursor->next);
    DWORD step = entry->NextEntryOffset;
    DWORD length = entry->FileNameLength;
    if (!length || length % sizeof(WCHAR) || length > available - header ||
        (step && (step % 8 || step < header + length || step > available - header)))
        return scan_error(ERROR_INVALID_DATA);
    uint64_t needed;
    DWORD error = win_path_out(entry->FileName, length / sizeof(WCHAR), cursor->record.name,
                               sizeof cursor->record.name, &needed);
    if (error) return scan_error(error);
    cursor->record.bytes = (uint16_t)(offsetof(scan_record, name) + needed);
    cursor->next = step ? cursor->next + step : 0;
    return &cursor->record;
}

int scpp_windows_scan_close(scan_cursor *cursor)
{
    if (!cursor) return ERROR_INVALID_PARAMETER;
    DWORD error = CloseHandle(cursor->directory) ? 0 : GetLastError();
    free(cursor);
    if (error) SetLastError(error);
    return (int)error;
}
