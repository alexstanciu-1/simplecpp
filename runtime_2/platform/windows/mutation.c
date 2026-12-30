#include "file_handle.h"

#if __STDC_HOSTED__
#include <string.h>
#else
#define DELETE 0x00010000
#define FILE_WRITE_ATTRIBUTES 0x100
#define OPEN_ALWAYS 4
#define MOVEFILE_REPLACE_EXISTING 1
#define ERROR_DIRECTORY 267
#define ERROR_ACCESS_DENIED 5
typedef struct { unsigned char DeleteFile; } FILE_DISPOSITION_INFO;
size_t strlen(const char *);
__declspec(dllimport) BOOL __stdcall CreateDirectoryW(const WCHAR *, struct _SECURITY_ATTRIBUTES *);
__declspec(dllimport) BOOL __stdcall SetFileInformationByHandle(HANDLE, FILE_INFO_BY_HANDLE_CLASS, void *, DWORD);
__declspec(dllimport) BOOL __stdcall MoveFileExW(const WCHAR *, const WCHAR *, DWORD);
__declspec(dllimport) BOOL __stdcall CopyFileW(const WCHAR *, const WCHAR *, BOOL);
__declspec(dllimport) void __stdcall GetSystemTimePreciseAsFileTime(FILETIME *);
__declspec(dllimport) BOOL __stdcall SetFileTime(HANDLE, const FILETIME *, const FILETIME *, const FILETIME *);
#endif

_Static_assert(FileDispositionInfo == 4 && sizeof(FILE_DISPOSITION_INFO) == 1 && DELETE == 0x10000 &&
               FILE_WRITE_ATTRIBUTES == 0x100 && OPEN_ALWAYS == 4 && MOVEFILE_REPLACE_EXISTING == 1,
               "Win32 mutation ABI");

// The caller checks interior NUL and lends terminated UTF-8 paths.
static DWORD prepare(win_path *name, const char *path)
{
    return win_path_prepare(name, path, path ? strlen(path) : 0);
}

uint32_t scpp_windows_mkdir(const char *path)
{
    win_path name;
    DWORD error = prepare(&name, path);
    if (!error && !CreateDirectoryW(name.text, NULL)) error = GetLastError();
    win_path_release(&name);
    return error;
}

enum removal { ANY_ENTRY, DIRECTORY_ONLY, FILE_OR_LINK };

static DWORD erase(const char *path, enum removal mode)
{
    win_path name;
    DWORD error = prepare(&name, path);
    if (!error) {
        // Inspect and delete the same entry, without following a final link.
        HANDLE handle = CreateFileW(name.text, DELETE | FILE_READ_ATTRIBUTES,
                                    FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE, NULL,
                                    OPEN_EXISTING, FILE_FLAG_BACKUP_SEMANTICS | FILE_FLAG_OPEN_REPARSE_POINT, NULL);
        if (handle == INVALID_HANDLE_VALUE) error = GetLastError();
        else {
            FILE_ATTRIBUTE_TAG_INFO info;
            FILE_DISPOSITION_INFO disposition = {1};
            if (!GetFileInformationByHandleEx(handle, FileAttributeTagInfo, &info, sizeof info))
                error = GetLastError();
            else {
                BOOL directory = (info.FileAttributes & FILE_ATTRIBUTE_DIRECTORY) &&
                                 (!(info.FileAttributes & FILE_ATTRIBUTE_REPARSE_POINT) ||
                                  info.ReparseTag != IO_REPARSE_TAG_SYMLINK);
                if (mode == DIRECTORY_ONLY && !directory) error = ERROR_DIRECTORY;
                else if (mode == FILE_OR_LINK && directory) error = ERROR_ACCESS_DENIED;
                else if (!SetFileInformationByHandle(handle, FileDispositionInfo, &disposition, sizeof disposition))
                    error = GetLastError();
            }
            if (!CloseHandle(handle) && !error) error = GetLastError();
        }
    }
    win_path_release(&name);
    return error;
}

uint32_t scpp_windows_rmdir(const char *path) { return erase(path, DIRECTORY_ONLY); }
uint32_t scpp_windows_remove(const char *path) { return erase(path, ANY_ENTRY); }
uint32_t scpp_windows_unlink(const char *path) { return erase(path, FILE_OR_LINK); }

uint32_t scpp_windows_touch(const char *path)
{
    win_path name;
    DWORD error = prepare(&name, path);
    if (!error) {
        HANDLE handle = CreateFileW(name.text, FILE_WRITE_ATTRIBUTES,
                                    FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE, NULL,
                                    OPEN_ALWAYS, FILE_FLAG_BACKUP_SEMANTICS, NULL);
        if (handle == INVALID_HANDLE_VALUE) error = GetLastError();
        else {
            FILETIME now;
            GetSystemTimePreciseAsFileTime(&now);
            if (!SetFileTime(handle, NULL, NULL, &now)) error = GetLastError();
            if (!CloseHandle(handle) && !error) error = GetLastError();
        }
    }
    win_path_release(&name);
    return error;
}

static DWORD transfer(const char *source, const char *destination, BOOL move)
{
    win_path from, to;
    DWORD error = prepare(&from, source);
    if (!error) {
        error = prepare(&to, destination);
        if (!error) {
            BOOL ok = move ? MoveFileExW(from.text, to.text, MOVEFILE_REPLACE_EXISTING)
                           : CopyFileW(from.text, to.text, 0);
            if (!ok) error = GetLastError();
        }
        win_path_release(&to);
    }
    win_path_release(&from);
    return error;
}

uint32_t scpp_windows_rename(const char *source, const char *destination) { return transfer(source, destination, 1); }
uint32_t scpp_windows_copy(const char *source, const char *destination) { return transfer(source, destination, 0); }
