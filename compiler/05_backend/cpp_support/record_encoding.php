<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Native record codec names and ordered sequence traversal used by C++ value bindings. */
final class Cpp_Record_Encoding
{
	public static function method(record_type_definition $record): string
	{
		if ($record->declaration->short_name === 'encode') return 'scpp_escape_encode';
		for ($parent = $record; $parent !== null; $parent = $parent->base()) {
			if (isset($parent->declaration->fields['encode'])) return 'scpp_escape_encode';
		}
		return 'encode';
	}

	/** Visit an ordered struct slot synchronously. External encoders retain value-read semantics unless they guarantee a stable source. */
	public static function vector_walk(native_sequence_reader_type $vector, string $source): string
	{
		$count = $vector->lower_cpp_cardinality(collection_cardinality::count, $source);
		$read = $vector->lower_cpp_element_read($source, 'i');
		$method = self::method($vector->collection_element());
		$visit = "($read).$method(out);";
		if ($vector instanceof native_sequence_slot_type) {
			$slot = $vector->lower_cpp_element_slot($source, 'i');
			$visit = "if (out.stable_record_elements()) $slot.$method(out);\n        else $visit";
		}
		return "out.sequence($count);\n    for (::scpp::int64 i = 0, count = $count; i < count; ++i) {\n"
			. "        $visit\n    }\n    out.end_array();";
	}
}
