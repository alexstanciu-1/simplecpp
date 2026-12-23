// Link with either published collections SDK, including a sanitized publication.
#include <scpp/str/checked_byte_view.hpp>
#include <scpp/str/string_byte_slice.hpp>
#include <cassert>
#include <type_traits>
#include <string>

extern "C" void scpp_string_push(scpp::string*, int64_t);
extern "C" void scpp_string_append_range(scpp::string*, const scpp::string*, int64_t, int64_t);

template<class F> void bounds_failure(F operation) {
    try { operation(); assert(false); }
    catch (const scpp_boot::failure& error) {
        assert(std::string_view(error.message,error.length) == "sequence_index_out_of_range");
    }
}

int main() {
    using scpp::str::string_byte_slice;
    for (auto size : {0, 3, 22, 23, 512}) {
        std::string input(size, 'a');
        if (size) { input[1] = 0; input[2] = static_cast<char>(255); }
        const scpp::string owner(input.data(), size);
        const auto bytes = owner.checked_bytes();
        static_assert(!std::is_copy_constructible_v<decltype(bytes)>);
        assert(bytes.size() == size && bytes.slice(size, 0).size() == 0);
        if (size) assert(bytes.slice(1, 2).read(1) == 255 && bytes.read(1) == 0);
        bounds_failure([&] { bytes.read(size); });
        bounds_failure([&] { bytes.read(-1); });
        bounds_failure([&] { bytes.slice(size, INT64_MAX); });
        bounds_failure([&] { bytes.slice(-1, 0); });
        bounds_failure([&] { bytes.slice(0, -1); });
        assert(string_byte_slice(owner, -1, 1).size() == 0);
        assert(string_byte_slice(owner, 0, -1).size() == 0);
        assert(string_byte_slice(owner, size + 1, 1).size() == 0);
        const auto result = string_byte_slice(owner, 0, INT64_MAX);
        assert(std::string_view(result.data(), result.size()) == input);
        scpp::string output;
        bounds_failure([&] { scpp_string_push(&output, 256); });
        scpp_string_push(&output, 0);
        scpp_string_append_range(&output, &owner, 0, size);
        assert(std::string_view(output.data(), output.size()) == '\0' + input);
        assert(output.data()[output.size()] == 0);
    }
}
