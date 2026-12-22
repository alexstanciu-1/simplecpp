// Parser/writer algorithms adapted from modules/json/json.cpp and scpp/json/writer.hpp
// at 2f39e536d. No boxed-family intermediate, public traversal or typed extraction.
#include "json_native.hpp"
#include "json_scalar_writer.inc"
#include "number.hpp"
#include "boxed_inspection.hpp"
#include "source_key.hpp"
#include <charconv>
#include <cmath>
#include <cstdlib>
#include <limits>
#include <locale>
#include <locale.h>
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
template<class Value> outcome<Value> decode_family(std::string_view input) {
    try { return {json_parser<Value>(input).parse_document(), {}}; }
    catch (const json_parse_failure& failure) {
        return {{}, "json error at byte " + std::to_string(failure.position) + ": " + failure.message};
    }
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
} // namespace scpp::detail::json
