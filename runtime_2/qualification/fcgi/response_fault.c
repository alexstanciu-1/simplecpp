#include <fcgiapp.h>

int FCGX_PutStr(const char *text, int length, FCGX_Stream *stream) {
    (void)text;
    (void)length;
    (void)stream;
    return -1;
}
