<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Both C++ emitters instantiate the same native storage policy over their own payload layout. */
final class Native_Record_Table
{
	/** @param array<string,lowered_layout> $layouts */
	public static function storage(lowered_record_table $table, array $layouts, string $drop): string
	{
		$string = $table->kind === builtin_drop::hash_record_string;
		$key = $string ? 'scpp::string' : 'int64_t';
		$policy = $string ? 'string_identity' : 'integer_identity';
		return "scpp_ir::application_hash<$key, " . self::value($table, $layouts, $drop) . ", scpp_ir::$policy>";
	}

	/** @param array<string,lowered_layout> $layouts */
	public static function value(lowered_record_table $table, array $layouts, string $drop): string
	{
		if ($table->optional) return "scpp_ir::stored_optional<$table->element, $drop>";
		if (!$table->shared_fields && !$table->authored_drop) return $table->element;
		$args = [$table->element, $drop];
		foreach ($table->shared_fields as $path) {
			$type = $table->element;
			$members = [];
			foreach ($path as $field) {
				$members[] = "&$type::f_$field";
				$type = $layouts[$type]->fields[$field];
			}
			$args[] = 'scpp_ir::member_path<' . implode(', ', $members) . '>{}';
		}
		return 'scpp_ir::stored_record<' . implode(', ', $args) . '>';
	}
}
