#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <errno.h>
#include <io.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

typedef struct { uint16_t bytes; char name[3 * 260 + 1]; } scan_record;
void *scpp_windows_scan_open(const char *);
scan_record *scpp_windows_scan_next(void *);
int scpp_windows_scan_close(void *);
char *scpp_windows_realpath(const char *, char *);
int scpp_windows_stage_reserve(char *, int);
uint32_t scpp_windows_unlink(const char *);

#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s (%lu, %d)\n", __LINE__, #test, GetLastError(), errno); return __LINE__; } } while (0)

static int reserve(const char *template, int inserted, const char *prefix)
{
    char path[2048];
    CHECK(strlen(template) < sizeof path);
    memcpy(path, template, strlen(template) + 1);
    int descriptor = scpp_windows_stage_reserve(path, inserted);
    CHECK(descriptor >= 0);
    HANDLE file = (HANDLE)_get_osfhandle(descriptor);
    DWORD flags;
    CHECK(GetHandleInformation(file, &flags) && !(flags & HANDLE_FLAG_INHERIT));
    CHECK(GetFileSize(file, NULL) == 0 && !_close(descriptor));
    CHECK(!strncmp(path, prefix, strlen(prefix)) && strlen(path) == strlen(prefix) + 6);
    CHECK(strspn(path + strlen(prefix), "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567") == 6);
    // Simulate the bridge's rollback after the owned string copy fails.
    CHECK(!scpp_windows_unlink(path));
    CHECK(!scpp_windows_realpath(path, NULL) && GetLastError() == ERROR_FILE_NOT_FOUND);
    return 0;
}

static int create(const WCHAR *name)
{
    HANDLE file = CreateFileW(name, GENERIC_WRITE, 0, NULL, CREATE_NEW, 0, NULL);
    return file != INVALID_HANDLE_VALUE && CloseHandle(file);
}

static int scan(void)
{
    void *cursor = scpp_windows_scan_open("names/.");
    CHECK(cursor);
    unsigned char seen[120] = {0};
    int unicode = 0, long_name = 0, total = 0;
    for (;;) {
        errno = EIO;
        scan_record *entry = scpp_windows_scan_next(cursor);
        if (!entry) {
            CHECK(!errno);
            break;
        }
        const char *name = entry->name;
        CHECK(entry->bytes == strlen(name) + 3);
        if (!strcmp(name, ".") || !strcmp(name, "..")) continue;
        ++total;
        if (!strcmp(name, "e\xcc\x81-\xf0\x9f\x8c\x90")) ++unicode;
        else if (strlen(name) == 300) {
            for (int i = 0; i < 100; ++i) CHECK(!memcmp(name + i * 3, "\xe6\x97\xa5", 3));
            ++long_name;
        } else {
            CHECK(strlen(name) == 4 && name[0] == 'x');
            int index = atoi(name + 1);
            CHECK(index >= 0 && index < 120 && !seen[index]);
            seen[index] = 1;
        }
    }
    CHECK(!scpp_windows_scan_close(cursor));
    CHECK(total == 122 && unicode == 1 && long_name == 1);
    return 0;
}

int main(void)
{
    CHECK(CreateDirectoryW(L"names", NULL));
    CHECK(!scpp_windows_scan_open("missing") && errno && GetLastError() == ERROR_FILE_NOT_FOUND);
    CHECK(!scpp_windows_scan_open("names/*") && errno);
    CHECK(!scpp_windows_scan_open("\xff") && errno && GetLastError() == ERROR_NO_UNICODE_TRANSLATION);
    CHECK(!scpp_windows_realpath("missing", NULL) && GetLastError() == ERROR_FILE_NOT_FOUND);
    CHECK(!scpp_windows_realpath("\xff", NULL) && GetLastError() == ERROR_NO_UNICODE_TRANSLATION);
    void *cursor = scpp_windows_scan_open("names");
    CHECK(cursor);
    scan_record *entry;
    while ((entry = scpp_windows_scan_next(cursor))) CHECK(!strcmp(entry->name, ".") || !strcmp(entry->name, ".."));
    CHECK(!errno && !scpp_windows_scan_close(cursor));
    const WCHAR unicode[] = L"names\\e\u0301-\U0001f310";
    CHECK(create(unicode));
    CHECK(!scpp_windows_scan_open("names/e\xcc\x81-\xf0\x9f\x8c\x90") && GetLastError() == ERROR_DIRECTORY);
    WCHAR wide[1024] = L"names\\";
    for (int i = 0; i < 100; ++i) wide[i + 6] = 0x65e5;
    CHECK(create(wide));
    WCHAR item[64];
    for (int i = 0; i < 120; ++i) {
        swprintf_s(item, 64, L"names\\x%03d", i);
        CHECK(create(item));
    }
    CHECK(!scan());
    char *dir = scpp_windows_realpath("names/../names", NULL);
    CHECK(dir && dir[1] == ':' && dir[2] == '/' && !strchr(dir, '\\'));
    char *target = scpp_windows_realpath("view/e\xcc\x81-\xf0\x9f\x8c\x90", NULL);
    CHECK(target && !strncmp(dir, target, strlen(dir)) && !strcmp(target + strlen(dir), "/e\xcc\x81-\xf0\x9f\x8c\x90"));
    free(target);
    char explicit_path[2048];
    sprintf_s(explicit_path, sizeof explicit_path, "\\\\?\\%s", dir);
    for (char *p = explicit_path; *p; ++p) if (*p == '/') *p = '\\';
    target = scpp_windows_realpath(explicit_path, NULL);
    CHECK(target && !strcmp(target, explicit_path));
    free(target);

    char template[2048], prefix[2048];
    sprintf_s(template, sizeof template, "%s/.scpp-stage-XXXXXX", explicit_path);
    sprintf_s(prefix, sizeof prefix, "%s\\.scpp-stage-", explicit_path);
    CHECK(!reserve(template, 1, prefix));
    sprintf_s(template, sizeof template, "%c:/.scpp-stage-XXXXXX", dir[0]);
    sprintf_s(prefix, sizeof prefix, "%c:.scpp-stage-", dir[0]);
    CHECK(!reserve(template, 1, prefix));
    free(dir);
    CHECK(!reserve("names\\/.scpp-stage-XXXXXX", 1, "names/.scpp-stage-"));
    CHECK(!reserve("names/.scpp-stage-XXXXXX", 0, "names/.scpp-stage-"));
    CHECK(!reserve("view/.scpp-stage-XXXXXX", 1, "view/.scpp-stage-"));
    char absent[] = "missing/.scpp-stage-XXXXXX";
    CHECK(scpp_windows_stage_reserve(absent, 1) == -1 && !strcmp(absent, "missing/.scpp-stage-XXXXXX"));
    char malformed[] = "\xff/.scpp-stage-XXXXXX";
    CHECK(scpp_windows_stage_reserve(malformed, 1) == -1 && !strcmp(malformed, "\xff/.scpp-stage-XXXXXX"));

    DWORD initial, final;
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &initial));
    for (int i = 0; i < 8; ++i) {
        CHECK(!scan());
        CHECK(!reserve("names/.scpp-stage-XXXXXX", 1, "names/.scpp-stage-"));
        cursor = scpp_windows_scan_open("names");
        CHECK(cursor && scpp_windows_scan_next(cursor) && !scpp_windows_scan_close(cursor));
    }
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &final) && initial == final);
    // NTFS can hold a name that cannot be represented in UTF-8.
    const WCHAR malformed_name[] = L"names\\z-\xd800";
    CHECK(create(malformed_name));
    cursor = scpp_windows_scan_open("names");
    CHECK(cursor);
    int prior = 0;
    while (scpp_windows_scan_next(cursor)) ++prior;
    CHECK(prior && errno && GetLastError() == ERROR_NO_UNICODE_TRANSLATION);
    CHECK(!scpp_windows_scan_close(cursor) && DeleteFileW(malformed_name));
    CHECK(!scan());
    for (int i = 0; i < 120; ++i) {
        swprintf_s(item, 64, L"names\\x%03d", i);
        CHECK(DeleteFileW(item));
    }
    CHECK(DeleteFileW(unicode) && DeleteFileW(wide) && RemoveDirectoryW(L"view") && RemoveDirectoryW(L"names"));
    puts("PASS multi-batch UTF-8 scan, invalid UTF-16, physical resolution, drive-relative staging and rollback");
    return 0;
}
