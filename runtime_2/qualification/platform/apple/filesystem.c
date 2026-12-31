/* Native operations needed by the Darwin filesystem provider. Run in a fresh directory. */
#include <errno.h>
#include <fcntl.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/file.h>
#include <sys/stat.h>
#include <unistd.h>

#define CHECK(test) do { if (!(test)) { \
    fprintf(stderr, "line %d: %s (errno %d)\n", __LINE__, #test, errno); return 1; \
} } while (0)

static int same_file(const struct stat *a, const struct stat *b)
{
    return a->st_dev == b->st_dev && a->st_ino == b->st_ino;
}

int main(void)
{
    char stage[] = "reserved.XXXXXX";
    const char name[] = "bytes\\file";
    const char payload[] = {'a', 0, (char)0xff, 'b'};
    char buffer[sizeof payload + 1];
    struct stat initial, opened, current;

    int reserved = mkstemp(stage);
    CHECK(reserved >= 0);
    CHECK(fstat(reserved, &initial) == 0 && S_ISREG(initial.st_mode) && initial.st_size == 0);
    CHECK(open(stage, O_RDWR | O_CREAT | O_EXCL, 0600) == -1 && errno == EEXIST);
    CHECK(write(reserved, payload, sizeof payload) == sizeof payload);
    CHECK(close(reserved) == 0 && rename(stage, name) == 0);
    CHECK(lstat(name, &initial) == 0 && initial.st_size == sizeof payload);

    int pin = open(name, O_RDONLY | O_CLOEXEC | O_NOFOLLOW | O_NONBLOCK);
    CHECK(pin >= 0 && fcntl(pin, F_GETFD) == FD_CLOEXEC);
    CHECK(fstat(pin, &opened) == 0 && same_file(&initial, &opened));
    CHECK(symlink(name, "link") == 0);
    CHECK(open("link", O_RDONLY | O_NOFOLLOW | O_CLOEXEC) == -1 && errno == ELOOP);
    CHECK(link(name, "alias") == 0);
    int owner = open(name, O_RDWR | O_CLOEXEC);
    int contender = open("alias", O_RDWR | O_CLOEXEC);
    CHECK(owner >= 0 && contender >= 0);
    CHECK(flock(owner, LOCK_EX | LOCK_NB) == 0);
    CHECK(flock(contender, LOCK_EX | LOCK_NB) == -1 && errno == EWOULDBLOCK);
    int contention = errno;
    CHECK(flock(owner, LOCK_UN) == 0 && close(owner) == 0);
    CHECK(flock(contender, LOCK_EX | LOCK_NB) == 0 && close(contender) == 0);

    CHECK(unlink(name) == 0);
    int replacement = open(name, O_WRONLY | O_CLOEXEC | O_CREAT | O_EXCL, 0600);
    CHECK(replacement >= 0 && close(replacement) == 0);
    CHECK(lstat(name, &current) == 0 && !same_file(&opened, &current));
    CHECK(lstat("alias", &current) == 0 && same_file(&opened, &current));
    CHECK(unlink("alias") == 0 && unlink("link") == 0 && unlink(name) == 0);
    for (int i = 0; i < 2; ++i) {
        CHECK(pread(pin, buffer, sizeof buffer, 0) == sizeof payload);
        CHECK(memcmp(buffer, payload, sizeof payload) == 0);
    }
    CHECK(close(pin) == 0);
    printf("{\"contention\":%d,\"bytes\":%zu,\"pin_reads\":2}\n", contention, sizeof payload);
    return 0;
}
