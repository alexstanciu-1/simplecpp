/* Private Darwin operations compiled into the existing managed process object. */
#include <crt_externs.h>
#include <mach/mach.h>
#include <libproc.h>
#include <sys/resource.h>

_Static_assert(SIGKILL == 9 && SIGSTOP == 17 && SIGCHLD == 20, "Darwin signals");
_Static_assert(CLOCK_MONOTONIC == 6 && ECHILD == 10 && EINTR == 4 && EAGAIN == 35, "Darwin process constants");
_Static_assert(sizeof(((struct rusage *)0)->ru_maxrss) == 8 && (long)-1 < 0, "signed peak bytes");
_Static_assert(sizeof(((mach_task_basic_info_data_t *)0)->resident_size) == 8, "resident bytes");

int64_t scpp_apple_peak_kib(void) {
    struct rusage usage = {0};
    if (getrusage(RUSAGE_SELF, &usage) || usage.ru_maxrss < 0) return 0;
    return usage.ru_maxrss / 1024;
}

int64_t scpp_apple_current_pages(int64_t *page_size) {
    mach_task_basic_info_data_t info = {0};
    mach_msg_type_number_t count = MACH_TASK_BASIC_INFO_COUNT;
    const long page = sysconf(_SC_PAGESIZE);
    *page_size = 0;
    if (page <= 0 || task_info(mach_task_self(), MACH_TASK_BASIC_INFO, (task_info_t)&info, &count) != KERN_SUCCESS
        || count != MACH_TASK_BASIC_INFO_COUNT || info.resident_size > INT64_MAX
        || info.resident_size % (uint64_t)page) return 0;
    *page_size = page;
    return (int64_t)info.resident_size / page;
}

/* Neither descriptor is handed to the launch path before both are marked close-on-exec. */
static int prepare_pair(int pair[2], int channel) {
    const int enabled = 1;
    if (fcntl(pair[0], F_SETFD, FD_CLOEXEC) == 0 && fcntl(pair[1], F_SETFD, FD_CLOEXEC) == 0) {
        if (!channel) return 0;
        /* Darwin can still wait for stream send space with MSG_DONTWAIT alone.
         * Only the parent endpoint participates in the nonblocking poll loop. */
        const int flags = fcntl(pair[0], F_GETFL);
        if (flags >= 0 && fcntl(pair[0], F_SETFL, flags | O_NONBLOCK) == 0
            && setsockopt(pair[0], SOL_SOCKET, SO_NOSIGPIPE, &enabled, sizeof(enabled)) == 0) return 0;
    }
    const int error = errno;
    (void)close(pair[0]);
    (void)close(pair[1]);
    pair[0] = pair[1] = -1;
    return error;
}

static int open_channel(int pair[2]) {
    if (socketpair(AF_UNIX, SOCK_STREAM, 0, pair) != 0) return errno;
    return prepare_pair(pair, 1);
}

static int open_report(int report[2]) {
    if (pipe(report) != 0) return errno;
    return prepare_pair(report, 0);
}

/* XNU can return EPERM when the only group member is a zombie. Confirm that
 * the leader remains waitable and the group has no other member. */
static int isolated_zombie(pid_t leader) {
    siginfo_t info = {0};
    int status;
    do {
        status = waitid(P_PID, (id_t)leader, &info, WEXITED | WNOHANG | WNOWAIT);
    } while (status < 0 && errno == EINTR);
    if (status != 0 || info.si_pid != leader) return 0;
    pid_t members[2];
    errno = 0;
    const int count = proc_listpgrppids(leader, members, sizeof(members));
    return (count == 0 && !errno) || (count == 1 && members[0] == leader);
}
