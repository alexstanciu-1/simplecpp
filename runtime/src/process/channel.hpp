// Private interactive transport. The caller owns framing and renews after validating a reply.
#pragma once

namespace scpp::detail {
struct process_channel_state {
    std::atomic<size_t> references{1};
    process_handle worker;
    std::chrono::steady_clock::time_point deadline{};
};
}

namespace scpp::process {
static process_channel open_with_arguments(const string& executable, const auto& args, const string& cwd) {
    auto launched = launch(executable, args, {}, 0, cwd, launch_mode::channel);
    if (!launched.has_value()) throw_exception(launched.error());
    auto channel = detail::process_channel_access::adopt(new detail::process_channel_state);
    detail::process_channel_access::get(channel)->worker = launched.value();
    return channel;
}

void channel_close(const process_channel& channel) {
    if (auto* state = detail::process_channel_access::get(channel)) {
        auto result = close(state->worker);
        if (!result.has_value()) throw_exception(result.error());
    }
}

#if defined(__linux__)
static detail::process_channel_state& open_channel(const process_channel& channel) {
    auto* state = detail::process_channel_access::get(channel);
    auto* child = state ? detail::process_handle_access::get(state->worker) : nullptr;
    if (!child || child->owner != ::getpid() || child->closed)
        throw_exception(process_detail::failure("channel", "invalid, inherited or closed channel"));
    return *state;
}
#endif

void channel_renew(const process_channel& channel, int64 timeout_ms) {
#if defined(__linux__)
    auto& state = open_channel(channel);
    if (timeout_ms <= 0 || timeout_ms > std::numeric_limits<int>::max())
        throw_exception(process_detail::failure("channel", "invalid timeout"));
    state.deadline = std::chrono::steady_clock::now() + std::chrono::milliseconds(timeout_ms);
#else
    throw_exception(process_detail::failure("channel", "requires Linux"));
#endif
}

string channel_step(const process_channel& channel, const string& wire, int64& sent) {
#if defined(__linux__)
    auto& state = open_channel(channel);
    if (sent < 0 || sent > wire.size()) throw_exception(process_detail::failure("channel", "invalid send offset"));
    int fd = detail::process_handle_access::get(state.worker)->input.value;
    try {
        for (;;) {
            auto left = state.deadline - std::chrono::steady_clock::now();
            if (left <= decltype(left)::zero()) throw_exception(process_detail::failure("channel", "timed out"));
            pollfd interest{fd, static_cast<short>(POLLIN | (sent < wire.size() ? POLLOUT : 0)), 0};
            int ready = ::poll(&interest, 1, static_cast<int>(std::chrono::ceil<std::chrono::milliseconds>(left).count()));
            if (!ready || (ready < 0 && errno == EINTR)) continue;
            if (ready < 0) throw_exception(process_detail::os_failure("channel/poll", errno));
            if (interest.revents & POLLNVAL) throw_exception(process_detail::failure("channel", "invalid descriptor"));
            char buffer[65536];
            ssize_t received = 0;
            if (interest.revents & (POLLIN | POLLHUP | POLLERR)) {
                received = ::recv(fd, buffer, sizeof(buffer), MSG_DONTWAIT);
                if (received == 0) throw_exception(process_detail::failure("channel", "worker closed its output"));
                if (received < 0 && errno != EINTR && errno != EAGAIN)
                    throw_exception(process_detail::os_failure("channel/read", errno));
            }
            if ((interest.revents & POLLOUT) && sent < wire.size()) {
                auto count = ::send(fd, wire.data() + sent, std::min<int64>(65536, wire.size() - sent), MSG_DONTWAIT | MSG_NOSIGNAL);
                if (count > 0) sent += count;
                else if (count < 0 && errno != EINTR && errno != EAGAIN)
                    throw_exception(process_detail::os_failure("channel/write", errno));
            }
            return received > 0 ? string{buffer, received} : string{};
        }
    } catch (...) {
        channel_close(channel);
        throw;
    }
#else
    throw_exception(process_detail::failure("channel", "requires Linux"));
#endif
}
}
