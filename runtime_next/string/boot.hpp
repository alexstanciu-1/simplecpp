#ifndef SCPP_SDK_BOOT_HPP
#define SCPP_SDK_BOOT_HPP
#include <cstdint>
#include <cstddef>

extern "C" [[noreturn]] void scpp_sdk_value_error(const char*, std::int64_t, std::int64_t, const char*);

// Internal to the standalone SDK link. Messages and file names have static storage.
namespace scpp_boot {
enum class reason { full, index, truncate, capacity, literal, guard };
struct failure {
    reason code;
    const char* message;
    std::size_t length;
    std::int64_t line;
    const char* file;
};
[[noreturn]] inline void guard(const char* bytes, std::size_t size, std::int64_t line, const char* file) {
    throw failure{reason::guard, bytes, size, line, file};
}
[[noreturn]] inline void raise(const char* bytes, std::size_t size, std::int64_t line, const char* file) {
    throw failure{reason::literal, bytes, size, line, file};
}
}
namespace scpp_ir {
[[noreturn]] inline void buffer_failure(int code) {
    using namespace scpp_boot;
    static constexpr failure errors[] = {
        {reason::full, "buffer_full", sizeof("buffer_full")-1, 0, nullptr},
        {reason::index, "buffer_index_out_of_range", sizeof("buffer_index_out_of_range")-1, 0, nullptr},
        {reason::truncate, "buffer_truncate_out_of_range", sizeof("buffer_truncate_out_of_range")-1, 0, nullptr},
        {reason::capacity, "buffer_capacity_out_of_range", sizeof("buffer_capacity_out_of_range")-1, 0, nullptr},
        {reason::guard, "sequence_index_out_of_range", sizeof("sequence_index_out_of_range")-1, 0, nullptr},
        {reason::guard, "hash_missing_key", sizeof("hash_missing_key")-1, 0, nullptr},
    };
    throw errors[static_cast<unsigned>(code) < 6 ? code : 3];
}
}
#endif
