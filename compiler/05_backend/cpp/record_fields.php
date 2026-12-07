<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Both nominal and projected decoders classify fields before consuming their values. */
final class Record_Field_Loop
{
	/** @param string[] $lookup @param string[] $cases @return string[] */
	public static function emit(array $lookup /** list<string> */, array $cases /** list<string> */): array /** list<string> */
	{
		$lines = [];
		$mask = '{}';
		if ($lookup !== []) {
			$words = intdiv(count($lookup) + 63, 64);
			$lines[] = "std::uint64_t seen_fields[$words]{};";
			$mask = 'seen_fields';
		}
		$key = $lookup === [] ? 'std::string_view' : 'std::string_view key';
		return [...$lines, "constexpr auto lookup = []($key) {", ...$lookup,
			'    return ::scpp::Decoder::unknown_field;', '};', 'd.begin_object();',
			"for (int field; (field = d.next_record_field(lookup, $mask)) != ::scpp::Decoder::end_fields;) {",
			'    switch (field) {', ...$cases, '    default: d.reject("unknown field");', '    }', '}'];
	}
}
