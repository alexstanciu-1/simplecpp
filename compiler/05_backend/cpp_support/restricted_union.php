<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Publish the same overlapping native layout for C++ emission and LLVM's C++ adapters. */
final class Cpp_Restricted_Union
{
	/** Emit the active tag, overlapping payload storage and a check of the resulting native size. */
	public static function declaration(lowered_layout $layout, callable $cpp_type): string
	{
		$text = "struct $layout->name {\n    int64_t scpp_union_active;\n    union {\n"
			. "        uint64_t scpp_union_payload[{$layout->union_words}];\n";
		foreach ($layout->fields as $field => $kind) {
			if ($field === lowered_layout::UNION_ACTIVE) continue;
			$text .= str_starts_with($kind, 'bytes_')
				? "        unsigned char f_$field" . '[' . substr($kind, 6) . "];\n"
				: "        " . $cpp_type($kind) . " f_$field;\n";
		}
		return $text . "    };\n};\n"
			. "static_assert(sizeof($layout->name) == (1 + $layout->union_words) * sizeof(uint64_t));\n";
	}
}
