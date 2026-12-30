#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <stdint.h>
#include <stdio.h>
#include <string.h>

uint32_t scpp_windows_file_status(const char *, uint64_t, uint32_t, uint32_t *, int64_t *, int64_t *);
uint32_t scpp_windows_file_stamp(const char *, uint64_t, int64_t *, int64_t *);

#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s\n", __LINE__, #test); return __LINE__; } } while (0)

static int observe(const char *path, uint32_t no_follow, uint32_t expected)
{
    uint32_t kind = 99;
    int64_t time = 77, size = 88;
    DWORD error = scpp_windows_file_status(path, strlen(path), no_follow, &kind, &time, &size);
    if (error || kind != expected) return 0;
    if (expected == 1 && (time != -1 || size != 5)) return 0;
    if (!no_follow) {
        int64_t stamp_time, stamp_size;
        if (scpp_windows_file_stamp(path, strlen(path), &stamp_time, &stamp_size) ||
            time != stamp_time || size != stamp_size) return 0;
    }
    return 1;
}

static int failed(const char *path, uint64_t bytes, uint32_t no_follow, DWORD expected)
{
    uint32_t kind = 99;
    int64_t time = 77, size = 88;
    DWORD error = scpp_windows_file_status(path, bytes, no_follow, &kind, &time, &size);
    return error == expected && kind == 99 && time == 77 && size == 88;
}

static int dangling(const char *path, const WCHAR *native)
{
    HANDLE file = CreateFileW(native, FILE_READ_ATTRIBUTES, FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE,
                              NULL, OPEN_EXISTING, FILE_FLAG_BACKUP_SEMANTICS, NULL);
    if (file != INVALID_HANDLE_VALUE) {
        CloseHandle(file);
        return 0;
    }
    DWORD error = GetLastError();
    return (error == ERROR_FILE_NOT_FOUND || error == ERROR_PATH_NOT_FOUND) &&
           failed(path, strlen(path), 0, error) && observe(path, 1, 3);
}

int main(void)
{
    CHECK(failed("missing", 7, 0, ERROR_FILE_NOT_FOUND));
    CHECK(failed("missing", 7, 1, ERROR_FILE_NOT_FOUND));
    CHECK(failed("a\0b", 3, 0, ERROR_INVALID_NAME));
    CHECK(failed("\xff", 1, 1, ERROR_NO_UNICODE_TRANSLATION));
    CHECK(failed(".", 1, 2, ERROR_INVALID_PARAMETER));
    CHECK(failed("NUL", 3, 0, ERROR_INVALID_FUNCTION));
    int64_t time = 77, size = 88;
    uint32_t kind = 99;
    CHECK(scpp_windows_file_status(".", 1, 0, NULL, &time, &size) == ERROR_INVALID_PARAMETER);
    CHECK(scpp_windows_file_status(".", 1, 0, &kind, &time, &time) == ERROR_INVALID_PARAMETER);
    CHECK(scpp_windows_file_status(".", 1, 0, (uint32_t *)&size, &time, &size) == ERROR_INVALID_PARAMETER);
    CHECK(time == 77 && size == 88 && kind == 99);

    CHECK(CreateDirectoryW(L"status-dir", NULL));
    HANDLE file = CreateFileW(L"status-dir\\file", GENERIC_WRITE, 0, NULL, CREATE_NEW, 0, NULL);
    CHECK(file != INVALID_HANDLE_VALUE);
    DWORD written;
    CHECK(WriteFile(file, "a\0\r\nb", 5, &written, NULL) && written == 5);
    uint64_t ticks = UINT64_C(116444735999999999);
    FILETIME before = {(DWORD)ticks, (DWORD)(ticks >> 32)};
    CHECK(SetFileTime(file, NULL, NULL, &before) && CloseHandle(file));
    CHECK(CreateHardLinkW(L"hard", L"status-dir\\file", NULL));
    CHECK(observe("status-dir", 0, 2) && observe("status-dir", 1, 2));
    CHECK(observe("status-dir/file", 0, 1) && observe("hard", 1, 1));
    CHECK(observe("junction", 0, 2) && observe("junction", 1, 2));
    CHECK(observe("junction/file", 0, 1) && observe("junction/file", 1, 1));

    if (CreateSymbolicLinkW(L"symbol", L"status-dir\\file", SYMBOLIC_LINK_FLAG_ALLOW_UNPRIVILEGED_CREATE)) {
        CHECK(CreateSymbolicLinkW(L"symbol-dir", L"status-dir",
                                  SYMBOLIC_LINK_FLAG_DIRECTORY | SYMBOLIC_LINK_FLAG_ALLOW_UNPRIVILEGED_CREATE));
        CHECK(observe("symbol", 0, 1) && observe("symbol", 1, 3));
        CHECK(observe("symbol-dir", 0, 2) && observe("symbol-dir", 1, 3));
        CHECK(observe("symbol-dir/file", 1, 1));
        CHECK(MoveFileW(L"status-dir", L"moved-dir"));
        CHECK(dangling("symbol", L"symbol"));
        CHECK(dangling("symbol-dir", L"symbol-dir"));
        CHECK(MoveFileW(L"moved-dir", L"status-dir"));
        CHECK(DeleteFileW(L"symbol") && RemoveDirectoryW(L"symbol-dir"));
        puts("PASS file, directory and dangling symbolic links");
    } else {
        DWORD error = GetLastError();
        CHECK(error == ERROR_PRIVILEGE_NOT_HELD);
        puts("SKIP symbolic links (ERROR_PRIVILEGE_NOT_HELD)");
    }
    DWORD initial, final;
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &initial));
    for (int i = 0; i < 32; ++i) {
        CHECK(observe("junction", 1, 2) && observe("junction/file", 0, 1));
        CHECK(failed("missing", 7, 1, ERROR_FILE_NOT_FOUND));
        CHECK(failed("NUL", 3, 0, ERROR_INVALID_FUNCTION));
    }
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &final) && initial == final);
    CHECK(DeleteFileW(L"hard") && DeleteFileW(L"status-dir\\file") && RemoveDirectoryW(L"status-dir"));
    CHECK(observe("junction", 1, 2));
    CHECK(failed("junction", 8, 0, ERROR_FILE_NOT_FOUND));
    CHECK(RemoveDirectoryW(L"junction"));
    puts("PASS typed metadata, hard link, live and dangling junction, unchanged failures and closed handles");
    return 0;
}
