#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <io.h>
#include <errno.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static int fault;
static BOOL WINAPI observed(HANDLE file, FILE_INFO_BY_HANDLE_CLASS field, void *data, DWORD size)
{
    if (!GetFileInformationByHandleEx(file, field, data, size)) return FALSE;
    if (field == FileAttributeTagInfo && fault == 1) {
        FILE_ATTRIBUTE_TAG_INFO *entry = data;
        entry->FileAttributes |= FILE_ATTRIBUTE_REPARSE_POINT;
        entry->ReparseTag = IO_REPARSE_TAG_SYMLINK;
    }
    if (field == FileIdInfo && fault == 2) ((FILE_ID_INFO *)data)->FileId.Identifier[15] = 1;
    return TRUE;
}

static int failed_transfer(intptr_t file, int flags)
{
    (void)file;
    (void)flags;
    errno = EMFILE;
    _set_doserrno(ERROR_TOO_MANY_OPEN_FILES);
    return -1;
}

#define GetFileInformationByHandleEx observed
#define _open_osfhandle failed_transfer
#include "snapshot.c"

int main(void)
{
    DWORD before, after;
    if (!GetProcessHandleCount(GetCurrentProcess(), &before)) return 1;
    int flags = _O_NOINHERIT | FILE_FLAG_OPEN_REPARSE_POINT;
    fault = 1;
    if (scpp_windows_snapshot_open("snapshot.c", flags) != -1 || errno != ELOOP) return 2;
    if (scpp_windows_lock_open("snapshot.c", flags | _O_CREAT, 438) != -1 || errno != ELOOP) return 6;
    // A following try-open proceeds to the injected descriptor transfer failure.
    if (scpp_windows_lock_open("snapshot.c", _O_NOINHERIT, 438) != -1 || errno != EMFILE) return 7;
    fault = 2;
    file_observation old = {1, 0, 45, 99, 123, 456}, out = old;
    if (!scpp_windows_snapshot_lstat("snapshot.c", &out) || errno != EOVERFLOW || memcmp(&old, &out, sizeof old)) return 3;
    fault = 0;
    for (int i = 0; i < 32; ++i) {
        if (scpp_windows_snapshot_open("snapshot.c", flags) != -1 ||
            errno != EMFILE || GetLastError() != ERROR_TOO_MANY_OPEN_FILES) return 4;
    }
    if (!GetProcessHandleCount(GetCurrentProcess(), &after) || after != before) return 5;
    puts("PASS injected symlink tag, wide identity rejection, failed descriptor transfer and native error preservation");
    return 0;
}
