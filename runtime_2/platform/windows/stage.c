#define _CRT_RAND_S
#include "path.h"

#if __STDC_HOSTED__
#include <errno.h>
#include <fcntl.h>
#include <io.h>
#include <share.h>
#include <string.h>
#include <sys/stat.h>
#include <wchar.h>
#else
#define _O_WRONLY 1
#define _O_NOINHERIT 0x80
#define _O_CREAT 0x100
#define _O_EXCL 0x400
#define _O_BINARY 0x8000
#define _SH_DENYNO 0x40
#define _S_IREAD 0x100
#define _S_IWRITE 0x80
#define EEXIST 17
#define EINVAL 22
#define ENOMEM 12
int *_errno(void);
#define errno (*_errno())
int _set_doserrno(unsigned long);
int _get_doserrno(unsigned long *);
int rand_s(unsigned *);
int _wsopen_s(int *, const WCHAR *, int, int, int);
size_t strlen(const char *);
size_t wcslen(const WCHAR *);
int strcmp(const char *, const char *);
#endif

_Static_assert((_O_WRONLY | _O_NOINHERIT | _O_CREAT | _O_EXCL | _O_BINARY) == 0x8581 &&
               _SH_DENYNO == 64 && (_S_IREAD | _S_IWRITE) == 0x180 && EEXIST == 17, "UCRT reservation flags");

static int stage_error(int code, DWORD native)
{
    errno = code;
    _set_doserrno(native);
    return -1;
}

// The emitter appends a slash only when needed by its portable template.
// Preserve C: relative to the drive's current directory and avoid doubling a trailing backslash.
int scpp_windows_stage_reserve(char *path, int inserted)
{
    const char suffix[] = ".scpp-stage-XXXXXX";
    if (!path || (inserted != 0 && inserted != 1)) return stage_error(EINVAL, ERROR_INVALID_PARAMETER);
    size_t bytes = strlen(path);
    if (bytes <= sizeof suffix - 1) return stage_error(EINVAL, ERROR_INVALID_NAME);
    size_t prefix = bytes - (sizeof suffix - 1);
    if (path[prefix - 1] != '/' || strcmp(path + prefix, suffix) || prefix <= (size_t)inserted)
        return stage_error(EINVAL, ERROR_INVALID_NAME);

    win_path name;
    DWORD error = win_path_prepare(&name, path, bytes);
    if (error) {
        win_path_release(&name);
        return stage_error(error == ERROR_NOT_ENOUGH_MEMORY ? ENOMEM : EINVAL, error);
    }
    size_t wide = wcslen(name.text) - (sizeof suffix - 1);
    BOOL explicit_path = namespace_path(name.text, wide);
    BOOL drive = prefix == 3 && path[1] == ':' &&
                 ((path[0] >= 'a' && path[0] <= 'z') || (path[0] >= 'A' && path[0] <= 'Z'));
    if (inserted && (drive || path[prefix - 2] == '\\')) {
        --prefix;
        --wide;
        for (size_t i = 0; i < sizeof suffix; ++i) name.text[wide + i] = (WCHAR)suffix[i];
    } else if (explicit_path) {
        name.text[wide - 1] = L'\\';
    }

    // One random word supplies six base-32 characters. Exclusive creation
    // decides ownership even when two callers draw the same suffix.
    const char alphabet[] = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567";
    int descriptor = -1;
    int code = EEXIST;
    DWORD native = 0;
    for (unsigned attempt = 0; attempt < 128; ++attempt) {
        unsigned random;
        code = rand_s(&random);
        if (code) {
            // A prior collision's Win32 code does not describe this CRT failure.
            native = 0;
            break;
        }
        for (size_t i = 0; i < 6; ++i)
            name.text[wide + sizeof suffix - 7 + i] = (WCHAR)alphabet[(random >> (5 * i)) & 31];
        _set_doserrno(0);
        code = _wsopen_s(&descriptor, name.text, _O_WRONLY | _O_CREAT | _O_EXCL | _O_NOINHERIT | _O_BINARY,
                         _SH_DENYNO, _S_IREAD | _S_IWRITE);
        if (!code) break;
        _get_doserrno(&native);
        if (code != EEXIST) break;
    }
    if (!code) {
        if (explicit_path) path[prefix - 1] = '\\';
        else for (size_t i = 0; i < prefix; ++i) if (path[i] == '\\') path[i] = '/';
        for (size_t i = 0; i < sizeof suffix; ++i) path[prefix + i] = (char)name.text[wide + i];
    }
    win_path_release(&name);
    return code ? stage_error(code, native) : descriptor;
}
