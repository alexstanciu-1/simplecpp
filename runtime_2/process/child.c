#define _GNU_SOURCE
#include <errno.h>
#include <fcntl.h>
#include <pthread.h>
#include <poll.h>
#include <signal.h>
#include <stdint.h>
#include <stdlib.h>
#include <string.h>
#include <sys/stat.h>
#include <sys/socket.h>
#include <sys/types.h>
#include <sys/wait.h>
#include <time.h>
#include <unistd.h>

_Static_assert(sizeof(void *) == 8 && sizeof(size_t) == 8 && sizeof(off_t) == 8, "LP64 child data");
_Static_assert(sizeof(pid_t) == 4 && sizeof(int) == 4 && sizeof(time_t) == 8, "POSIX child host words");
#if defined(__APPLE__)
#include "apple.h"
#else
_Static_assert(SIGKILL == 9 && SIGSTOP == 19 && SIGCHLD == 17, "Linux signals");
_Static_assert(CLOCK_MONOTONIC == 1, "Linux monotonic observation");
_Static_assert(ECHILD == 10 && EINTR == 4 && EAGAIN == 11, "Linux child status words");
_Static_assert(sizeof(sigset_t) == 128 && sizeof(siginfo_t) == 128, "glibc signal records");

static int open_channel(int pair[2]) {
    return socketpair(AF_UNIX, SOCK_STREAM | SOCK_CLOEXEC, 0, pair) == 0 ? 0 : errno;
}

static int open_report(int report[2]) {
    return pipe2(report, O_CLOEXEC) == 0 ? 0 : errno;
}
#endif

enum scpp_child_stage {
    SCPP_CHILD_OK,
    SCPP_CHILD_STDERR,
    SCPP_CHILD_TEMPFILE,
    SCPP_CHILD_STDIN,
    SCPP_CHILD_REWIND,
    SCPP_CHILD_PIPE,
    SCPP_CHILD_PIPE_DUPLICATE,
    SCPP_CHILD_SIGNAL_MASK,
    SCPP_CHILD_FORK,
    SCPP_CHILD_EXEC,
    SCPP_CHILD_CLOCK,
    SCPP_CHILD_SOCKETPAIR,
    SCPP_CHILD_SOCKET_DUPLICATE
};

struct scpp_process_child {
    pid_t pid, owner;
    int out, err;
    struct timespec began;
    char *channel_bytes;
};

#if !defined(__APPLE__)
extern char **environ;
#endif

static void close_fd(int *fd) {
    if (*fd >= 0) {
        (void)close(*fd);
        *fd = -1;
    }
}

static int high_fd(int *fd) {
    if (*fd >= 3) return 0;
    const int high = fcntl(*fd, F_DUPFD_CLOEXEC, 3);
    if (high < 0) return errno;
    close_fd(fd);
    *fd = high;
    return 0;
}

static int private_file(int *fd) {
    const char *temp = getenv("TMPDIR");
    if (!temp || *temp != '/') temp = "/tmp";
    const char suffix[] = "/scpp-process-XXXXXX";
    const size_t size = strlen(temp);
    if (size > SIZE_MAX - sizeof(suffix)) return ENAMETOOLONG;
    char *path = malloc(size + sizeof(suffix));
    if (!path) return ENOMEM;
    memcpy(path, temp, size);
    memcpy(path + size, suffix, sizeof(suffix));
    *fd = mkostemp(path, O_CLOEXEC);
    int status = *fd < 0 ? errno : 0;
    if (*fd >= 0 && unlink(path) != 0) status = errno;
    free(path);
    if (status) return status;
    return high_fd(fd);
}

static int write_all(int fd, const char *bytes, size_t remaining) {
    while (remaining) {
        const size_t chunk = remaining < 1048576 ? remaining : 1048576;
        const ssize_t count = write(fd, bytes, chunk);
        if (count < 0 && errno == EINTR) continue;
        if (count <= 0) return count < 0 ? errno : EIO;
        bytes += count;
        remaining -= (size_t)count;
    }
    return 0;
}

static void reap_failed_launch(pid_t pid) {
    (void)kill(pid, SIGKILL);
    while (waitpid(pid, NULL, 0) < 0 && errno == EINTR) {}
}

int64_t scpp_child_sigchld(void) {
    struct sigaction action = {0};
    if (sigaction(SIGCHLD, NULL, &action) != 0) return errno;
    return action.sa_handler != SIG_DFL || (action.sa_flags & SA_NOCLDWAIT) ? -1 : 0;
}

static _Noreturn void exec_child(const char *path, const char *cwd, char *const *argv, char *const *environment,
    int input, int output, int error, int report, const sigset_t *unblocked, const struct sigaction *action) {
    int failure = 0;
    for (int signal = 1; signal < NSIG; ++signal) {
        if (signal == SIGKILL || signal == SIGSTOP) continue;
        if (sigaction(signal, action, NULL) != 0 && errno != EINVAL) {
            failure = errno;
            break;
        }
    }
    if (!failure) {
        if (setpgid(0, 0) != 0 || (*cwd && chdir(cwd) != 0) ||
            dup2(input, STDIN_FILENO) < 0 || dup2(output, STDOUT_FILENO) < 0 ||
            (error >= 0 && dup2(error, STDERR_FILENO) < 0) ||
            sigprocmask(SIG_SETMASK, unblocked, NULL) != 0) {
            failure = errno;
        } else {
            execve(path, argv, environment);
            failure = errno;
        }
    }
    (void)write_all(report, (const char *)&failure, sizeof(failure));
    _exit(127);
}

static int launch_report(int fd) {
    int launch_error = 0;
    size_t read_bytes = 0;
    while (read_bytes < sizeof(launch_error)) {
        const ssize_t count = read(fd, (char *)&launch_error + read_bytes, sizeof(launch_error) - read_bytes);
        if (count < 0 && errno == EINTR) continue;
        if (count < 0) return errno;
        if (!count) break;
        read_bytes += (size_t)count;
    }
    if (!read_bytes) return 0;
    return read_bytes == sizeof(launch_error) && launch_error != 0 ? launch_error : EIO;
}

static void release_child(struct scpp_process_child *child) {
    close_fd(&child->out);
    close_fd(&child->err);
    free(child->channel_bytes);
    free(child);
}

enum scpp_child_streams {
    SCPP_CAPTURED,
    SCPP_CHANNEL,
    SCPP_FRAGMENT
};

/* The authored input frame contains one terminating NUL for each validated argument. */
static int64_t start_child(const char *path, const char *cwd, const char *args, size_t args_size,
    int64_t argc, const char *input_bytes, size_t input_size, int64_t *token, int64_t *error, enum scpp_child_streams streams) {
    if (argc < 0 || (uint64_t)argc > args_size || (uint64_t)argc > SIZE_MAX / sizeof(char *) - 2) {
        *error = EINVAL;
        return SCPP_CHILD_EXEC;
    }
    char **argv = calloc((size_t)argc + 2, sizeof(*argv));
    if (!argv) return -1;
    argv[0] = (char *)path;
    size_t offset = 0;
    for (int64_t i = 0; i < argc; ++i) {
        const char *next = memchr(args + offset, 0, args_size - offset);
        if (!next) break;
        argv[i + 1] = (char *)args + offset;
        offset = (size_t)(next - args) + 1;
    }
    if (offset != args_size || (argc > 0 && argv[argc] == NULL)) {
        free(argv);
        *error = EINVAL;
        return SCPP_CHILD_EXEC;
    }
    struct scpp_process_child *child = malloc(sizeof(*child));
    if (!child) {
        free(argv);
        return -1;
    }
    *child = (struct scpp_process_child){.pid = -1, .owner = getpid(), .out = -1, .err = -1};
    int input = -1, report[2] = {-1, -1};
    int code, stage;
    if (streams != SCPP_CHANNEL) {
        stage = SCPP_CHILD_STDERR;
        if ((code = private_file(&child->err))) goto done;
    }
    const int interactive = streams != SCPP_CAPTURED;
    if (interactive) {
        child->channel_bytes = malloc(65537);
        if (!child->channel_bytes) {
            release_child(child);
            free(argv);
            return -1;
        }
        int pair[2];
        stage = SCPP_CHILD_SOCKETPAIR;
        if ((code = open_channel(pair))) goto done;
        child->out = pair[0];
        input = pair[1];
        stage = SCPP_CHILD_SOCKET_DUPLICATE;
        if ((code = high_fd(&input))) goto done;
    } else {
        stage = SCPP_CHILD_TEMPFILE;
        if ((code = private_file(&input)) || (code = private_file(&child->out))) goto done;
        stage = SCPP_CHILD_STDIN;
        if ((code = write_all(input, input_bytes, input_size))) goto done;
        stage = SCPP_CHILD_REWIND;
        if (lseek(input, 0, SEEK_SET) < 0) { code = errno; goto done; }
    }
    stage = SCPP_CHILD_PIPE;
    if ((code = open_report(report))) goto done;
    stage = SCPP_CHILD_PIPE_DUPLICATE;
    if ((code = high_fd(&report[0])) || (code = high_fd(&report[1]))) goto done;

    sigset_t empty, all, previous;
    struct sigaction action = {.sa_handler = SIG_DFL};
    sigemptyset(&action.sa_mask);
    sigemptyset(&empty);
    sigfillset(&all);
#if defined(__APPLE__)
    char **environment = *_NSGetEnviron();
#else
    char **environment = environ;
#endif
    stage = SCPP_CHILD_SIGNAL_MASK;
    if ((code = pthread_sigmask(SIG_SETMASK, &all, &previous))) goto done;
    const pid_t pid = fork();
    code = errno;
    if (pid == 0) exec_child(path, cwd, argv, environment, input, interactive ? input : child->out, child->err, report[1], &empty, &action);
    (void)pthread_sigmask(SIG_SETMASK, &previous, NULL);
    stage = SCPP_CHILD_FORK;
    if (pid < 0) goto done;

    close_fd(&report[1]);
    stage = SCPP_CHILD_EXEC;
    if ((code = launch_report(report[0]))) {
        reap_failed_launch(pid);
        goto done;
    }
    stage = SCPP_CHILD_CLOCK;
    if (clock_gettime(CLOCK_MONOTONIC, &child->began) != 0) {
        code = errno;
        (void)kill(-pid, SIGKILL);
        reap_failed_launch(pid);
        goto done;
    }
    child->pid = pid;
    stage = SCPP_CHILD_OK;
done:
    close_fd(&report[0]);
    close_fd(&report[1]);
    close_fd(&input);
    free(argv);
    if (stage != SCPP_CHILD_OK) {
        release_child(child);
        *error = code;
    } else {
        *token = (int64_t)(uintptr_t)child;
    }
    return stage;
}

int64_t scpp_child_start(const char *path, const char *cwd, const char *args, size_t args_size,
    int64_t argc, const char *input_bytes, size_t input_size, int64_t *token, int64_t *error) {
    return start_child(path, cwd, args, args_size, argc, input_bytes, input_size, token, error, SCPP_CAPTURED);
}

int64_t scpp_channel_start(const char *path, const char *cwd, const char *args, size_t args_size,
    int64_t argc, int64_t *token, int64_t *error) {
    return start_child(path, cwd, args, args_size, argc, NULL, 0, token, error, SCPP_CHANNEL);
}

int64_t scpp_fragment_start(const char *path, const char *cwd, const char *args, size_t args_size,
    int64_t argc, int64_t *token, int64_t *error) {
    return start_child(path, cwd, args, args_size, argc, NULL, 0, token, error, SCPP_FRAGMENT);
}

int64_t scpp_child_owned(const struct scpp_process_child *child) {
    return child->owner == getpid();
}

/* Wait for readiness while leaving the leader waitable until group cleanup. */
int64_t scpp_child_observe(struct scpp_process_child *child, int64_t block) {
    if (child->pid < 0) return -ECHILD;
    siginfo_t info = {0};
    int status;
    const int options = WEXITED | WNOWAIT | (block ? 0 : WNOHANG);
    do { status = waitid(P_PID, (id_t)child->pid, &info, options); } while (status < 0 && errno == EINTR);
    if (status < 0) {
        const int error = errno;
        if (error == ECHILD) child->pid = -1;
        return -error;
    }
    return info.si_pid != 0;
}

int64_t scpp_child_signal(struct scpp_process_child *child) {
    if (child->pid < 0 || kill(-child->pid, SIGKILL) == 0 || errno == ESRCH) return 0;
    const int error = errno;
#if defined(__APPLE__)
    if (error == EPERM && isolated_zombie(child->pid)) return 0;
#endif
    return error;
}

int64_t scpp_child_reap(struct scpp_process_child *child, int64_t block, int64_t *exit_code, int64_t *signal) {
    if (child->pid < 0) return -ECHILD;
    int status;
    pid_t waited;
    do { waited = waitpid(child->pid, &status, block ? 0 : WNOHANG); } while (waited < 0 && errno == EINTR);
    if (waited < 0) {
        const int error = errno;
        if (error == ECHILD) child->pid = -1;
        return -error;
    }
    if (!waited) return 0;
    child->pid = -1;
    *exit_code = WIFEXITED(status) ? WEXITSTATUS(status) : -1;
    *signal = WIFSIGNALED(status) ? WTERMSIG(status) : 0;
    return 1;
}

int64_t scpp_child_elapsed(const struct scpp_process_child *child) {
    struct timespec now;
    if (clock_gettime(CLOCK_MONOTONIC, &now) != 0) return -errno;
    time_t seconds = now.tv_sec - child->began.tv_sec;
    long nanos = now.tv_nsec - child->began.tv_nsec;
    if (nanos < 0) { --seconds; nanos += 1000000000; }
    const int64_t extra = nanos / 1000000;
    if (seconds > (INT64_MAX - extra) / 1000) return INT64_MAX;
    return seconds * 1000 + extra;
}

void scpp_child_delay(void) {
    struct timespec time = {.tv_nsec = 1000000};
    while (nanosleep(&time, &time) != 0 && errno == EINTR) {}
}

static int64_t retire_child(struct scpp_process_child *child) {
    if (!scpp_child_owned(child) || child->pid < 0) return 0;
    const int64_t observed = scpp_child_observe(child, 0);
    if (observed < 0) return observed == -ECHILD ? 0 : -observed;
    const int64_t signalled = scpp_child_signal(child);
    if (signalled) return signalled;
    int64_t status, signal;
    const int64_t reaped = scpp_child_reap(child, 1, &status, &signal);
    return reaped < 0 && reaped != -ECHILD ? -reaped : 0;
}

int64_t scpp_child_close(struct scpp_process_child *child) {
    const int64_t status = retire_child(child);
    if (!status) release_child(child);
    return status;
}

void scpp_child_drop(struct scpp_process_child *child) {
    const int saved = errno;
    (void)retire_child(child);
    release_child(child);
    errno = saved;
}

/* A positive diagnostic with bit 32 set has no originating errno. Negative
   values remain reserved for allocation failure at the capture boundary. */
#define CAPTURE_DIAGNOSTIC(code) ((INT64_C(1) << 32) | (code))

char *scpp_child_capture(const struct scpp_process_child *child, int64_t standard_error, size_t *bytes, int64_t *error) {
    const int fd = standard_error ? child->err : child->out;
    struct stat status;
    *bytes = 0;
    *error = 0;
    if (fstat(fd, &status) != 0) { *error = errno; return NULL; }
    if (status.st_size < 0 || status.st_size == INT64_MAX) { *error = CAPTURE_DIAGNOSTIC(EFBIG); return NULL; }
    const size_t size = (size_t)status.st_size;
    if (size == 0) return NULL;
    char *copy = malloc(size + 1);
    if (!copy) { *error = -1; return NULL; }
    for (size_t offset = 0; offset < size;) {
        const size_t remaining = size - offset;
        const size_t chunk = remaining < 1048576 ? remaining : 1048576;
        const ssize_t count = pread(fd, copy + offset, chunk, (off_t)offset);
        if (count < 0 && errno == EINTR) continue;
        if (count <= 0) {
            *error = count < 0 ? errno : CAPTURE_DIAGNOSTIC(EIO);
            free(copy);
            return NULL;
        }
        offset += (size_t)count;
    }
    copy[size] = 0;
    *bytes = size;
    return copy;
}

int64_t scpp_channel_now(void) {
    struct timespec time;
    if (clock_gettime(CLOCK_MONOTONIC, &time) != 0) return -errno;
    if (time.tv_sec > (INT64_MAX - time.tv_nsec) / 1000000000) return INT64_MAX;
    return time.tv_sec * INT64_C(1000000000) + time.tv_nsec;
}

/* Return readiness in a stable private word, leaving pollfd layout to libc. */
static int64_t channel_ready(struct scpp_process_child *child, short events, int64_t timeout) {
    struct pollfd interest = {.fd = child->out, .events = events};
    const int ready = poll(&interest, 1, (int)timeout);
    if (ready < 0) return errno == EINTR ? 0 : -errno;
    if (!ready) return 0;
    return 8 | (interest.revents & (POLLIN | POLLHUP | POLLERR) ? 1 : 0)
        | (interest.revents & POLLOUT ? 2 : 0) | (interest.revents & POLLNVAL ? 4 : 0);
}

int64_t scpp_channel_ready(struct scpp_process_child *child, int64_t write_ready, int64_t timeout) {
    return channel_ready(child, (short)(POLLIN | (write_ready ? POLLOUT : 0)), timeout);
}

int64_t scpp_fragment_ready(struct scpp_process_child *child, int64_t writing, int64_t timeout) {
    return channel_ready(child, writing ? POLLOUT : POLLIN, timeout);
}

/* Read at most the last 4 KiB once, matching the native diagnostic observation. */
int64_t scpp_fragment_stderr(struct scpp_process_child *child) {
    struct stat status;
    const off_t offset = fstat(child->err, &status) == 0 && status.st_size > 4096 ? status.st_size - 4096 : 0;
    const ssize_t count = pread(child->err, child->channel_bytes, 4096, offset);
    if (count < 0) return 0;
    child->channel_bytes[count] = 0;
    return count;
}

int64_t scpp_channel_receive(struct scpp_process_child *child) {
    const ssize_t count = recv(child->out, child->channel_bytes, 65536, MSG_DONTWAIT);
    if (count < 0) return errno == EAGAIN ? -11 : -errno;
    child->channel_bytes[count] = 0;
    return count;
}

const char *scpp_channel_bytes(const struct scpp_process_child *child) {
    return child->channel_bytes;
}

int64_t scpp_channel_send(struct scpp_process_child *child, const char *wire, size_t bytes, int64_t sent) {
    if (sent < 0 || (uint64_t)sent > bytes) return -EINVAL;
    size_t remaining = bytes - (size_t)sent;
    if (remaining > 65536) remaining = 65536;
#if defined(__APPLE__)
    const int flags = MSG_DONTWAIT; /* SO_NOSIGPIPE is already active on the sending socket. */
#else
    const int flags = MSG_DONTWAIT | MSG_NOSIGNAL;
#endif
    const ssize_t count = send(child->out, wire + sent, remaining, flags);
    if (count < 0) return errno == EAGAIN ? -11 : -errno;
    return count;
}
