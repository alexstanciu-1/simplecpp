// Investigation only: compile in the same TU to exercise the real private launcher and reaper.
#include "process.cpp"
#include <poll.h>
#include <filesystem>
#include <iostream>
#include <stdexcept>

namespace {
using Clock = std::chrono::steady_clock;
using namespace std::chrono_literals;

void check(bool ok, const char* message) {
    if (!ok) throw std::runtime_error(message);
}

struct channel {
    scpp::process_handle worker;

    channel(const char* executable, const char* argument) {
        scpp::vector_string args;
        args.append(scpp::string{argument, static_cast<scpp::int64>(std::strlen(argument))});
        auto result = scpp::process::launch(
            scpp::string{executable, static_cast<scpp::int64>(std::strlen(executable))}, args, {}, 0, {}, true);
        if (!result.has_value()) {
            auto message = result.error().get_message();
            throw std::runtime_error(std::string(message.data(), message.size()));
        }
        worker = result.value();
    }

    auto& state() { return *scpp::detail::process_handle_access::get(worker); }
    int fd() { return state().input.value; }
    void close() { check(scpp::process::close(worker).has_value(), "close"); }

    // One bounded read and write per wake. Framing and deadline renewal belong to the caller.
    std::size_t step(std::string_view& pending, char* buffer, std::size_t capacity, Clock::time_point deadline) {
        check(state().owner == ::getpid() && !state().closed, "closed or inherited channel");
        for (;;) {
            auto left = deadline - Clock::now();
            if (left <= Clock::duration::zero()) throw std::system_error(ETIMEDOUT, std::generic_category());
            pollfd p{fd(), static_cast<short>(POLLIN | (pending.empty() ? 0 : POLLOUT)), 0};
            int ready = ::poll(&p, 1, static_cast<int>(std::min<int64_t>(
                std::chrono::ceil<std::chrono::milliseconds>(left).count(), INT_MAX)));
            if (!ready || (ready < 0 && errno == EINTR)) continue;
            if (ready < 0) throw std::system_error(errno, std::generic_category());
            check(!(p.revents & POLLNVAL), "invalid channel fd");
            ssize_t n = 0;
            if (p.revents & (POLLIN | POLLHUP | POLLERR)) {
                n = ::recv(fd(), buffer, capacity, MSG_DONTWAIT);
                if (n == 0) throw std::runtime_error("worker EOF");
                if (n < 0 && errno != EINTR && errno != EAGAIN) throw std::system_error(errno, std::generic_category());
            }
            if (p.revents & POLLOUT && !pending.empty()) {
                auto sent = ::send(fd(), pending.data(), std::min(pending.size(), std::size_t{65536}), MSG_DONTWAIT | MSG_NOSIGNAL);
                if (sent > 0) pending.remove_prefix(sent);
                else if (sent < 0 && errno != EINTR && errno != EAGAIN) throw std::system_error(errno, std::generic_category());
            }
            return n > 0 ? static_cast<std::size_t>(n) : 0;
        }
    }
};

constexpr int frames = 64, request_size = 4096, reply_size = 131072;

void send_all(int fd, std::string_view bytes) {
    while (!bytes.empty()) {
        auto n = ::send(fd, bytes.data(), bytes.size(), MSG_NOSIGNAL);
        if (n < 0 && errno == EINTR) continue;
        check(n > 0, "send");
        bytes.remove_prefix(n);
    }
}

std::size_t fill(int fd, std::string_view& bytes) {
    auto before = bytes.size();
    while (!bytes.empty()) {
        auto n = ::send(fd, bytes.data(), bytes.size(), MSG_DONTWAIT | MSG_NOSIGNAL);
        if (n < 0 && errno == EINTR) continue;
        if (n < 0 && errno == EAGAIN) return before - bytes.size();
        check(n > 0, "fill");
        bytes.remove_prefix(n);
    }
    throw std::runtime_error("fixture failed to reach backpressure");
}

void small_buffer(int fd) {
    int size = 8192;
    check(::setsockopt(fd, SOL_SOCKET, SO_SNDBUF, &size, sizeof(size)) == 0, "setsockopt");
}

void batch_worker() {
    small_buffer(1);
    for (int i = 0; i < frames; ++i) {
        char request[request_size];
        check(::recv(0, request, sizeof(request), MSG_WAITALL) == sizeof(request), "short request");
        check(std::string_view(request, sizeof(request)) == std::string(request_size, char(i)), "wrong request");
        std::string reply(reply_size, char(i));
        std::string_view rest(reply);
        if (i == 0) {
            fill(1, rest);
            ::raise(SIGSTOP); // Parent verifies its own EAGAIN before allowing reads.
        }
        send_all(1, rest);
    }
    char ping;
    check(::read(0, &ping, 1) == 1 && ping == '?', "second exchange");
    send_all(1, "!");
}

void exchange(channel& c, std::string_view input, std::string_view expected) {
    auto deadline = Clock::now() + 5s;
    while (!input.empty() || !expected.empty()) {
        char buf[16384];
        auto n = c.step(input, buf, sizeof(buf), deadline);
        check(expected.starts_with(std::string_view(buf, n)), "wrong response bytes or order");
        expected.remove_prefix(n);
    }
}

void batch(channel& c) {
    std::string input, expected;
    for (int i = 0; i < frames; ++i) {
        input.append(request_size, char(i));
        expected.append(reply_size, char(i));
    }
    small_buffer(c.fd());
    std::string_view rest(input);
    send_all(c.fd(), rest.substr(0, request_size));
    rest.remove_prefix(request_size);
    int status;
    check(::waitpid(c.state().child, &status, WUNTRACED) == c.state().child && WIFSTOPPED(status), "worker backpressure barrier");
    auto buffered = fill(c.fd(), rest);
    check(::kill(c.state().child, SIGCONT) == 0, "resume");
    exchange(c, rest, expected);
    exchange(c, "?", "!");
    std::cout << input.size() << " request bytes, " << expected.size() << " reply bytes, both EAGAIN, "
              << buffered << " additional bytes before parent stalled; second exchange passed\n";
}

auto fd_count() {
    return std::distance(std::filesystem::directory_iterator("/proc/self/fd"), std::filesystem::directory_iterator{});
}

void reaped(pid_t pid) {
    int status;
    check(::waitpid(pid, &status, WNOHANG) == -1 && errno == ECHILD, "child still waitable");
}

void timeout_case(const char* mode) {
    pid_t pid;
    int64_t elapsed;
    {
        channel c("/proc/self/exe", mode);
        pid = c.state().child;
        small_buffer(c.fd());
        std::string data(1024 * 1024, 'x');
        std::string_view pending(data);
        char buf[64];
        auto start = Clock::now();
        auto deadline = start + 150ms;
        try {
            for (;;) c.step(pending, buf, sizeof(buf), deadline);
        } catch (const std::system_error& error) {
            check(error.code().value() == ETIMEDOUT, "wrong timeout error");
        }
        elapsed = std::chrono::duration_cast<std::chrono::milliseconds>(Clock::now() - start).count();
        check(elapsed >= 149 && elapsed < 1500 && !pending.empty(), "deadline or partial write");
        if (std::string_view(mode) == "trickle") {
            auto alias = c.worker;
            c.close();
            check(scpp::detail::process_handle_access::get(alias)->closed, "alias still open");
            reaped(pid);
        }
        // The silent case exercises last-owner destruction without an explicit close.
    }
    reaped(pid);
    std::cout << mode << ": " << elapsed << " ms; child reaped\n";
}
}

int main(int argc, char** argv) try {
    if (argc == 2) {
        std::string_view mode(argv[1]);
        if (mode == "batch") batch_worker();
        else if (mode == "silent") ::pause();
        else if (mode == "trickle") for (;;) { send_all(1, "."); ::usleep(10000); }
        else if (mode == "partial") send_all(1, "a");
        else return 2;
        return 0;
    }
    check(argc == 3, "expected absolute PHP and fragment_worker.php paths");
    auto before = fd_count();
    {
        channel c("/proc/self/exe", "batch");
        auto pid = c.state().child;
        batch(c);
        c.close(); c.close();
        reaped(pid);
    }
    timeout_case("silent");
    timeout_case("trickle");
    pid_t pid;
    try {
        channel c("/proc/self/exe", "partial");
        pid = c.state().child;
        exchange(c, "", "ab");
        throw std::runtime_error("missing EOF");
    } catch (const std::runtime_error& error) {
        check(std::string_view(error.what()) == "worker EOF", "incomplete response");
    }
    reaped(pid);
    {
        channel c(argv[1], argv[2]);
        exchange(c, "", "SCPP-FN/1\n");
        std::string source = "fn(y) { return y; }#";
        exchange(c, "R 4 " + std::to_string(source.size()) + "\na.js" + source, "R 0\n");
        exchange(c, "P 0 0\n", "F 6 19 19 1\n1\ny");
    }
    check(fd_count() == before, "descriptor leak");
    std::cout << "partial EOF, fragment greeting/registration/parse, double close and fd baseline passed\n";
    return 0;
} catch (const std::exception& e) {
    std::cerr << e.what() << '\n';
    return 1;
}
