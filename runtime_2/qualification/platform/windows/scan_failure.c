// Simulate Win32 failures without a directory, OS handle or external service.
#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <errno.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static DWORD read_fault, close_fault;
static unsigned closed, released;

static HANDLE WINAPI open_directory(LPCWSTR path, DWORD access, DWORD share, LPSECURITY_ATTRIBUTES security,
                                    DWORD action, DWORD flags, HANDLE template)
{
    (void)path;
    (void)access;
    (void)share;
    (void)security;
    (void)action;
    (void)flags;
    (void)template;
    return (HANDLE)(uintptr_t)1;
}

static BOOL WINAPI read_attributes(HANDLE directory, BY_HANDLE_FILE_INFORMATION *info)
{
    (void)directory;
    (void)info;
    SetLastError(ERROR_ACCESS_DENIED);
    return FALSE;
}

static BOOL WINAPI read_page(HANDLE directory, FILE_INFO_BY_HANDLE_CLASS kind, void *page, DWORD bytes)
{
    (void)directory;
    (void)kind;
    (void)page;
    (void)bytes;
    SetLastError(read_fault);
    return FALSE;
}

static BOOL WINAPI close_handle(HANDLE directory)
{
    (void)directory;
    ++closed;
    errno = EINVAL;
    SetLastError(close_fault ? close_fault : ERROR_BUSY);
    return !close_fault;
}

static void release(void *block)
{
    free(block);
    ++released;
    errno = EINVAL;
    SetLastError(ERROR_INVALID_DATA);
}

#define CreateFileW open_directory
#define GetFileInformationByHandle read_attributes
#define GetFileInformationByHandleEx read_page
#define CloseHandle close_handle
#define free release
#include "scan.c"

int main(void)
{
    // Force a heap conversion buffer. Both cleanup calls overwrite the OS error.
    char path[300];
    memset(path, 'x', sizeof path - 1);
    path[sizeof path - 1] = 0;
    close_fault = ERROR_INVALID_HANDLE;
    if (scpp_windows_scan_open(path)) return 1;
    DWORD cause = GetLastError();
    if (cause != ERROR_ACCESS_DENIED || errno != EIO || closed != 1 || released != 1) return 2;

    for (unsigned i = 0; i < 3; ++i) {
        scan_cursor *cursor = calloc(1, sizeof *cursor);
        if (!cursor) return 3;
        read_fault = i == 0 ? ERROR_NOT_ENOUGH_MEMORY : ERROR_READ_FAULT;
        close_fault = i == 0 ? 0 : ERROR_INVALID_HANDLE;
        if (scpp_windows_scan_next(cursor)) return 4;
        // The bridge must capture the failing operation before it invokes close.
        cause = GetLastError();
        if (cause != read_fault || errno != (i == 0 ? ENOMEM : EIO)) return 5;
        if (i == 2) {
            read_fault = ERROR_NO_MORE_FILES;
            if (scpp_windows_scan_next(cursor) || errno) return 6;
        }
        if (scpp_windows_scan_close(cursor) != (int)close_fault) return 7;
        if (close_fault && GetLastError() != close_fault) return 8;
    }
    if (closed != 4 || released != 4) return 9;
    puts("PASS scan open cleanup, immediate read error, EOF and independent close status");
    return 0;
}
