#ifndef SCPP_IR_FILE_ONCE_HPP
#define SCPP_IR_FILE_ONCE_HPP
#include <cstdint>
#include <stdexcept>

namespace scpp_ir {
inline thread_local unsigned char* file_states;
inline void file_enter(unsigned char*& prior, unsigned char* states) noexcept {
    prior = file_states;
    file_states = states;
}
inline void file_leave(unsigned char*& prior) noexcept { file_states = prior; }
inline std::int64_t file_try(unsigned char*& attempt, std::int64_t index) {
    auto& state = file_states[index];
    if (state == 2) return 0;
    if (state == 1) throw std::runtime_error("Recursive require_once");
    state = 1;
    attempt = &state;
    return 1;
}
inline void file_finish(unsigned char*& attempt) noexcept { *attempt = 2; }
inline void file_retry(unsigned char*& attempt) noexcept { if (*attempt == 1) *attempt = 0; }
struct file_guard {
    unsigned char*& slot;
    void (*release)(unsigned char*&) noexcept;
    ~file_guard() { release(slot); }
};
}
#endif
