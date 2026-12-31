<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Both C++ emitters instantiate the same native storage policy over their own payload layout. */
final class Native_Record_Table
{
	/** Trivial entries use record_bytes. Text rows have a native entry with the row's C++ lifetime. */
	public static function generic_arguments(table_provider $table): string
	{
		$text = $table->kind === 'hash_record_string';
		$key = $text ? 'scpp::string' : 'int64_t';
		$row = $table->row;
		if ($table->bytes) {
			$storage = $text ? 'scpp_ir::string_record_hash' : 'scpp_ir::record_hash';
			return "$storage, $key, $row, true, $key, $row, true";
		}
		$policy = $text ? 'string_identity' : 'integer_identity';
		return "scpp_ir::application_hash<$key, $row, scpp_ir::$policy>, $key, $row, true";
	}

	/** Observer tables need the common storage implementation without native vector or hash aliases. */
	public static function header(bool $aliases = true): string
	{
		return file_get_contents(__DIR__ . '/application_hash_core.hpp')
			. ($aliases ? file_get_contents(__DIR__ . '/application_hash.hpp') : '');
	}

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
