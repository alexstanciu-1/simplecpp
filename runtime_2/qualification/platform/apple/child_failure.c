/* Compile the selected provider in this test translation unit only. */
#define _GNU_SOURCE
#define _DARWIN_C_SOURCE
#include <errno.h>
#include <fcntl.h>
#include <inttypes.h>
#include <pthread.h>
#include <signal.h>
#include <stdio.h>
#include <sys/wait.h>
#include <unistd.h>

static int slots[5];
static int calls, descriptor_count, deny_fork;
static sigset_t launch_mask;

static pid_t test_fork(void) {
    ++calls;
    descriptor_count = 0;
    for (size_t i = 0; i < sizeof(slots) / sizeof(slots[0]); ++i) {
        const int flags = fcntl(slots[i], F_GETFD);
        if (flags >= 0 && (flags & FD_CLOEXEC)) ++descriptor_count;
    }
    if (pthread_sigmask(SIG_SETMASK, NULL, &launch_mask) != 0) _exit(70);
    if (!deny_fork) return fork();
    errno = EAGAIN;
    return -1;
}

#define fork test_fork
#include "child.c"
#undef fork

_Static_assert(SCPP_CHILD_FORK == 8 && SCPP_CHILD_EXEC == 9, "managed child stage numbers");

static int check_failure(enum scpp_child_streams streams, const char *missing) {
    /* Reserve and release the lowest free slots before the single-threaded launch. */
    for (int i = 0; i < 5; ++i) {
        slots[i] = dup(STDERR_FILENO);
        if (slots[i] < 3) return 1;
    }
    for (int i = 0; i < 5; ++i) if (close(slots[i])) return 2;

    sigset_t before, after;
    if (pthread_sigmask(SIG_SETMASK, NULL, &before) != 0) return 3;
    calls = 0;
    deny_fork = missing == NULL;
    const char *path = deny_fork ? "/usr/bin/true" : missing;
    int64_t token = -123, error = 0, stage;
    if (streams == SCPP_CAPTURED) {
        stage = scpp_child_start(path, "", "arg", 4, 1, "input", 5, &token, &error);
    } else if (streams == SCPP_CHANNEL) {
        stage = scpp_channel_start(path, "", "arg", 4, 1, &token, &error);
    } else {
        stage = scpp_fragment_start(path, "", "arg", 4, 1, &token, &error);
    }
    const int expected_fds = streams == SCPP_CHANNEL ? 4 : 5;
    printf("streams=%d stage=%" PRId64 " errno=%" PRId64 " descriptors=%d\n",
           streams, stage, error, descriptor_count);
    if (calls != 1 || descriptor_count != expected_fds || token != -123) return 4;
    if (stage != (deny_fork ? SCPP_CHILD_FORK : SCPP_CHILD_EXEC) || error != (deny_fork ? EAGAIN : ENOENT)) return 5;
    if (sigismember(&launch_mask, SIGUSR1) != 1 || sigismember(&launch_mask, SIGUSR2) != 1) return 6;
    if (pthread_sigmask(SIG_SETMASK, NULL, &after) != 0) return 7;
    for (int sig = 1; sig < NSIG; ++sig) {
        if (sigismember(&before, sig) != sigismember(&after, sig)) return 8;
    }
    for (int i = 0; i < 5; ++i) {
        if (fcntl(slots[i], F_GETFD) != -1 || errno != EBADF) return 9;
    }
    if (waitpid(-1, NULL, WNOHANG) != -1 || errno != ECHILD) return 10;
    return 0;
}

int main(int argc, char **argv) {
    if (argc != 2 || argv[1][0] != '/' || access(argv[1], F_OK) == 0 || errno != ENOENT) return 13;
    sigset_t initial, saved;
    if (sigemptyset(&initial) || sigaddset(&initial, SIGUSR1) ||
        pthread_sigmask(SIG_SETMASK, &initial, &saved) != 0) return 11;
    int status = check_failure(SCPP_CAPTURED, NULL);
    if (!status) status = check_failure(SCPP_CHANNEL, NULL);
    if (!status) status = check_failure(SCPP_FRAGMENT, NULL);
    if (!status) status = check_failure(SCPP_CAPTURED, argv[1]);
    if (pthread_sigmask(SIG_SETMASK, &saved, NULL) != 0) return 12;
    if (!status) puts("launch stage, native code, prior token, mask, descriptors and reap verified");
    return status;
}
