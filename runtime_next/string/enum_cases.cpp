#include <scpp/string.hpp>
#include <cstdint>
#include <memory>
#include <span>
#include <stdexcept>
#include <string_view>

namespace {
// The compiler supplies one immutable projection of case names or backing bytes.
struct enum_case {
    std::int64_t tag;
    const char* bytes;
    std::int64_t size;
};
static_assert(sizeof(enum_case) == 24 && alignof(enum_case) == 8);

const enum_case& checked_case(const enum_case* table, std::uint64_t count, std::int64_t tag) {
    for (const auto& entry : std::span(table, count)) {
        if (entry.tag == tag) return entry;
    }
    throw std::runtime_error("Invalid value for enum helper");
}
}

extern "C" void scpp_enum_check(std::int64_t* out, const enum_case* table, std::uint64_t count, std::int64_t tag) {
    *out = checked_case(table, count, tag).tag;
}

extern "C" void scpp_enum_text(scpp::string* out, const enum_case* table, std::uint64_t count, std::int64_t tag) {
    const auto& entry = checked_case(table, count, tag);
    std::construct_at(out, entry.bytes, entry.size);
}

extern "C" void scpp_enum_lookup(std::int64_t* out, const enum_case* table, std::uint64_t count,
                                  const scpp::string* input, std::int64_t nullable) {
    const std::string_view value{input->data(), static_cast<std::size_t>(input->size())};
    for (const auto& entry : std::span(table, count)) {
        if (value == std::string_view{entry.bytes, static_cast<std::size_t>(entry.size)}) {
            *out = entry.tag;
            return;
        }
    }
    if (!nullable) throw std::runtime_error("Invalid value for enum helper");
    *out = -1;
}
