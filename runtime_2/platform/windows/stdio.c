#if __STDC_HOSTED__
#include <fcntl.h>
#include <io.h>
#include <stdio.h>
#else
typedef struct _iobuf FILE;
#define _O_BINARY 0x8000
FILE *__acrt_iob_func(unsigned);
int _fileno(FILE *);
int _setmode(int, int);
#endif

// The CRT retains ownership. A detached process can have an unattached
// descriptor (-2). Never pass one to _setmode's invalid-parameter handler.
FILE *scpp_windows_standard_stream(int index)
{
    if ((unsigned)index > 2) return 0;
    FILE *stream = __acrt_iob_func((unsigned)index);
    int descriptor = _fileno(stream);
    if (descriptor >= 0) _setmode(descriptor, _O_BINARY);
    return stream;
}
