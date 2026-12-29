<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Canonical slots and archive roles for the typed PHP fixed-order match helpers. */
final class Library_Regex_Fixed_Order
{
	public const string SET = 'preg_match_all_set_order';
	public const string PATTERN = 'preg_match_all_pattern_order';

	/** Outputs in set order and pattern order. */
	private const array OUTPUTS = [
		'numbered'=>['vector<vector<string>>', 'vector<vector<string>>'],
		'named'=>['vector<hash<string,string>>', 'hash<vector<string>,string>'],
		'offset_numbered'=>[Library_Regex_Offset::NUMBERED_MATRIX, Library_Regex_Offset::NUMBERED_MATRIX],
		'offset_named'=>[Library_Regex_Offset::NAMED_ROWS, Library_Regex_Offset::NAMED_COLUMNS],
		'nullable_numbered'=>[library_collection::NULLABLE_NUMBERED_MATRIX, library_collection::NULLABLE_NUMBERED_MATRIX],
		'nullable_named'=>[library_collection::NULLABLE_NAMED_ROWS, library_collection::NULLABLE_NAMED_COLUMNS],
		'nullable_offset_numbered'=>[Library_Regex_Offset::NULLABLE_NUMBERED_MATRIX, Library_Regex_Offset::NULLABLE_NUMBERED_MATRIX],
		'nullable_offset_named'=>[Library_Regex_Offset::NULLABLE_NAMED_ROWS, Library_Regex_Offset::NULLABLE_NAMED_COLUMNS],
	];

	/** @return array<string,array{string,string,string}> Public name, archive operation and writable collection. */
	public static function routes(): array
	{
		static $routes = null;
		if ($routes !== null) return $routes;
		$routes = [];
		foreach ([self::SET, self::PATTERN] as $index => $public) {
			$order = $index === 0 ? 'set' : 'pattern';
			foreach (self::OUTPUTS as $variant => $outputs) {
				$role = $variant === 'numbered' ? $public : $public . '_' . $variant;
				$routes[$role] = [$public, 'preg_fixed_' . $order . '_' . $variant, $outputs[$index]];
			}
		}
		return $routes;
	}

	public static function role(string $public, string $identity): ?string
	{
		if ($public !== self::SET && $public !== self::PATTERN) return null;
		foreach (self::routes() as $role => [$name, , $output]) {
			if ($name === $public && $output === $identity) return $role;
		}
		return null;
	}

	/** Resolve the fixed-order export to the exact collection type of its writable output. */
	public static function writable_slot(string $key): ?string
	{
		if (!str_starts_with($key, 'regex\\preg_fixed_')) return null;
		foreach (self::routes() as [, $operation, $output]) {
			$base = 'regex\\' . $operation;
			if ($key === $base || $key === $base . '_from') return $output;
		}
		return null;
	}
}
