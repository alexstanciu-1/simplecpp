// Access the private descriptor only to establish backpressure and observe cleanup.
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
    scpp::process_channel handle;

    channel(const char* executable, const char* argument) {
        scpp::vector_string args;
        args.append(scpp::string{argument, static_cast<scpp::int64>(std::strlen(argument))});
        handle = scpp::process::channel_open(scpp::string{executable}, args, {});
    }

    auto& state() {
        auto* channel = scpp::detail::process_channel_access::get(handle);
        return *scpp::detail::process_handle_access::get(channel->worker);
    }
    int fd() { return state().input.value; }
    void close() { scpp::process::channel_close(handle); }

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
    scpp::string wire{input.data(), static_cast<scpp::int64>(input.size())};
    scpp::int64 sent = 0;
    scpp::process::channel_renew(c.handle, 5000);
    while (sent != wire.size() || !expected.empty()) {
        auto bytes = scpp::process::channel_step(c.handle, wire, sent);
        check(expected.starts_with(std::string_view(bytes.data(), bytes.size())), "wrong response bytes or order");
        expected.remove_prefix(bytes.size());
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
        scpp::string wire{data.data(), static_cast<scpp::int64>(data.size())};
        scpp::int64 sent = 0;
        auto alias = c.handle;
        auto start = Clock::now();
        scpp::process::channel_renew(c.handle, 150);
        try {
            for (;;) (void)scpp::process::channel_step(c.handle, wire, sent);
        } catch (const scpp::exception& error) {
            auto msg = error.get_message();
            check(std::string_view(msg.data(), msg.size()).contains("timed out"), "wrong timeout error");
        }
        elapsed = std::chrono::duration_cast<std::chrono::milliseconds>(Clock::now() - start).count();
        check(elapsed >= 149 && elapsed < 1500 && sent < wire.size(), "deadline or partial write");
        check(c.state().closed, "alias still open");
        reaped(pid);
        scpp::process::channel_close(alias);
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
    } catch (const scpp::exception& error) {
        auto message = error.get_message();
        check(std::string_view(message.data(), message.size()).contains("closed its output"), "incomplete response");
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
