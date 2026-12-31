#include <errno.h>

/* The installed filesystem status mapping consumes these C runtime values. */
_Static_assert(ENOENT == 2 && EACCES == 13 && EPERM == 1 && EINVAL == 22 &&
               EEXIST == 17 && EIO == 5 && ENOSPC == 28, "filesystem status codes");
