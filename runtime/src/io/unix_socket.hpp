// Private implementation for the Unix stream operations in the io publication.
#pragma once
#include <chrono>
#include <algorithm>
#include <cstring>
#include <cmath>
#include <limits>
#include <memory>
#if defined(__unix__) || defined(__APPLE__)
#include <cerrno>
#include <fcntl.h>
#include <poll.h>
#include <sys/socket.h>
#include <sys/stat.h>
#include <sys/un.h>
#include <unistd.h>
#endif

namespace scpp::detail {
struct unix_socket_state {
    std::atomic<size_t> references{1};
    int fd = -1;
    void close() noexcept {
#if defined(__unix__) || defined(__APPLE__)
        if (fd >= 0) ::close(std::exchange(fd, -1));
#endif
    }
    ~unix_socket_state() { close(); }
};
struct unix_listener_state : unix_socket_state {
#if defined(__unix__) || defined(__APPLE__)
    std::string path;
    struct stat bound{};
    void release() noexcept {
        struct stat current{};
        if (!path.empty() && ::lstat(path.c_str(), &current) == 0 &&
            current.st_dev == bound.st_dev && current.st_ino == bound.st_ino && S_ISSOCK(current.st_mode))
            ::unlink(path.c_str());
        path.clear();
        close();
    }
#else
    void release() noexcept { close(); }
#endif
    ~unix_listener_state() { release(); }
};
struct unix_connection_state : unix_socket_state {
    std::string pending;
};
}

namespace scpp::io {
namespace {
#if defined(__unix__) || defined(__APPLE__)
bool socket_address(const string& path, sockaddr_un& addr) {
    auto n = static_cast<size_t>(path.size());
    if (!n || n >= sizeof(addr.sun_path) || std::memchr(path.data(), 0, n)) return false;
    addr.sun_family = AF_UNIX;
    std::memcpy(addr.sun_path, path.data(), n);
    return true;
}
int open_socket() {
#ifdef SOCK_CLOEXEC
    return ::socket(AF_UNIX, SOCK_STREAM | SOCK_CLOEXEC, 0);
#else
    return ::socket(AF_UNIX, SOCK_STREAM, 0);
#endif
}
bool configure_socket(int fd, bool nonblocking) {
    if (fd < 0 || fcntl(fd, F_SETFD, FD_CLOEXEC) < 0) return false;
#if !defined(MSG_NOSIGNAL) && defined(SO_NOSIGPIPE)
    int enabled = 1;
    if (::setsockopt(fd, SOL_SOCKET, SO_NOSIGPIPE, &enabled, sizeof(enabled)) < 0) return false;
#endif
    int flags = fcntl(fd, F_GETFL);
    return flags >= 0 && fcntl(fd, F_SETFL, nonblocking ? flags | O_NONBLOCK : flags & ~O_NONBLOCK) == 0;
}
using socket_clock = std::chrono::steady_clock;
bool wait_socket(int fd, short events, socket_clock::time_point deadline) {
    pollfd item{fd, events, 0};
    for (;;) {
        auto left = std::chrono::ceil<std::chrono::milliseconds>(deadline - socket_clock::now()).count();
        int millis = static_cast<int>(std::clamp<decltype(left)>(left, 0, std::numeric_limits<int>::max()));
        int result = ::poll(&item, 1, millis);
        if (result > 0) return (item.revents & events) != 0;
        if (result < 0 && errno != EINTR) return false;
        if (socket_clock::now() >= deadline) return false;
    }
}
#endif
}
unix_listener unix_listen(const string& path) {
#if defined(__unix__) || defined(__APPLE__)
    sockaddr_un addr{};
    if (!socket_address(path, addr)) return {};
    auto s = std::make_unique<detail::unix_listener_state>();
    s->path.assign(path.data(), static_cast<size_t>(path.size()));
    s->fd = open_socket();
    if (!configure_socket(s->fd, true) ||
        ::bind(s->fd, reinterpret_cast<sockaddr*>(&addr), sizeof(addr)) < 0) return {};
    if (::lstat(s->path.c_str(), &s->bound) < 0 || ::chmod(s->path.c_str(), 0600) < 0 ||
        ::listen(s->fd, SOMAXCONN) < 0) return {};
    return detail::unix_listener_access::adopt(s.release());
#else
    (void)path;
    return {};
#endif
}
bool_t unix_listening(const unix_listener& listener) {
    auto* s = detail::unix_listener_access::get(listener);
    return s && s->fd >= 0;
}
void unix_close_listener(const unix_listener& listener) {
    if (auto* s = detail::unix_listener_access::get(listener)) s->release();
}
unix_connection unix_accept(const unix_listener& listener, const float64& seconds) {
#if defined(__unix__) || defined(__APPLE__)
    auto* s = detail::unix_listener_access::get(listener);
    if (!s || s->fd < 0 || !std::isfinite(seconds) || seconds < 0) return {};
    const auto now = socket_clock::now();
    const auto remaining = socket_clock::time_point::max() - now;
    const auto deadline = seconds >= std::chrono::duration<double>(remaining).count()
        ? socket_clock::time_point::max() : now + std::chrono::ceil<socket_clock::duration>(std::chrono::duration<double>(seconds));
    auto client = std::make_unique<detail::unix_connection_state>();
    while (wait_socket(s->fd, POLLIN, deadline)) {
#if defined(__linux__)
        client->fd = ::accept4(s->fd, nullptr, nullptr, SOCK_CLOEXEC);
#else
        client->fd = ::accept(s->fd, nullptr, nullptr);
#endif
        if (client->fd >= 0) {
            if (!configure_socket(client->fd, false)) return {};
            return detail::unix_connection_access::adopt(client.release());
        }
        if ((errno != EINTR && errno != EAGAIN && errno != EWOULDBLOCK) || socket_clock::now() >= deadline) break;
    }
#else
    (void)listener; (void)seconds;
#endif
    return {};
}
unix_connection unix_connect(const string& path) {
#if defined(__unix__) || defined(__APPLE__)
    sockaddr_un addr{};
    if (!socket_address(path, addr)) return {};
    auto s = std::make_unique<detail::unix_connection_state>();
    s->fd = open_socket();
    if (!configure_socket(s->fd, true)) return {};
    if (::connect(s->fd, reinterpret_cast<sockaddr*>(&addr), sizeof(addr)) != 0) {
        if (errno != EINPROGRESS || !wait_socket(s->fd, POLLOUT, socket_clock::now() + std::chrono::milliseconds(200))) return {};
        int error{};
        socklen_t size = sizeof(error);
        if (::getsockopt(s->fd, SOL_SOCKET, SO_ERROR, &error, &size) < 0 || error) return {};
    }
    if (!configure_socket(s->fd, false)) return {};
    return detail::unix_connection_access::adopt(s.release());
#else
    (void)path;
    return {};
#endif
}
bool_t unix_connected(const unix_connection& stream) {
    auto* s = detail::unix_connection_access::get(stream);
    return s && s->fd >= 0;
}
void unix_close_connection(const unix_connection& stream) {
    if (auto* s = detail::unix_connection_access::get(stream)) s->close();
}
nullable_string unix_read_line(const unix_connection& stream, int64 width) {
    auto* s = detail::unix_connection_access::get(stream);
    if (!s || s->fd < 0 || width < 1) return {};
    std::string line;
#if defined(__unix__) || defined(__APPLE__)
    while (line.size() < static_cast<size_t>(width - 1)) {
        if (s->pending.empty()) {
            char bytes[4096];
            auto n = ::recv(s->fd, bytes, sizeof(bytes), 0);
            if (n < 0 && errno == EINTR) continue;
            if (n <= 0) { if (line.empty()) return {}; break; }
            s->pending.assign(bytes, static_cast<size_t>(n));
        }
        auto take = std::min(s->pending.size(), static_cast<size_t>(width - 1) - line.size());
        const auto newline = s->pending.find('\n');
        if (newline < take) take = newline + 1;
        line.append(s->pending, 0, take);
        s->pending.erase(0, take);
        if (newline < take) break;
    }
#endif
    return nullable_string{string{line.data(),static_cast<int64>(line.size())}};
}
void unix_set_timeout(const unix_connection& stream, int64 seconds) {
#if defined(__unix__) || defined(__APPLE__)
    auto* s = detail::unix_connection_access::get(stream);
    timeval duration{};
    if (!s || s->fd < 0 || seconds < 0 || !std::in_range<decltype(duration.tv_sec)>(seconds))
        throw ValueError("Invalid Unix stream timeout");
    duration.tv_sec = seconds;
    if (::setsockopt(s->fd, SOL_SOCKET, SO_RCVTIMEO, &duration, sizeof(duration)) < 0 ||
        ::setsockopt(s->fd, SOL_SOCKET, SO_SNDTIMEO, &duration, sizeof(duration)) < 0)
        throw ValueError("Cannot set Unix stream timeout");
#else
    (void)stream; (void)seconds;
    throw ValueError("Unix streams are unavailable");
#endif
}
void unix_write_all(const unix_connection& stream, const string& bytes) {
    auto* s = detail::unix_connection_access::get(stream);
    if (!s || s->fd < 0) throw ValueError("Cannot write service message");
#if defined(__unix__) || defined(__APPLE__)
#ifdef MSG_NOSIGNAL
    constexpr int flags = MSG_NOSIGNAL;
#else
    constexpr int flags = 0;
#endif
    size_t sent = 0;
    while (sent < static_cast<size_t>(bytes.size())) {
        auto n = ::send(s->fd, bytes.data() + sent, bytes.size() - sent, flags);
        if (n < 0 && errno == EINTR) continue;
        if (n <= 0) throw ValueError("Cannot write service message");
        sent += static_cast<size_t>(n);
    }
#else
    (void)bytes;
#endif
}
}
