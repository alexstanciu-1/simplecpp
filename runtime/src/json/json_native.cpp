// Parser/writer algorithms adapted from modules/json/json.cpp and scpp/json/writer.hpp
// at 2f39e536d. No boxed-family intermediate, public traversal or typed extraction.
#include "json_native.hpp"
#include "reader.hpp"
#include "number.hpp"
#include "boxed_inspection.hpp"
#include "source_key.hpp"
#include "../sequence/utf8_codepoints.hpp"
#include <charconv>
#include <cmath>
#include <cstdlib>
#include <iomanip>
#include <limits>
#include <locale>
#include <locale.h>
#include <sstream>
#include <unordered_set>
namespace scpp::detail::json {
namespace {
using reader_detail::json_parse_failure;
using reader_detail::fail_json_parse;
using reader_detail::is_ascii_digit;
// Preserve donor normalization: canonical unsigned decimal through UINT32_MAX.
// Wider spellings remain strings. Recognized but unrepresentable keys are errors.
template<class Value> void set_object_entry(Value& out, const std::string& key, Value value, std::size_t position) {
    const auto number = source_key_index(key);
    if (number >= 0) {
        if (number > packed_key::max_integer)
            fail_json_parse("numeric object key exceeds INT32_MAX", position, "key_limit");
        out.set(static_cast<std::int64_t>(number), std::move(value));
    } else out.set(key, std::move(value));
}
// One grammar; only construction/storage varies with the selected family.
template <typename Value>
class json_parser final : private reader_detail::json_reader {
private:
	[[nodiscard]] Value parse_number() {
		const std::size_t start = pos_;
		bool integer_token;
		const auto token = parse_number_token(&integer_token);
		if (integer_token) {
			std::int64_t value = 0;
			auto result = std::from_chars(token.data(), token.data() + token.size(), value);
			if (result.ec == std::errc{} && result.ptr == token.data() + token.size()) {
				return Value::integer(value);
			}
		}

		std::string number_text(token);
		char *end_ptr = nullptr;
		const double value = strtod_l(number_text.c_str(), &end_ptr, numeric_locale());
		if (end_ptr == nullptr || *end_ptr != '\0' || !std::isfinite(value)) {
			fail_json_parse("invalid numeric value", start);
		}
		return Value::floating(value);
	}

	[[nodiscard]] Value parse_array() {
		if (get() != '[') {
			fail_json_parse("expected '['", pos_);
		}
		auto out = Value::json_array();
		skip_whitespace();
		if (!at_end() && peek() == ']') {
			++pos_;
			return out;
		}
		while (true) {
			static_cast<void>(out.append(parse_value()));
			skip_whitespace();
			if (!at_end() && peek() == ',') {
				++pos_;
				skip_whitespace();
				continue;
			}
			if (!at_end() && peek() == ']') {
				++pos_;
				break;
			}
			fail_json_parse("expected ',' or ']'", pos_);
		}
		return out;
	}

	[[nodiscard]] Value parse_object() {
		if (get() != '{') {
			fail_json_parse("expected '{'", pos_);
		}
		auto out = Value::json_object();
		// Compare decoded JSON names, before any family-specific key normalization.
		std::unordered_set<std::string> names;
		skip_whitespace();
		if (!at_end() && peek() == '}') {
			++pos_;
			return out;
		}
		while (true) {
			skip_whitespace();
			if (peek() != '"') {
				fail_json_parse("expected string key", pos_);
			}
			const auto key_start = pos_;
			const auto key = parse_string();
			if (!names.insert(key).second) {
				fail_json_parse("duplicate object key " + std::string(input_.substr(key_start, pos_ - key_start)), key_start);
			}
			skip_whitespace();
			if (get() != ':') {
				fail_json_parse("expected ':'", pos_ - 1);
			}
			skip_whitespace();
			set_object_entry(out, key, parse_value(), key_start);
			skip_whitespace();
			if (!at_end() && peek() == ',') {
				++pos_;
				skip_whitespace();
				continue;
			}
			if (!at_end() && peek() == '}') {
				++pos_;
				break;
			}
			fail_json_parse("expected ',' or '}'", pos_);
		}
		return out;
	}

public:
	explicit json_parser(std::string_view json)
		: json_reader(json) {
	}

	[[nodiscard]] Value parse_value() {
		skip_whitespace();
		if (at_end()) {
			fail_json_parse("expected JSON value", pos_);
		}
		switch (peek()) {
			case 'n':
				expect_literal("null");
				return Value{};
			case 't':
				expect_literal("true");
				return Value::boolean(true);
			case 'f':
				expect_literal("false");
				return Value::boolean(false);
			case '"':
				return Value::string(parse_string());
			case '[':
				return parse_array();
			case '{':
				return parse_object();
			default:
				if (peek() == '-' || is_ascii_digit(peek())) {
					return parse_number();
				}
				fail_json_parse("unexpected character", pos_);
		}
	}

	[[nodiscard]] Value parse_document() {
		Value value = parse_value();
		skip_whitespace();
		if (!at_end()) {
			fail_json_parse("trailing non-whitespace after JSON value", pos_);
		}
		return value;
	}
};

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
void writer::indent() {
    output_.push_back('\n');
    output_.append(depth_ * 4, ' ');
}

template<class Value> void writer::table(const Value& value) {
    const auto& table = boxed_inspection::table(value);
    if (!active_.insert(&table).second) throw encode_failure{"json_encode: cyclic container is not supported"};
    struct guard {
        std::unordered_set<const void*>& active;
        const void* identity;
        ~guard() { active.erase(identity); }
    } path{active_, &table};
    const bool array = value.is_json_array() || (!value.is_json_object() && table.is_packed());
    const bool publication = mode_ == writer_mode::publication;
    output_.push_back(array ? '[' : '{');
    if (publication) ++depth_;
    bool first = true;
    table.visit_entries([&](std::uint32_t code, const Value& entry) {
        if (!first) output_.push_back(',');
        first = false;
        if (publication) indent();
        if (!array) {
            if (packed_key::is_string(code)) write(packed_string_pool::instance().resolve(code));
            else write(std::string_view{std::to_string(code)});
            output_ += publication ? ": " : ":";
        }
        write(entry);
    });
    if (publication) {
        --depth_;
        if (!first) indent();
    }
    output_.push_back(array ? ']' : '}');
}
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
template<boxed_family Family> void writer::write(const boxed_value<Family>& value) {
    using kind = typename boxed_value<Family>::kind;
    switch (value.type()) {
        case kind::null: write(nullptr); break;
        case kind::boolean: write(value.get_boolean()); break;
        case kind::integer: write(value.get_integer()); break;
        case kind::floating: write(value.get_floating()); break;
        case kind::string: write(std::string_view{value.get_string()}); break;
        case kind::tuple: throw encode_failure{"json_encode: tuple is unsupported"};
        case kind::container: table(value); break;
    }
}
template void writer::write(const mixed_value&);
template void writer::write(const dynamic_value&);

namespace {
template<class Write> outcome<std::string> encode_with(Write write, writer_mode mode = writer_mode::compact) {
    try { writer output{mode}; write(output); return {std::move(output).finish(), {}}; }
    catch (const encode_failure& failure) { return {{}, failure.message}; }
}
template<class Value> outcome<Value> decode_family(std::string_view input) {
    try { return {json_parser<Value>(input).parse_document(), {}}; }
    catch (const json_parse_failure& failure) {
        return {{}, "json error at byte " + std::to_string(failure.position) + ": " + failure.message};
    }
}
template<class Value> outcome<std::string> encode_value(const Value& value) {
    return encode_with([&](writer& output) { output.write(value); });
}
} // namespace
outcome<std::string> encode_record(const void* value, void (*visit)(const void*, writer&)) {
    return encode_with([&](writer& output) { visit(value, output); });
}
outcome<dynamic_value> decode(std::string_view input) { return decode_family<dynamic_value>(input); }
outcome<mixed_value> decode_mixed(std::string_view input) { return decode_family<mixed_value>(input); }
outcome<std::string> encode(const mixed_value& value) { return encode_value(value); }
outcome<std::string> encode_publication(const mixed_value& value) {
    return encode_with([&](writer& output) { output.write(value); }, writer_mode::publication);
}
outcome<std::string> encode(const dynamic_value& value) { return encode_value(value); }
outcome<std::string> encode_null() { return encode_value(nullptr); }
outcome<std::string> encode(std::int64_t value) { return encode_value(value); }
outcome<std::string> encode(double value) { return encode_value(value); }
outcome<std::string> encode(bool value) { return encode_value(value); }
outcome<std::string> encode(std::string_view value) { return encode_value(value); }
} // namespace scpp::detail::json
