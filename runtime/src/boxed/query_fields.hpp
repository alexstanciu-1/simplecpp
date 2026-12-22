#pragma once
#include <scpp/carriers.hpp>
#include "../sequence/sequence_semantics.hpp"
#include <charconv>
#include <cmath>
#include <cstdio>
#include <string>
#include <string_view>

namespace scpp::php {
namespace {
std::string_view query_bytes(const string& value) {
    return {value.data(), static_cast<std::size_t>(value.size())};
}

// PHP precision=14 uses general notation with an uppercase exponent and an
// explicit decimal fraction for a single-digit scientific mantissa.
std::string query_float(double number) {
    if (std::isnan(number)) {
        std::fputs("Warning: unexpected NAN value was coerced to string\n", stderr);
        return "NAN";
    }
    if (std::isinf(number)) return number < 0 ? "-INF" : "INF";
    char buffer[64];
    auto end = std::to_chars(buffer, buffer + sizeof(buffer), number, std::chars_format::general, 14).ptr;
    std::string text(buffer, end);
    const auto exponent = text.find('e');
    if (exponent == text.npos) return text;
    std::string result = text.substr(0, exponent);
    if (result.find('.') == result.npos) result += ".0";
    result += 'E';
    result += text[exponent + 1];
    auto digits = text.find_first_not_of('0', exponent + 2);
    result += digits == text.npos ? "0" : text.substr(digits);
    return result;
}

class query_fields {
protected:
    std::string output_;
    std::string path_;
    std::string_view prefix_;
    std::string_view separator_;
    bool raw_;

    void encoded(std::string& dest, const string& text) const {
        const auto bytes = query_bytes(text);
        dest.append(raw_ ? detail::encode_url_bytes<true>(bytes) : detail::encode_url_bytes<false>(bytes));
    }
    void key(int64 index, bool root) {
        if (root) path_.append(prefix_);
        path_ += std::to_string(index);
    }
    void key(const string& text, bool) { encoded(path_, text); }
    void pair() {
        if (!output_.empty()) output_.append(separator_);
        output_ += path_;
        output_ += '=';
    }
    void leaf(const string& value) { pair(); encoded(output_, value); }
    void leaf(bool value) { pair(); output_ += value ? '1' : '0'; }
    void leaf(int64 value) { pair(); output_ += std::to_string(value); }
    void leaf(uint8 value) { leaf(static_cast<int64>(value)); }
    void leaf(double value) {
        const auto text = query_float(value);
        leaf(string{text.data(), static_cast<int64>(text.size())});
    }
public:
    query_fields(const string& prefix, const nullable_string& separator, int64 mode)
        : prefix_(query_bytes(prefix)),
          separator_(separator.has_value() ? query_bytes(separator.checked_ref()) : "&"),
          raw_(mode == 2) {}

    string finish() const { return string{output_.data(), static_cast<int64>(output_.size())}; }
};
}
}
