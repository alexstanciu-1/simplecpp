#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <errno.h>
#include <io.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

FILE *scpp_windows_file_open(const char *, const char *);

#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s\n", __LINE__, #test); return __LINE__; } } while (0)

static int failed(const char *path, const char *mode, int code, DWORD expected)
{
    FILE *stream = scpp_windows_file_open(path, mode);
    int crt = errno;
    DWORD native = 0;
    _get_doserrno(&native);
    if (stream) fclose(stream);
    return !stream && crt == code && native == expected;
}

int main(void)
{
    const char path[] = "./\xc3\xa9-\xf0\x9f\x8c\x90.bytes";
    const WCHAR file[] = L"\u00e9-\U0001f310.bytes";
    CHECK(failed(path, "rb", ENOENT, ERROR_FILE_NOT_FOUND));
    CHECK(failed("absent/test", "wb", ENOENT, ERROR_PATH_NOT_FOUND));
    CHECK(failed("\xc0\xaf", "wb", EILSEQ, ERROR_NO_UNICODE_TRANSLATION));
    CHECK(failed("", "rb", EINVAL, ERROR_INVALID_NAME));
    CHECK(failed(NULL, "rb", EINVAL, ERROR_INVALID_PARAMETER));
    CHECK(failed(path, NULL, EINVAL, ERROR_INVALID_PARAMETER));
    char long_name[400];
    memset(long_name, 'a', sizeof long_name);
    long_name[180] = '/';
    long_name[sizeof long_name - 1] = 0;
    CHECK(failed(long_name, "rb", ENOENT, ERROR_PATH_NOT_FOUND));

    unsigned char bytes[16387], actual[sizeof bytes + 8192];
    for (size_t i = 0; i < sizeof bytes; ++i) bytes[i] = (unsigned char)i;
    memcpy(bytes, "\0\r\n\x1a\xff\xce\xbb", 7);
    const size_t lengths[] = {sizeof bytes, 0, 8192, 8193, 7};
    for (size_t i = 0; i < sizeof lengths / sizeof *lengths; ++i) {
        size_t length = lengths[i];
        FILE *out = scpp_windows_file_open(path, "wb");
        CHECK(out && fwrite(bytes, 1, length, out) == length && !fclose(out));
        CHECK(failed(path, "w", EINVAL, ERROR_INVALID_PARAMETER));
        CHECK(failed(path, "wb+", EINVAL, ERROR_INVALID_PARAMETER));
        FILE *in = scpp_windows_file_open(path, "rb");
        CHECK(in);
        DWORD flags;
        CHECK(GetHandleInformation((HANDLE)_get_osfhandle(_fileno(in)), &flags) && !(flags & HANDLE_FLAG_INHERIT));
        out = scpp_windows_file_open(path, "ab");
        CHECK(out && !fclose(out));
        size_t total = 0, count;
        do {
            CHECK(total <= sizeof bytes);
            count = fread(actual + total, 1, 8192, in);
            total += count;
        } while (count == 8192);
        CHECK(!ferror(in) && feof(in) && !fclose(in));
        CHECK(total == length && !memcmp(actual, bytes, total));
    }

    HANDLE exclusive = CreateFileW(file, GENERIC_READ, 0, NULL, OPEN_EXISTING, 0, NULL);
    CHECK(exclusive != INVALID_HANDLE_VALUE);
    CHECK(failed(path, "wb", EACCES, ERROR_SHARING_VIOLATION));
    CHECK(CloseHandle(exclusive));
    FILE *out = scpp_windows_file_open(path, "ab");
    CHECK(out && fwrite(bytes, 1, 7, out) == 7 && !fclose(out));
    FILE *in = scpp_windows_file_open(path, "rb");
    CHECK(in && fread(actual, 1, 15, in) == 14 && !memcmp(actual, bytes, 7) && !memcmp(actual + 7, bytes, 7));

    // Force delayed output failure by replacing the buffered writer's descriptor with a reader.
    out = scpp_windows_file_open(path, "ab");
    char buffer[256];
    CHECK(out && !setvbuf(out, buffer, _IOFBF, sizeof buffer));
    CHECK(fwrite(bytes, 1, 7, out) == 7 && !_dup2(_fileno(in), _fileno(out)));
    CHECK(fclose(out) == EOF && !fclose(in));

    // A write-only descriptor must report a read failure, distinct from EOF.
    in = scpp_windows_file_open(path, "rb");
    out = scpp_windows_file_open(path, "ab");
    CHECK(in && out && !_dup2(_fileno(out), _fileno(in)));
    CHECK(!fread(actual, 1, 7, in) && ferror(in) && !feof(in));
    CHECK(!fclose(in) && !fclose(out));

    DWORD initial, final;
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &initial));
    for (int i = 0; i < 32; ++i) {
        CHECK(failed(long_name, "rb", ENOENT, ERROR_PATH_NOT_FOUND));
        out = scpp_windows_file_open(path, "wb");
        CHECK(out && fwrite(bytes, 1, 7, out) == 7 && !fclose(out));
        in = scpp_windows_file_open(path, "rb");
        CHECK(in && fread(actual, 1, 8, in) == 7 && !ferror(in) && !fclose(in));
    }
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &final) && initial == final);
    CHECK(DeleteFileW(file));
    puts("PASS binary files, empty, chunk boundaries, sharing, close failure, retry, closed handles");
    return 0;
}
