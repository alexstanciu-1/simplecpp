#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <winioctl.h>
#include <stdint.h>
#include <stdio.h>
#include <string.h>

uint32_t scpp_windows_file_stamp(const char *, uint64_t, int64_t *, int64_t *);

#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s\n", __LINE__, #test); return __LINE__; } } while (0)

static int failed(const char *path, uint64_t length, DWORD expected)
{
    int64_t time = 77, size = 88;
    uint32_t status = scpp_windows_file_stamp(path, length, &time, &size);
    return status == expected && time == 77 && size == 88;
}

int main(void)
{
    const char path[] = "./\xc3\xa9-\xf0\x9f\x8c\x90.stamp";
    const WCHAR file[] = L"\u00e9-\U0001f310.stamp";
    const char alias[] = ".\\alias.stamp";
    int64_t time = 123, size = 456;
    CHECK(failed(path, sizeof path - 1, ERROR_FILE_NOT_FOUND));
    CHECK(failed("a\0b", 3, ERROR_INVALID_NAME));
    CHECK(failed("\xc0\xaf", 2, ERROR_NO_UNICODE_TRANSLATION));
    CHECK(failed("", 0, ERROR_INVALID_NAME));
    CHECK(failed("x", UINT64_MAX, ERROR_FILENAME_EXCED_RANGE));
    CHECK(scpp_windows_file_stamp(path, sizeof path - 1, &time, &time) == ERROR_INVALID_PARAMETER && time == 123);
    CHECK(scpp_windows_file_stamp(path, sizeof path - 1, &time, NULL) == ERROR_INVALID_PARAMETER && time == 123);

    HANDLE h = CreateFileW(file, GENERIC_WRITE, 0, NULL, CREATE_NEW, FILE_ATTRIBUTE_NORMAL, NULL);
    CHECK(h != INVALID_HANDLE_VALUE);
    DWORD written;
    CHECK(WriteFile(h, "a\0\r\nb", 5, &written, NULL) && written == 5);
    uint64_t epoch = UINT64_C(116444736000000000);
    FILETIME before = {(DWORD)(epoch - 1), (DWORD)((epoch - 1) >> 32)};
    CHECK(SetFileTime(h, NULL, NULL, &before) && CloseHandle(h));
    CHECK(CreateHardLinkW(L"alias.stamp", file, NULL));
    CHECK(!scpp_windows_file_stamp(path, sizeof path - 1, &time, &size) && time == -1 && size == 5);
    CHECK(!scpp_windows_file_stamp(alias, sizeof alias - 1, &time, &size) && time == -1 && size == 5);

    // Shift into the next second and grow a sparse file across the low DWORD boundary.
    h = CreateFileW(file, GENERIC_WRITE, 0, NULL, OPEN_EXISTING, 0, NULL);
    CHECK(h != INVALID_HANDLE_VALUE);
    CHECK(DeviceIoControl(h, FSCTL_SET_SPARSE, NULL, 0, NULL, 0, &written, NULL));
    LARGE_INTEGER large = {.QuadPart = INT64_C(4294967303)};
    CHECK(SetFilePointerEx(h, large, NULL, FILE_BEGIN) && SetEndOfFile(h));
    uint64_t ticks = epoch + 19999999;
    FILETIME after = {(DWORD)ticks, (DWORD)(ticks >> 32)};
    CHECK(SetFileTime(h, NULL, NULL, &after) && CloseHandle(h));
    CHECK(!scpp_windows_file_stamp(alias, sizeof alias - 1, &time, &size) && time == 1 && size == large.QuadPart);

    DWORD initial, final;
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &initial));
    for (int i = 0; i < 32; ++i) {
        CHECK(!scpp_windows_file_stamp(path, sizeof path - 1, &time, &size));
        CHECK(failed("missing.stamp", 13, ERROR_FILE_NOT_FOUND));
        CHECK(failed("NUL", 3, ERROR_INVALID_FUNCTION));
    }
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &final) && initial == final);
    CHECK(DeleteFileW(file) && DeleteFileW(L"alias.stamp"));
    // Exercise the long-name buffer on a real verbatim directory and on a failed lookup.
    WCHAR extended[1024] = L"\\\\?\\";
    DWORD cwd = GetCurrentDirectoryW(700, extended + 4);
    CHECK(cwd > 0 && cwd < 700 && extended[5] == L':');
    size_t pos = 4 + cwd;
    size_t first = pos + 141;
    for (int level = 0; level < 2; ++level) {
        extended[pos++] = L'\\';
        for (int i = 0; i < 140; ++i) extended[pos++] = L'a' + level;
        extended[pos] = 0;
        CHECK(CreateDirectoryW(extended, NULL));
    }
    char long_name[4096];
    int count = WideCharToMultiByte(CP_UTF8, WC_ERR_INVALID_CHARS, extended, -1,
                                    long_name, sizeof long_name, NULL, NULL);
    CHECK(count > 260);
    CHECK(!scpp_windows_file_stamp(long_name, count - 1, &time, &size));
    CHECK(RemoveDirectoryW(extended));
    CHECK(failed(long_name, count - 1, ERROR_FILE_NOT_FOUND));
    extended[first] = 0;
    CHECK(RemoveDirectoryW(extended));
    CHECK(failed(path, sizeof path - 1, ERROR_FILE_NOT_FOUND));
    puts("PASS file stamps, pre-epoch floor, sparse size, aliases, original errors, closed handles");
    return 0;
}
