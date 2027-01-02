<?php

declare(strict_types=1);

namespace Scpp\Api;

require_once __DIR__ . '/embedded_target.php';
require_once __DIR__ . '/../host/path.php';

$generator = dirname(__DIR__, 2) . '/tools/api_generator/php';
foreach (['input', 'publication', 'scalars', 'families', 'render', 'render_compiler', 'render_sequences', 'render_modules'] as $module) {
	require_once "$generator/$module.php";
}

try {
	requireThat(PHP_VERSION_ID >= 80500 && PHP_INT_SIZE === 8, 'The compiler requires 64-bit PHP 8.5 or later');
	$selection = array_slice($argv, 2);
	$embedded_target = null;
	if (count($selection) === 1 && str_starts_with($selection[0], '--embedded-target=')) {
		$embedded_target = substr(array_pop($selection), strlen('--embedded-target='));
	}
	$installed_async = end($selection) === '--cooperative-async';
	if ($installed_async) array_pop($selection);
	$profile = $selection[0] ?? '';
	$word_probe = $profile === '--profile=cooperative-word-v1';
	$cooperative_words = $word_probe || $installed_async;
	$boxed_packed_history = $profile === '--profile=private-boxed-packed-history-proof-v1';
	$boxed_materialized = $boxed_packed_history || $profile === '--profile=private-boxed-materialized-proof-v1';
	$boxed_json_probe = $boxed_materialized || $profile === '--profile=private-boxed-json-proof-v1';
	$boxed_text = $boxed_json_probe || $profile === '--profile=private-boxed-text-v3';
	$boxed_string_keys = $boxed_text || $profile === '--profile=private-boxed-string-keys-v2';
	$boxed_tables = $boxed_string_keys || $profile === '--profile=private-boxed-table-v1';
	$inline_boxes = $boxed_tables || $profile === '--profile=inline-boxed-scalars-v1';
	requireThat($argc >= 2 && count($selection) <= 1 && (!$selection || $inline_boxes || ($word_probe && !$installed_async))
		&& \scpp\compiler\Host_Path::is_absolute($argv[1]) && basename($argv[1]) === 'generated',
		'Usage: php publish.php /absolute/output/compiler/generated [--profile=cooperative-word-v1|--profile=inline-boxed-scalars-v1|--profile=private-boxed-table-v1|--profile=private-boxed-string-keys-v2|--profile=private-boxed-text-v3|--profile=private-boxed-json-proof-v1|--profile=private-boxed-materialized-proof-v1|--profile=private-boxed-packed-history-proof-v1] [--cooperative-async]');
	requireThat(!is_link($argv[1]) && (!is_dir($argv[1]) || is_file($argv[1] . '/fundamentals.json')
		|| count(scandir($argv[1])) === 2), 'Refusing to overwrite an unrelated generated catalog');
	$metadata = decode(readFile(__DIR__ . '/fundamental.json'), 'compiler fundamentals');
	$target_bytes = \scpp\compiler\Embedded_Target::bytes($embedded_target);
	$facts = json_decode($target_bytes, true, flags: JSON_THROW_ON_ERROR);
	// Kind order determines the bit positions used by ordinary preparation.
	$kinds = [];
	foreach (listValue(at($metadata, 'value_kinds')) as $row) {
		fields($row, ['name', 'category']);
		$name = textValue(at($row, 'name'));
		$category = textValue(at($row, 'category'));
		requireThat(preg_match('/^[a-z]+$/D', $name) === 1 && !isset($kinds[$name])
			&& in_array($category, ['scalar', 'collection'], true), 'Invalid or duplicate compiler value kind');
		$kinds[$name] = $category;
	}
	// The scalar carrier ABI already stores these as a presence word and
	// the qualified payload. No native header or implementation is linked.
	$policy = $metadata->split_carriers;
	fields($policy, ['split_payloads', 'homogeneous_coalescing', 'operand_participation', 'payload_writes', 'peer_equality', 'sentinels']);
	$carriers = $families = $sentinels = [];
	foreach (object($policy->sentinels) as $state => $mapping) {
		requireThat(in_array($state, ['true', 'false'], true), 'Invalid sentinel state');
		literals($mapping, ['literal' => $state . '_sentinel', 'factory' => 'from_' . $state]);
		$sentinels[$state] = object($mapping);
	}
	foreach (object($policy->split_payloads) as $family => $rows) {
		requireThat(isset(CARRIER_FAMILIES[$family]) && $family !== 'result', 'Invalid split carrier family');
		$families[$family] = CARRIER_FAMILIES[$family];
		$payloads = names($rows);
		$coalescing = names($policy->homogeneous_coalescing->$family ?? []);
		requireThat(!array_diff($coalescing, $payloads), 'Unknown homogeneous payload');
		foreach ($payloads as $payload) {
			$word = isset($metadata->types->$payload) ? $metadata->types->$payload->signed || $metadata->types->$payload->bits < 64
				: in_array($payload, ['bool_t', 'float64'], true);
			$sentinel_word = in_array($payload, ['int64', 'float64'], true)
				|| ($family === 'result_or_false' && in_array($payload, ['int32', 'uint8', 'uint32'], true));
			requireThat($word && ($family === 'nullable' || $sentinel_word), "Not a split carrier payload $payload");
			$carriers[] = $families[$family] + [
				'family' => $family, 'name' => $family . '_' . $payload, 'payload' => $payload, 'header' => '',
				'presence' => ['value' => 'has_value', 'true' => 'is_true'], 'payload_access' => 'value', 'instance_field' => $family === 'nullable',
				'lifecycle' => 'owned_copy_move_resets_source_to_default', 'extraction' => 'implicit_checked_one_layer_value_copy',
				'homogeneous_coalescing' => in_array($payload, $coalescing, true),
			];
		}
	}
	// A managed carrier retains its payload's storage and has a reserved state outside it.
	$nullable_storage = $facts['nullable_storage'];
	foreach ($nullable_storage as $slot => $layout) {
		if (($layout['kind'] ?? null) === 'reserved_owner') {
			fields((object) $layout, ['payload', 'kind', 'member', 'members', 'size', 'alignment', 'offset', 'counter_bits', 'shared_value', 'null']);
			// Null member policies use the resolved generic child. Fixed policies must match the lowered owner.
			$members = match ($slot) {
				'nullable_vector' => ['items' => null],
				'nullable_hash' => ['keys' => null, 'values' => null, 'hashes' => 'i64', 'buckets' => 'i64'],
				default => [],
			};
			requireThat($members !== [] && $layout['members'] === $members && $slot === 'nullable_' . $layout['payload']
				&& $layout['member'] === array_key_first($members) && $facts['char_bits'] === 8 && str_starts_with($facts['layout'], 'e-')
				&& $layout['alignment'] === $facts['pointer_bytes'] && $layout['size'] === count($members) * ($layout['alignment'] + 8)
				&& $layout['offset'] === 0 && $layout['counter_bits'] === 32 && $layout['null'] === [null, 1, 0]
				&& is_bool($layout['shared_value'] ?? false),
				"Invalid reserved nullable layout $slot");
			continue;
		}
		$keys = ['payload', 'kind', 'size', 'alignment', 'offset', 'null'];
		requireThat(is_array($layout) && !array_diff($keys, array_keys($layout)), "Incomplete nullable layout $slot");
		fields((object) $layout, $keys);
		$text = $facts['text'];
		// The canonical wide owner fills the final word with capacity on the heap,
		// whose signed range leaves its high bit clear. Inline counts occupy seven bits.
		requireThat($slot === 'nullable_string' && $layout['payload'] === 'string'
			&& $layout['kind'] === 'reserved_byte' && $facts['char_bits'] === 8 && str_starts_with($facts['layout'], 'e-')
			&& $text['counter_bits'] === 64 && $layout['alignment'] === $facts['pointer_bytes']
			&& $layout['size'] === 3 * $layout['alignment'] && $layout['offset'] === $layout['size'] - 1
			&& $text['inline'] === $layout['offset'] && is_int($layout['null'])
			&& $layout['null'] > (128 | $text['inline']) && $layout['null'] <= 255,
			"Invalid reserved nullable layout $slot");
		$families['nullable'] = CARRIER_FAMILIES['nullable'];
		$carriers[] = $families['nullable'] + [
			'family' => 'nullable', 'name' => $slot, 'payload' => $layout['payload'], 'header' => '',
			'presence' => ['value' => 'has_value', 'true' => 'is_true'], 'payload_access' => 'value', 'instance_field' => true,
			'lifecycle' => 'owned_copy_move_resets_source_to_default', 'extraction' => 'implicit_checked_one_layer_value_copy',
			'homogeneous_coalescing' => true,
		];
	}
	// The second reserved state shares the verified text geometry, with a different carrier identity.
	$bool_text = json_decode(file_get_contents(__DIR__ . '/reserved-text-sentinel.json'), true, flags: JSON_THROW_ON_ERROR);
	$expected_text_shape = array_diff_key($nullable_storage['nullable_string'] ?? [], ['null'=>true]);
	requireThat($expected_text_shape !== [] && $bool_text === $expected_text_shape + ['false'=>255, 'true'=>254]
		&& $bool_text['true'] > (128 | $facts['text']['inline']),
		'Invalid reserved string boolean sentinel layout');
	$nullable_storage['ir_bool_text'] = $bool_text;
	// Authored results use the tagged return contract, separate from split carriers.
	$families['result'] = CARRIER_FAMILIES['result'];
	$carriers[] = $families['result'] + [
		'family' => 'result', 'name' => 'result_string', 'payload' => 'string', 'header' => '',
		'presence' => ['value' => 'has_value'], 'payload_access' => 'value', 'instance_field' => false,
		'lifecycle' => 'owned_copy_move_resets_source_to_default', 'extraction' => 'implicit_checked_one_layer_value_copy',
		'homogeneous_coalescing' => true, 'checked_payload_operators' => true,
	];
	if ($boxed_json_probe) foreach (['mixed', 'dynamic'] as $family) $carriers[] = $families['result'] + [
		'family' => 'result', 'name' => "result_$family", 'payload' => $family, 'header' => '',
		'presence' => ['value' => 'has_value'], 'payload_access' => 'value', 'instance_field' => false,
		'lifecycle' => 'owned_copy_move_resets_source_to_default', 'extraction' => 'implicit_checked_one_layer_value_copy',
	];
	// Only active arithmetic providers whose full domain fits the tagged payload word qualify.
	$checked = [];
	if (in_array('authored-result-int', $facts['services'], true)) {
		foreach (array_keys(object($metadata->compiler->value_types)) as $payload) {
			$scalar = $metadata->types->$payload ?? null;
			if ($scalar === null) continue;
			$target = $facts['fixed_integers'][$payload] ?? null;
			requireThat($target !== null && $scalar->signed === $target['signed']
				&& $scalar->bits === $target['digits'] + (int)$scalar->signed, "Invalid integer result payload $payload");
			if ($target['digits'] <= 63) $checked[] = $payload;
		}
	}
	foreach (['bool'=>'bool_t', 'float'=>'float64'] as $name => $payload) {
		if (in_array("authored-result-$name", $facts['services'], true)) $checked[] = $payload;
	}
	$word_results = [];
	foreach ($checked as $payload) {
		$service = array_search($payload, (array)$metadata->source_types, true) ?: $payload;
		$word_results["result_$payload"] = ['payload' => $payload, 'service' => "authored-result-$service"];
		$carriers[] = $families['result'] + [
			'family' => 'result', 'name' => "result_$payload", 'payload' => $payload, 'header' => '',
			'presence' => ['value' => 'has_value'], 'payload_access' => 'value', 'instance_field' => false,
			'lifecycle' => 'owned_copy_move_resets_source_to_default', 'extraction' => 'implicit_checked_one_layer_value_copy',
			'checked_payload_operators' => true,
		];
	}
	if (in_array('entry-environment', $facts['services'], true)) {
		$families['result_or_false'] = CARRIER_FAMILIES['result_or_false'];
		$carriers[] = $families['result_or_false'] + [
			'family' => 'result_or_false', 'name' => 'result_or_false_string', 'payload' => 'string', 'header' => '',
			'presence' => ['value' => 'has_value'], 'payload_access' => 'value', 'instance_field' => false,
			'lifecycle' => 'owned_copy_move_resets_source_to_default',
			'extraction' => 'implicit_checked_one_layer_value_copy', 'homogeneous_coalescing' => true,
		];
	}
	$builder = $facts['text']['builder'];
	requireThat($builder['storage'] === [
		'size' => 24, 'alignment' => 8, 'inert_default' => true, 'fallible_default' => false, 'fallible_copy' => true,
	], 'Invalid canonical text builder storage');
	$parts_builder = $facts['text']['parts_builder'];
	requireThat($parts_builder['storage'] === [
		'size' => 32, 'alignment' => 8, 'inert_default' => true, 'fallible_default' => false, 'fallible_copy' => true,
	], 'Invalid canonical parts builder storage');
	$authored_results = [];
	foreach ([
		'result<nullable<int64>>' => 'authored-result-nullable-int',
		'result<nullable<uint8>>' => 'authored-result-nullable-int',
		'result<nullable<bool_t>>' => 'authored-result-nullable-bool',
		'result<nullable<float64>>' => 'authored-result-nullable-float',
		'result<nullable<string>>' => 'authored-result-nullable-string',
		'result<vector<string>>' => 'authored-result-vector-string',
		'result_or_false<vector<string>>' => 'authored-sentinel-vector-string',
		'result_or_bool<vector<string>>' => 'authored-sentinel-vector-string',
		'result_or_bool<nullable<int64>>' => 'authored-result-or-bool-nullable-int',
		'result_or_false<nullable<int64>>' => 'authored-result-or-bool-nullable-int',
		'result_or_bool<nullable<string>>' => 'authored-result-or-bool-nullable-string',
	] as $family => $service) {
		if (in_array($service, $facts['services'], true)) $authored_results[$family] = $service;
	}
	// The scalar text protocol needs no separate service.
	$authored_results['result_or_bool<string>'] = '';
	// The same aggregate sentinel convention encloses a qualified managed hash.
	if (isset($authored_results['result_or_false<vector<string>>']) && isset($nullable_storage['nullable_hash'])) {
		$authored_results['result_or_false<hash<string,string>>'] = 'authored-sentinel-hash-string';
		$authored_results['result_or_false<hash<string,int64>>'] = 'authored-sentinel-hash-int-string';
	}
	if (isset($authored_results['result_or_false<vector<string>>']) && isset($nullable_storage['nullable_vector'])) {
		$authored_results['result_or_false<vector<vector<string>>>'] = 'authored-sentinel-vector-string-rows';
		$authored_results['result_or_false<vector<regex_offset_capture>>'] = 'authored-sentinel-vector-regex-offset';
	}
	if (isset($authored_results['result_or_false<vector<vector<string>>>'], $authored_results['result_or_false<hash<string,string>>'])) {
		$authored_results['result_or_false<vector<hash<string,string>>>'] = 'authored-sentinel-vector-named-rows';
	}
	$text_bindings = $facts['text']['binding'];
	$canonical_string = in_array('canonical-string', $facts['services'], true);
	if ($canonical_string && isset($text_bindings['string_functions']['str_pad']['adapters']['php'])) {
		$constants = fields(at($metadata->string, 'php_integer_constants'), ['STR_PAD_LEFT', 'STR_PAD_RIGHT', 'STR_PAD_BOTH']);
		requireThat(count($constants) === 3 && array_all($constants, static fn($value): bool => is_int($value)),
			'Invalid PHP string padding constants');
		$text_bindings['php_integer_constants'] = $constants;
	}
	$key_policies = $text_bindings['key_policies'];
	$unsigned_word = $facts['fixed_integers']['uint64'];
	if ($unsigned_word['digits'] === 64 && !$unsigned_word['signed']) $key_policies['uint64'] = 'word';
	$files = renderCompiler($metadata, $facts, kinds: $kinds, intrinsics: [
		'cooperative_word_frames' => $cooperative_words,
		'authored_string_cardinality' => $canonical_string,
		'authored_aggregate_results' => $authored_results,
		'word_results' => $word_results,
		'authored_enum_results' => in_array('authored-result-enum', $facts['services'], true),
		'authored_result_diagnostics' => true,
		'authored_record_results' => in_array('authored-result-record', $facts['services'], true),
		'authored_compact_record_sentinels' => in_array('authored-sentinel-compact-record', $facts['services'], true),
		'authored_nullable_record_sentinels' => in_array('authored-sentinel-nullable-record', $facts['services'], true),
		'authored_false_inline_records' => in_array('authored-false-inline-record', $facts['services'], true),
		'authored_scalar_vector_reset' => in_array('default-reset-scalar-vector', $facts['services'], true),
		'authored_scalar_hash_reset' => in_array('default-reset-scalar-hash', $facts['services'], true),
		'authored_text_record_reset' => in_array('default-reset-authored-text-record', $facts['services'], true),
		'authored_shared_collection_reset' => in_array('default-reset-authored-shared-collection', $facts['services'], true),
		'authored_composed_collection_reset' => in_array('default-reset-authored-composed-collection', $facts['services'], true),
		'collection_transforms' => in_array('typed-collection-membership', $facts['services'], true)
			? ['in_array', 'array_filter', 'collection_filter', 'sequence_filter', 'keyed_filter',
				'array_map', 'collection_map', 'sequence_map', 'keyed_map'] : [],
		'authored_owner_results' => in_array('authored-result-owner', $facts['services'], true),
		'authored_unique_results' => in_array('authored-unique-results', $facts['services'], true),
		'cli_helpers' => $facts['cli_helpers'], 'carriers' => $carriers, 'carrier_families' => $families, 'carrier_sentinels' => $sentinels,
		'nullable_storage' => $nullable_storage, 'inline_boxed_scalars' => $inline_boxes ? $facts['inline_boxed_scalars'] : null,
		'private_boxed_materialized' => $boxed_materialized,
		'private_boxed_packed_history' => $boxed_packed_history,
		'private_boxed_tables' => $boxed_tables, 'private_boxed_string_keys' => $boxed_string_keys, 'private_boxed_text' => $boxed_text, 'private_boxed_json_probe' => $boxed_json_probe,
		'numeric_word_fingerprint' => in_array('numeric-word-fingerprint', $facts['services'], true),
		'key_policies' => $key_policies,
		'text_builders' => [
			'text_builder' => ['header' => '', 'operations' => $builder['operations']],
			'string_parts_builder' => ['header' => '', 'operations' => $parts_builder['operations']],
		],
		'native_storage' => ['text_builder' => $builder['storage'], 'string_parts_builder' => $parts_builder['storage']],
		'copyable' => ['text_builder' => true, 'string_parts_builder' => true],
	] + $text_bindings);
	$stamp = [
		'catalog' => hash_file('sha256', __DIR__ . '/fundamental.json'),
		'roles' => hash_file('sha256', __DIR__ . '/../types/sdk_roles.json'),
		'target' => hash('sha256', $target_bytes),
	];
	if ($embedded_target === null && ($receipt = \scpp\compiler\Sdk_Target::fingerprint()) !== null) {
		$stamp['sdk_target'] = $receipt;
	}
	if ($cooperative_words) {
		$stamp['profile'] = 'cooperative-word-v1';
	}
	$stamp['registry'] = hash('sha256', $files['types/registry.php']);
	if ($inline_boxes) {
		$stamp['inline_boxed_scalars'] = hash('sha256', $files['types/boxed.php'] . $files['types/registry.php']);
	}
	if ($embedded_target !== null) $files['target.json'] = $target_bytes;
	$files['fundamentals.json'] = json_encode($stamp, JSON_THROW_ON_ERROR);
	publish($files, $argv[1], false, ['php', 'json']);
} catch (\Throwable $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
