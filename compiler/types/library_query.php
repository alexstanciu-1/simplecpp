<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Published PHP query overloads are supplied by one selected collection generation. */
final class Library_Query
{
	public const string MODULE = 'runtime-query';
	public const string FLOAT_FORMAT = 'r2.format_query_binary64';

	private const array TYPED = [
		'query_floats' => 'vector<float64>',
		'query_bools' => 'vector<bool_t>',
		'query_ints' => 'vector<int64>',
		'query_strings' => 'vector<string>',
		'query_text_by_int' => 'hash<string,int64>',
		'query_text_by_text' => 'hash<string,string>',
		'query_int_by_int' => 'hash<int64,int64>',
		'query_int_by_text' => 'hash<int64,string>',
		'query_byte_by_int' => 'hash<uint8,int64>',
	];

	public static function float_slot(?string $module, string $key, int $slot, bool $runtime_2): bool
	{
		return $runtime_2 && $module === self::MODULE && $slot === 0
			&& in_array($key, ['fields\\query_floats', 'fields\\query_floats_prefix',
				'fields\\query_floats_separator', 'fields\\query_floats_mode'], true);
	}

	/** @return array{runtime_archive_collection_overloads,array<string,array{runtime_function,array<int,library_function>}>} */
	public static function bind(library_package $package): array
	{
		$invalid = new \RuntimeException('Incompatible Runtime 2 query exports');
		$services = $package->services ?? [];
		$boxed = inline_box_type_definition::has_private_packed_history();
		$shapes = self::TYPED + ($boxed ? ['query_mixed'=>'mixed'] : []);
		if ($package->records || !isset($package->providers['collections']) || array_diff(['canonical-string', self::FLOAT_FORMAT], $services)
			|| count($package->exports) !== count($shapes) * 4 || ($boxed && !in_array(library_value::BOXED_SERVICE, $services, true))) throw $invalid;
		$text = type_string::instance();
		$variants = $exports = [];
		foreach ($shapes as $name => $identity) {
			$mixed = $identity === 'mixed';
			$input = $mixed ? type_mixed::instance() : (library_collection::for_identity($identity) ?? throw $invalid);
			$parameters = [$input, $text, type_nullable_string::instance(), type_int64::instance()];
			$symbol = "query.$name";
			$source = new runtime_function('http_build_query', $parameters, $text, $symbol, '',
				required_parameters: 1, const_reference_mask: 7, synchronous_reader: true);
			$targets = [];
			foreach ([1=>'', 2=>'_prefix', 3=>'_separator', 4=>'_mode'] as $arity => $suffix) {
				$target = $package->exports['func:fields\\' . $name . $suffix] ?? null;
				if (!$target instanceof library_function || $target->parameters !== array_slice($parameters, 0, $arity)
					|| $target->return_type_def() !== $text) throw $invalid;
				foreach ($target->parameters as $slot => $_) {
					if ($target->is_reference($slot) || $target->is_const_reference($slot) !== ($slot < 3 && (!$mixed || $slot !== 0))) throw $invalid;
				}
				$targets[$arity] = $target;
				$variants[$arity][$identity] = $source;
			}
			$exports[$symbol] = [$source, $targets];
		}
		return [new runtime_archive_collection_overloads($variants, 0, list_context: $boxed ? type_mixed::instance() : null), $exports];
	}
}
