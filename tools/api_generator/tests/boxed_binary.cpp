// Link against the numeric-enabled scpp_runtime archive with the matching generated headers.
// These C-linkage functions are private compiler entries using the platform's unwind protocol.
#include <scpp/boxed.hpp>
#include <cstdint>
#include <memory>
#include <stdexcept>
#include <string_view>

extern "C" void scpp_boxed_equal_mixed_mixed(void*, const void*, const void*, unsigned);
extern "C" void scpp_boxed_bit_and_mixed_mixed(void*, const void*, const void*, unsigned);
extern "C" void scpp_boxed_shift_left_int64_dynamic(void*, std::int64_t, const void*, unsigned);
extern "C" void scpp_boxed_less_mixed_float64(void*, const void*, double, unsigned);
extern "C" void scpp_boxed_add_float64_dynamic(void*, double, const void*, unsigned);
extern "C" void scpp_boxed_concatenate_mixed_string(void*, const void*, const void*, unsigned);

int main() {
    using namespace scpp;
    const auto left = mixed::from_integer(int64{6});
    const auto right = mixed::from_integer(int64{3});
    const auto count = dynamic::from_integer(int64{2});
    std::int64_t result = -1;
    scpp_boxed_bit_and_mixed_mixed(&result, &left, &right, 1);
    if (result != 2 || result != boxed_bit_and_mixed_mixed(left, right, 1).get_integer()) return 1;
    scpp_boxed_shift_left_int64_dynamic(&result, 3, &count, 1);
    if (result != 12 || result != boxed_shift_left_int64_dynamic_value(3, count, 1)) return 2;
    scpp_boxed_less_mixed_float64(&result, &left, 6.5, 1);
    if (result != 1) return 3;
    auto output = dynamic::from_integer(int64{9});
    scpp_boxed_add_float64_dynamic(&output, 1.5, &count, 1);
    if (output.get_floating() != 3.5) return 4;
    if (boxed_subtract_int16_mixed(int16{-2}, left, 1).get_integer() != -8) return 10;
    if (boxed_subtract_mixed_uint32(left, uint32{4294967295}, 1).get_integer() != -4294967289) return 11;
    scpp_boxed_equal_mixed_mixed(&result, &left, &right, 1);
    if (result != 0) return 12;
    scpp_boxed_equal_mixed_mixed(&result, &left, &right, 1 | 8);
    if (result != 1) return 13;
    const auto text = mixed::from_string(string{"a\0", 2});
    try {
        scpp_boxed_equal_mixed_mixed(&result, &left, &text, 1 | 8);
        return 14;
    } catch (const std::runtime_error& error) {
        if (std::string_view(error.what()) != "boxed_scalar_kind" || result != 1) return 15;
    }
    const string suffix{"b", 1};
    alignas(string) unsigned char storage[sizeof(string)];
    try {
        scpp_boxed_concatenate_mixed_string(storage, &text, &suffix, 2);
        return 5;
    } catch (const std::runtime_error& error) {
        if (std::string_view(error.what()) != "boxed_scalar_kind") return 6;
    }
    scpp_boxed_concatenate_mixed_string(storage, &text, &suffix, 1);
    const auto joined = std::launder(reinterpret_cast<string*>(storage));
    const bool valid = std::string_view(joined->data(), joined->size()) == std::string_view("a\0b", 3);
    std::destroy_at(joined);
    if (!valid) return 7;
    try {
        scpp_boxed_bit_and_mixed_mixed(&result, &left, &text, 1);
        return 8;
    } catch (const std::runtime_error& error) {
        if (std::string_view(error.what()) != "boxed_scalar_kind" || result != 1) return 9;
    }
}
