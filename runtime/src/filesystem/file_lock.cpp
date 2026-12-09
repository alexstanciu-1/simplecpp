#include "filesystem_locks_provider.hpp"
#include <atomic>
#include <cerrno>
#include <string>
#include <system_error>
#include <utility>

#if defined(__linux__)
#include <fcntl.h>
#include <sys/file.h>
#include <sys/stat.h>
#include <unistd.h>
#endif

namespace scpp::detail {
#if defined(__linux__)
static int apply_lock(int fd, int operation) noexcept {
    int rc;
    do {
        rc = ::flock(fd, operation);
    } while (rc < 0 && errno == EINTR);
    return rc;
}
#endif

struct file_lock_handle_state {
    std::atomic<std::size_t> references{1};
#if defined(__linux__)
    int fd = -1;
    pid_t owner = 0;
    bool held = false;

    ~file_lock_handle_state() {
        if (fd < 0) return;
        const int saved = errno;
        if (held && owner == ::getpid()) apply_lock(fd, LOCK_UN);
        ::close(fd);
        errno = saved;
    }
#endif
};

struct file_pin_handle_state {
    std::atomic<std::size_t> references{1};
#if defined(__linux__)
    int fd = -1;
    ~file_pin_handle_state() {
        if (fd >= 0) {
            const int saved = errno;
            ::close(fd);
            errno = saved;
        }
    }
#endif
};

}

namespace scpp::fs {
using detail::file_lock_handle_access;

static exception failure(const char* reason) {
    return exception{string{reason}};
}

file_lock_handle lock_empty() {
    return file_lock_handle_access::adopt(new detail::file_lock_handle_state);
}

#if defined(__linux__)
static exception system_failure(const char* operation, int code) {
    const auto message = std::string(operation) + ": " + std::generic_category().message(code);
    return exception{string{message.data(), static_cast<int64>(message.size())}};
}

static result_bool_t acquire(file_lock_handle& out, const string& path, bool_t shared, bool wait) {
    const auto* current = file_lock_handle_access::get(out);
    if (current && current->fd >= 0) return result_bool_t{failure("lock output already holds a descriptor")};
    const std::string name(path.data(), path.size());
    if (name.empty() || name.find('\0') != name.npos) return result_bool_t{failure("invalid lock path")};
    auto candidate = lock_empty();
    auto* state = file_lock_handle_access::get(candidate);
    // Keep open itself nonblocking so an invalid FIFO cannot hang before fstat.
    const int flags = O_CLOEXEC | O_NONBLOCK | (wait ? O_NOFOLLOW : 0)
        | (shared ? O_RDONLY : O_RDWR) | (wait || !shared ? O_CREAT : 0);
    do {
        state->fd = ::open(name.c_str(), flags, 0666);
    } while (state->fd < 0 && errno == EINTR);
    if (state->fd < 0) return result_bool_t{system_failure("lock open", errno)};
    struct stat info{};
    if (::fstat(state->fd, &info) < 0) return result_bool_t{system_failure("lock stat", errno)};
    if (!S_ISREG(info.st_mode)) return result_bool_t{failure("lock requires a regular file")};
    state->owner = ::getpid();
    if (detail::apply_lock(state->fd, (shared ? LOCK_SH : LOCK_EX) | (wait ? 0 : LOCK_NB)) < 0) {
        const int code = errno;
        if (!wait && (code == EWOULDBLOCK || code == EAGAIN)) return result_bool_t{false};
        return result_bool_t{system_failure("lock acquisition", code)};
    }
    state->held = true;
    result_bool_t acquired{true};
    out = std::move(candidate);
    return acquired;
}

result_bool_t lock_release(const file_lock_handle& handle) {
    auto* state = file_lock_handle_access::get(handle);
    if (!state || state->fd < 0) return result_bool_t{true};
    if (state->owner != ::getpid()) return result_bool_t{failure("cannot release inherited lock")};
    if (detail::apply_lock(state->fd, LOCK_UN) < 0) return result_bool_t{system_failure("lock release", errno)};
    state->held = false;
    if (::close(std::exchange(state->fd, -1)) < 0) return result_bool_t{system_failure("lock close", errno)};
    return result_bool_t{true};
}

result_file_lock_handle lock_transfer(const file_lock_handle& handle) {
    auto* old = file_lock_handle_access::get(handle);
    if (!old || old->fd < 0) return result_file_lock_handle{failure("transfer requires a held lock")};
    if (old->owner != ::getpid()) return result_file_lock_handle{failure("cannot transfer inherited lock")};
    auto next = lock_empty();
    auto* state = file_lock_handle_access::get(next);
    // Construct the allocating result before detaching the old token.
    result_file_lock_handle result{std::move(next)};
    state->owner = old->owner;
    state->fd = std::exchange(old->fd, -1);
    state->held = std::exchange(old->held, false);
    return result;
}
#else
static result_bool_t acquire(file_lock_handle&, const string&, bool_t, bool) {
    return result_bool_t{failure("file locks require Linux")};
}
result_bool_t lock_release(const file_lock_handle&) {
    return result_bool_t{failure("file locks require Linux")};
}
result_file_lock_handle lock_transfer(const file_lock_handle&) {
    return result_file_lock_handle{failure("file locks require Linux")};
}
#endif

result_bool_t lock_wait(file_lock_handle& out, const string& path, bool_t shared) {
    return acquire(out, path, shared, true);
}

result_bool_t lock_try(file_lock_handle& out, const string& path, bool_t shared) {
    return acquire(out, path, shared, false);
}

result_bool_t lock_try(file_lock_handle& out, const string& path) {
    return lock_try(out, path, false);
}

// Pins hold file identity across separate reader and writer reservations.
result_file_pin_handle pin_open(const string& path) {
#if defined(__linux__)
    const std::string name(path.data(), path.size());
    if (name.empty() || name.find('\0') != name.npos) return result_file_pin_handle{failure("invalid pin path")};
    auto pin = detail::file_pin_handle_access::adopt(new detail::file_pin_handle_state);
    auto* state = detail::file_pin_handle_access::get(pin);
    do {
        state->fd = ::open(name.c_str(), O_RDONLY | O_CLOEXEC | O_NOFOLLOW | O_NONBLOCK);
    } while (state->fd < 0 && errno == EINTR);
    if (state->fd < 0) {
        if (errno == ENOENT) return result_file_pin_handle{file_pin_handle{}};
        return result_file_pin_handle{system_failure("pin open", errno)};
    }
    struct stat info{};
    if (::fstat(state->fd, &info) < 0) return result_file_pin_handle{system_failure("pin stat", errno)};
    if (!S_ISREG(info.st_mode)) return result_file_pin_handle{failure("pin requires a regular file")};
    return result_file_pin_handle{std::move(pin)};
#else
    (void)path;
    return result_file_pin_handle{failure("file pins require Linux")};
#endif
}

bool_t pin_present(const file_pin_handle& pin) {
    return detail::file_pin_handle_access::get(pin) != nullptr;
}

result_string pin_read(const file_pin_handle& pin) {
#if defined(__linux__)
    const auto* state = detail::file_pin_handle_access::get(pin);
    if (!state) return result_string{failure("no pinned file")};
    std::string bytes;
    char chunk[8192];
    for (;;) {
        const auto count = ::pread(state->fd, chunk, sizeof(chunk), static_cast<off_t>(bytes.size()));
        if (count < 0 && errno == EINTR) continue;
        if (count < 0) return result_string{system_failure("pin read", errno)};
        if (count == 0) break;
        bytes.append(chunk, static_cast<std::size_t>(count));
    }
    return result_string{string{bytes.data(), static_cast<int64>(bytes.size())}};
#else
    (void)pin;
    return result_string{failure("file pins require Linux")};
#endif
}

bool_t pin_matches(const file_pin_handle& pin, const string& path) {
#if defined(__linux__)
    const std::string name(path.data(), path.size());
    if (name.empty() || name.find('\0') != name.npos) return false;
    const auto* state = detail::file_pin_handle_access::get(pin);
    struct stat current{}, saved{};
    if (::lstat(name.c_str(), &current) < 0) return !state && errno == ENOENT;
    return state && S_ISREG(current.st_mode) && ::fstat(state->fd, &saved) == 0
        && current.st_dev == saved.st_dev && current.st_ino == saved.st_ino;
#else
    (void)pin;
    (void)path;
    return false;
#endif
}

}
#include "filesystem_locks_values.hpp"
