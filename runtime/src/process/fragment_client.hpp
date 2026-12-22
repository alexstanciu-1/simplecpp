// Private build-time client for compiler/host/fragment_worker.php.
#pragma once
#include <array>
#include <charconv>
#include <string_view>

namespace scpp::detail {
struct fragment_session_state {
    std::atomic<size_t> references{1};
    process_handle worker;
#if defined(__linux__)
    std::unique_ptr<FILE, decltype(&std::fclose)> reader{nullptr, std::fclose};
    int64 sources{};

    process_handle_state &child() { return *process_handle_access::get(worker); }

    [[noreturn]] void fail(std::string message) {
        char diagnostic[4096];
        auto &s = child();
        struct stat info{};
        off_t offset = ::fstat(s.err.value, &info) == 0 ? std::max<off_t>(0, info.st_size - static_cast<off_t>(sizeof(diagnostic))) : 0;
        ssize_t size = ::pread(s.err.value, diagnostic, sizeof(diagnostic), offset);
        if (size > 0) message.append(": ").append(diagnostic, size);
        reader.reset();
        s.cleanup();
        throw_exception(process::process_detail::failure("fragment", message));
    }
    void send_bytes(const char *data, size_t size) {
        while (size) {
            ssize_t n = ::send(child().input.value, data, size, MSG_NOSIGNAL);
            if (n < 0 && errno == EINTR) continue;
            if (n <= 0) fail("worker write failed");
            data += n;
            size -= n;
        }
    }
    void send_header(const std::string &text) { send_bytes(text.data(), text.size()); }
    std::string line() {
        char buffer[128];
        if (!std::fgets(buffer, sizeof(buffer), reader.get())) fail("worker disconnected or timed out");
        size_t n = std::strlen(buffer);
        if (!n || buffer[n-1] != '\n') fail("invalid worker reply");
        return {buffer, n-1};
    }
    int64 number(std::string_view &fields, bool last = false) {
        int64 value;
        const char *end = fields.data() + fields.size();
        auto [p, ec] = std::from_chars(fields.data(), end, value);
        if (ec != std::errc{} || (last ? p != end : (p == end || *p != ' '))) fail("invalid worker number");
        fields.remove_prefix(p - fields.data() + (last ? 0 : 1));
        return value;
    }
    string bytes(int64 size) {
        if (size < 0) fail("invalid reply length");
        char block[4096];
        std::string out;
        while (size) {
            size_t n = std::fread(block, 1, std::min<int64>(size, sizeof(block)), reader.get());
            if (!n) fail("incomplete worker reply");
            out.append(block, n);
            size -= n;
        }
        return string{out.data(), static_cast<int64>(out.size())};
    }
#endif
};
}
namespace scpp::process {
#if defined(__linux__)
static detail::fragment_session_state &open_session(const fragment_session &session) {
    auto *s = detail::fragment_session_access::get(session);
    if (!s || !s->reader || s->child().owner != ::getpid())
        throw_exception(process_detail::failure("fragment", "invalid, inherited or closed session"));
    return *s;
}

fragment_session fragment_open(const string &php, const string &script) {
    std::array<string, 1> args{script};
    auto launched = launch(php, args, {}, 0, {}, launch_mode::fragment);
    if (!launched.has_value()) throw_exception(launched.error());
    auto session = detail::fragment_session_access::adopt(new detail::fragment_session_state);
    auto &s = *detail::fragment_session_access::get(session);
    s.worker = launched.value();
    int fd = ::fcntl(s.child().input.value, F_DUPFD_CLOEXEC, 3);
    if (fd < 0) s.fail("cannot duplicate worker channel");
    s.reader.reset(::fdopen(fd, "r"));
    if (!s.reader) { ::close(fd); s.fail("cannot open worker channel"); }
    if (s.line() != "SCPP-FN/1") s.fail("unexpected worker version");
    return session;
}

int64 fragment_register(const fragment_session &session, const string &path, const string &source) {
    auto &s = open_session(session);
    s.send_header("R " + std::to_string(path.size()) + " " + std::to_string(source.size()) + "\n");
    s.send_bytes(path.data(), path.size());
    s.send_bytes(source.data(), source.size());
    if (s.line() != "R " + std::to_string(s.sources)) s.fail("unexpected registration reply");
    return s.sources++;
}

static void append_parameter(auto& names, string name) {
    if constexpr (requires { names.append(std::move(name)); }) names.append(std::move(name));
    else names.push_back(std::move(name));
}

function_fragment fragment_parse(const fragment_session &session, int64 source, int64 offset) {
    auto &s = open_session(session);
    if (source < 0 || source >= s.sources) throw_exception(process_detail::failure("fragment", "unknown source handle"));
    s.send_header("P " + std::to_string(source) + " " + std::to_string(offset) + "\n");
    auto line = s.line();
    std::string_view fields(line);
    function_fragment out;
    if (fields.starts_with("D ")) {
        fields.remove_prefix(2);
        out.error_offset = s.number(fields);
        auto path_length = s.number(fields);
        auto message_length = s.number(fields, true);
        out.error_path = s.bytes(path_length);
        out.error_message = s.bytes(message_length);
        return out;
    }
    if (!fields.starts_with("F ")) s.fail("unexpected parse reply");
    fields.remove_prefix(2);
    out.body_start = s.number(fields);
    out.body_end = s.number(fields);
    out.resume_offset = s.number(fields);
    int64 count = s.number(fields, true);
    if (out.body_start < offset || out.body_end <= out.body_start || out.resume_offset != out.body_end || count < 0)
        s.fail("invalid fragment span or arity");
    for (int64 i = 0; i < count; ++i) {
        line = s.line();
        fields = line;
        append_parameter(out.parameters, s.bytes(s.number(fields, true)));
    }
    out.ok = true;
    return out;
}

void fragment_close(const fragment_session &session) {
    auto *s = detail::fragment_session_access::get(session);
    if (s && s->reader) {
        if (s->child().owner != ::getpid()) throw_exception(process_detail::failure("fragment", "inherited worker"));
        s->reader.reset();
        auto closed = close(s->worker);
        if (!closed.has_value()) throw_exception(closed.error());
    }
}
#else
fragment_session fragment_open(const string &, const string &) { throw_exception(process_detail::failure("fragment", "requires Linux")); }
int64 fragment_register(const fragment_session &, const string &, const string &) { throw_exception(process_detail::failure("fragment", "requires Linux")); }
function_fragment fragment_parse(const fragment_session &, int64, int64) { throw_exception(process_detail::failure("fragment", "requires Linux")); }
void fragment_close(const fragment_session &) {}
#endif
}
