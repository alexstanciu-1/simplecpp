#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <errno.h>
#include <stdio.h>

static int first = 1;
static BOOL WINAPI unlock(HANDLE file, DWORD reserved, DWORD low, DWORD high, OVERLAPPED *range)
{
    if (first) {
        first = 0;
        SetLastError(ERROR_ACCESS_DENIED);
        return FALSE;
    }
    return UnlockFileEx(file, reserved, low, high, range);
}

#define UnlockFileEx unlock
#include "snapshot.c"

int main(void)
{
    int owner = scpp_windows_lock_open("lock-retry", _O_NOINHERIT | _O_RDWR | _O_CREAT, 438);
    int other = scpp_windows_lock_open("lock-retry", _O_NOINHERIT, 438);
    if (owner < 0 || other < 0 || scpp_windows_lock_apply(owner, 6)) return 1;
    if (!scpp_windows_lock_apply(owner, 8) || errno != EACCES || GetLastError() != ERROR_ACCESS_DENIED) return 2;
    if (!scpp_windows_lock_apply(other, 5) || errno != EAGAIN) return 3;
    if (scpp_windows_lock_apply(owner, 8) || scpp_windows_lock_apply(other, 5)) return 4;
    if (scpp_windows_lock_apply(other, 8) || _close(other) || _close(owner) || !DeleteFileW(L"lock-retry")) return 5;
    puts("PASS injected unlock failure preserved lock for retry");
    return 0;
}
