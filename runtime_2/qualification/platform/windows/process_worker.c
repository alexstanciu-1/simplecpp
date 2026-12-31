#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <stdio.h>
#include <string.h>

static int write_all(HANDLE handle, const char *bytes, DWORD count)
{
    while (count) {
        DWORD n;
        if (!WriteFile(handle, bytes, count, &n, NULL) || !n) return 0;
        bytes += n;
        count -= n;
    }
    return 1;
}

int wmain(int argc, wchar_t **argv)
{
    HANDLE in = GetStdHandle(STD_INPUT_HANDLE), out = GetStdHandle(STD_OUTPUT_HANDLE), err = GetStdHandle(STD_ERROR_HANDLE);
    if (argc == 2 && !wcscmp(argv[1], L"10")) { Sleep(10000); return 0; }
    if (argc == 2 && !wcscmp(argv[1], L"shell")) {
        if (!write_all(err, "inherited\n", 10)) return 90;
        for (int i = 0; i < 2049; ++i) if (!write_all(out, "A\0B\r\n", 5)) return 91;
        return 7;
    }
    if (argc == 5 && !wcscmp(argv[1], L"quote")) {
        return wcscmp(argv[2], L"trailing \\") || wcscmp(argv[3], L"a\\\"b") || wcscmp(argv[4], L"\u00e9\U0001f600");
    }
    WCHAR cwd[1024];
    if (argc != 4 || *argv[1] || wcscmp(argv[2], L"literal ;$ argv") ||
        !GetCurrentDirectoryW(1024, cwd) || wcscmp(cwd, argv[3])) return 92;
    if (GetFileType(in) == FILE_TYPE_PIPE) {
        if (!write_all(err, "inherited\n", 10) || !write_all(out, "ready\0", 6)) return 93;
    } else {
        static char block[131072];
        for (size_t i = 0; i < sizeof block; i += 2) block[i] = 'O';
        if (!write_all(out, block, sizeof block)) return 94;
        for (size_t i = 0; i < sizeof block; i += 2) block[i] = 'E';
        if (!write_all(err, block, sizeof block)) return 95;
    }
    char data[251];
    DWORD read;
    while (ReadFile(in, data, sizeof data, &read, NULL) && read) {
        if (!write_all(out, data, read)) return 96;
    }
    return 127;
}
