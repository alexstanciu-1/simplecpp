#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <winioctl.h>
#include <errno.h>
#include <fcntl.h>
#include <io.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

typedef struct {
    uint32_t kind, reserved;
    int64_t mtime, size;
    uint64_t device, inode;
} file_observation;
int scpp_windows_snapshot_lstat(const char *, file_observation *);
int scpp_windows_snapshot_fstat(int, file_observation *);
int scpp_windows_snapshot_open(const char *, int);
int64_t scpp_windows_snapshot_read(int, void *, uint64_t);
int64_t scpp_windows_pin_pread(int, void *, uint64_t, int64_t);
const char *scpp_windows_pin_strerror(int, char *, size_t);

#define FLAGS (_O_NOINHERIT | FILE_FLAG_OPEN_REPARSE_POINT)
#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s (%lu, %d)\n", __LINE__, #test, GetLastError(), errno); return __LINE__; } } while (0)

static int same(file_observation a, file_observation b)
{
    return a.device == b.device && a.inode == b.inode;
}

static int write_file(const WCHAR *name, const char *data, DWORD length, int64_t seconds)
{
    HANDLE file = CreateFileW(name, GENERIC_WRITE, FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE,
                              NULL, CREATE_ALWAYS, 0, NULL);
    CHECK(file != INVALID_HANDLE_VALUE);
    DWORD written;
    CHECK(WriteFile(file, data, length, &written, NULL) && written == length);
    uint64_t ticks = (uint64_t)(INT64_C(11644473600) + seconds) * 10000000 + 9999999;
    FILETIME time = {(DWORD)ticks, (DWORD)(ticks >> 32)};
    CHECK(SetFileTime(file, NULL, NULL, &time) && CloseHandle(file));
    return 0;
}

int main(void)
{
    const char path[] = "./\xc3\xa9-\xf0\x9f\x8c\x90.pin";
    const WCHAR file[] = L"\u00e9-\U0001f310.pin";
    file_observation saved = {1, 0, 7, 9, 11, 13}, seen = saved;
    CHECK(scpp_windows_snapshot_lstat(path, &seen) == -1 && errno == ENOENT && GetLastError() == ERROR_FILE_NOT_FOUND);
    CHECK(!memcmp(&saved, &seen, sizeof saved));
    CHECK(scpp_windows_snapshot_open(path, FLAGS) == -1 && errno == ENOENT && GetLastError() == ERROR_FILE_NOT_FOUND);
    CHECK(scpp_windows_snapshot_open("\xff", FLAGS) == -1 && errno == EILSEQ && GetLastError() == ERROR_NO_UNICODE_TRANSLATION);
    CHECK(scpp_windows_snapshot_open(path, 0) == -1 && errno == EINVAL);
    CHECK(scpp_windows_snapshot_fstat(-1, &seen) == -1 && !memcmp(&saved, &seen, sizeof saved));
    char message[256];
    CHECK(strlen(scpp_windows_pin_strerror(ENOENT, message, sizeof message)) > 0);
    CHECK(!scpp_windows_snapshot_lstat(".", &seen) && seen.kind == 2);
    char bytes[16];
    CHECK(!write_file(file, "a\0\r\nb", 5, -1));
    CHECK(!scpp_windows_snapshot_lstat(path, &saved) && saved.kind == 1 && saved.size == 5 && saved.mtime == -1);
    int pin = scpp_windows_snapshot_open(path, FLAGS);
    CHECK(pin >= 0);
    DWORD flags;
    CHECK(GetHandleInformation((HANDLE)_get_osfhandle(pin), &flags) && !(flags & HANDLE_FLAG_INHERIT));
    CHECK(!scpp_windows_snapshot_fstat(pin, &seen) && !memcmp(&saved, &seen, sizeof seen));
    CHECK(CreateHardLinkW(L"pin-alias", file, NULL));
    CHECK(!scpp_windows_snapshot_lstat("pin-alias", &seen) && same(saved, seen));
    CHECK(scpp_windows_pin_pread(pin, bytes, 2, 3) == 2 && !memcmp(bytes, "\nb", 2));
    CHECK(scpp_windows_pin_pread(pin, bytes, sizeof bytes, 0) == 5 && !memcmp(bytes, "a\0\r\nb", 5));
    CHECK(scpp_windows_pin_pread(pin, bytes, sizeof bytes, 5) == 0);
    CHECK(scpp_windows_pin_pread(pin, bytes, sizeof bytes, -1) == -1 && errno == EINVAL);
    CHECK(MoveFileW(file, L"pin-moved"));
    CHECK(!write_file(file, "other", 5, -1));
    CHECK(!scpp_windows_snapshot_lstat(path, &seen) && !same(saved, seen));
    CHECK(saved.size == seen.size && saved.mtime == seen.mtime);
    CHECK(!scpp_windows_snapshot_lstat("pin-moved", &seen) && same(saved, seen));
    CHECK(scpp_windows_pin_pread(pin, bytes, sizeof bytes, 0) == 5 && !memcmp(bytes, "a\0\r\nb", 5));
    CHECK(!write_file(L"pin-moved", "edit!", 5, 23));
    CHECK(!scpp_windows_snapshot_fstat(pin, &seen) && same(saved, seen) && seen.mtime == 23 && seen.size == 5);
    CHECK(scpp_windows_pin_pread(pin, bytes, sizeof bytes, 0) == 5 && !memcmp(bytes, "edit!", 5));
    CHECK(!write_file(L"pin-moved", "longer", 6, 23));
    CHECK(!scpp_windows_snapshot_fstat(pin, &seen) && same(saved, seen) && seen.mtime == 23 && seen.size == 6);

    int snapshot = scpp_windows_snapshot_open("pin-moved", FLAGS);
    CHECK(snapshot >= 0 && scpp_windows_snapshot_read(snapshot, bytes, 5) == 5);
    CHECK(scpp_windows_snapshot_read(snapshot, bytes + 5, 1) == 1 && !memcmp(bytes, "longer", 6));
    CHECK(scpp_windows_snapshot_read(snapshot, bytes, 1) == 0 && !_close(snapshot));

    HANDLE writer = CreateFileW(L"pin-moved", GENERIC_WRITE, FILE_SHARE_READ | FILE_SHARE_DELETE, NULL, OPEN_EXISTING, 0, NULL);
    CHECK(writer != INVALID_HANDLE_VALUE);
    DWORD taken;
    CHECK(DeviceIoControl(writer, FSCTL_SET_SPARSE, NULL, 0, NULL, 0, &taken, NULL));
    LARGE_INTEGER large = {.QuadPart = INT64_C(4294967303)};
    CHECK(SetFilePointerEx(writer, large, NULL, FILE_BEGIN) && WriteFile(writer, "Q", 1, &taken, NULL) && CloseHandle(writer));
    CHECK(scpp_windows_pin_pread(pin, bytes, 1, large.QuadPart) == 1 && bytes[0] == 'Q');
    CHECK(!scpp_windows_snapshot_fstat(pin, &seen) && seen.size == large.QuadPart + 1);
    CHECK(DeleteFileW(L"pin-alias") && DeleteFileW(L"pin-moved"));
    CHECK(scpp_windows_pin_pread(pin, bytes, 6, 0) == 6 && !memcmp(bytes, "longer", 6));
    CHECK(!_close(pin));

    if (CreateSymbolicLinkW(L"pin-symbol", file, SYMBOLIC_LINK_FLAG_ALLOW_UNPRIVILEGED_CREATE)) {
        CHECK(!scpp_windows_snapshot_lstat("pin-symbol", &seen) && seen.kind == 3);
        CHECK(scpp_windows_snapshot_open("pin-symbol", FLAGS) == -1 && errno == ELOOP);
        CHECK(DeleteFileW(L"pin-symbol"));
    } else {
        CHECK(GetLastError() == ERROR_PRIVILEGE_NOT_HELD);
        puts("SKIP actual pin symlink (ERROR_PRIVILEGE_NOT_HELD)");
    }
    DWORD initial, final;
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &initial));
    for (int i = 0; i < 32; ++i) {
        pin = scpp_windows_snapshot_open(path, FLAGS);
        CHECK(pin >= 0 && !scpp_windows_snapshot_fstat(pin, &seen) && !_close(pin));
        CHECK(scpp_windows_snapshot_open("absent", FLAGS) == -1 && errno == ENOENT);
    }
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &final) && initial == final);
    CHECK(DeleteFileW(file));
    puts("PASS snapshot identity, size, mtime, growth byte, pin rename, in-place edit, sparse offset and cleanup");
    return 0;
}
