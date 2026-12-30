// Run in an empty scratch directory on the guest or native Linux filesystem.
#include <bit>
#include <cerrno>
#include <cstddef>
#include <cstdint>
#include <cstdio>
#include <cstdlib>
#include <dirent.h>
#include <fcntl.h>
#include <limits>
#include <string>
#include <sys/file.h>
#include <sys/resource.h>
#include <sys/stat.h>
#include <unistd.h>

extern "C" int scpp_probe_stamp(const char *, int64_t *, int64_t *);
static_assert(std::endian::native == std::endian::little);
static_assert(sizeof(void *) == 8 && sizeof(long) == 8 && sizeof(int) == 4);
static_assert(std::numeric_limits<double>::is_iec559 && sizeof(double) == 8);

#define CHECK(expr) do { if (!(expr)) { \
    std::fprintf(stderr, "%s:%d failed %s (errno %d)\n", __FILE__, __LINE__, #expr, errno); \
    return 1; \
} } while (false)

int main() {
    char staged[] = "reserved-XXXXXX";
    const int fd = mkostemp(staged, O_CLOEXEC);
    CHECK(fd >= 0);
    CHECK(fcntl(fd, F_GETFD) == FD_CLOEXEC);
    const std::string name = "raw-\\-\xff";
    CHECK(rename(staged, name.c_str()) == 0);
    const char data[] = {'a', '\0', '\r', '\n', '\xff'};
    CHECK(write(fd, data, sizeof data) == sizeof data);
    const timespec times[] = {{0, UTIME_OMIT}, {1700000000, 987654321}};
    CHECK(futimens(fd, times) == 0);
    CHECK(symlink(name.c_str(), "alias") == 0);
    int64_t seconds = -1, size = -1;
    CHECK(scpp_probe_stamp("alias", &seconds, &size) == 0);
    CHECK(seconds == 1700000000 && size == sizeof data);
    CHECK(open("alias", O_RDONLY | O_NOFOLLOW) == -1 && errno == ELOOP);
    CHECK(flock(fd, LOCK_EX | LOCK_NB) == 0);
    const int other = open(name.c_str(), O_RDONLY | O_NOFOLLOW | O_CLOEXEC);
    CHECK(other >= 0);
    CHECK(flock(other, LOCK_SH | LOCK_NB) == -1 && errno == EWOULDBLOCK);
    const int alias = dup(fd);
    CHECK(alias >= 0 && close(fd) == 0);
    CHECK(flock(other, LOCK_SH | LOCK_NB) == -1 && errno == EWOULDBLOCK);
    CHECK(close(alias) == 0 && flock(other, LOCK_SH | LOCK_NB) == 0);
    DIR *dir = opendir(".");
    CHECK(dir != nullptr);
    bool found = false;
    for (;;) {
        errno = 0;
        const auto *entry = readdir(dir);
        if (!entry) break;
        if (name == entry->d_name) found = true;
    }
    CHECK(errno == 0 && found && closedir(dir) == 0);
    CHECK(rename(name.c_str(), "moved") == 0);
    CHECK(scpp_probe_stamp("alias", &seconds, &size) == ENOENT);
    CHECK(seconds == 1700000000 && size == sizeof data);
    char bytes[sizeof data];
    CHECK(pread(other, bytes, sizeof bytes, 0) == sizeof bytes);
    CHECK(std::string(bytes, sizeof bytes) == std::string(data, sizeof data));
    CHECK(close(other) == 0 && unlink("alias") == 0 && unlink("moved") == 0);
    std::printf(R"({"stat_bytes":%zu,"stat_alignment":%zu,"mode_offset":%zu,"size_offset":%zu,)"
                R"("mtime_seconds_offset":%zu,"device_offset":%zu,"inode_offset":%zu,)"
                R"("open_no_follow":%d,"name_offset":%zu,"record_size":%zu,"peak_offset":%zu})",
                sizeof(struct stat), alignof(struct stat), offsetof(struct stat, st_mode),
                offsetof(struct stat, st_size), offsetof(struct stat, st_mtim.tv_sec),
                offsetof(struct stat, st_dev), offsetof(struct stat, st_ino), O_NOFOLLOW,
                offsetof(struct dirent, d_name), sizeof(struct rusage), offsetof(struct rusage, ru_maxrss));
}
