#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <winioctl.h>
#include <errno.h>
#include <io.h>
#include <stdint.h>
#include <stdio.h>
#include <string.h>

FILE *scpp_windows_standard_stream(int);
FILE *scpp_windows_stream_open(const char *, const char *);
FILE *scpp_windows_file_open(const char *, const char *);

#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s (%lu, %d)\n", __LINE__, #test, GetLastError(), errno); return __LINE__; } } while (0)

int main(void)
{
    FILE *in = scpp_windows_standard_stream(0);
    FILE *out = scpp_windows_standard_stream(1);
    FILE *err = scpp_windows_standard_stream(2);
    CHECK(in == stdin && out == stdout && err == stderr);
    CHECK(!scpp_windows_standard_stream(-1) && !scpp_windows_standard_stream(3));
    const char sample[] = "A\0\r\n\x1a\n\xc3\xa9";
    char received[sizeof sample];
    CHECK(fread(received, 1, sizeof sample, in) == sizeof sample && !memcmp(received, sample, sizeof sample));
    CHECK(scpp_windows_standard_stream(0) == in && fgetc(in) == EOF && feof(in) && !ferror(in));
    for (int i = 1; i <= 2; ++i) {
        FILE *stream = i == 1 ? out : err;
        CHECK(fwrite(sample, 1, 3, stream) == 3 && !fflush(stream));
        CHECK(scpp_windows_standard_stream(i) == stream);
        CHECK(fwrite(sample + 3, 1, sizeof sample - 3, stream) == sizeof sample - 3 && !fflush(stream));
    }

    const char path[] = "\xc3\xa9.stream";
    const WCHAR file[] = L"\u00e9.stream";
    CHECK(!scpp_windows_stream_open(path, "r") && errno == ENOENT);
    CHECK(!scpp_windows_stream_open("\xff", "w") && errno == EILSEQ);
    CHECK(!scpp_windows_stream_open(path, "wbb") && errno == EINVAL);
    CHECK(!scpp_windows_file_open(path, "w+") && errno == EINVAL);
    const char *modes[] = {"w", "wb", "w+", "wb+", "w+b", "r", "rb", "r+", "rb+", "r+b",
                           "a", "ab", "a+", "ab+", "a+b"};
    DWORD before, after;
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &before));
    for (unsigned i = 0; i < sizeof modes / sizeof *modes; ++i) {
        const char *mode = modes[i];
        FILE *stream = scpp_windows_stream_open(path, mode);
        CHECK(stream);
        DWORD flags;
        CHECK(GetHandleInformation((HANDLE)_get_osfhandle(_fileno(stream)), &flags) && !(flags & HANDLE_FLAG_INHERIT));
        if (mode[0] != 'r') {
            CHECK(!_fseeki64(stream, 0, SEEK_SET));
            CHECK(fwrite(sample, 1, sizeof sample, stream) == sizeof sample && !fflush(stream));
            CHECK(_ftelli64(stream) == (int64_t)sizeof sample * (i < 10 ? 1 : i - 8));
        }
        if (mode[0] == 'r' || strchr(mode, '+')) {
            CHECK(!_fseeki64(stream, -(int64_t)sizeof sample, SEEK_END));
            CHECK(fread(received, 1, sizeof received, stream) == sizeof sample && !memcmp(sample, received, sizeof sample));
            CHECK(fgetc(stream) == EOF && feof(stream));
            CHECK(!_fseeki64(stream, 0, SEEK_SET) && !feof(stream));
            CHECK(_fseeki64(stream, -1, SEEK_SET) && _ftelli64(stream) == 0);
        }
        CHECK(!fclose(stream));
    }
    FILE *sparse = scpp_windows_stream_open(path, "w+");
    CHECK(sparse);
    DWORD taken;
    CHECK(DeviceIoControl((HANDLE)_get_osfhandle(_fileno(sparse)), FSCTL_SET_SPARSE, NULL, 0, NULL, 0, &taken, NULL));
    int64_t offset = INT64_C(4294967303);
    CHECK(!_fseeki64(sparse, offset, SEEK_SET) && _ftelli64(sparse) == offset);
    CHECK(fputc('Q', sparse) == 'Q' && !_fseeki64(sparse, offset, SEEK_SET) && fgetc(sparse) == 'Q');
    CHECK(!fclose(sparse) && DeleteFileW(file));
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &after) && before == after);
    return 0;
}
