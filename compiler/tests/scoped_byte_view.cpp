// Includes the emitted scanner. Exercise both representations and both scan exits.
#include SCPP_SCANNER_UNIT
#include <scpp/str/checked_byte_view.hpp>
#include <string>
#include <cassert>
#include <stdexcept>
#include <string_view>
#include <type_traits>
#include <utility>

using view = decltype(std::declval<const scpp::string&>().checked_bytes());
static_assert(!std::is_copy_constructible_v<view> && !std::is_move_constructible_v<view>);
template<class T> concept can_view = requires(T&& text) { std::forward<T>(text).checked_bytes(); };
static_assert(can_view<const scpp::string&> && !can_view<scpp::string>);

int main() {
#ifdef SCPP_CHECK_MUTATING_SCANNERS
    const std::string inline_text(22, 'a');
    const std::string allocated_text(512, 'a');
    scpp::string source(allocated_text.data(), allocated_text.size());
    scpp::string replacement("Z");
    assert(scpp_scalar::fn_replaced_byte(source, replacement) == 90);
    scpp::string small(inline_text.data(), inline_text.size());
    scpp::string large(allocated_text.data(), allocated_text.size());
    assert(scpp_scalar::fn_appended_byte(small) == 90);
    assert(scpp_scalar::fn_appended_byte(large) == 90);
#endif
    for (const auto& original : {std::string{}, std::string("a\0\xff", 3),
            std::string(22, 'a'), std::string(23, 'a'), std::string(512, 'b')}) {
        scpp::string input(original.data(), static_cast<scpp::int64>(original.size()));
        auto argument = input;
        scpp_scalar::r_Scan scan{};
        scpp_scalar::fn_scan(scan, argument, 0);
        assert(std::string_view(input.data(), input.size()) == original);
        input = scpp::string("replaced");
        const auto bytes = scan.f_source.checked_bytes();
        assert(bytes.size() == static_cast<scpp::int64>(original.size()));
        for (scpp::int64 i = 0; i < bytes.size(); ++i)
            assert(bytes.read(i) == static_cast<unsigned char>(original[i]));
        for (auto index : {scpp::int64{-1}, bytes.size()}) {
            try { (void)bytes.read(index); assert(false); }
            catch (const std::out_of_range& error) {
                assert(std::string_view(error.what()) == "sequence_index_out_of_range");
            }
        }
        if (original.find('\0') != std::string::npos) assert(scan.f_error == 1 && scan.f_tokens.size() == 0);
        else assert(scan.f_error == -1 && scan.f_tokens.size() == (original.empty() ? 0 : 1));
    }
}
