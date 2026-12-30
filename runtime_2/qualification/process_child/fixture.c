#define _POSIX_C_SOURCE 200809L
#include <stdio.h>
#include <string.h>
#include <unistd.h>

static int write_pattern(FILE *stream, char first) {
    char bytes[16384];
    for (unsigned i = 0; i < sizeof(bytes); ++i) bytes[i] = i % 2 ? 0 : first;
    for (unsigned i = 0; i < 8; ++i) {
        if (fwrite(bytes, 1, sizeof(bytes), stream) != sizeof(bytes)) return 0;
    }
    return fflush(stream) == 0;
}

int main(int argc, char **argv) {
    char cwd[512];
    if (argc != 4 || strcmp(argv[1], "") || strcmp(argv[2], "literal ;$ argv") || !getcwd(cwd, sizeof(cwd))
        || strcmp(cwd, argv[3])) return 91;
    if (!write_pattern(stdout, 'O') || !write_pattern(stderr, 'E')) return 92;
    char data[4096];
    size_t bytes;
    while ((bytes = fread(data, 1, sizeof(data), stdin))) {
        if (fwrite(data, 1, bytes, stdout) != bytes) return 93;
    }
    return ferror(stdin) ? 94 : 127;
}
