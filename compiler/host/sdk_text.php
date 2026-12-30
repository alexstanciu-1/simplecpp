<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Ordered public header sets for scalar text and optional boxed publication. */
final class Sdk_Text
{
	public const array CLI_HEADERS = ['scpp/cli/argument_count.hpp', 'scpp/cli/environment.hpp'];
	public const array BOXED_HEADERS = [
		'scpp/boxed.hpp', 'scpp/boxed_key.hpp', 'scpp/boxed_kind.hpp', 'scpp/mixed.hpp', 'scpp/dynamic.hpp',
		'scpp/php/number_format_dynamic.hpp', 'scpp/php/number_format_mixed.hpp', 'scpp/decoder.hpp', 'scpp/cli/mixed_arguments.hpp',
		'scpp/php/http_build_query.hpp', 'scpp/php/parse_str.hpp',
	];
	public const array COLLECTION_ALGORITHMS = [
		'scpp/collection_map.hpp', 'scpp/collection_filter.hpp', 'scpp/collection_scan.hpp',
	];
	public const array HEADERS = [
		'scpp/php/string.hpp', 'scpp/php/strpos.hpp', 'scpp/php/parse_decimal_int64.hpp',
		'scpp/cpp/string.hpp', 'scpp/js/string.hpp',
		'scpp/to_string.hpp', 'scpp/numeric/to_string.hpp',
		'scpp/value_error.hpp',
		'scpp/str/find.hpp', 'scpp/str/search_policy.hpp', 'scpp/str/starts_with.hpp',
		'scpp/str/string_byte_len.hpp', 'scpp/str/string_byte_at.hpp', 'scpp/str/string_byte_find.hpp',
		'scpp/str/string_byte_find_if.hpp', 'scpp/str/string_byte_slice_equals.hpp',
		'scpp/str/string_utf8_is_valid.hpp', 'scpp/str/string_utf8_codepoint_at.hpp',
		'scpp/str/string_utf8_codepoint_count.hpp', 'scpp/str/string_utf8_slice_codepoints.hpp',
		'scpp/str/hash_string.hpp', 'scpp/str/content_sha256.hpp',
		'scpp/detail/builder_storage.hpp', 'scpp/str/text_builder.hpp', 'scpp/str/string_parts_builder.hpp',
	];
}
