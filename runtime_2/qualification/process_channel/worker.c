#define _POSIX_C_SOURCE 200809L
#include <errno.h>
#include <string.h>
#include <unistd.h>

static int write_all(int fd, const char *bytes, size_t count) {
    while (count != 0) {
        const ssize_t sent = write(fd, bytes, count);
        if (sent < 0 && errno == EINTR) continue;
        if (sent <= 0) return 0;
        bytes += sent;
        count -= (size_t)sent;
    }
    return 1;
}

int main(int argc, char **argv) {
    char cwd[512];
    if ((argc != 4 && argc != 5) || strcmp(argv[1], "") || strcmp(argv[2], "literal ;$ argv")
        || !getcwd(cwd, sizeof(cwd)) || strcmp(cwd, argv[3])) return 91;
    if (!write_all(STDERR_FILENO, "inherited\n", 10)) return 92;
    if (argc == 5) {
        char initial[4096] = {0};
        if (strcmp(argv[4], "large") || !write_all(STDOUT_FILENO, initial, sizeof(initial))) return 92;
    } else if (!write_all(STDOUT_FILENO, "ready\0", 6)) return 92;
    char data[251];
    for (;;) {
        const ssize_t count = read(STDIN_FILENO, data, sizeof(data));
        if (count < 0 && errno == EINTR) continue;
        if (!count) return 0;
        if (count < 0 || !write_all(STDOUT_FILENO, data, (size_t)count)) return 93;
    }
}
