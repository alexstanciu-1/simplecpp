#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <stdint.h>
#include <string.h>

int64_t scpp_windows_write(int32_t, const void *, int64_t);
int32_t scpp_windows_format_word(char *, uint64_t, const char *, int64_t);
int32_t scpp_windows_decimal(int32_t, const char *, int64_t);

_Static_assert(STD_OUTPUT_HANDLE == (DWORD)-11 && STD_ERROR_HANDLE == (DWORD)-12, "standard handles");
_Static_assert(ERROR_INVALID_HANDLE == 6 && ERROR_INVALID_PARAMETER == 87, "Win32 failures");

#define CHECK(condition) do { if (!(condition)) return __LINE__; } while (0)

static int check_stream(int32_t fd, DWORD kind)
{
    const char bytes[] = {'A', 0, '\n', '\r', '\n', (char)0xce, (char)0xbb};
    HANDLE original = GetStdHandle(kind);
    CHECK(original && original != INVALID_HANDLE_VALUE);
    CHECK(SetStdHandle(kind, NULL));
    CHECK(scpp_windows_write(fd, bytes, sizeof bytes) == -1 && GetLastError() == ERROR_INVALID_HANDLE);
    CHECK(scpp_windows_decimal(fd, "%ld", 123) == -1);
    HANDLE reader, writer;
    CHECK(CreatePipe(&reader, &writer, NULL, 0));
    CHECK(SetStdHandle(kind, reader));
    CHECK(scpp_windows_write(fd, bytes, sizeof bytes) == -1 && GetLastError() == ERROR_ACCESS_DENIED);
    CHECK(SetStdHandle(kind, writer));
    CHECK(scpp_windows_write(fd, bytes, sizeof bytes) == sizeof bytes);
    char copy[sizeof bytes];
    DWORD read;
    CHECK(ReadFile(reader, copy, sizeof copy, &read, NULL) && read == sizeof bytes && !memcmp(copy, bytes, read));
    CHECK(SetStdHandle(kind, original));
    CHECK(CloseHandle(writer) && CloseHandle(reader));
    CHECK(scpp_windows_write(fd, NULL, 0) == 0);
    CHECK(scpp_windows_write(fd, NULL, 1) == -1 && GetLastError() == ERROR_INVALID_PARAMETER);
    CHECK(scpp_windows_write(fd, bytes, -1) == -1 && GetLastError() == ERROR_INVALID_PARAMETER);
    CHECK(scpp_windows_write(fd, bytes, sizeof bytes) == sizeof bytes);
    return 0;
}

int main(void)
{
    char buffer[22];
    memset(buffer, '!', sizeof buffer);
    CHECK(scpp_windows_format_word(buffer, 20, "%ld", INT64_MIN) == -1 && buffer[0] == '!');
    CHECK(scpp_windows_format_word(buffer, 21, "%ld", INT64_MIN) == 20);
    CHECK(!memcmp(buffer, "-9223372036854775808", 21) && buffer[21] == '!');
    CHECK(scpp_windows_format_word(buffer, 21, "%lu", -1) == 20);
    CHECK(!memcmp(buffer, "18446744073709551615", 21) && buffer[21] == '!');
    CHECK(scpp_windows_format_word(buffer, 21, "%lu", 0) == 1 && !strcmp(buffer, "0"));
    CHECK(scpp_windows_decimal(1, "%lld", 0) == -1);
    CHECK(scpp_windows_write(3, "", 0) == -1 && GetLastError() == ERROR_INVALID_HANDLE);
    int status = check_stream(1, STD_OUTPUT_HANDLE);
    if (status) return status;
    status = check_stream(2, STD_ERROR_HANDLE);
    if (status) return status;
    CHECK(scpp_windows_decimal(1, "%ld", INT64_MIN) == 20);
    CHECK(scpp_windows_decimal(2, "%lu", -1) == 20);
    return 0;
}
