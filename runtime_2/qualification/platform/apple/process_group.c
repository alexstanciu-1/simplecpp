/* Observe XNU's group signal result before reaping a sole group leader. */
#define _DARWIN_C_SOURCE
#define _POSIX_C_SOURCE 200809L
#include <errno.h>
#if defined(__APPLE__)
#include <libproc.h>
#endif
#include <signal.h>
#include <stdio.h>
#include <stdint.h>
#include <inttypes.h>
#include <sys/wait.h>
#include <unistd.h>

struct scpp_process_child;
extern int64_t scpp_child_start(const char *, const char *, const char *, size_t,
    int64_t, const char *, size_t, int64_t *, int64_t *);
extern int64_t scpp_channel_start(const char *, const char *, const char *, size_t, int64_t, int64_t *, int64_t *);
extern int64_t scpp_channel_send(struct scpp_process_child *, const char *, size_t, int64_t);
extern int64_t scpp_child_close(struct scpp_process_child *);
extern int64_t scpp_child_observe(struct scpp_process_child *, int64_t);
extern int64_t scpp_child_signal(struct scpp_process_child *);
extern int64_t scpp_child_reap(struct scpp_process_child *, int64_t, int64_t *, int64_t *);
extern void scpp_child_drop(struct scpp_process_child *);

/* Hold two direct children at a pipe so neither can exit during the membership read. */
static int live_members(void) {
    int gate[2];
    if (pipe(gate) != 0) return 1;
    pid_t children[2] = {-1, -1};
    int failed = 0;
    for (int i = 0; i < 2; ++i) {
        children[i] = fork();
        if (children[i] == 0) {
            char byte;
            close(gate[1]);
            _exit(read(gate[0], &byte, 1) == 0 ? 0 : 1);
        }
        if (children[i] < 0 || setpgid(children[i], children[0]) || kill(-children[0], 0)) {
            failed = 1;
            break;
        }
#if defined(__APPLE__)
        pid_t members[2] = {0};
        const int count = proc_listpgrppids(children[0], members, sizeof(members));
        printf("live group of %d returned %d members\n", i + 1, count);
        if (count != i + 1 || (members[0] != children[0] && members[1] != children[0]) ||
            (i == 1 && members[0] != children[1] && members[1] != children[1])) failed = 1;
#endif
    }
    close(gate[1]);
    close(gate[0]);
    for (int i = 0; i < 2; ++i) {
        int status;
        if (children[i] > 0 && (waitpid(children[i], &status, 0) != children[i] || status != 0)) failed = 1;
    }
    return failed;
}

int main(void) {
    if (live_members()) return 5;
    const pid_t leader = fork();
    if (leader < 0) return 1;
    if (leader == 0) _exit(setpgid(0, 0) == 0 ? 0 : 1);
    siginfo_t info = {0};
    if (waitid(P_PID, (id_t)leader, &info, WEXITED | WNOWAIT) || info.si_pid != leader ||
        info.si_code != CLD_EXITED || info.si_status != 0) return 2;
    const int observed = kill(-leader, 0) == 0 ? 0 : errno;
#if defined(__APPLE__)
    pid_t members[2] = {0};
    errno = 0;
    const int count = proc_listpgrppids(leader, members, sizeof(members));
    const int lookup_error = errno;
    printf("waitable sole leader returned %d members, errno %d\n", count, lookup_error);
    if (!((count == 0 && !lookup_error) || (count == 1 && members[0] == leader))) return 6;
#endif
    int status;
    if (waitpid(leader, &status, 0) != leader || status != 0) return 3;
    printf("waitable sole leader, signal zero errno %d\n", observed);
    int64_t token = 0, error = 0;
    int64_t stage = scpp_child_start("/usr/bin/true", "", "", 0, 0, "", 0, &token, &error);
    if (stage != 0) {
        printf("start stage %" PRId64 " errno %" PRId64 "\n", stage, error);
        return 4;
    }
    struct scpp_process_child *child = (struct scpp_process_child *)token;
    int64_t code = -1, signal = -1;
    const int64_t ready = scpp_child_observe(child, 1);
    const int64_t cleanup = scpp_child_signal(child);
    const int64_t reaped = scpp_child_reap(child, 1, &code, &signal);
    scpp_child_drop(child);
    printf("observed %" PRId64 " cleanup %" PRId64 " reaped %" PRId64 " exit %" PRId64 " signal %" PRId64 "\n", ready, cleanup, reaped, code, signal);
    if (!(ready == 1 && cleanup == 0 && reaped == 1 && code == 0 && signal == 0)) return 7;
    stage = scpp_child_start("/bin/sleep", "", "15", 3, 1, "", 0, &token, &error);
    if (stage != 0) return 8;
    child = (struct scpp_process_child *)token;
    const int64_t pending = scpp_child_observe(child, 0);
    const int64_t stop = scpp_child_signal(child);
    const int64_t stopped = scpp_child_reap(child, 1, &code, &signal);
    scpp_child_drop(child);
    printf("live group pending %" PRId64 " stop %" PRId64 " reaped %" PRId64 " signal %" PRId64 "\n",
           pending, stop, stopped, signal);
    if (!(pending == 0 && stop == 0 && stopped == 1 && code == -1 && signal == SIGKILL)) return 9;

    /* With no reader, a full channel must yield to the authored timeout loop. */
    stage = scpp_channel_start("/bin/sleep", "", "3", 2, 1, &token, &error);
    if (stage != 0) return 10;
    child = (struct scpp_process_child *)token;
    static const char block[65536] = {0};
    int64_t bytes = 0, sent = 0;
    for (int i = 0; i < 128; ++i) {
        sent = scpp_channel_send(child, block, sizeof(block), 0);
        if (sent <= 0) break;
        bytes += sent;
    }
    const int64_t running = scpp_child_observe(child, 0);
    const int64_t closed = scpp_child_close(child);
    printf("backpressure after %" PRId64 " bytes, send %" PRId64 " running poll %" PRId64 " close %" PRId64 "\n",
           bytes, sent, running, closed);
    return !(bytes > 0 && sent == -11 && running == 0 && closed == 0);
}
