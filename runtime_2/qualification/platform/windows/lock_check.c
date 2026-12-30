#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <errno.h>
#include <fcntl.h>
#include <io.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

int scpp_windows_lock_open(const char *, int, int);
int scpp_windows_lock_apply(int, int);

#define TRY_SHARED _O_NOINHERIT
#define TRY_EXCLUSIVE (_O_NOINHERIT | _O_RDWR | _O_CREAT)
#define WAIT_SHARED (_O_NOINHERIT | FILE_FLAG_OPEN_REPARSE_POINT | _O_CREAT)
#define WAIT_EXCLUSIVE (WAIT_SHARED | _O_RDWR)
#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s (%lu, %d)\n", __LINE__, #test, GetLastError(), errno); return __LINE__; } } while (0)

static int contended(int fd, int op)
{
    return scpp_windows_lock_apply(fd, op) == -1 && errno == EAGAIN && GetLastError() == ERROR_LOCK_VIOLATION;
}

static int waiter(const char *event)
{
    HANDLE ready = OpenEventA(EVENT_MODIFY_STATE, FALSE, event);
    CHECK(ready);
    int fd = scpp_windows_lock_open("lock-alias", WAIT_EXCLUSIVE, 438);
    CHECK(fd >= 0 && contended(fd, 6));
    CHECK(SetEvent(ready) && CloseHandle(ready));
    CHECK(!scpp_windows_lock_apply(fd, 2));
    CHECK(!scpp_windows_lock_apply(fd, 8) && !_close(fd));
    return 0;
}

static int across_processes(int owner)
{
    char event[64], command[128];
    sprintf_s(event, sizeof event, "Local\\scpp-wait-%lu", GetCurrentProcessId());
    HANDLE ready = CreateEventA(NULL, TRUE, FALSE, event);
    CHECK(ready && GetLastError() != ERROR_ALREADY_EXISTS);
    sprintf_s(command, sizeof command, "lock-check.exe %s", event);
    STARTUPINFOA startup = {.cb = sizeof startup};
    PROCESS_INFORMATION process;
    CHECK(CreateProcessA(".\\lock-check.exe", command, NULL, NULL, FALSE, 0, NULL, NULL, &startup, &process));
    CHECK(CloseHandle(process.hThread));
    CHECK(WaitForSingleObject(ready, 5000) == WAIT_OBJECT_0 && CloseHandle(ready));
    CHECK(WaitForSingleObject(process.hProcess, 50) == WAIT_TIMEOUT);
    CHECK(!scpp_windows_lock_apply(owner, 8));
    CHECK(WaitForSingleObject(process.hProcess, 5000) == WAIT_OBJECT_0);
    DWORD code;
    CHECK(GetExitCodeProcess(process.hProcess, &code) && !code && CloseHandle(process.hProcess));
    return 0;
}

int main(int argc, char **argv)
{
    if (argc == 2) return waiter(argv[1]);
    const char path[] = "./\xc3\xa9.lock";
    const WCHAR file[] = L"\u00e9.lock";
    CHECK(scpp_windows_lock_open(path, TRY_SHARED, 438) == -1 && errno == ENOENT);
    CHECK(scpp_windows_lock_open("missing/item", TRY_EXCLUSIVE, 438) == -1 && errno == ENOENT);
    CHECK(scpp_windows_lock_open("\xff", WAIT_SHARED, 438) == -1 && errno == EILSEQ);
    CHECK(scpp_windows_lock_open(path, 0, 438) == -1 && errno == EINVAL);
    int first = scpp_windows_lock_open(path, WAIT_SHARED, 438);
    CHECK(first >= 0 && !scpp_windows_lock_apply(first, 1));
    HANDLE read_only = (HANDLE)_get_osfhandle(first);
    DWORD flags, count;
    CHECK(GetHandleInformation(read_only, &flags) && !(flags & HANDLE_FLAG_INHERIT));
    CHECK(!WriteFile(read_only, "x", 1, &count, NULL) && GetLastError() == ERROR_ACCESS_DENIED);
    if (CreateSymbolicLinkW(L"lock-symbol", file, SYMBOLIC_LINK_FLAG_ALLOW_UNPRIVILEGED_CREATE)) {
        CHECK(scpp_windows_lock_open("lock-symbol", WAIT_SHARED, 438) == -1 && errno == ELOOP);
        CHECK(scpp_windows_lock_open("lock-symbol", WAIT_EXCLUSIVE, 438) == -1 && errno == ELOOP);
        int through = scpp_windows_lock_open("lock-symbol", TRY_EXCLUSIVE, 438);
        CHECK(through >= 0 && contended(through, 6) && !_close(through));
        CHECK(DeleteFileW(L"lock-symbol"));
        puts("PASS symbolic-link lock rejection and try-lock contention");
    } else {
        CHECK(GetLastError() == ERROR_PRIVILEGE_NOT_HELD);
        puts("SKIP actual lock symlink (ERROR_PRIVILEGE_NOT_HELD)");
    }
    CHECK(CreateHardLinkW(L"lock-alias", file, NULL));
    int second = scpp_windows_lock_open("lock-alias", TRY_SHARED, 438);
    CHECK(second >= 0 && !scpp_windows_lock_apply(second, 5));
    int writer = scpp_windows_lock_open(path, TRY_EXCLUSIVE, 438);
    CHECK(writer >= 0 && contended(writer, 6));
    CHECK(!scpp_windows_lock_apply(first, 8) && contended(writer, 6));
    CHECK(!scpp_windows_lock_apply(second, 8));
    CHECK(!scpp_windows_lock_apply(writer, 6) && contended(first, 5));
    CHECK(scpp_windows_lock_apply(second, 8) == -1 && errno != EAGAIN);
    CHECK(contended(first, 5));
    CHECK(WriteFile((HANDLE)_get_osfhandle(writer), "a\0b", 3, &count, NULL) && count == 3);
    char data[4];
    CHECK(ReadFile(read_only, data, sizeof data, &count, NULL) && count == 3 && !memcmp(data, "a\0b", 3));
    CHECK(!across_processes(writer));
    CHECK(!_close(writer) && !_close(first) && !_close(second));

    DWORD initial, final;
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &initial));
    for (int i = 0; i < 16; ++i) {
        writer = scpp_windows_lock_open(path, TRY_EXCLUSIVE, 438);
        first = scpp_windows_lock_open("lock-alias", TRY_SHARED, 438);
        CHECK(writer >= 0 && first >= 0 && !scpp_windows_lock_apply(writer, 6) && contended(first, 5));
        CHECK(!scpp_windows_lock_apply(writer, 8) && !_close(writer));
        CHECK(!scpp_windows_lock_apply(first, 5) && !scpp_windows_lock_apply(first, 8) && !_close(first));
    }
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &final) && initial == final);
    CHECK(DeleteFileW(L"lock-alias") && DeleteFileW(file));
    puts("PASS shared read-only creation, hard-link contention, data access, child wait, unlock and cleanup");
    return 0;
}
