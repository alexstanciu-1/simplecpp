#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <stdint.h>
#include <stdio.h>
#include <string.h>

uint32_t scpp_windows_mkdir(const char *);
uint32_t scpp_windows_rmdir(const char *);
uint32_t scpp_windows_remove(const char *);
uint32_t scpp_windows_unlink(const char *);
uint32_t scpp_windows_touch(const char *);
uint32_t scpp_windows_rename(const char *, const char *);
uint32_t scpp_windows_copy(const char *, const char *);

#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s (%lu)\n", __LINE__, #test, GetLastError()); return __LINE__; } } while (0)

static const char data[] = "a\0\r\n\x1a\xff";
static int intact(const WCHAR *name)
{
    HANDLE file = CreateFileW(name, GENERIC_READ, 0, NULL, OPEN_EXISTING, 0, NULL);
    if (file == INVALID_HANDLE_VALUE) return 0;
    char bytes[sizeof data + 1];
    DWORD read;
    BOOL ok = ReadFile(file, bytes, sizeof bytes, &read, NULL) && read == sizeof data && !memcmp(bytes, data, read);
    return CloseHandle(file) && ok;
}

int main(void)
{
    const char name[] = "work/\xc3\xa9-\xf0\x9f\x8c\x90";
    const WCHAR file[] = L"work\\\u00e9-\U0001f310";
    CHECK(scpp_windows_mkdir("") == ERROR_INVALID_NAME);
    CHECK(scpp_windows_mkdir(NULL) == ERROR_INVALID_PARAMETER);
    CHECK(scpp_windows_touch("absent/file") == ERROR_PATH_NOT_FOUND);
    CHECK(!scpp_windows_mkdir("work"));
    CHECK(scpp_windows_mkdir("work") == ERROR_ALREADY_EXISTS);
    CHECK(scpp_windows_unlink("work") == ERROR_ACCESS_DENIED);
    CHECK(!scpp_windows_touch("work"));
    CHECK(!scpp_windows_touch(name));
    HANDLE h = CreateFileW(file, GENERIC_WRITE, 0, NULL, OPEN_EXISTING, 0, NULL);
    CHECK(h != INVALID_HANDLE_VALUE && GetFileSize(h, NULL) == 0);
    DWORD written;
    CHECK(WriteFile(h, data, sizeof data, &written, NULL) && written == sizeof data);
    FILETIME old = {123, 123};
    CHECK(SetFileTime(h, NULL, &old, &old) && CloseHandle(h));
    CHECK(!scpp_windows_touch(name));
    WIN32_FILE_ATTRIBUTE_DATA info;
    CHECK(GetFileAttributesExW(file, GetFileExInfoStandard, &info));
    CHECK(!CompareFileTime(&info.ftLastAccessTime, &old) && CompareFileTime(&info.ftLastWriteTime, &old) > 0);
    CHECK(intact(file));
    CHECK(scpp_windows_rmdir(name) == ERROR_DIRECTORY);
    CHECK(scpp_windows_rmdir("work") == ERROR_DIR_NOT_EMPTY);
    CHECK(scpp_windows_remove("work") == ERROR_DIR_NOT_EMPTY);
    CHECK(scpp_windows_rename(name, "\xff") == ERROR_NO_UNICODE_TRANSLATION && intact(file));
    CHECK(scpp_windows_copy("\xff", name) == ERROR_NO_UNICODE_TRANSLATION && intact(file));
    CHECK(!scpp_windows_rename(name, name) && intact(file));
    CHECK(CreateHardLinkW(L"mutation-alias", file, NULL));
    CHECK(scpp_windows_copy(name, name) && intact(file));
    CHECK(scpp_windows_copy(name, "mutation-alias") && intact(file) && intact(L"mutation-alias"));
    // MoveFileExW replaces the destination entry even if both names had the same file ID.
    CHECK(!scpp_windows_rename(name, "mutation-alias") && intact(L"mutation-alias"));
    CHECK(GetFileAttributesW(file) == INVALID_FILE_ATTRIBUTES && GetLastError() == ERROR_FILE_NOT_FOUND);
    CHECK(CreateHardLinkW(file, L"mutation-alias", NULL));
    CHECK(!scpp_windows_unlink("mutation-alias") && intact(file));
    CHECK(!scpp_windows_copy(name, "copied") && intact(L"copied"));
    CHECK(!scpp_windows_touch("dest"));
    CHECK(!scpp_windows_copy(name, "dest") && intact(L"dest"));
    CHECK(!scpp_windows_rename("copied", "dest") && intact(L"dest"));
    CHECK(scpp_windows_remove("copied") == ERROR_FILE_NOT_FOUND);
    CHECK(!scpp_windows_remove("dest") && !scpp_windows_unlink(name));
    CHECK(!scpp_windows_rmdir("work"));
    CHECK(!scpp_windows_mkdir("empty") && !scpp_windows_remove("empty"));

    DWORD initial, final;
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &initial));
    for (int i = 0; i < 16; ++i) {
        CHECK(!scpp_windows_touch("created") && !scpp_windows_rename("created", "mutation-moved"));
        CHECK(scpp_windows_rmdir("mutation-moved") == ERROR_DIRECTORY);
        CHECK(!scpp_windows_remove("mutation-moved") && scpp_windows_unlink("mutation-moved") == ERROR_FILE_NOT_FOUND);
    }
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &final) && initial == final);
    puts("PASS mkdir, typed removal, touch, copy and rename aliases, overwrite, failure and handle cleanup");
    return 0;
}
