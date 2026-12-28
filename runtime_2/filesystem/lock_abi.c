#define _GNU_SOURCE 1

#include <errno.h>
#include <fcntl.h>
#include <sys/file.h>
#include <unistd.h>

/* The snapshot qualification covers open, close, fstat and struct stat. */
_Static_assert(O_RDONLY == 0 && O_RDWR == 2 && O_CREAT == 64, "lock access and creation");
_Static_assert(LOCK_SH == 1 && LOCK_EX == 2 && LOCK_NB == 4 && LOCK_UN == 8, "advisory lock flags");
_Static_assert(EINTR == 4 && EAGAIN == 11 && EWOULDBLOCK == EAGAIN, "retry and contention");
_Static_assert(sizeof(pid_t) == 4 && (pid_t)-1 < 0, "signed process identity");
_Static_assert(__builtin_types_compatible_p(__typeof__(&flock), int (*)(int, int)), "flock");
_Static_assert(__builtin_types_compatible_p(__typeof__(&getpid), pid_t (*)(void)), "getpid");
