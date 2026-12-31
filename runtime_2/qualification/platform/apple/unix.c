/* Exercise native descriptor setup, private bytes, alias cleanup and peer shutdown. */
#include <errno.h>
#include <fcntl.h>
#include <signal.h>
#include <stdint.h>
#include <stdio.h>
#include <string.h>
#include <sys/socket.h>
#include <sys/stat.h>
#include <unistd.h>

extern int64_t scpp_unix_listen(const char *, uint64_t *, uint64_t *);
extern int64_t scpp_unix_connect(const char *);
extern int64_t scpp_unix_accept(int64_t, double);
extern int64_t scpp_unix_send(int64_t, const char *, uint64_t, uint64_t);
extern int64_t scpp_unix_receive(int64_t, char *, uint64_t);
extern void scpp_unix_unlink_bound(const char *, uint64_t, uint64_t);

#define REQUIRE(test) do { if (!(test)) { fprintf(stderr, "line %d, errno %d\n", __LINE__, errno); return 1; } } while (0)

int main(void)
{
    char path[105];
    memset(path, 's', sizeof(path));
    path[104] = 0;
    uint64_t device, inode;
    REQUIRE(scpp_unix_listen(path, &device, &inode) == -1);
    path[103] = 0;
    int listener = (int)scpp_unix_listen(path, &device, &inode);
    REQUIRE(listener >= 0);
    struct stat status;
    REQUIRE(!lstat(path, &status) && S_ISSOCK(status.st_mode) && (status.st_mode & 0777) == 0600);
    REQUIRE(scpp_unix_accept(listener, 0) < 0);
    int sender = (int)scpp_unix_connect(path);
    REQUIRE(sender >= 0);
    int peer = (int)scpp_unix_accept(listener, 1);
    REQUIRE(peer >= 0);
    REQUIRE(fcntl(listener, F_GETFD) == FD_CLOEXEC && (fcntl(listener, F_GETFL) & O_NONBLOCK));
    REQUIRE(fcntl(sender, F_GETFD) == FD_CLOEXEC && !(fcntl(sender, F_GETFL) & O_NONBLOCK));
    REQUIRE(fcntl(peer, F_GETFD) == FD_CLOEXEC && !(fcntl(peer, F_GETFL) & O_NONBLOCK));
    const char bytes[] = "a\0b";
    char observed[sizeof(bytes)];
    REQUIRE(scpp_unix_send(sender, bytes, sizeof(bytes), 0) == sizeof(bytes));
    REQUIRE(scpp_unix_receive(peer, observed, sizeof(observed)) == sizeof(bytes));
    REQUIRE(memcmp(observed, bytes, sizeof(bytes)) == 0);
    REQUIRE(!close(peer));
    REQUIRE(scpp_unix_receive(sender, observed, sizeof(observed)) == 0);
    REQUIRE(signal(SIGPIPE, SIG_DFL) != SIG_ERR);
    REQUIRE(scpp_unix_send(sender, bytes, sizeof(bytes), 0) < 0);
    REQUIRE(!close(sender) && !close(listener));
    REQUIRE(!rename(path, "moved"));
    int replacement = open(path, O_CREAT | O_WRONLY | O_EXCL, 0600);
    REQUIRE(replacement >= 0 && !close(replacement));
    scpp_unix_unlink_bound(path, device, inode);
    REQUIRE(!lstat(path, &status) && S_ISREG(status.st_mode) && !unlink(path));
    scpp_unix_unlink_bound("moved", device, inode);
    REQUIRE(lstat("moved", &status) == -1 && errno == ENOENT);
    puts("Darwin Unix endpoint lifecycle verified");
    return 0;
}
