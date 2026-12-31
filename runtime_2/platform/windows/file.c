#include "path.h"

#if __STDC_HOSTED__
#include <errno.h>
#include <share.h>
#include <stdio.h>
#include <string.h>
#else
typedef struct _iobuf FILE;
#define _SH_DENYNO 64
#define EINVAL 22
#define ENOMEM 12
#define EILSEQ 42
#define ENAMETOOLONG 38
#define ERROR_NO_UNICODE_TRANSLATION 1113
int *_errno(void);
#define errno (*_errno())
int _set_doserrno(unsigned long);
int _get_doserrno(unsigned long *);
size_t strlen(const char *);
FILE *_wfsopen(const WCHAR *, const WCHAR *, int);
#endif

_Static_assert(_SH_DENYNO == 64 && EINVAL == 22 && ENOMEM == 12 && EILSEQ == 42 &&
               ENAMETOOLONG == 38 && sizeof(size_t) == 8, "Win64 UCRT file ABI");

static FILE *open_error(int code, DWORD native)
{
    errno = code;
    _set_doserrno(native);
    return NULL;
}

static FILE *open_binary(const char *path, char base, int update)
{
    win_path name;
    DWORD error = win_path_prepare(&name, path, strlen(path));
    if (error) {
        win_path_release(&name);
        int code = error == ERROR_NO_UNICODE_TRANSLATION ? EILSEQ :
                   error == ERROR_FILENAME_EXCED_RANGE ? ENAMETOOLONG :
                   error == ERROR_NOT_ENOUGH_MEMORY ? ENOMEM : EINVAL;
        return open_error(code, error);
    }

    // Binary, non-inheritable. Ordinary reads and writes take no exclusive lock.
    const WCHAR flags[] = {(WCHAR)base, L'b', update ? L'+' : L'N', update ? L'N' : 0, 0};
    _set_doserrno(0);
    FILE *stream = _wfsopen(name.text, flags, _SH_DENYNO);
    if (!stream) {
        int code = errno;
        DWORD native = 0;
        _get_doserrno(&native);
        win_path_release(&name);
        return open_error(code, native);
    }
    win_path_release(&name);
    return stream;
}

// The caller rejects interior NUL and lends terminated strings. It owns fclose
// on success. On failure capture errno and _get_doserrno immediately.
FILE *scpp_windows_file_open(const char *path, const char *mode)
{
    if (!path || !mode || !mode[0] || mode[1] != 'b' || mode[2] ||
        (mode[0] != 'r' && mode[0] != 'w' && mode[0] != 'a'))
        return open_error(EINVAL, ERROR_INVALID_PARAMETER);

    return open_binary(path, mode[0], 0);
}

// Authored stream_open admits binary and update spellings. Even the modes
// without 'b' must preserve raw byte positions, line endings and Ctrl-Z.
FILE *scpp_windows_stream_open(const char *path, const char *mode)
{
    if (!path || !mode || (mode[0] != 'r' && mode[0] != 'w' && mode[0] != 'a'))
        return open_error(EINVAL, ERROR_INVALID_PARAMETER);
    const char *suffix = mode + 1;
    if (*suffix == 'b') {
        ++suffix;
        if (!*suffix) return open_binary(path, mode[0], 0);
        if (*suffix == '+' && !suffix[1]) return open_binary(path, mode[0], 1);
    } else {
        if (!*suffix) return open_binary(path, mode[0], 0);
        if (*suffix == '+' && (!suffix[1] || (suffix[1] == 'b' && !suffix[2])))
            return open_binary(path, mode[0], 1);
    }
    return open_error(EINVAL, ERROR_INVALID_PARAMETER);
}
