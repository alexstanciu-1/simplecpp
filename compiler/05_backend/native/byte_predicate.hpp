#ifndef SCPP_IR_BYTE_PREDICATE_HPP
#define SCPP_IR_BYTE_PREDICATE_HPP
#include <cstdint>

namespace scpp_ir {
// The native scan calls synchronously. A nested scan temporarily selects its own callback.
class byte_predicate {
    using entry = std::int64_t(*)(std::int64_t);
    static inline thread_local entry active = nullptr;
    entry previous;
    static bool invoke(std::int64_t byte) { return active(byte) != 0; }
public:
    explicit byte_predicate(entry callback) : previous(active) { active = callback; }
    byte_predicate(const byte_predicate&) = delete;
    ~byte_predicate() { active = previous; }
    auto get() const { return active ? &invoke : nullptr; }
};
}
#endif
