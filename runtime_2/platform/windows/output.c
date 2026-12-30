#include <stdint.h>
#include <stddef.h>

#if !defined(_WIN64) || !defined(_M_X64)
#error Expected Windows x64
#endif

// The freestanding publisher has no Windows SDK. The native qualification
// includes both SDK headers first so incompatible declarations fail compilation.
struct _OVERLAPPED;
__declspec(dllimport) void *__stdcall GetStdHandle(unsigned long);
__declspec(dllimport) int __stdcall WriteFile(void *, const void *, unsigned long,
                                              unsigned long *, struct _OVERLAPPED *);
__declspec(dllimport) void __stdcall SetLastError(unsigned long);
int __cdecl _i64toa_s(int64_t, char *, size_t, int);
int __cdecl _ui64toa_s(uint64_t, char *, size_t, int);

_Static_assert(sizeof(long) == 4 && sizeof(void *) == 8 && sizeof(size_t) == 8, "Win64 LLP64");

// One unbuffered write. The caller owns retry after a short transfer.
// A fresh lookup observes redirection and recovery without owning the handle.
int64_t scpp_windows_write(int32_t fd, const void *bytes, int64_t length)
{
    if (fd != 1 && fd != 2) {
        SetLastError(6); // ERROR_INVALID_HANDLE
        return -1;
    }
    if (length < 0 || (!bytes && length)) {
        SetLastError(87); // ERROR_INVALID_PARAMETER
        return -1;
    }
    void *handle = GetStdHandle(fd == 1 ? (unsigned long)-11 : (unsigned long)-12);
    if (handle == (void *)(intptr_t)-1) return -1;
    if (!handle) {
        SetLastError(6);
        return -1;
    }
    if (!length) return 0;
    unsigned long requested = length > UINT32_MAX ? UINT32_MAX : (unsigned long)length;
    unsigned long written;
    if (!WriteFile(handle, bytes, requested, &written, NULL)) return -1;
    return written;
}

// The emitter supplies exactly two format tags. Windows long is only 32 bits,
// so pass the original word to the fixed-width UCRT entry points.
int32_t scpp_windows_format_word(char *out, uint64_t capacity, const char *format, int64_t word)
{
    if (!out || capacity < 21 || !format || format[0] != '%' || format[1] != 'l' ||
        (format[2] != 'd' && format[2] != 'u') || format[3] != 0) return -1;
    int error = format[2] == 'd' ? _i64toa_s(word, out, 21, 10)
                                : _ui64toa_s((uint64_t)word, out, 21, 10);
    if (error) return -1;
    int32_t count = 0;
    while (out[count]) ++count;
    return count;
}

int32_t scpp_windows_decimal(int32_t fd, const char *format, int64_t word)
{
    char bytes[21];
    int32_t count = scpp_windows_format_word(bytes, sizeof bytes, format, word);
    if (count < 0) return -1;
    for (int32_t offset = 0; offset < count;) {
        int64_t written = scpp_windows_write(fd, bytes + offset, count - offset);
        if (written <= 0) return -1;
        offset += (int32_t)written;
    }
    return count;
}
