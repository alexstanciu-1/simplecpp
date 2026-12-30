#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <stdio.h>
#include <string.h>

#define CHECK(test) do { if (!(test)) { DWORD error = GetLastError(); \
    fprintf(stderr, "line %d: %s (last error %lu)\n", __LINE__, #test, error); \
    goto cleanup; } } while (0)

static HANDLE open_shared(const WCHAR *name, DWORD disposition)
{
    return CreateFileW(name, GENERIC_READ | GENERIC_WRITE,
        FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE, NULL,
        disposition, FILE_FLAG_OPEN_REPARSE_POINT, NULL);
}

static BOOL same_file(HANDLE a, HANDLE b, BOOL *same)
{
    FILE_ID_INFO x, y;
    if (!GetFileInformationByHandleEx(a, FileIdInfo, &x, sizeof x) ||
        !GetFileInformationByHandleEx(b, FileIdInfo, &y, sizeof y)) return FALSE;
    *same = x.VolumeSerialNumber == y.VolumeSerialNumber &&
        !memcmp(&x.FileId, &y.FileId, sizeof x.FileId);
    return TRUE;
}

int filesystem(void)
{
    int status = 2;
    HANDLE pin = INVALID_HANDLE_VALUE, alias = INVALID_HANDLE_VALUE, fresh = INVALID_HANDLE_VALUE;
    WCHAR name[64];
    DWORD bytes;
    BOOL same;
    OVERLAPPED range = {0};
    // Lock beyond the data so mandatory byte-range locks leave ordinary reads alone.
    range.OffsetHigh = 0x7fffffff;
    const char data[] = "a\0\r\nb";
    char buffer[sizeof data];
    CHECK(!MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, "\xc0\xaf", 2, name, 64));
    CHECK(GetLastError() == ERROR_NO_UNICODE_TRANSLATION);
    CHECK(MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, "./\xc3\xa9-\xf0\x9f\x8c\x90", -1, name, 64));
    pin = open_shared(name, CREATE_NEW);
    CHECK(pin != INVALID_HANDLE_VALUE);
    CHECK(WriteFile(pin, data, sizeof data, &bytes, NULL) && bytes == sizeof data);
    CHECK(CreateHardLinkW(L"alias", L".\\\u00e9-\U0001f310", NULL));
    alias = open_shared(L"alias", OPEN_EXISTING);
    CHECK(alias != INVALID_HANDLE_VALUE && same_file(pin, alias, &same) && same);
    CHECK(LockFileEx(pin, LOCKFILE_EXCLUSIVE_LOCK | LOCKFILE_FAIL_IMMEDIATELY, 0, 1, 0, &range));
    CHECK(!LockFileEx(alias, LOCKFILE_FAIL_IMMEDIATELY, 0, 1, 0, &range));
    CHECK(GetLastError() == ERROR_LOCK_VIOLATION);
    CHECK(ReadFile(alias, buffer, sizeof buffer, &bytes, NULL) && bytes == sizeof data);
    CHECK(!memcmp(data, buffer, sizeof data));
    CHECK(UnlockFileEx(pin, 0, 1, 0, &range));
    CHECK(LockFileEx(alias, LOCKFILE_FAIL_IMMEDIATELY, 0, 1, 0, &range));
    CHECK(UnlockFileEx(alias, 0, 1, 0, &range));
    CHECK(MoveFileExW(name, L"moved", 0));
    fresh = open_shared(name, CREATE_NEW);
    CHECK(fresh != INVALID_HANDLE_VALUE && same_file(pin, fresh, &same) && !same);
    CHECK(SetFilePointerEx(pin, (LARGE_INTEGER){0}, NULL, FILE_BEGIN));
    CHECK(ReadFile(pin, buffer, sizeof buffer, &bytes, NULL) && bytes == sizeof data);
    CHECK(!memcmp(data, buffer, sizeof data));
    puts("PASS Win64 ABI, UTF-8, bytes, alias identity, lock contention, pin after rename");
    status = 0;
cleanup:
    if (fresh != INVALID_HANDLE_VALUE && !CloseHandle(fresh)) status = 3;
    if (alias != INVALID_HANDLE_VALUE && !CloseHandle(alias)) status = 3;
    if (pin != INVALID_HANDLE_VALUE && !CloseHandle(pin)) status = 3;
    return status;
}
