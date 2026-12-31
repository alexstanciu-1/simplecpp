#include "file_handle.h"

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
    uint32_t observed;
    int64_t seconds, length;
    win_path name;
    DWORD error = win_path_prepare(&name, path, bytes);
    if (!error) {
        HANDLE file = CreateFileW(name.text, FILE_READ_ATTRIBUTES, FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE,
                                  NULL, OPEN_EXISTING, flags, NULL);
        if (file == INVALID_HANDLE_VALUE) error = GetLastError();
        else {
            error = win_file_measure(file, no_follow, &observed, &seconds, &length);
            if (!CloseHandle(file) && !error) error = GetLastError();
        }
    }
    win_path_release(&name);
    if (error) return error;
    *kind = observed;
    *mtime = seconds;
    *size = length;
    return ERROR_SUCCESS;
}

uint32_t scpp_windows_file_stamp(const char *path, uint64_t bytes, int64_t *mtime, int64_t *size)
{
    uint32_t kind;
    return scpp_windows_file_status(path, bytes, 0, &kind, mtime, size);
}
