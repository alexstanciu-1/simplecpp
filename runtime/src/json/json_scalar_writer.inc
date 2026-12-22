// Private definitions shared by the standalone text provider and the full JSON module.
#include "json_writer.hpp"
#include "reader.hpp"
#include "../sequence/utf8_codepoints.hpp"
#include <charconv>
#include <cmath>
#include <iomanip>
#include <limits>
#include <locale>
#include <sstream>
namespace scpp::detail::json {
namespace {
struct encode_failure { const char* message; };

void unicode_escape(std::string& out, std::uint32_t unit, const char* hex) {
    out += "\\u";
    for (int shift = 12; shift >= 0; shift -= 4) out.push_back(hex[(unit >> shift) & 15]);
}

void json_escape_string(std::string_view value, std::string &out, bool publication) {
	out.push_back('"');
	const auto prefix = publication ? 0 : reader_detail::plain_string_prefix(value);
	out.append(value.substr(0, prefix));
	const char* hex = publication ? "0123456789abcdef" : "0123456789ABCDEF";
	for (std::size_t i = prefix; i < value.size(); ++i) {
		const auto byte = static_cast<unsigned char>(value[i]);
		if (publication && byte >= 0x80) {
			std::uint32_t scalar;
			const auto width = utf8::decode(value.substr(i), scalar);
			if (width == 0) throw encode_failure{"json_encode_publication: invalid UTF-8"};
			if (scalar <= 0xffff) unicode_escape(out, scalar, hex);
			else {
				scalar -= 0x10000;
				unicode_escape(out, 0xd800 + (scalar >> 10), hex);
				unicode_escape(out, 0xdc00 + (scalar & 0x3ff), hex);
			}
			i += width - 1;
			continue;
		}
		switch (byte) {
			case '"': out += "\\\""; break;
			case '\\': out += "\\\\"; break;
			case '/': if (publication) out.push_back('\\'); out.push_back('/'); break;
			case '\b': out += "\\b"; break;
			case '\f': out += "\\f"; break;
			case '\n': out += "\\n"; break;
			case '\r': out += "\\r"; break;
			case '\t': out += "\\t"; break;
			default: {
				if (byte < 0x20) unicode_escape(out, byte, hex);
				else if (publication) out.push_back(value[i]);
				else {
					const auto run = 1 + reader_detail::plain_string_prefix(value.substr(i + 1));
					if (run == 1) out.push_back(value[i]);
					else out.append(value.substr(i, run));
					i += run - 1;
				}
			}
		}
	}
	out.push_back('"');
}

// Match PHP's shortest round-trip publication spelling with serialize_precision=-1.
void publication_float(std::string& out, double value) {
    char buffer[32];
    const auto number = std::to_chars(buffer, buffer + sizeof(buffer), std::abs(value), std::chars_format::scientific);
    if (number.ec != std::errc{}) throw encode_failure{"json_encode_publication: cannot format float"};
    const std::string_view scientific(buffer, number.ptr);
    const auto marker = scientific.find('e');
    const auto mantissa = scientific.substr(0, marker);
    const auto* exponent_start = buffer + marker + 2;
    int magnitude = 0;
    const auto exponent = std::from_chars(exponent_start, number.ptr, magnitude);
    if (exponent.ec != std::errc{}) throw encode_failure{"json_encode_publication: cannot format exponent"};
    const int power = scientific[marker + 1] == '-' ? -magnitude : magnitude;
    if (std::signbit(value)) out.push_back('-');
    if (power < -4 || power >= 17) {
        out.append(mantissa);
        if (mantissa.size() == 1) out += ".0";
        out += power < 0 ? "e-" : "e+";
        out += std::to_string(magnitude);
        return;
    }

    std::string digits(1, mantissa.front());
    if (mantissa.size() > 1) digits.append(mantissa.substr(2));
    const int point = power + 1;
    if (point <= 0) {
        out += "0.";
        out.append(-point, '0');
        out += digits;
    } else if (static_cast<std::size_t>(point) >= digits.size()) {
        out += digits;
        out.append(point - digits.size(), '0');
    } else {
        out.append(digits, 0, point);
        out.push_back('.');
        out.append(digits, point, std::string::npos);
    }
}

} // namespace
void writer::write(std::nullptr_t) { output_ += "null"; }
void writer::write(bool value) { output_ += value ? "true" : "false"; }
void writer::write(std::int64_t value) { output_ += std::to_string(value); }
void writer::write(double value) {
    if (!std::isfinite(value)) throw encode_failure{"json_encode: non-finite float is not supported"};
    if (mode_ == writer_mode::publication) {
        publication_float(output_, value);
        return;
    }
    std::ostringstream stream;
    stream.exceptions(std::ios::badbit | std::ios::failbit);
    stream.imbue(std::locale::classic());
    stream << std::setprecision(std::numeric_limits<double>::max_digits10) << value;
    output_ += stream.str();
}
void writer::write(std::string_view value) { json_escape_string(value, output_, mode_ == writer_mode::publication); }

namespace {
template<class Write> outcome<std::string> encode_with(Write write, writer_mode mode = writer_mode::compact) {
    try { writer output{mode}; write(output); return {std::move(output).finish(), {}}; }
    catch (const encode_failure& failure) { return {{}, failure.message}; }
}
template<class Value> outcome<std::string> encode_value(const Value& value) {
    return encode_with([&](writer& output) { output.write(value); });
}
} // namespace
outcome<std::string> encode_record(const void* value, void (*visit)(const void*, writer&)) {
    return encode_with([&](writer& output) { visit(value, output); });
}
outcome<std::string> encode_null() { return encode_value(nullptr); }
outcome<std::string> encode(std::int64_t value) { return encode_value(value); }
outcome<std::string> encode(double value) { return encode_value(value); }
outcome<std::string> encode(bool value) { return encode_value(value); }
outcome<std::string> encode(std::string_view value) { return encode_value(value); }
} // namespace scpp::detail::json
