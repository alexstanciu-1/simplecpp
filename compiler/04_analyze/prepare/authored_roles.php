<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Trusted language roles select ordinary exports without defining their signatures. */
final class Authored_Roles
{
	/** @return array<string,list<string>> */
	public static function catalog(string $profile = 'builders-v5'): array
	{
		static $roles;
		if (isset($roles[$profile])) return $roles[$profile];
		$groups = json_decode(file_get_contents(__DIR__ . '/../../types/sdk_roles.json'), true, flags: JSON_THROW_ON_ERROR);
		$base = $groups['managed-v1'];
		if (!runtime_functions::resolve('php:func:fputcsv')) unset($base['php:func:fputcsv']);
		return $roles[$profile] = match ($profile) {
			'managed-v1' => $base,
			'ordinary-v2' => $base + $groups['ordinary-v2'],
			'collections-v3' => $base + $groups['ordinary-v2'] + $groups['collections-v3'],
			'builders-v5' => self::catalog('numeric-v4') + $groups['builders-v5'] + self::builders(),
			'numeric-v4' => self::catalog('collections-v3') + $groups['numeric-v4'],
			default => throw new \RuntimeException('Unknown SDK role profile'),
		};
	}

	/** @return array<string,list<string>> */
	private static function builders(): array
	{
		$roles = [];
		foreach (type_registry::BUILDER_OPERATIONS as $type => $operations) {
			foreach ($operations as $operation) {
				$name = $type . '_' . $operation;
				$roles['general:func:' . $name] = [$name];
			}
		}
		return $roles;
	}

	/** Select the installed ordinary exports for the admitted JSON source roles.
	 * @return list<array{runtime_function,library_function}>
	 */
	public static function runtime_json(library_package $package): array
	{
		$roles = json_decode(file_get_contents(__DIR__ . '/../../types/sdk_roles.json'), true, flags: JSON_THROW_ON_ERROR);
		$exports = $roles['runtime-2-json-scalars']['php:func:json_encode'];
		$decode = $roles['runtime-2-json-boxed'];
		$boxed_encode = $roles['runtime-2-json-boxed-encoders'];
		$publication = $package->exports['func:json_boxed_mixed\\encode_publication'] ?? null;
		$count = count($package->exports) - (int)($publication !== null);
		if ($count === count($exports) + count($decode) + count($boxed_encode)) $exports += $boxed_encode;
		$result = type_registry::specialize('result', type_string::instance());
		$invalid = new \RuntimeException('Incompatible Runtime 2 JSON scalar exports');
		$invalid_boxed = new \RuntimeException('Incompatible Runtime 2 JSON boxed exports');
		$services = $package->services ?? [];
		$boxed = $count !== count($exports);
		if ($package->records || $result === null || array_diff(['authored-result-string', 'canonical-string'], $services)) throw $invalid;
		if ($boxed && (!library_value::boxed_result_archive(true) || $count !== count($exports) + count($decode)
			|| array_diff([library_value::BOXED_SERVICE, library_value::DYNAMIC_RESULT_SERVICE, library_value::MIXED_RESULT_SERVICE, 'boxed-json-proof'], $services))) {
			throw $invalid_boxed;
		}
		$bindings = [];
		foreach ($exports as $identity => $name) {
			$value = library_value::from($identity);
			$type = $value->canonical();
			$readonly = !$value->admits(passing_mode::value);
			$export = $package->exports['func:' . $name] ?? null;
			if (!($export instanceof library_function) || $export->parameters !== [$type] || $export->is_reference(0)
				|| $export->is_const_reference(0) !== $readonly || $export->return_type_def() !== $result) throw $invalid;
			$source = new runtime_function('json_encode', [$type], $result, $export->symbol, '',
				const_reference_mask: (int)$readonly, required_module: 'runtime-json', php_exact_inputs: 1, synchronous_reader: true);
			$bindings[] = [$source, $export];
		}
		if ($publication !== null) {
			$mixed = type_registry::resolve('mixed');
			if (!$boxed || !$publication instanceof library_function || $publication->parameters !== [$mixed]
				|| $publication->parameter_names !== ['value'] || $publication->is_reference(0)
				|| $publication->is_const_reference(0) || $publication->return_type_def() !== $result
				|| !in_array(Runtime_Requirements::JSON_PUBLICATION_FLOAT, $services, true)) throw $invalid_boxed;
			$source = new runtime_function('json_encode_publication', [$mixed], $result, $publication->symbol, '',
				required_module: 'runtime-json', php_exact_inputs: 1, synchronous_reader: true);
			$bindings[] = [$source, $publication];
		}
		if ($boxed) foreach ($decode as $name => [$symbol, $identity]) {
			$export = $package->exports['func:' . $symbol] ?? null;
			$text = type_string::instance();
			$result = library_value::from($identity)->canonical();
			if (!$export instanceof library_function || $export->parameters !== [$text] || $export->is_reference(0)
				|| !$export->is_const_reference(0) || $export->return_type_def() !== $result) {
				throw $invalid_boxed;
			}
			$source = new runtime_function($name, [$text], $result, $export->symbol, '',
				const_reference_mask: 1, required_module: 'runtime-json', exact_arguments: true, synchronous_reader: true);
			$bindings[] = [$source, $export];
		}
		return $bindings;
	}

	/**
	 * Verify the ordinary exports behind the published pull reader methods.
	 * @return array{array<string,array{runtime_function,library_function}>,?library_function,?library_function,?library_function,?library_function,array<string,library_function>} Reader bindings, optional cursor and tree exports, owner support and checked steps.
	 */
	public static function runtime_json_pull_reader(library_package $package): array
	{
		$module = 'runtime-json-reader';
		$invalid = new \RuntimeException('Incompatible Runtime 2 JSON pull reader exports');
		$reader = Library_Opaque_Record::installed_type('json_pull_reader', $package->nominal_headers);
		$records = ['json_pull_reader'=>['storage'=>Library_Opaque_Record::STORAGE]];
		$cursor = $tree = $text_tree = $owners = null;
		$stage = Library_Inline_Record::JSON_CURSOR_STAGE;
		if (isset($package->exports['func:json_reader_decode_fields'])) {
			$records[$stage] = Library_Inline_Record::JSON_STAGE_HEADER;
			$result = ($package->nominal_headers[$stage] ?? throw $invalid)->declaration_nodes[0]->definition->record_result();
			$texts = library_collection::for_identity('vector<string>');
			$words = library_collection::for_identity('vector<int64>');
			if (!isset($package->providers['collections'])) throw $invalid;
			$cursor = self::verified_export($package, 'json_reader_decode_fields', [$reader, $texts, $texts, $words],
				['reader', 'names', 'defaults', 'schema'], $result, 15, $invalid);
			if (isset($package->exports['func:json_reader_decode_tree'])) {
				$tree = self::verified_export($package, 'json_reader_decode_tree', [$reader, $texts, $texts, $words],
					['reader', 'names', 'defaults', 'schema'], $result, 15, $invalid);
				$text_tree = self::verified_export($package, 'json_reader_decode_text_tree',
					[type_string::instance(), $texts, $texts, $words], ['input', 'names', 'defaults', 'schema'], $result, 15, $invalid);
				if (isset($package->exports['func:json_reader_tree_accepts_owners'])) {
					$owners = self::verified_export($package, 'json_reader_tree_accepts_owners', [], [], type_bool::instance(), 0, $invalid);
				}
			}
		}
		if ($reader === null || $package->records !== $records) throw $invalid;
		$text = type_string::instance();
		$text_result = type_registry::specialize('result', $text);
		$bool_result = type_registry::specialize('result', type_bool::instance());
		$word = type_int64::instance();
		$word_result = type_registry::specialize('result', $word);
		$create = self::verified_export($package, 'json_pull_reader_create', [], [], $reader, 0, $invalid);
		$bindings = ['json_pull_reader_create'=>[
			new runtime_function('json_pull_reader_create', [], $reader, $create->symbol, '', required_module: $module), $create,
		]];
		$roles = [
			'start'=>[[$text, $text, $word], ['text', 'file', 'limit'], $bool_result, 7],
			'kind'=>[[], [], $text_result, 1],
			'begin_object'=>[[], [], $bool_result, 1],
			'begin_array'=>[[], [], $bool_result, 1],
			'next_property'=>[[], [], $bool_result, 1],
			'next_element'=>[[], [], $bool_result, 1],
			'property_name'=>[[], [], $text_result, 1],
			'read_string'=>[[], [], $text_result, 1],
			'read_number'=>[[], [], $text_result, 1],
			'read_integer'=>[[], [], $word_result, 1],
			'read_boolean'=>[[], [], $bool_result, 1],
			'read_null'=>[[], [], $bool_result, 1],
			'finish_document'=>[[], [], $bool_result, 1],
			'reject'=>[[$text], ['message'], $bool_result, 3],
		];
		$steps = [];
		if ($owners !== null && isset($package->exports['func:json_reader_record_open'])) {
			$names = library_collection::for_identity('vector<string>');
			$steps = [
				'open' => self::verified_export($package, 'json_reader_record_open', [$text], ['input'], $reader->record_result(), 1, $invalid),
				'begin' => self::verified_export($package, 'json_reader_record_begin', [$reader], ['reader'], $bool_result, 1, $invalid),
				'next' => self::verified_export($package, 'json_reader_record_next', [$reader, $names, type_bool::instance()],
					['reader', 'names', 'document'], $word_result, 3, $invalid),
				'take_null' => self::verified_export($package, 'json_reader_record_take_null', [$reader], ['reader'], $bool_result, 1, $invalid),
			];
		}
		if (count($package->exports) !== count($roles) + 1 + (int)($cursor !== null) + ($tree === null ? 0 : 2)
			+ (int)($owners !== null) + count($steps)) throw $invalid;
		foreach ($roles as $method => [$arguments, $labels, $result, $borrows]) {
			$name = 'json_reader_' . $method;
			$inputs = [$reader, ...$arguments];
			$export = self::verified_export($package, $name, $inputs, ['reader', ...$labels], $result, $borrows, $invalid);
			$source = new runtime_function($name, $inputs, $result, $export->symbol, '',
				const_reference_mask: $borrows, receiver_method: true, required_module: $module, exact_arguments: true,
				synchronous_reader: true);
			$bindings[$name] = [$source, $export];
		}
		return [$bindings, $cursor, $tree, $text_tree, $owners, $steps];
	}

	/**
	 * Verify the document handles, diagnostic output and both parse arities.
	 * @return array<string,array{runtime_function,array<int,library_function>}> Source bindings and archive targets by arity, keyed by role.
	 */
	public static function runtime_json_document(library_package $package): array
	{
		$module = 'runtime-json-document';
		$invalid = new \RuntimeException('Incompatible Runtime 2 JSON document exports');
		$document = Library_Opaque_Record::installed_type('json_document', $package->nominal_headers);
		$node = Library_Opaque_Record::installed_type('json_node', $package->nominal_headers);
		$detail = ($package->nominal_headers[Library_Inline_Record::JSON_PARSE_ERROR] ?? null)?->declaration_nodes[0]->definition;
		if ($document === null || $node === null || $detail === null || $package->records !== [
			'json_document'=>Library_Opaque_Record::header($module, 'json_document'),
			'json_node'=>Library_Opaque_Record::JSON_NODE_HEADER,
			'json_parse_error'=>Library_Inline_Record::JSON_PARSE_ERROR_HEADER,
		]) throw $invalid;
		$text = type_string::instance();
		$word = type_int64::instance();
		$text_result = type_registry::specialize('result', $text);
		$int_result = type_registry::specialize('result', $word);
		$bool_result = type_registry::specialize('result', type_bool::instance());
		$diag = $detail->nullable_type();
		$document_result = $document->record_result();
		$node_result = $node->record_result();
		$roles = [
			'json_document_parse'=>[[$text, $diag, $word], ['text', 'diagnostic', 'depth'], $document_result, 1, 2],
			'json_document_parse_default'=>[[$text, $diag], ['text', 'diagnostic'], $document_result, 1, 2],
			'json_document_root'=>[[$document], ['document'], $node_result, 1, 0],
			'json_node_kind'=>[[$node], ['node'], $text_result, 1, 0],
			'json_node_size'=>[[$node], ['node'], $int_result, 1, 0],
			'json_node_at'=>[[$node, $word], ['node', 'index'], $node_result, 1, 0],
			'json_node_key'=>[[$node, $word], ['node', 'index'], $text_result, 1, 0],
			'json_node_has'=>[[$node, $text], ['node', 'key'], $bool_result, 3, 0],
			'json_node_member'=>[[$node, $text], ['node', 'key'], $node_result, 3, 0],
			'json_node_string'=>[[$node], ['node'], $text_result, 1, 0],
			'json_node_number'=>[[$node], ['node'], $text_result, 1, 0],
			'json_node_int'=>[[$node], ['node'], $int_result, 1, 0],
			'json_node_boolean'=>[[$node], ['node'], $bool_result, 1, 0],
		];
		if (count($package->exports) !== count($roles)) throw $invalid;
		$bindings = [];
		foreach ($roles as $name => [$inputs, $labels, $result, $borrows, $writes]) {
			$export = $package->exports['func:' . $name] ?? null;
			if (!$export instanceof library_function || $export->parameters !== $inputs || $export->parameter_names !== $labels
				|| $export->return_type_def() !== $result) throw $invalid;
			foreach ($inputs as $slot => $_) {
				if ($export->is_reference($slot) !== (bool)($writes & (1 << $slot))
					|| $export->is_const_reference($slot) !== (bool)($borrows & (1 << $slot))) throw $invalid;
			}
			if ($name === 'json_document_parse_default') {
				$bindings['json_document_parse'][1][2] = $export;
				continue;
			}
			$arity = count($inputs);
			$source = new runtime_function($name, $inputs, $result, $export->symbol, '',
				required_parameters: $name === 'json_document_parse' ? 2 : $arity, reference_mask: $writes,
				const_reference_mask: $borrows, required_module: $module, exact_arguments: true,
				synchronous_reader: !$writes, parameter_names: $labels);
			$bindings[$name] = [$source, [$arity=>$export]];
		}
		return $bindings;
	}

	/** Verify the scalar exports and the optional package-owned sequence stage.
	 * @return array{library_function,?library_function,?library_function} */
	public static function runtime_json_structural(library_package $package): array
	{
		$invalid = new \RuntimeException('Incompatible Runtime 2 JSON structural reader');
		$texts = library_collection::for_identity('vector<string>');
		$words = library_collection::for_identity('vector<int64>');
		$exports = $package->exports;
		$text = $exports['func:json_nominal\\decode_fields'] ?? throw $invalid;
		$primitive = $exports['func:json_nominal\\decode_primitive_fields'] ?? null;
		$sequence = $exports['func:json_nominal\\decode_sequence_fields'] ?? null;
		$rows = [$text];
		if ($primitive !== null) $rows[] = $primitive;
		if ($sequence !== null) $rows[] = $sequence;
		if (!inline_box_type_definition::has_private_json_probe() || count($exports) !== count($rows)
			|| !isset($package->providers['collections'])
			|| !in_array('authored-result-vector-string', $package->services ?? [], true)) throw $invalid;
		$sequence_result = null;
		if ($sequence !== null) {
			$name = Library_Inline_Record::JSON_STAGE;
			if ($primitive === null || !$sequence instanceof library_function
				|| $sequence->parameter_names !== ['input', 'names', 'defaults', 'schema']
				|| $package->records !== [$name=>Library_Inline_Record::JSON_STAGE_HEADER] || count($package->artifacts) !== 1
				|| array_diff_key($package->providers, ['collections'=>true, 'runtime-json-structural'=>true])
				|| array_diff(['authored-result-int', 'authored-result-record', 'buffer-element:i64', 'buffer-element:string'], $package->services)) {
				throw $invalid;
			}
			$sequence_result = ($package->nominal_headers[$name] ?? throw $invalid)->declaration_nodes[0]->definition->record_result();
		} elseif ($package->records) throw $invalid;
		foreach ($rows as $target) {
			$result = $target === $sequence ? $sequence_result : library_value::checked_strings->canonical(runtime_2: true);
			if (!$target instanceof library_function || $target->parameters !== [type_string::instance(), $texts, $texts, $words]
				|| $target->return_type_def() !== $result) throw $invalid;
			foreach (array_keys($target->parameters) as $index) {
				if (!$target->is_const_reference($index) || $target->is_reference($index)) throw $invalid;
			}
		}
		return [$text, $primitive, $sequence];
	}

	/**
	 * Publish only the validated handle and synchronous stream entry points.
	 * @return array<string,array{runtime_function,array<int,library_function>}> Source bindings and archive targets by arity, keyed by role.
	 */
	public static function runtime_io(library_package $package): array
	{
		$invalid = new \RuntimeException('Incompatible Runtime 2 I/O stream exports');
		$stream = Library_Opaque_Record::installed_type('file_stream', $package->nominal_headers);
		$count = count($package->exports);
		$unix = $count === 31;
		$records = ['file_stream'=>['storage'=>Library_Opaque_Record::STORAGE]];
		if ($unix) $records += [
			'unix_connection'=>['storage'=>Library_Opaque_Record::STORAGE],
			'unix_listener'=>['storage'=>Library_Opaque_Record::STORAGE],
		];
		if ($stream === null || $package->records !== $records
			|| !in_array($count, [2, 7, 10, 13, 18, 21, 31], true) || !in_array(Runtime_Requirements::IO_STREAM, $package->services ?? [], true)) throw $invalid;
		$text = type_string::instance();
		$integer = type_int64::instance();
		$truth = type_bool::instance();
		$write_result = type_result_or_false_int64::instance();
		$read_result = type_result_or_false_string::instance();
		$seek_result = type_nullable_int64::instance();
		$extra = $count >= 7 ? [
			'io_write'=>[$write_result, ['stream_write'=>['stream'=>$stream, 'bytes'=>$text]]],
			'io_tell'=>[$write_result, ['stream_tell'=>['stream'=>$stream]]],
			'io_flush'=>[$truth, ['stream_flush'=>['stream'=>$stream]]],
			'io_eof'=>[$truth, ['stream_eof'=>['stream'=>$stream]]],
			'io_error'=>[$truth, ['stream_error'=>['stream'=>$stream]]],
		] : [];
		if ($count >= 10) $extra += [
			'io_rewind'=>[$truth, ['stream_rewind'=>['stream'=>$stream]]],
			'io_seek'=>[$seek_result, [
				'stream_seek_default'=>['stream'=>$stream, 'offset'=>$integer],
				'stream_seek_at'=>['stream'=>$stream, 'offset'=>$integer, 'origin'=>$integer],
			]],
		];
		if ($count >= 13) $extra += [
			'io_read'=>[$read_result, ['stream_read'=>['stream'=>$stream, 'length'=>$integer]]],
			'io_read_line'=>[$read_result, [
				'stream_read_line_default'=>['stream'=>$stream],
				'stream_read_line_width'=>['stream'=>$stream, 'width'=>$integer],
			]],
		];
		$fields = library_value::strings->canonical(true);
		if ($count >= 18) {
			if (!isset($package->providers['collections'])) throw $invalid;
			$csv = ['stream'=>$stream, 'fields'=>$fields, 'separator'=>$text, 'enclosure'=>$text, 'escape'=>$text, 'eol'=>$text];
			$extra['fputcsv'] = [$write_result, [
				'stream_csv'=>array_slice($csv, 0, 2),
				'stream_csv_separator'=>array_slice($csv, 0, 3),
				'stream_csv_enclosure'=>array_slice($csv, 0, 4),
				'stream_csv_escape'=>array_slice($csv, 0, 5),
				'stream_csv_full'=>$csv,
			]];
		}
		$standard = in_array(Runtime_Requirements::IO_STDIO, $package->services ?? [], true);
		if ($standard !== ($count >= 21)) throw $invalid;
		if ($standard) $extra += [
			'io_stdin'=>[$stream, ['stream_standard_input'=>[]]],
			'io_stdout'=>[$stream, ['stream_standard_output'=>[]]],
			'io_stderr'=>[$stream, ['stream_standard_error'=>[]]],
		];
		$listener = Library_Opaque_Record::installed_type('unix_listener', $package->nominal_headers);
		$connection = Library_Opaque_Record::installed_type('unix_connection', $package->nominal_headers);
		if ($unix !== in_array(Runtime_Requirements::IO_UNIX, $package->services ?? [], true)) throw $invalid;
		if ($unix) {
			if ($listener === null || $connection === null) throw $invalid;
			$unit = type_void::instance();
			$extra += [
				'io_unix_listen'=>[$listener, ['endpoint_listen'=>['path'=>$text]]],
				'io_unix_listening'=>[$truth, ['endpoint_listening'=>['listener'=>$listener]]],
				'io_unix_accept'=>[$connection, ['endpoint_accept'=>['listener'=>$listener, 'seconds'=>type_float64::instance()]]],
				'io_unix_connect'=>[$connection, ['endpoint_connect'=>['path'=>$text]]],
				'io_unix_connected'=>[$truth, ['endpoint_connected'=>['stream'=>$connection]]],
				'io_unix_close_listener'=>[$unit, ['endpoint_close_listener'=>['listener'=>$listener]]],
				'io_unix_close_connection'=>[$unit, ['endpoint_close_connection'=>['stream'=>$connection]]],
				'io_unix_read_line'=>[type_nullable_string::instance(), ['endpoint_read_line'=>['stream'=>$connection, 'width'=>$integer]]],
				'io_unix_set_timeout'=>[$unit, ['endpoint_set_timeout'=>['stream'=>$connection, 'seconds'=>$integer]]],
				'io_unix_write_all'=>[$unit, ['endpoint_write_all'=>['stream'=>$connection, 'bytes'=>$text]]],
			];
		}
		$operations = [
			'io_open'=>[aggregate_result_type_definition::of('result_or_false', $stream), ['stream_open'=>['path'=>$text, 'mode'=>$text]]],
			'io_close'=>[$truth, ['stream_close'=>['stream'=>$stream]]],
		] + $extra;
		$bindings = [];
		foreach ($operations as $name => [$result, $forms]) {
			$targets = [];
			foreach ($forms as $export => $slots) {
				$parameters = array_values($slots);
				$target = $package->exports['func:' . $export] ?? null;
				if (!$target instanceof library_function || $target->parameters !== $parameters
					|| $target->return_type_def() !== $result || $target->parameter_names !== array_keys($slots)) throw $invalid;
				$readonly = 0;
				foreach ($parameters as $slot => $type) {
					$borrow = $type === $text || $type === $stream || $type === $fields || $type === $listener || $type === $connection;
					if ($target->is_const_reference($slot) !== $borrow || $target->is_reference($slot)) throw $invalid;
					if ($borrow) $readonly |= 1 << $slot;
				}
				$targets[count($parameters)] = $target;
			}
			$source = new runtime_function($name, $parameters, $result, $target->symbol, '',
				required_parameters: array_key_first($targets), const_reference_mask: $readonly,
				required_module: 'runtime-io', parameter_names: $name === 'fputcsv' ? array_keys($slots) : null, synchronous_reader: true);
			$bindings[$name] = [$source, $targets];
		}
		return $bindings;
	}

	/** Select the installed filesystem exports.
	 * @return list<array{runtime_function,library_function}>
	 */
	public static function runtime_filesystem(library_package $package): array
	{
		$text = type_string::instance();
		$operations = ['basename', 'dirname'];
		$read_services = ['authored-result-string', 'filesystem-read'];
		$write_services = ['authored-result-int', 'filesystem-write'];
		$access = [
			'fs_get' => ['read_bytes', [$text], type_registry::specialize('result', $text), $read_services],
			'file_get_contents' => ['read_bytes_or_false', [$text], type_registry::specialize('result_or_false', $text), $read_services],
			'fs_put' => ['write_bytes', [$text, $text], type_registry::specialize('result', type_int64::instance()),
				$write_services],
			'file_put_contents' => ['write_bytes_or_false', [$text, $text],
				type_registry::specialize('result_or_false', type_int64::instance()), $write_services],
		];
		$byte_count = count($access);
		$bool = type_bool::instance();
		foreach (['exists', 'is_file', 'is_dir', 'is_link'] as $name) {
			$access['fs_' . $name] = [$name, [$text], $bool, ['filesystem-status']];
		}
		$predicate_count = count($access);
		$word = type_int64::instance();
		$measure_services = ['filesystem-measure', 'authored-result-int'];
		$result = type_registry::specialize('result', $word);
		$sentinel = type_registry::specialize('result_or_false', $word);
		$access += [
			'fs_size' => ['size', [$text], $result, $measure_services],
			'fs_mtime' => ['mtime', [$text], $result, $measure_services],
			'filesize' => ['size_or_false', [$text], $sentinel, $measure_services],
			'filemtime' => ['mtime_or_false', [$text], $sentinel, $measure_services],
		];
		$measure_count = count($access);
		foreach (['rename' => [$text, $text], 'mkdir' => [$text], 'rmdir' => [$text]] as $name => $parameters) {
			$access['fs_' . $name] = [$name, $parameters, $bool, ['filesystem-mutation']];
		}
		$mutation_count = count($access);
		$access['fs_remove'] = ['remove', [$text], $bool, ['filesystem-mutation']];
		$access['unlink'] = ['unlink', [$text], $bool, ['filesystem-mutation']];
		$removal_count = count($access);
		$resolve_services = ['filesystem-realpath', 'authored-result-string'];
		$access['fs_realpath'] = ['resolve_path', [$text], type_registry::specialize('result', $text), $resolve_services];
		$access['realpath'] = ['resolve_path_or_false', [$text], type_registry::specialize('result_or_false', $text), $resolve_services];
		$resolve_count = count($access);
		$access['fs_is_windows'] = ['is_windows', [], $bool, []];
		$platform_count = count($access);
		$access['fs_scan'] = ['scan_names', [$text], library_value::checked_strings->canonical(true),
			['filesystem-scan-bridge', 'authored-result-vector-string']];
		$access['scandir'] = ['scan_names_or_false', [$text], library_value::false_strings->canonical(true),
			['filesystem-scan-bridge', 'authored-sentinel-vector-string']];
		$scan_count = count($access);
		$access['fs_read_snapshot'] = ['read_snapshot', [$text, $word, $word], type_registry::specialize('result', $text),
			['filesystem-snapshot', 'authored-result-string']];
		$snapshot_count = count($access);
		$access['fs_stage'] = ['stage_path', [$text], type_registry::specialize('result', $text),
			['filesystem-stage', 'authored-result-string']];
		$stage_count = count($access);
		$access['fs_touch'] = ['touch', [$text], $bool, ['filesystem-mutation']];
		$touch_count = count($access);
		$access['fs_copy'] = ['copy', [$text, $text], $bool, ['filesystem-mutation']];
		$copy_count = count($access);
		$file_stamp = ($package->nominal_headers[Library_Inline_Record::FILE_STAMP] ?? null)?->declaration_nodes[0];
		$stamp_result = $file_stamp?->definition->record_result();
		$access['fs_file_stamp'] = ['filesystem_stamp', [$text], $stamp_result, ['filesystem-measure']];
		$stamp_count = count($access);
		$pin = Library_Opaque_Record::installed_type('file_pin_handle', $package->nominal_headers);
		$pin_service = Runtime_Requirements::FILE_PIN;
		if ($pin !== null) $access += [
			'fs_pin_open' => ['filesystem_pin_open', [$text], aggregate_result_type_definition::of('result', $pin), [$pin_service]],
			'fs_pin_present' => ['filesystem_pin_present', [$pin], $bool, [$pin_service]],
			'fs_pin_read' => ['filesystem_pin_read', [$pin], type_registry::specialize('result', $text), [$pin_service]],
			'fs_pin_matches' => ['filesystem_pin_matches', [$pin, $text], $bool, [$pin_service]],
		];
		$pin_count = count($access);
		$lock = Library_Opaque_Record::installed_type('file_lock_handle', $package->nominal_headers);
		$default = $package->exports['func:filesystem_lock_try_default'] ?? null;
		$lock_service = Runtime_Requirements::FILE_LOCK;
		$lock_result = type_registry::specialize('result', $bool);
		if ($lock !== null) $access += [
			'fs_lock_empty' => ['filesystem_lock_empty', [], $lock, [$lock_service]],
			'fs_lock_try' => ['filesystem_lock_try', [$lock, $text, $bool], $lock_result, [$lock_service]],
			'fs_lock_wait' => ['filesystem_lock_wait', [$lock, $text, $bool], $lock_result, [$lock_service]],
			'fs_lock_release' => ['filesystem_lock_release', [$lock], $lock_result, [$lock_service]],
			'fs_lock_transfer' => ['filesystem_lock_transfer', [$lock], aggregate_result_type_definition::of('result', $lock), [$lock_service]],
		];
		$selected = Sdk_Target::descriptor()['services']['filesystem']['exports'] ?? null;
		if ($selected !== null) {
			$access = array_intersect_key($access, array_flip($selected));
			if (count($package->exports) !== count($selected) || count($operations) + count($access) !== count($selected)) {
				throw new \RuntimeException('Incompatible SDK filesystem selection');
			}
		}
		$access_count = count($package->exports) - count($operations) - (int)($default !== null);
		$invalid = new \RuntimeException('Incompatible Runtime 2 filesystem lexical exports');
		$complete_counts = [$predicate_count, $measure_count, $mutation_count, $removal_count, $resolve_count, $platform_count, $scan_count, $snapshot_count, $stage_count, $touch_count, $copy_count, $stamp_count, $pin_count, count($access)];
		$records = ($selected !== null ? isset($access['fs_file_stamp']) : $access_count > $copy_count)
			? [Library_Inline_Record::FILE_STAMP=>Library_Inline_Record::FILE_STAMP_HEADER] : [];
		if ($access_count > $stamp_count) $records['file_pin_handle'] = ['storage'=>Library_Opaque_Record::STORAGE];
		if ($access_count > $pin_count) $records['file_lock_handle'] = ['storage'=>Library_Opaque_Record::STORAGE];
		ksort($records);
		if (($lock !== null) !== ($default !== null)) throw $invalid;
		if ($default !== null && (!$default instanceof library_function || $default->parameters !== [$lock, $text]
			|| $default->return_type_def() !== $lock_result || !$default->is_reference(0) || !$default->is_const_reference(1))) throw $invalid;
		if ($access_count < 0 || ($selected === null && $access_count > $byte_count && !in_array($access_count, $complete_counts, true))
			|| $package->records !== $records || (($access_count > $stamp_count) !== ($pin !== null))
			|| !in_array('canonical-string', $package->services ?? [], true)) throw $invalid;
		$bindings = [];
		foreach ($operations as $name) {
			$export = $package->exports['func:filesystem\\' . $name] ?? null;
			if (!($export instanceof library_function) || $export->parameters !== [$text] || $export->is_reference(0)
				|| !$export->is_const_reference(0) || $export->return_type_def() !== $text) throw $invalid;
			$source = new runtime_function('fs_' . $name, [$text], $text, $export->symbol, '',
				const_reference_mask: 1, required_module: 'runtime-filesystem', synchronous_reader: true);
			$bindings[] = [$source, $export, null];
		}
		foreach (array_slice($access, 0, $access_count, true) as $name => [$export, $parameters, $result, $services]) {
			$key = (str_starts_with($name, 'fs_pin_') || str_starts_with($name, 'fs_lock_') || $name === 'fs_file_stamp') ? 'func:' . $export : 'func:filesystem\\' . $export;
			$target = $package->exports[$key] ?? null;
			$operation = match ($services[0] ?? null) {
				null => 'platform',
				'filesystem-status' => 'predicate',
				'filesystem-measure' => 'metadata',
				'filesystem-mutation' => 'path mutation',
				'filesystem-realpath' => 'canonical path',
				'filesystem-scan-bridge' => 'directory scan',
				'filesystem-snapshot' => 'snapshot read',
				'filesystem-stage' => 'exclusive reservation',
				Runtime_Requirements::FILE_PIN => 'file pin',
				Runtime_Requirements::FILE_LOCK => 'file lock',
				'authored-result-int' => 'write',
				default => 'read',
			};
			$invalid = new \RuntimeException("Incompatible Runtime 2 filesystem $operation export");
			if (!($target instanceof library_function) || $result === null || $target->parameters !== $parameters
				|| $target->return_type_def() !== $result || array_diff($services, $package->services ?? [])) throw $invalid;
			if ($name === 'fs_read_snapshot' && $target->parameter_names !== ['path', 'expected_mtime', 'expected_size']) throw $invalid;
			$const_reference_mask = 0;
			$reference_mask = (int)in_array($name, ['fs_lock_try', 'fs_lock_wait'], true);
			foreach ($parameters as $slot => $parameter) {
				$writable = (bool)($reference_mask & (1 << $slot));
				$borrow = !$writable && ($parameter === $text || $parameter === $pin || $parameter === $lock);
				if ($target->is_reference($slot) !== $writable || $target->is_const_reference($slot) !== $borrow) throw $invalid;
				if ($borrow) $const_reference_mask |= 1 << $slot;
			}
			$source = new runtime_function($name, $parameters, $result, $target->symbol, '',
				required_parameters: $name === 'fs_lock_try' ? 2 : null, reference_mask: $reference_mask,
				const_reference_mask: $const_reference_mask, required_module: 'runtime-filesystem', synchronous_reader: !$reference_mask);
			$bindings[] = [$source, $target, $name === 'fs_lock_try' ? $default : null];
		}
		return $bindings;
	}

	/** Verify the fixed UTC targets and the host-local formatter signature.
	 * @return list<array{runtime_function,library_function}>
	 */
	public static function runtime_datetime(library_package $package): array
	{
		$text = type_string::instance();
		$word = type_int64::instance();
		$parsed = type_registry::specialize('result', $word);
		$invalid = new \RuntimeException('Incompatible Runtime 2 UTC datetime exports');
		$services = [
			'authored-result-int', 'authored-result-string', 'authored-root-throw', 'canonical-string',
			'datetime-utc-calendar', 'datetime-local-calendar',
		];
		$operations = [
			'dt_parse_iso_utc' => ['parse_iso_utc', [$text], $parsed, 1, ['text']],
			'dt_format_iso_utc' => ['format_iso_utc', [$word], $text, 0, ['seconds']],
			'dt_format' => ['format_local', [$text, $word], $text, 1, ['format', 'seconds']],
		];
		if (isset($package->exports['func:datetime\\format_local_now'])) {
			$operations['dt_format_now'] = ['format_local_now', [$text], $text, 1, ['format']];
			$services[] = 'datetime-clock';
		}
		if (isset($package->exports['func:datetime\\parse_common_local'])) {
			$operations['dt_parse'] = ['parse_common_local', [$text], $parsed, 1, ['text']];
		}
		if (count($package->exports) !== count($operations) || $package->records || $parsed === null
			|| array_diff($services, $package->services ?? [])) throw $invalid;
		$bindings = [];
		foreach ($operations as $name => [$operation, $inputs, $result, $readonly, $parameters]) {
			$export = $package->exports['func:datetime\\' . $operation] ?? null;
			if (!$export instanceof library_function || $export->parameters !== $inputs
				|| $export->return_type_def() !== $result || $export->parameter_names !== $parameters) throw $invalid;
			foreach ($inputs as $slot => $_) {
				if ($export->is_reference($slot) || $export->is_const_reference($slot) !== (bool)($readonly & (1 << $slot))) {
					throw $invalid;
				}
			}
			$source = new runtime_function($name, $inputs, $result, $export->symbol, '',
				const_reference_mask: $readonly, required_module: 'runtime-datetime-utc', synchronous_reader: true);
			$bindings[] = [$source, $export];
		}
		return $bindings;
	}

	/** Verify the optional clock extension independently of the UTC archive.
	 * @return list<array{runtime_function,library_function}>
	 */
	public static function runtime_datetime_clock(library_package $package): array
	{
		$word = type_int64::instance();
		$unsigned = type_uint64::instance();
		$operations = [
			'dt_now' => ['now_unix_seconds', [], $word],
			'dt_now_ms' => ['now_unix_millis', [], $word],
			'dt_monotonic_ms' => ['monotonic_millis', [], $word],
			'dt_monotonic_us' => ['monotonic_micros', [], $unsigned],
			'dt_monotonic_ns' => ['monotonic_nanos', [], $unsigned],
			'microtime' => ['microtime', [], type_string::instance()],
			'dt_sleep_ms' => ['sleep_millis', [$word], type_void::instance()],
		];
		$invalid = new \RuntimeException('Incompatible Runtime 2 datetime clock exports');
		$services = ['datetime-clock', 'datetime-sleep', 'authored-root-throw', 'canonical-string', 'storage:i64', 'storage:u64'];
		if (count($package->exports) !== count($operations) || $package->records
			|| array_diff($services, $package->services ?? [])) throw $invalid;
		$bindings = [];
		foreach ($operations as $name => [$operation, $inputs, $result]) {
			$export = $package->exports['func:datetime\\' . $operation] ?? null;
			if (!$export instanceof library_function || $export->parameters !== $inputs || $export->return_type_def() !== $result
				|| $export->is_reference(0) || $export->is_const_reference(0)) throw $invalid;
			$source = new runtime_function($name, $inputs, $result, $export->symbol, '', required_module: 'runtime-datetime-clock');
			$bindings[] = [$source, $export];
		}
		return $bindings;
	}

	/** Verify the two independently delivered arities of the PHP date alias.
	 * @return array{runtime_function,array<int,library_function>}
	 */
	public static function runtime_datetime_date(library_package $package): array
	{
		$text = type_string::instance();
		$timestamp = type_nullable_int64::instance();
		$invalid = new \RuntimeException('Incompatible Runtime 2 PHP date exports');
		$services = ['canonical-string', 'authored-result-string', 'authored-root-throw', 'datetime-clock'];
		if (count($package->exports) !== 2 || $package->records || array_diff($services, $package->services ?? [])) throw $invalid;
		$operations = [
			'date_current' => [[$text], ['format']],
			'date_at' => [[$text, $timestamp], ['format', 'timestamp']],
		];
		$targets = [];
		foreach ($operations as $operation => [$inputs, $labels]) {
			$export = $package->exports['func:datetime\\' . $operation] ?? null;
			if (!$export instanceof library_function || $export->parameters !== $inputs || $export->parameter_names !== $labels
				|| $export->return_type_def() !== $text) throw $invalid;
			foreach ($inputs as $slot => $_) {
				if (!$export->is_const_reference($slot) || $export->is_reference($slot)) throw $invalid;
			}
			$targets[count($inputs)] = $export;
		}
		return [new runtime_function('date', [$text, $timestamp], $text, $targets[2]->symbol, '',
			required_parameters: 1, const_reference_mask: 3, required_module: 'runtime-datetime-date', synchronous_reader: true), $targets];
	}

	/** Validate the selected form parser's exact writable output transport.
	 * @return array{runtime_function,library_function}
	 */
	public static function runtime_form(library_package $package): array
	{
		$text = type_string::instance();
		$mixed = type_registry::resolve('mixed');
		$void = type_void::instance();
		$export = $package->exports['func:parse_form'] ?? null;
		$services = ['canonical-string', 'authored-root-throw', 'boxed-table-archive-v1', Runtime_Requirements::FORM_WARNING];
		if (!inline_box_type_definition::has_private_packed_history() || !$export instanceof library_function
			|| count($package->exports) !== 1 || $package->records || array_diff($services, $package->services ?? [])
			|| $export->parameters !== [$text, $mixed] || $export->parameter_names !== ['input', 'output']
			|| !$export->is_const_reference(0) || $export->is_reference(0)
			|| !$export->is_reference(1) || $export->is_const_reference(1) || $export->return_type_def() !== $void) {
			throw new \RuntimeException('Incompatible Runtime 2 PHP form parser export');
		}
		return [new runtime_function('parse_str', [$text, $mixed], $void, $export->symbol, '',
			reference_mask: 2, const_reference_mask: 1, required_module: 'runtime-form',
			parameter_names: ['string', 'result'], synchronous_reader: true), $export];
	}

	/** Verify the independently delivered arities of the staged PHP strtotime alias.
	 * @return array{runtime_function,array<int,library_function>}
	 */
	public static function runtime_datetime_strtotime(library_package $package): array
	{
		$text = type_string::instance();
		$timestamp = type_nullable_int64::instance();
		$result = type_result_or_false_int64::instance();
		$invalid = new \RuntimeException('Incompatible Runtime 2 PHP strtotime exports');
		$services = ['canonical-string', 'authored-root-throw', 'datetime-clock', 'datetime-strtotime-companion'];
		if (count($package->exports) !== 2 || $package->records || array_diff($services, $package->services ?? [])) throw $invalid;
		$operations = [
			'strtotime_current' => [[$text], ['datetime']],
			'strtotime_at' => [[$text, $timestamp], ['datetime', 'base_timestamp']],
		];
		$targets = [];
		foreach ($operations as $operation => [$inputs, $labels]) {
			$export = $package->exports['func:datetime\\' . $operation] ?? null;
			if (!$export instanceof library_function || $export->parameters !== $inputs
				|| $export->return_type_def() !== $result || $export->parameter_names !== $labels) throw $invalid;
			foreach ($inputs as $slot => $_) {
				if (!$export->is_const_reference($slot) || $export->is_reference($slot)) throw $invalid;
			}
			$targets[count($inputs)] = $export;
		}
		return [new runtime_function('strtotime', [$text, $timestamp], $result, $targets[2]->symbol, '',
			required_parameters: 1, const_reference_mask: 3, required_module: 'runtime-datetime-strtotime', synchronous_reader: true), $targets];
	}

	/**
	 * Bind the published UI operations to the selected desktop archive.
	 * @return array<string,array{runtime_function,library_function}> Source and archive bindings by role.
	 */
	public static function runtime_ui(library_package $package, bool $webview = false): array
	{
		$invalid = new \RuntimeException($webview ? 'Incompatible Runtime 2 Webview exports' : 'Incompatible Runtime 2 GTK UI exports');
		$app = Library_Opaque_Record::installed_type('ui_app', $package->nominal_headers);
		$event = Library_Opaque_Record::installed_type('ui_event', $package->nominal_headers);
		$window = Library_Opaque_Record::installed_type('ui_window', $package->nominal_headers);
		$opaque = ['storage'=>Library_Opaque_Record::STORAGE];
		$records = ['ui_app'=>$opaque, 'ui_event'=>$opaque, 'ui_window'=>$opaque];
		$view = null;
		$services = $package->services ?? [];
		if ($webview) {
			$view = Library_Opaque_Record::installed_type('webview', $package->nominal_headers);
			if ($view === null) throw $invalid;
			$records['webview'] = $opaque;
		}
		if ($app === null || $event === null || $window === null || $package->records !== $records
			|| !in_array(Runtime_Requirements::UI_GTK, $services, true)
			|| in_array(Runtime_Requirements::WEBVIEW_HOST, $services, true) !== $webview) throw $invalid;
		$text = type_string::instance();
		$word = type_int64::instance();
		$bool = type_bool::instance();
		$bool_result = type_registry::specialize('result', $bool);
		$roles = [
			'ui_app_create'=>[[], [], $app->record_result(), 0],
			'ui_window_create'=>[[$app, $text, $word, $word], ['app', 'title', 'width', 'height'], $window->record_result(), 3],
			'ui_window_show'=>[[$window], ['window'], $bool_result, 1],
			'ui_window_close'=>[[$window], ['window'], $bool_result, 1],
			'ui_app_poll'=>[[$app], ['app'], $bool, 1],
			'ui_app_next_event'=>[[$app], ['app'], $event->nullable_type(), 1],
			'ui_app_exit'=>[[$app], ['app'], type_void::instance(), 1],
			'ui_event_type'=>[[$event], ['event'], $text, 1],
			'ui_event_window'=>[[$event], ['event'], $window->nullable_type(), 1],
			'ui_event_text'=>[[$event], ['event'], $text, 1],
			'ui_event_message'=>[[$event], ['event'], $text, 1],
			'ui_event_url'=>[[$event], ['event'], $text, 1],
		];
		if ($view !== null) {
			$roles += [
				'webview_create'=>[[$window], ['window'], $view->record_result(), 1],
				'webview_load_url'=>[[$view, $text], ['view', 'url'], $bool_result, 3],
				'webview_load_html'=>[[$view, $text], ['view', 'html'], $bool_result, 3],
				'webview_load_app'=>[[$view, $text], ['view', 'folder'], $bool_result, 3],
				'webview_eval'=>[[$view, $text], ['view', 'script'], $bool_result, 3],
				'webview_close'=>[[$view], ['view'], type_void::instance(), 1],
				'ui_event_webview'=>[[$event], ['event'], $view->nullable_type(), 1],
				'webview_reply_ok'=>[[$view, $word, $text], ['view', 'id', 'json'], $bool_result, 5],
				'webview_reply_error'=>[[$view, $word, $text, $text], ['view', 'id', 'code', 'message'], $bool_result, 13],
				'webview_message_id'=>[[$event], ['event'], $word, 1],
				'webview_message_command'=>[[$event], ['event'], $text, 1],
				'webview_message_payload_json'=>[[$event], ['event'], $text, 1],
			];
		}
		if (count($package->exports) !== count($roles)) throw $invalid;
		$bindings = [];
		foreach ($roles as $name => [$inputs, $labels, $result, $borrow]) {
			$export = $package->exports['func:' . $name] ?? null;
			if (!$export instanceof library_function || $export->parameters !== $inputs
				|| $export->parameter_names !== $labels || $export->return_type_def() !== $result) throw $invalid;
			foreach ($inputs as $slot => $_) {
				if ($export->is_reference($slot) || $export->is_const_reference($slot) !== (bool)($borrow & (1 << $slot))) throw $invalid;
			}
			$source = new runtime_function($name, $inputs, $result, $export->symbol, '',
				const_reference_mask: $borrow, required_module: 'runtime-ui', synchronous_reader: true, parameter_names: $labels);
			$bindings[$name] = [$source, $export];
		}
		return $bindings;
	}

	/**
	 * Qualify the exact FastCGI operations before exposing the general roles.
	 * @return array<string,array{runtime_function,library_function}> Source and archive bindings by role.
	 */
	public static function runtime_fcgi(library_package $package): array
	{
		$invalid = new \RuntimeException('Incompatible Runtime 2 FastCGI exports');
		$listener = Library_Opaque_Record::installed_type('fcgi_listener', $package->nominal_headers);
		$exchange = Library_Opaque_Record::installed_type('fcgi_exchange', $package->nominal_headers);
		$request = ($package->nominal_headers[Library_Inline_Record::FCGI_REQUEST] ?? null)?->declaration_nodes[0]->definition;
		$opaque = ['storage'=>Library_Opaque_Record::STORAGE];
		if ($listener === null || $exchange === null || $request === null || $package->records !== [
			'fcgi_exchange'=>$opaque, 'fcgi_listener'=>$opaque, 'fcgi_request'=>Library_Inline_Record::FCGI_REQUEST_HEADER,
		] || !isset($package->providers['collections']) || !in_array(Runtime_Requirements::FCGI_HOST, $package->services ?? [], true)) throw $invalid;
		$text = type_string::instance();
		$word = type_int64::instance();
		$unit = type_void::instance();
		$roles = [
			'fcgi_listen'=>[[$text, $word], ['path', 'max_body_bytes'], $listener, 1],
			'fcgi_accept'=>[[$listener, $word], ['listener', 'idle_ms'], $exchange->nullable_type(), 1],
			'fcgi_request_read'=>[[$exchange], ['exchange'], $request, 1],
			'fcgi_response_header'=>[[$exchange, $text, $text], ['exchange', 'name', 'value'], $unit, 7],
			'fcgi_reply'=>[[$exchange, $word, $text], ['exchange', 'status', 'body'], $unit, 5],
			'fcgi_abandon'=>[[$exchange], ['exchange'], $unit, 1],
			'fcgi_close'=>[[$listener], ['listener'], $unit, 1],
		];
		if (count($package->exports) !== count($roles)) throw $invalid;
		$bindings = [];
		foreach ($roles as $name => [$inputs, $labels, $result, $borrow]) {
			$export = $package->exports['func:' . $name] ?? null;
			if (!$export instanceof library_function || $export->parameters !== $inputs
				|| $export->parameter_names !== $labels || $export->return_type_def() !== $result) throw $invalid;
			foreach ($inputs as $slot => $_) {
				if ($export->is_reference($slot) || $export->is_const_reference($slot) !== (bool)($borrow & (1 << $slot))) throw $invalid;
			}
			$source = new runtime_function($name, $inputs, $result, $export->symbol, '',
				const_reference_mask: $borrow, required_module: 'runtime-fcgi', synchronous_reader: true, parameter_names: $labels);
			$bindings[$name] = [$source, $export];
		}
		return $bindings;
	}

	/**
	 * Verify each generation's curl signatures before binding public roles.
	 * @return array<string,array{runtime_function|runtime_overloads,array<int|string,library_function>,bool}> Source bindings, targets by arity or symbol and PHP visibility flags.
	 */
	public static function runtime_curl(library_package $package): array
	{
		$invalid = new \RuntimeException('Incompatible Runtime 2 curl lifecycle exports');
		$handle = Library_Opaque_Record::installed_type('curl_handle', $package->nominal_headers);
		$services = ['canonical-string', 'authored-result-record', 'authored-false-inline-record', 'curl-lifecycle-companion'];
		$exports = count($package->exports);
		$mixed_option = $exports === 25 && inline_box_type_definition::has_private_packed_history();
		$information = $mixed_option || ($exports === 24 && inline_box_type_definition::has_private_materialized());
		$records = ['curl_handle'=>['storage'=>Library_Opaque_Record::STORAGE]];
		if ($exports >= 15) $records[Library_Inline_Record::CURL_RESPONSE] = Library_Inline_Record::CURL_RESPONSE_HEADER;
		if ($handle === null || (!$information && !in_array($exports, [6, 14, 15, 16, 18, 20, 21], true))
			|| $package->records !== $records || array_diff($services, $package->services ?? [])) throw $invalid;
		$text = type_string::instance();
		$bool = type_bool::instance();
		$checked = type_registry::specialize('result', $bool);
		$roles = [
			'curl_request_init'=>[['lifecycle_open', 'lifecycle_open_url'], [$text], ['url'], $handle->record_result(), false],
			'curl_init'=>[['lifecycle_php_open', 'lifecycle_php_open_url'], [$text], ['url'],
				aggregate_result_type_definition::of('result_or_false', $handle), true],
			'curl_request_close'=>[['lifecycle_close'], [$handle], ['handle'], $checked, false],
			'curl_close'=>[['lifecycle_php_close'], [$handle], ['handle'], $bool, true],
		];
		if ($exports >= 21) $roles['curl_request_reset'] = [['lifecycle_reset'], [$handle], ['handle'], $checked, false];
		$bindings = [];
		foreach ($roles as $name => [$operations, $inputs, $labels, $result, $php]) {
			$required = count($operations) === 2 ? 0 : 1;
			$targets = [];
			foreach ($operations as $slot => $operation) {
				$arity = $slot + $required;
				$export = $package->exports['func:' . $operation] ?? null;
				if (!$export instanceof library_function || $export->parameters !== array_slice($inputs, 0, $arity)
					|| $export->parameter_names !== array_slice($labels, 0, $arity) || $export->return_type_def() !== $result
					|| ($arity === 1 && (!$export->is_const_reference(0) || $export->is_reference(0)))) throw $invalid;
				$targets[$arity] = $export;
			}
			$source = new runtime_function($name, $inputs, $result, $targets[1]->symbol, '', required_parameters: $required,
				const_reference_mask: 1, required_module: 'runtime-curl', synchronous_reader: true);
			$bindings[$name] = [$source, $targets, $php];
		}
		if ($exports === 6) return $bindings;

		$integer = type_int64::instance();
		$headers = $exports >= 20 ? library_collection::for_identity('vector<string>') : null;
		$options = ['text'=>$text, 'integer'=>$integer, 'boolean'=>$bool];
		if ($headers !== null) $options['headers'] = $headers;
		foreach (['curl_request_setopt'=>['option_', $checked, false], 'curl_setopt'=>['option_php_', $bool, true]]
			as $name => [$prefix, $result, $php]) {
			$variants = $targets = [];
			$selected = $php && $mixed_option ? $options + ['mixed'=>library_value::mixed_box->canonical(true)] : $options;
			foreach ($selected as $suffix => $type) {
				$inputs = [$handle, $integer, $type];
				$mask = $type === $text || $type === $headers ? 5 : 1;
				$export = self::verified_export($package, $prefix . $suffix, $inputs, ['handle', 'option', 'value'], $result, $mask, $invalid);
				$source = new runtime_function($name, $inputs, $result, $export->symbol, '', const_reference_mask: $mask,
					required_module: 'runtime-curl', synchronous_reader: true);
				$variants[$type === $headers ? $headers->name : $type::class] = $source;
				$targets[$export->symbol] = $export;
			}
			$bindings[$name] = [new runtime_overloads([3=>$variants], 2, list_context: $headers, required_module: 'runtime-curl'), $targets, $php];
		}
		foreach (['errno'=>['diagnostic_code', $integer], 'error'=>['diagnostic_text', $text]] as $suffix => [$key, $result]) {
			$export = self::verified_export($package, $key, [$handle], ['handle'], $result, 1, $invalid);
			foreach (['curl_request_'=>false, 'curl_'=>true] as $prefix => $php) {
				$name = $prefix . $suffix;
				$source = new runtime_function($name, [$handle], $result, $export->symbol, '', const_reference_mask: 1,
					required_module: 'runtime-curl', synchronous_reader: true, fresh_owner: $result === $text);
				$bindings[$name] = [$source, [1=>$export], $php];
			}
		}
		if ($exports >= 15) {
			$response = $package->nominal_headers[Library_Inline_Record::CURL_RESPONSE]->declaration_nodes[0]->definition->record_result();
			$export = self::verified_export($package, 'lifecycle_execute', [$handle], ['handle'], $response, 1, $invalid);
			$source = new runtime_function('curl_request_exec', [$handle], $response, $export->symbol, '',
				const_reference_mask: 1, required_module: 'runtime-curl', synchronous_reader: true);
			$bindings['curl_request_exec'] = [$source, [1=>$export], false];
		}
		if ($exports >= 16) {
			$body = library_value::sentinel_text->canonical(true);
			$export = self::verified_export($package, 'lifecycle_php_execute', [$handle], ['handle'], $body, 1, $invalid);
			$source = new runtime_function('curl_exec', [$handle], $body, $export->symbol, '',
				const_reference_mask: 1, required_module: 'runtime-curl', synchronous_reader: true);
			$bindings['curl_exec'] = [$source, [1=>$export], true];
		}
		if ($exports >= 18) {
			foreach ([
				'curl_reset'=>['lifecycle_php_reset', [$handle], ['handle'], $bool, 1],
				'curl_strerror'=>['lifecycle_php_strerror', [$integer], ['code'], $text, 0],
			] as $name => [$operation, $inputs, $labels, $result, $mask]) {
				$export = self::verified_export($package, $operation, $inputs, $labels, $result, $mask, $invalid);
				$source = new runtime_function($name, $inputs, $result, $export->symbol, '', const_reference_mask: $mask,
					required_module: 'runtime-curl', synchronous_reader: true, fresh_owner: $result === $text);
				$bindings[$name] = [$source, [1=>$export], true];
			}
		}
		if ($information) {
			$inputs = [$handle, $integer];
			$labels = ['handle', 'selector'];
			$mixed = library_value::mixed_box->canonical(true);
			$checked_mixed = library_value::mixed_result->canonical(true);
			$general = self::verified_export($package, 'information_checked', $inputs, $labels, $checked_mixed, 1, $invalid);
			$selected = self::verified_export($package, 'information_php_select', $inputs, $labels, $mixed, 1, $invalid);
			$all = self::verified_export($package, 'information_php_all', [$handle], ['handle'], $mixed, 1, $invalid);
			$bindings['curl_request_getinfo'] = [new runtime_function('curl_request_getinfo', $inputs, $checked_mixed, $general->symbol, '',
				const_reference_mask: 1, required_module: 'runtime-curl', synchronous_reader: true), [2=>$general], false];
			$bindings['curl_getinfo'] = [new runtime_function('curl_getinfo', $inputs, $mixed, $selected->symbol, '',
				required_parameters: 1, const_reference_mask: 1, required_module: 'runtime-curl', synchronous_reader: true), [1=>$all, 2=>$selected], true];
		}
		return $bindings;
	}


	/**
	 * Verify the mysqli signatures before binding public SQL roles.
	 * @return array<string,array{runtime_function,array<int,library_function>}> Source bindings and archive targets by arity, keyed by role.
	 */
	public static function runtime_mysqli(library_package $package): array
	{
		$invalid = new \RuntimeException('Incompatible Runtime 2 mysqli exports');
		$records = ['mysqli'=>['storage'=>Library_Opaque_Record::STORAGE], 'mysqli_result'=>['storage'=>Library_Opaque_Record::STORAGE]];
		$count = count($package->exports);
		$mixed_slots = in_array($count, [61, 62, 64], true) && inline_box_type_definition::has_private_packed_history();
		$boxed_rows = $mixed_slots || (in_array($count, [59, 60], true) && inline_box_type_definition::has_private_materialized());
		if ($count >= 35) $records['mysqli_stmt'] = ['storage'=>Library_Opaque_Record::STORAGE];
		if ($count >= 28) $records[Library_Inline_Record::MYSQLI_STATUS] = Library_Inline_Record::MYSQLI_STATUS_HEADER;
		if ($count >= 46) {
			$records['mysqli_cursor'] = $records['mysqli_layout'] = ['storage'=>Library_Opaque_Record::STORAGE];
			ksort($records);
			if (!in_array(Runtime_Requirements::MYSQLI_CURSOR, $package->services ?? [], true)) throw $invalid;
		}
		if ($count >= 57) {
			$records['mysqli_batch'] = ['storage'=>Library_Opaque_Record::STORAGE];
			ksort($records);
		}
		if ($package->records !== $records || (!$boxed_rows && !in_array($count, [24, 28, 35, 36, 46, 47, 48, 49, 57, 58], true))
			|| array_diff(['mysqli-connector-companion', 'mysqli-query-result', 'authored-result-record'], $package->services ?? [])) throw $invalid;
		$db = Library_Opaque_Record::installed_type('mysqli', $package->nominal_headers) ?? throw $invalid;
		$rows = Library_Opaque_Record::installed_type('mysqli_result', $package->nominal_headers) ?? throw $invalid;
		$text = type_string::instance();
		$word = type_int64::instance();
		$inputs = [$text, $text, $text, $text, $word, $text];
		$labels = ['host', 'user', 'password', 'database', 'port', 'socket'];
		$bindings = [];
		foreach (['db_handle'=>$db, 'db_connect'=>$db->record_result()] as $name => $result) {
			$targets = [];
			for ($arity = 0; $arity <= 6; ++$arity) {
				$export = self::verified_export($package, $arity === 6 ? $name : $name . '_' . $arity,
					array_slice($inputs, 0, $arity), array_slice($labels, 0, $arity), $result, 47, $invalid);
				$targets[$arity] = $export;
			}
			$bindings[$name] = [new runtime_function($name, $inputs, $result, $export->symbol, '',
				required_parameters: 0, const_reference_mask: 47, required_module: 'runtime-mysqli', synchronous_reader: true), $targets];
		}
		$operations = [
			'db_query'=>[[$db, $text], ['db', 'sql'], aggregate_result_type_definition::of('result_or_bool', $rows), 3],
			'db_close'=>[[$db], ['db'], type_void::instance(), 1],
			'db_set_charset'=>[[$db, $text], ['db', 'charset'], type_bool::instance(), 3],
			'db_connect_errno'=>[[$db], ['db'], $word, 1],
			'db_connect_error'=>[[$db], ['db'], $text, 1],
			'db_errno_code'=>[[$db], ['db'], $word, 1],
			'db_error'=>[[$db], ['db'], $text, 1],
			'db_insert_id'=>[[$db], ['db'], $word, 1],
			'db_affected_rows'=>[[$db], ['db'], $word, 1],
			'db_result_num_rows'=>[[$rows], ['result'], $word, 1],
		];
		if ($boxed_rows) $operations['db_fetch_row'] = [[$rows], ['result'], library_value::dynamic_box->canonical(true), 1];
		if ($count >= 60) $operations['db_fetch_assoc'] = [[$rows], ['result'], library_value::dynamic_box->canonical(true), 1];
		if ($count >= 28) {
			$status = $package->nominal_headers[Library_Inline_Record::MYSQLI_STATUS]->declaration_nodes[0]->definition;
			$operations['db_transaction_status'] = [[$db], ['db'], $status, 1];
			foreach (['db_begin_transaction', 'db_commit', 'db_rollback'] as $name) {
				$operations[$name] = [[$db], ['db'], type_bool::instance(), 1];
			}
		}
		if ($count >= 35) {
			$stmt = Library_Opaque_Record::installed_type('mysqli_stmt', $package->nominal_headers) ?? throw $invalid;
			$operations += [
				'db_prepare'=>[[$db, $text], ['db', 'sql'], aggregate_result_type_definition::of('result_or_false', $stmt), 3],
				'db_statement_execute'=>[[$stmt], ['stmt'], type_bool::instance(), 1],
				'db_statement_close'=>[[$stmt], ['stmt'], type_void::instance(), 1],
				'db_stmt_errno_code'=>[[$stmt], ['stmt'], $word, 1],
				'db_stmt_error'=>[[$stmt], ['stmt'], $text, 1],
				'db_stmt_insert_id'=>[[$stmt], ['stmt'], $word, 1],
				'db_stmt_affected_rows'=>[[$stmt], ['stmt'], $word, 1],
			];
			if ($count >= 62) $operations['db_execute'] = [[$stmt, $text, library_value::dynamic_box->canonical(true)],
				['stmt', 'types', 'values'], type_bool::instance(), 3];
			if ($count >= 36) $operations['db_statement_get_result'] = [[$stmt], ['stmt'],
				aggregate_result_type_definition::of('result_or_false', $rows), 1];
			if ($count >= 46) {
				$cursor = Library_Opaque_Record::installed_type('mysqli_cursor', $package->nominal_headers) ?? throw $invalid;
				$layout = Library_Opaque_Record::installed_type('mysqli_layout', $package->nominal_headers) ?? throw $invalid;
				$truth = type_bool::instance();
				$operations += [
					'db_cursor_layout'=>[[$text], ['codes'], $layout, 1],
					'db_statement_open_typed_cursor'=>[[$stmt, $layout], ['stmt', 'layout'],
						aggregate_result_type_definition::of('result_or_false', $cursor), 3],
					'db_cursor_advance'=>[[$cursor], ['cursor'], $word, 1],
					'db_cursor_is_null'=>[[$cursor, $word], ['cursor', 'index'], $truth, 1],
					'db_cursor_get_int'=>[[$cursor, $word], ['cursor', 'index'], $word, 1],
					'db_cursor_get_float'=>[[$cursor, $word], ['cursor', 'index'], type_float64::instance(), 1],
					'db_cursor_get_string'=>[[$cursor, $word], ['cursor', 'index'], $text, 1],
					'db_cursor_close'=>[[$cursor], ['cursor'], $truth, 1],
					'db_cursor_errno'=>[[$cursor], ['cursor'], $word, 1],
					'db_cursor_error'=>[[$cursor], ['cursor'], $text, 1],
				];
				if ($count === 64) $operations['db_statement_open_cursor'] = [[$stmt], ['stmt'],
				aggregate_result_type_definition::of('result_or_false', $cursor), 1];
			if ($count >= 47) $operations['db_open_typed_cursor'] = [[$db, $text, $layout], ['db', 'sql', 'layout'],
					aggregate_result_type_definition::of('result_or_false', $cursor), 7];
			}
		}
		if ($count >= 57) {
			$batch = Library_Opaque_Record::installed_type('mysqli_batch', $package->nominal_headers) ?? throw $invalid;
			$truth = type_bool::instance();
			$operations += [
				'db_batch'=>[[], [], $batch, 0],
				'db_batch_add_ints'=>[[$batch, library_collection::for_identity('vector<int64>')], ['batch', 'values'], $truth, 3],
				'db_batch_add_floats'=>[[$batch, library_collection::for_identity('vector<float64>')], ['batch', 'values'], $truth, 3],
				'db_batch_add_strings'=>[[$batch, library_collection::for_identity('vector<string>')], ['batch', 'values'], $truth, 3],
				'db_batch_add_blobs'=>[[$batch, library_collection::for_identity('vector<string>')], ['batch', 'values'], $truth, 3],
				'db_batch_set_null'=>[[$batch, $word, $word], ['batch', 'column', 'row'], $truth, 1],
				'db_batch_clear'=>[[$batch], ['batch'], type_void::instance(), 1],
				'db_execute_batch_row'=>[[$stmt, $batch, $word], ['stmt', 'batch', 'row'], $truth, 3],
			];
			if ($count >= 58) $operations['db_execute_batch'] = [[$stmt, $batch], ['stmt', 'batch'], $truth, 3];
		}
		foreach ($operations as $name => [$inputs, $labels, $result, $reads]) {
			$export = self::verified_export($package, $name, $inputs, $labels, $result, $reads, $invalid);
			$source = new runtime_function($name, $inputs, $result, $export->symbol, '', const_reference_mask: $reads,
				receiver_method: true, retains_receiver: false, required_module: 'runtime-mysqli', synchronous_reader: true);
			$bindings[$name] = [$source, [count($inputs)=>$export]];
		}
		if ($count === 64) {
			$inputs = [$cursor, type_dynamic::instance()];
			$export = self::verified_export($package, 'db_cursor_next', $inputs, ['cursor', 'row'], $word, 1, $invalid, writes: 2);
			$source = new runtime_function('db_cursor_next', $inputs, $word, $export->symbol, '',
				reference_mask: 2, const_reference_mask: 1, receiver_method: true, retains_receiver: false,
				required_module: 'runtime-mysqli', synchronous_reader: true);
			$bindings['db_cursor_next'] = [$source, [2=>$export]];
		}
		if ($count >= 48) {
			if (!in_array(mysqli_retained_binding::SERVICE, $package->services ?? [], true)) throw $invalid;
			$bridge = self::verified_export($package, mysqli_retained_binding::BRIDGE,
				[$stmt, $text, $word, $word, $word], ['stmt', 'types', 'slots', 'count', 'text_view'],
				type_bool::instance(), 3, $invalid);
			if ($mixed_slots) {
				$bridge = self::verified_export($package, mysqli_retained_binding::MIXED_BRIDGE,
					[$stmt, $text, $word, $word, $word], ['stmt', 'types', 'slots', 'count', 'text_view'],
					type_bool::instance(), 3, $invalid);
			}
			$bindings['@retained-probe'] = [new mysqli_retained_binding($stmt, $bridge, $mixed_slots), []];
		}

		if ($count >= 49) {
			if (!in_array(mysqli_id_slice_binding::SERVICE, $package->services ?? [], true)) throw $invalid;
			$bridge = self::verified_export($package, mysqli_id_slice_binding::BRIDGE,
				[$stmt, $word, $word, $word, $word, $text, $word, $word],
				['stmt', 'ids', 'size', 'offset', 'count', 'types', 'tail', 'tail_count'],
				type_bool::instance(), 33, $invalid);
			$bindings['@id-slice'] = [new mysqli_id_slice_binding($stmt, $bridge), []];
		}

		return $bindings;
	}

	/**
	 * Require the exact ordinary operand layout behind an installed archive role.
	 * @param type_definition[] $inputs Canonical operand types in ABI order.
	 * @param string[] $labels Exported parameter names in the same order.
	 */
	private static function verified_export(library_package $package, string $key, array $inputs, array $labels, type_definition $result,
		int $references, \RuntimeException $invalid, int $writes = 0): library_function
	{
		$export = $package->exports['func:' . $key] ?? null;
		if (!$export instanceof library_function || $export->parameters !== $inputs || $export->parameter_names !== $labels
			|| $export->return_type_def() !== $result) throw $invalid;
		foreach ($inputs as $slot => $_) {
			if ($export->is_reference($slot) !== (bool)($writes & (1 << $slot))
				|| $export->is_const_reference($slot) !== (bool)($references & (1 << $slot))) throw $invalid;
		}
		return $export;
	}

	/** Verify the PHP RSS and shell roles from the selected process archive.
	 * @return array<string,array{runtime_function,array<int,library_function>}>
	 */
	public static function runtime_process_usage(library_package $package): array
	{
		$integer = type_int64::instance();
		$bool = type_bool::instance();
		$exports = count($package->exports);
		$invalid = new \RuntimeException('Incompatible Runtime 2 process RSS exports');
		$invalid_child = new \RuntimeException('Incompatible Runtime 2 process lifecycle exports');
		$operations = ['memory_get_usage' => 'current_rss', 'memory_get_peak_usage' => 'peak_rss'];
		$services = ['process-current-rss', 'process-peak-rss'];
		if ($exports >= 5) array_push($services, Runtime_Requirements::PROCESS_SHELL, 'canonical-string');
		$records = [];
		if ($exports >= 12) {
			array_push($services, Runtime_Requirements::PROCESS_CHILD, 'authored-result-record');
			$records = [
				'process_handle'=>['storage'=>Library_Opaque_Record::STORAGE],
				Library_Inline_Record::PROCESS_OUTPUT=>Library_Inline_Record::PROCESS_OUTPUT_HEADER,
			];
		}
		if ($exports >= 16) {
			$services[] = Runtime_Requirements::PROCESS_CHANNEL;
			$records = ['process_channel'=>['storage'=>Library_Opaque_Record::STORAGE]] + $records;
		}
		if ($exports === 20) {
			$services[] = Runtime_Requirements::PROCESS_FRAGMENT;
			$records = [
				'fragment_session'=>['storage'=>Library_Opaque_Record::STORAGE],
				'function_fragment'=>Library_Inline_Record::PROCESS_FRAGMENT_HEADER,
			] + $records;
		}
		if ($package->records !== $records) throw $exports >= 12 ? $invalid_child : $invalid;
		if (!in_array($exports, [4, 5, 12, 16, 20], true) || array_diff($services, $package->services ?? [])) throw $invalid;
		$bindings = [];
		foreach ($operations as $name => $operation) {
			$key = 'func:process\\' . $operation;
			$plain = $package->exports[$key] ?? null;
			$flag = $package->exports[$key . '_flag'] ?? null;
			if (!$plain instanceof library_function || $plain->parameters !== [] || $plain->return_type_def() !== $integer
				|| !$flag instanceof library_function || $flag->parameters !== [$bool] || $flag->parameter_names !== ['real_usage']
				|| $flag->return_type_def() !== $integer || $flag->is_reference(0) || $flag->is_const_reference(0)) {
				throw $invalid;
			}
			$source = new runtime_function($name, [$bool], $integer, $flag->symbol, '',
				required_parameters: 0, required_module: 'runtime-process', php_exact_inputs: 1);
			$bindings[$name] = [$source, [0=>$plain, 1=>$flag]];
		}
		if ($exports >= 5) {
			$text = type_string::instance();
			$result = library_value::sentinel_text->canonical(true);
			$export = $package->exports['func:process\\shell_output'] ?? null;
			if (!$export instanceof library_function || $export->parameters !== [$text]
				|| $export->parameter_names !== ['command'] || $export->return_type_def() !== $result
				|| $export->is_reference(0) || !$export->is_const_reference(0)) throw $invalid;
			$source = new runtime_function('shell_exec', [$text], $result, $export->symbol, '',
				const_reference_mask: 1, required_module: 'runtime-process', synchronous_reader: true);
			$bindings['shell_exec'] = [$source, [1=>$export]];
		}
		if ($exports >= 12) {
			$bindings += self::runtime_managed_process($package, $invalid_child);
		}
		if ($exports >= 16) {
			$bindings += self::runtime_process_channel($package, $invalid_child);
		}
		if ($exports === 20) {
			$bindings += self::runtime_process_fragment($package, $invalid_child);
		}
		return $bindings;
	}


	/**
	 * Verify the four ordinary channel signatures before binding public spellings.
	 * @return array<string,array{runtime_function,array<int,library_function>,bool}> Source bindings, targets by arity and PHP visibility flags, keyed by role.
	 */
	private static function runtime_process_channel(library_package $package, \RuntimeException $invalid): array
	{
		$channel = Library_Opaque_Record::installed_type('process_channel', $package->nominal_headers) ?? throw $invalid;
		$text = type_string::instance();
		$word = type_int64::instance();
		$void = type_void::instance();
		$open = [$text, library_value::strings->canonical(true), $text];
		$operations = [
			'open'=>[$open, ['executable', 'args', 'cwd'], $channel, 7, 0],
			'renew'=>[[$channel, $word], ['channel', 'timeout_ms'], $void, 1, 0],
			'step'=>[[$channel, $text, $word], ['channel', 'wire', 'sent'], $text, 3, 4],
			'close'=>[[$channel], ['channel'], $void, 1, 0],
		];
		$bindings = [];
		foreach ($operations as $operation => [$inputs, $labels, $result, $reads, $writes]) {
			$export = self::verified_export($package, 'channel_' . $operation, $inputs, $labels, $result, $reads, $invalid, $writes);
			$name = 'process_channel_' . $operation;
			$source = new runtime_function($name, $inputs, $result, $export->symbol, '', reference_mask: $writes,
				const_reference_mask: $reads, receiver_method: $operation !== 'open', retains_receiver: false,
				required_module: 'runtime-process', synchronous_reader: true, fresh_owner: $result === $text);
			$bindings[$name] = [$source, [count($inputs)=>$export], false];
		}
		return $bindings;
	}

	/**
	 * Verify the fragment worker's nominal session and managed value result.
	 * @return array<string,array{runtime_function,array<int,library_function>,bool}> Source bindings, targets by arity and PHP visibility flags, keyed by role.
	 */
	private static function runtime_process_fragment(library_package $package, \RuntimeException $invalid): array
	{
		$session = Library_Opaque_Record::installed_type('fragment_session', $package->nominal_headers) ?? throw $invalid;
		$fragment = $package->nominal_headers['function_fragment']->declaration_nodes[0]->definition;
		$text = type_string::instance();
		$word = type_int64::instance();
		$operations = [
			'fragment_open'=>[[$text, $text], ['php', 'script'], $session, 3],
			'fragment_register'=>[[$session, $text, $text], ['session', 'path', 'text'], $word, 7],
			'fragment_parse'=>[[$session, $word, $word], ['session', 'source', 'offset'], $fragment, 1],
			'fragment_close'=>[[$session], ['session'], type_void::instance(), 1],
		];
		$bindings = [];
		foreach ($operations as $name => [$inputs, $labels, $result, $reads]) {
			$export = self::verified_export($package, $name, $inputs, $labels, $result, $reads, $invalid);
			$source = new runtime_function($name, $inputs, $result, $export->symbol, '',
				const_reference_mask: $reads, required_module: 'runtime-process', synchronous_reader: true);
			$bindings[$name] = [$source, [count($inputs)=>$export], false];
		}
		return $bindings;
	}

	/**
	 * Apply the established opaque and managed-inline transports to the child roles.
	 * @return array<string,array{runtime_function,array<int,library_function>,bool}> Source bindings, targets by arity and PHP visibility flags, keyed by role.
	 */
	private static function runtime_managed_process(library_package $package, \RuntimeException $invalid): array
	{
		$handle = Library_Opaque_Record::installed_type('process_handle', $package->nominal_headers) ?? throw $invalid;
		$out = $package->nominal_headers['process_output']->declaration_nodes[0]->definition->record_result();
		$text = type_string::instance();
		$integer = type_int64::instance();
		$vector = library_value::strings->canonical(true);
		$truth = library_value::boolean_result->canonical(true);
		$inputs = [$text, $vector, $text, $integer, $text];
		$labels = ['executable', 'args', 'input', 'timeout_ms', 'cwd'];
		$result = $handle->record_result();
		$start = self::verified_export($package, 'managed_child_start', array_slice($inputs, 0, 4), array_slice($labels, 0, 4), $result, 7, $invalid);
		$at = self::verified_export($package, 'managed_child_start_at', $inputs, $labels, $result, 23, $invalid);
		$source = new runtime_function('process_start', $inputs, $result, $at->symbol, '', required_parameters: 4,
			const_reference_mask: 23, required_module: 'runtime-process', synchronous_reader: true);
		$bindings = ['process_start'=>[$source, [4=>$start, 5=>$at], false]];
		foreach (['poll'=>$truth, 'wait'=>$truth, 'stop'=>$truth, 'result'=>$out, 'close'=>$truth] as $operation => $type) {
			$export = self::verified_export($package, 'managed_child_' . $operation, [$handle], ['handle'], $type, 1, $invalid);
			$name = 'process_' . $operation;
			$source = new runtime_function($name, [$handle], $type, $export->symbol, '', const_reference_mask: 1,
				required_module: 'runtime-process', synchronous_reader: true);
			$bindings[$name] = [$source, [1=>$export], false];
		}
		return $bindings;
	}

	/** Verify the checked scalar rows and optional capture carriers.
	 * @return array{array<string,array{runtime_function,array<int,library_function>}>,array} */
	public static function runtime_regex(library_package $package): array
	{
		$text = type_string::instance();
		$word = type_int64::instance();
		$expected = [
			'regex_test' => [[2=>'test'], [$text, $text], library_value::boolean_result->canonical(true), ['pattern', 'subject']],
			'regex_find_span' => [[4=>'find_span'], [$text, $text, $word, $word], library_value::word_result->canonical(true),
				['pattern', 'subject', 'offset', 'end']],
		];
		$invalid = new \RuntimeException('Incompatible Runtime 2 regex exports');
		$services = ['regex-pcre2', 'canonical-string', 'authored-result-bool', 'authored-result-int'];
		$boxed_selection = isset($package->exports['func:regex\\preg_grep_mixed']);
		$graphemes = isset($package->exports['func:regex\\grapheme_count']);
		if ($graphemes !== isset($package->exports['func:regex\\grapheme_slice'])) throw $invalid;
		if ($graphemes) {
			$expected['string_grapheme_count'] = [[1=>'grapheme_count'], [$text], $word, ['text']];
			$expected['string_grapheme_slice'] = [[3=>'grapheme_slice'], [$text, $word, $word], $text, ['text', 'start', 'length']];
		}
		$count = count($package->exports) - ($boxed_selection ? 6 : 0) - ($graphemes ? 2 : 0);
		$records = $count >= 36 ? [Library_Regex_Offset::NAME=>Library_Regex_Offset::HEADER] : [];
		if ($count >= 114) $records = [Library_Regex_Offset::NULLABLE_NAME=>Library_Regex_Offset::NULLABLE_HEADER] + $records;
		if (!in_array($count, [2, 4, 6, 8, 10, 12, 15, 18, 21, 24, 27, 30, 33, 36, 38, 49, 64, 82, 86, 90, 98, 102, 106, 114, 146, 178, 184, 190, 196, 205, 223, 256, 257, 259, 263, 267, 275], true)
			|| count($package->artifacts) !== 2 || $package->records !== $records) throw $invalid;
		if ($count >= 4) {
			$expected['regex_match'] = [[2=>'numbered', 3=>'numbered_from'], [$text, $text, $word],
				library_value::false_strings->canonical(true), ['pattern', 'subject', 'offset']];
			$services[] = 'authored-sentinel-vector-string';
		}
		if ($count >= 6) {
			$expected['regex_match_named'] = [[2=>'named', 3=>'named_from'], [$text, $text, $word],
				library_value::false_string_hash->canonical(true), ['pattern', 'subject', 'offset']];
			$services[] = 'authored-sentinel-hash-string';
		}
		if ($count >= 8) {
			$expected['regex_match_all'] = [[2=>'repeated', 3=>'repeated_from'], [$text, $text, $word],
				library_value::false_string_rows->canonical(true), ['pattern', 'subject', 'offset']];
			$services[] = 'authored-sentinel-vector-string-rows';
		}
		if ($count >= 10) {
			$expected['regex_match_all_named'] = [[2=>'repeated_named', 3=>'repeated_named_from'], [$text, $text, $word],
				library_value::false_named_rows->canonical(true), ['pattern', 'subject', 'offset']];
			$services[] = 'authored-sentinel-vector-named-rows';
		}
		if ($count >= 12) {
			$expected['regex_match_all_pattern_order'] = [[2=>'pattern_order', 3=>'pattern_order_from'], [$text, $text, $word],
				library_value::false_string_rows->canonical(true), ['pattern', 'subject', 'offset']];
		}
		if ($count >= 15) {
			$expected['preg_match'] = [[3=>'preg_numbered', 4=>'preg_numbered_flags', 5=>'preg_numbered_from'],
				[$text, $text, library_value::strings->canonical(true), $word, $word],
				library_value::sentinel_word->canonical(true), ['pattern', 'subject', 'matches', 'flags', 'offset']];
			$services[] = Runtime_Requirements::REGEX_PREG_NUMBERED;
		}
		if ($count >= 18) {
			$expected['preg_match_all'] = [[3=>'preg_all_numbered', 4=>'preg_all_numbered_flags', 5=>'preg_all_numbered_from'],
				[$text, $text, library_collection::for_identity('vector<vector<string>>'), $word, $word],
				library_value::sentinel_word->canonical(true), ['pattern', 'subject', 'matches', 'flags', 'offset']];
		}
		if ($count >= 21) {
			$expected['preg_match_named'] = [[3=>'preg_named', 4=>'preg_named_flags', 5=>'preg_named_from'],
				[$text, $text, library_collection::for_identity('hash<string,string>'), $word, $word],
				library_value::sentinel_word->canonical(true), ['pattern', 'subject', 'matches', 'flags', 'offset']];
		}
		if ($count >= 24) {
			$expected['preg_match_all_named_rows'] = [[3=>'preg_all_named_rows', 4=>'preg_all_named_rows_flags', 5=>'preg_all_named_rows_from'],
				[$text, $text, library_collection::for_identity('vector<hash<string,string>>'), $word, $word],
				library_value::sentinel_word->canonical(true), ['pattern', 'subject', 'matches', 'flags', 'offset']];
		}
		if ($count >= 27) {
			$expected['preg_match_all_named_columns'] = [[3=>'preg_all_named_columns', 4=>'preg_all_named_columns_flags', 5=>'preg_all_named_columns_from'],
				[$text, $text, library_collection::for_identity('hash<vector<string>,string>'), $word, $word],
				library_value::sentinel_word->canonical(true), ['pattern', 'subject', 'matches', 'flags', 'offset']];
		}
		if ($count >= 30) {
			$expected['regex_quote'] = [[1=>'quote', 2=>'quote_with_delimiter'], [$text, $text],
				$text, ['text', 'delimiter']];
			$expected['regex_jit_available'] = [[0=>'jit_available'], [], type_bool::instance(), []];
		}
		if ($count >= 33) {
			$expected['regex_split'] = [[2=>'split', 3=>'split_limit', 4=>'split_flags'], [$text, $text, $word, $word],
				library_value::false_strings->canonical(true), ['pattern', 'subject', 'limit', 'flags']];
		}
		if ($count >= 36) {
			$offset_result = Library_Regex_Offset::installed_result(Library_Regex_Offset::OWNER, 'regex\\split_offsets', $package->nominal_headers);
			if ($offset_result === null) throw $invalid;
			$expected['preg_split_offsets'] = [[2=>'split_offsets', 3=>'split_offsets_limit', 4=>'split_offsets_flags'],
				[$text, $text, $word, $word], $offset_result, ['pattern', 'subject', 'limit', 'flags']];
			$services[] = Library_Regex_Offset::SERVICE;
		}
		if ($count >= 38) {
			$strings = library_collection::for_identity('vector<string>');
			$expected['regex_grep'] = [[2=>'grep'], [$text, $strings], library_value::false_strings->canonical(true), ['pattern', 'input']];
			$expected['preg_grep'] = [[2=>'preg_grep'], [$text, $strings], library_value::false_indexed_strings->canonical(true), ['pattern', 'input']];
			$services[] = 'authored-sentinel-hash-int-string';
		}
		if ($count >= 49) {
			$strings = library_collection::for_identity('vector<string>');
			$names = ['pattern', 'replacement', 'subject', 'limit', 'count'];
			$expected['regex_filter'] = [[3=>'filter', 4=>'filter_limit'], [$text, $text, $strings, $word],
				library_value::false_strings->canonical(true), array_slice($names, 0, 4)];
			foreach ([
				'indexed' => [$strings, library_value::false_indexed_strings],
				'int_keys' => [library_collection::for_identity('hash<string,int64>'), library_value::false_indexed_strings],
				'string_keys' => [library_collection::for_identity('hash<string,string>'), library_value::false_string_hash],
			] as $variant => [$subject, $result]) {
				$base = 'filter_' . $variant;
				$expected['preg_' . $base] = [[3=>$base, 4=>$base . '_limit', 5=>$base . '_count'],
					[$text, $text, $subject, $word, $word], $result->canonical(true), $names];
			}
		}
		if ($count >= 64) {
			$names = ['pattern', 'replacement', 'subject', 'limit', 'count'];
			$text_result = library_value::sentinel_text->canonical(true);
			$expected['regex_replace'] = [[3=>'replace_scalar', 4=>'replace_scalar_limit'], [$text, $text, $text, $word],
				$text_result, array_slice($names, 0, 4)];
			foreach ([
				'filter_scalar' => [$text, library_value::optional_text],
				'replace_scalar' => [$text, library_value::sentinel_text],
				'replace_vector' => [library_collection::for_identity('vector<string>'), library_value::false_strings],
				'replace_int_keys' => [library_collection::for_identity('hash<string,int64>'), library_value::false_indexed_strings],
				'replace_string_keys' => [library_collection::for_identity('hash<string,string>'), library_value::false_string_hash],
			] as $base => [$subject, $result]) {
				$expected['preg_' . $base] = [[3=>$base, 4=>$base . '_limit', 5=>$base . '_count'],
					[$text, $text, $subject, $word, $word], $result->canonical(true), $names];
			}
		}
		if ($count >= 184) {
			foreach (['numbered'=>'vector<nullable<string>>', 'named'=>'hash<nullable<string>,string>'] as $family => $identity) {
				$operation = 'preg_nullable_' . $family;
				$expected['preg_match_nullable_' . $family] = [[3=>$operation, 4=>$operation . '_flags', 5=>$operation . '_from'],
					[$text, $text, library_collection::nullable_regex_row($identity) ?? throw $invalid, $word, $word],
					library_value::sentinel_word->canonical(true), ['pattern', 'subject', 'matches', 'flags', 'offset']];
			}
		}
		if ($count >= 190) {
			foreach (['numbered'=>Library_Regex_Offset::VECTOR, 'named'=>Library_Regex_Offset::HASH] as $family => $identity) {
				$operation = 'preg_offset_' . $family;
				$expected['preg_match_offset_' . $family] = [[3=>$operation, 4=>$operation . '_flags', 5=>$operation . '_from'],
					[$text, $text, Library_Regex_Offset::installed_match_output($identity, $package->nominal_headers) ?? throw $invalid, $word, $word],
					library_value::sentinel_word->canonical(true), ['pattern', 'subject', 'matches', 'flags', 'offset']];
			}
		}
		if ($count >= 196) {
			foreach (['numbered'=>Library_Regex_Offset::NULLABLE_VECTOR, 'named'=>Library_Regex_Offset::NULLABLE_HASH] as $family => $identity) {
				$operation = 'preg_nullable_offset_' . $family;
				$expected['preg_match_nullable_offset_' . $family] = [[3=>$operation, 4=>$operation . '_flags', 5=>$operation . '_from'],
					[$text, $text, Library_Regex_Offset::installed_match_output($identity, $package->nominal_headers) ?? throw $invalid, $word, $word],
					library_value::sentinel_word->canonical(true), ['pattern', 'subject', 'matches', 'flags', 'offset']];
			}
		}
		if ($count >= 205) {
			foreach (['numbered'=>Library_Regex_Offset::NUMBERED_MATRIX, 'named_rows'=>Library_Regex_Offset::NAMED_ROWS,
				'named_columns'=>Library_Regex_Offset::NAMED_COLUMNS] as $family => $identity) {
				$operation = 'preg_all_offset_' . $family;
				$expected['preg_match_all_offset_' . $family] = [[3=>$operation, 4=>$operation . '_flags', 5=>$operation . '_from'],
					[$text, $text, Library_Regex_Offset::installed_match_output($identity, $package->nominal_headers) ?? throw $invalid, $word, $word],
					library_value::sentinel_word->canonical(true), ['pattern', 'subject', 'matches', 'flags', 'offset']];
			}
		}
		if ($count >= 223) {
			foreach ([
				'nullable_numbered'=>library_collection::NULLABLE_NUMBERED_MATRIX,
				'nullable_named_rows'=>library_collection::NULLABLE_NAMED_ROWS,
				'nullable_named_columns'=>library_collection::NULLABLE_NAMED_COLUMNS,
				'nullable_offset_numbered'=>Library_Regex_Offset::NULLABLE_NUMBERED_MATRIX,
				'nullable_offset_named_rows'=>Library_Regex_Offset::NULLABLE_NAMED_ROWS,
				'nullable_offset_named_columns'=>Library_Regex_Offset::NULLABLE_NAMED_COLUMNS,
			] as $family => $identity) {
				$output = library_collection::nullable_regex_row($identity)
					?? Library_Regex_Offset::installed_match_output($identity, $package->nominal_headers) ?? throw $invalid;
				$operation = 'preg_all_' . $family;
				$expected['preg_match_all_' . $family] = [[3=>$operation, 4=>$operation . '_flags', 5=>$operation . '_from'],
					[$text, $text, $output, $word, $word], library_value::sentinel_word->canonical(true),
					['pattern', 'subject', 'matches', 'flags', 'offset']];
			}
		}
		$fixed = [];
		if ($count >= 256) {
			$expected['preg_match'][0] = [2=>'preg_without_output'] + $expected['preg_match'][0];
			$fixed = Library_Regex_Fixed_Order::routes();
			foreach ($fixed as $role => [, $operation, $identity]) {
				$output = library_collection::for_identity($identity) ?? library_collection::nullable_regex_row($identity)
					?? Library_Regex_Offset::installed_match_output($identity, $package->nominal_headers) ?? throw $invalid;
				$expected[$role] = [[3=>$operation, 4=>$operation . '_from'], [$text, $text, $output, $word],
					library_value::sentinel_word->canonical(true), ['pattern', 'subject', 'matches', 'offset']];
			}
		}
		if ($count >= 259) {
			if (!inline_box_type_definition::has_private_packed_history()) throw $invalid;
			$expected['preg_match_boxed'] = [[3=>'preg_boxed', 4=>'preg_boxed_flags', 5=>'preg_boxed_from'],
				[$text, $text, library_value::mixed_box->canonical(true), $word, $word],
				library_value::sentinel_word->canonical(true), ['pattern', 'subject', 'matches', 'flags', 'offset']];
			$services[] = library_value::BOXED_SERVICE;
		}
		if ($count === 257 || $count >= 263) {
			$expected['preg_match_all'][0] = [2=>'preg_all_without_output'] + $expected['preg_match_all'][0];
		}
		if ($count >= 263) {
			$expected['preg_match_all_boxed'] = [[3=>'preg_all_boxed', 4=>'preg_all_boxed_flags', 5=>'preg_all_boxed_from'],
				[$text, $text, library_value::mixed_box->canonical(true), $word, $word],
				library_value::sentinel_word->canonical(true), ['pattern', 'subject', 'matches', 'flags', 'offset']];
		}
		if ($boxed_selection) {
			if ($count < 263 || !inline_box_type_definition::has_private_packed_history()) throw $invalid;
			$mixed = library_value::mixed_box->canonical(true);
			$result = library_value::sentinel_mixed->canonical(true);
			$expected['preg_grep_mixed'] = [[2=>'preg_grep_mixed'], [$text, $mixed], $result, ['pattern', 'input']];
			$expected['preg_filter_mixed'] = [[3=>'filter_mixed', 4=>'filter_mixed_limit', 5=>'filter_mixed_count'],
				[$text, $text, $mixed, $word, $word], $result, ['pattern', 'replacement', 'subject', 'limit', 'count']];
			$services[] = library_value::MIXED_SENTINEL_SERVICE;
		}
		if (array_diff($services, $package->services ?? [])) throw $invalid;
		$bindings = [];
		foreach ($expected as $name => [$operations, $parameters, $result, $names]) {
			$writable = isset($fixed[$name]) ? 4 : match ($name) {
				'regex_find_span' => 8,
				'preg_match', 'preg_match_all', 'preg_match_named', 'preg_match_all_named_rows', 'preg_match_all_named_columns',
				'preg_match_nullable_numbered', 'preg_match_nullable_named', 'preg_match_offset_numbered', 'preg_match_offset_named',
				'preg_match_nullable_offset_numbered', 'preg_match_nullable_offset_named',
				'preg_match_all_offset_numbered', 'preg_match_all_offset_named_rows', 'preg_match_all_offset_named_columns',
				'preg_match_all_nullable_numbered', 'preg_match_all_nullable_named_rows', 'preg_match_all_nullable_named_columns',
				'preg_match_all_nullable_offset_numbered', 'preg_match_all_nullable_offset_named_rows',
				'preg_match_all_nullable_offset_named_columns', 'preg_match_boxed', 'preg_match_all_boxed' => 4,
				'preg_filter_indexed', 'preg_filter_int_keys', 'preg_filter_string_keys', 'preg_filter_scalar', 'preg_filter_mixed',
				'preg_replace_scalar', 'preg_replace_vector', 'preg_replace_int_keys', 'preg_replace_string_keys' => 16,
				default => 0,
			};
			$readonly = 0;
			foreach ($parameters as $i => $type) {
				if ($type === $text || ($type instanceof library_collection && !($writable & (1 << $i)))) $readonly |= 1 << $i;
			}
			$targets = [];
			foreach ($operations as $arity => $operation) {
				$export = $package->exports['func:regex\\' . $operation] ?? null;
				if (!$export instanceof library_function || $export->parameters !== array_slice($parameters, 0, $arity)
					|| $export->return_type_def() !== $result || $export->parameter_names !== array_slice($names, 0, $arity)) throw $invalid;
				foreach ($export->parameters as $i => $type) {
					if ($export->is_reference($i) !== (bool)($writable & (1 << $i))
						|| $export->is_const_reference($i) !== (bool)($readonly & (1 << $i))) throw $invalid;
				}
				$targets[$arity] = $export;
			}
			$public_name = $fixed[$name][0] ?? match ($name) {
				'preg_match_named', 'preg_match_nullable_numbered', 'preg_match_nullable_named',
				'preg_match_offset_numbered', 'preg_match_offset_named',
				'preg_match_nullable_offset_numbered', 'preg_match_nullable_offset_named', 'preg_match_boxed' => 'preg_match',
				'preg_match_all_named_rows', 'preg_match_all_named_columns', 'preg_match_all_offset_numbered',
				'preg_match_all_offset_named_rows', 'preg_match_all_offset_named_columns',
				'preg_match_all_nullable_numbered', 'preg_match_all_nullable_named_rows', 'preg_match_all_nullable_named_columns',
				'preg_match_all_nullable_offset_numbered', 'preg_match_all_nullable_offset_named_rows',
				'preg_match_all_nullable_offset_named_columns', 'preg_match_all_boxed' => 'preg_match_all',
				'preg_grep_mixed' => 'preg_grep',
				'preg_filter_indexed', 'preg_filter_int_keys', 'preg_filter_string_keys', 'preg_filter_scalar', 'preg_filter_mixed' => 'preg_filter',
				'preg_replace_scalar', 'preg_replace_vector', 'preg_replace_int_keys', 'preg_replace_string_keys' => 'preg_replace',
				default => $name,
			};
			$source = new runtime_function($public_name, $parameters, $result, end($targets)->symbol, '',
				required_parameters: array_key_first($operations),
				reference_mask: $writable, const_reference_mask: $readonly, required_module: 'runtime-regex',
				parameter_names: $names, synchronous_reader: true);
			$bindings[$name] = [$source, $targets];
		}
		$rules = $count >= 82 ? self::runtime_regex_rules($package, $boxed_selection) : [];
		if ($count >= 86) {
			[$callbacks, $ordered_callbacks] = self::runtime_regex_callbacks($package, $count);
			$bindings += $callbacks;
			$rules[] = $ordered_callbacks;
		}
		return [$bindings, $rules];
	}

	/**
	 * Verify the exact synchronous capture callback transport and expose the supported arities.
	 * @return array{array<string,array{runtime_function,array<int,library_function>}>,array<string,library_function>} Public signatures and ordered writers keyed by source symbol.
	 */
	private static function runtime_regex_callbacks(library_package $package, int $count): array
	{
		$text = type_string::instance();
		$word = type_int64::instance();
		$callback_rows = [Library_Regex_Callback::NUMBERED];
		if ($count >= 90) $callback_rows[] = Library_Regex_Callback::NAMED;
		if ($count >= 98) array_push($callback_rows, Library_Regex_Callback::NULLABLE_NUMBERED, Library_Regex_Callback::NULLABLE_NAMED);
		if ($count >= 102) $callback_rows[] = Library_Regex_Callback::OFFSET_NUMBERED;
		if ($count >= 106) $callback_rows[] = Library_Regex_Callback::OFFSET_NAMED;
		if ($count >= 114) array_push($callback_rows, Library_Regex_Callback::NULLABLE_OFFSET_NUMBERED, Library_Regex_Callback::NULLABLE_OFFSET_NAMED);
		if ($count >= 267) $callback_rows[] = Library_Regex_Callback::BOXED;
		$labels = ['pattern', 'callback', 'subject', 'limit', 'count', 'flags'];
		$bindings = [];
		$ordered = [];
		$invalid = new \RuntimeException('Incompatible Runtime 2 regex callback exports');
		foreach ([
			'scalar' => [$text, library_value::sentinel_text],
			'vector' => [library_collection::for_identity('vector<string>'), library_value::false_strings],
			'int_keys' => [library_collection::for_identity('hash<string,int64>'), library_value::false_indexed_strings],
			'string_keys' => [library_collection::for_identity('hash<string,string>'), library_value::false_string_hash],
		] as $family => [$subject, $result]) {
			foreach ($callback_rows as $identity) {
				$prefix = Library_Regex_Callback::prefix($identity);
				$parameters = [$text, Library_Regex_Callback::installed($identity, $package->nominal_headers), $subject, $word, $word, $word];
				$return = $result->canonical(true);
				$export = $package->exports['func:regex\\callback_' . $prefix . $family] ?? null;
				if (!$export instanceof library_function || $export->parameters !== $parameters
					|| $export->return_type_def() !== $return || $export->parameter_names !== $labels) throw $invalid;
				foreach ($parameters as $slot => $_) {
					if ($export->is_reference($slot) !== ($slot === 4) || $export->is_const_reference($slot) !== ($slot < 3)) throw $invalid;
				}
				$source = new runtime_function('preg_replace_callback', $parameters, $return, $export->symbol, '',
					required_parameters: 3, reference_mask: 16, const_reference_mask: 7, required_module: 'runtime-regex',
					parameter_names: $labels, synchronous_reader: true);
				$key = $prefix === '' && $family === 'scalar' ? 'preg_replace_callback' : 'preg_replace_callback_' . $prefix . $family;
				$bindings[$key] = [$source, array_fill(3, 4, $export)];
				if ($count >= 146 && ($identity !== Library_Regex_Callback::BOXED || $count >= 275)) {
					$writer = $package->exports['func:regex\\callback_rules_' . $prefix . $family] ?? null;
					$ordered_parameters = $parameters;
					$ordered_parameters[0] = library_collection::for_identity('vector<string>');
					if (!$writer instanceof library_function || $writer->parameters !== $ordered_parameters
						|| $writer->return_type_def() !== $return || $writer->parameter_names !== $labels) throw $invalid;
					foreach ($ordered_parameters as $slot => $_) {
						if ($writer->is_reference($slot) !== ($slot === 4) || $writer->is_const_reference($slot) !== ($slot < 3)) throw $invalid;
					}
					$ordered[$source->symbol] = $writer;
				}
				if ($count >= 178 && ($identity !== Library_Regex_Callback::BOXED || $count >= 275)) {
					$table = $package->exports['func:regex\\callback_table_' . $prefix . $family] ?? null;
					$table_type = library_collection::regex_callback_table($parameters[1]);
					$table_parameters = [$table_type, $subject, $word, $word, $word];
					$table_labels = ['pattern', 'subject', 'limit', 'count', 'flags'];
					if (!$table instanceof library_function || $table->parameters !== $table_parameters
						|| $table->return_type_def() !== $return || $table->parameter_names !== $table_labels) throw $invalid;
					foreach ($table_parameters as $slot => $_) {
						if ($table->is_reference($slot) !== ($slot === 3) || $table->is_const_reference($slot) !== ($slot < 2)) throw $invalid;
					}
					$table_source = new runtime_function('preg_replace_callback_array', $table_parameters, $return, $table->symbol, '',
						required_parameters: 2, reference_mask: 8, const_reference_mask: 3, required_module: 'runtime-regex',
						parameter_names: $table_labels, synchronous_reader: true);
					$table_key = 'preg_replace_callback_array' . ($prefix === '' && $family === 'scalar' ? '' : '_' . $prefix . $family);
					$bindings[$table_key] = [$table_source, array_fill(2, 4, $table)];
					if ($prefix === '' && $family === 'scalar') {
						$general_table = new runtime_function('regex_replace_callback_array', array_slice($table_parameters, 0, 3),
							$return, $table->symbol, '', required_parameters: 2, const_reference_mask: 3,
							required_module: 'runtime-regex', synchronous_reader: true);
						$bindings['regex_replace_callback_array'] = [$general_table, [2=>$table, 3=>$table]];
					}
				}
				if ($prefix === '' && $family === 'scalar') {
					$general = new runtime_function('regex_replace_callback', array_slice($parameters, 0, 4), $return, $export->symbol, '',
						required_parameters: 3, const_reference_mask: 7, required_module: 'runtime-regex',
						parameter_names: array_slice($labels, 0, 4), synchronous_reader: true);
					$bindings['regex_replace_callback'] = [$general, [3=>$export, 4=>$export]];
				}
			}
		}
		return [$bindings, $ordered];
	}

	/**
	 * Verify the ordered rule entry points and the two canonical hash readers.
	 * @return array{array<string,array<string,array<string,library_function>>>,array<string,library_function>} Writers by operation, subject and replacement form, followed by collection readers keyed by type.
	 */
	private static function runtime_regex_rules(library_package $package, bool $boxed_selection): array
	{
		$text = type_string::instance();
		$word = type_int64::instance();
		$list = library_collection::for_identity('vector<string>');
		$integer_keys = library_collection::for_identity('hash<string,int64>');
		$string_keys = library_collection::for_identity('hash<string,string>');
		$find = static function(string $name, array $parameters, type_definition $result, array $labels, int $readonly, int $writable) use ($package): library_function {
			$export = $package->exports['func:regex\\' . $name] ?? null;
			$invalid = new \RuntimeException('Incompatible Runtime 2 ordered regex rule export');
			if (!$export instanceof library_function || $export->parameters !== $parameters
				|| $export->return_type_def() !== $result || $export->parameter_names !== $labels) throw $invalid;
			foreach ($parameters as $slot => $_) {
				if ($export->is_reference($slot) !== (bool)($writable & (1 << $slot))
					|| $export->is_const_reference($slot) !== (bool)($readonly & (1 << $slot))) throw $invalid;
			}
			return $export;
		};
		$readers = [
			$integer_keys->name => $find('rule_values_int', [$integer_keys, $word, $word], $list, ['source', 'limit', 'stop'], 1, 0),
			$string_keys->name => $find('rule_values_string', [$string_keys, $word, $word], $list, ['source', 'limit', 'stop'], 1, 0),
		];
		$operations = [];
		foreach (['filter', 'replace'] as $mode) {
			foreach ([
				'scalar' => [$text, $mode === 'filter' ? library_value::optional_text : library_value::sentinel_text],
				'vector' => [$list, $mode === 'filter' ? library_value::false_indexed_strings : library_value::false_strings],
				'int_keys' => [$integer_keys, library_value::false_indexed_strings],
				'string_keys' => [$string_keys, library_value::false_string_hash],
			] as $family => [$subject, $result]) {
				foreach (['literal'=>$text, 'list'=>$list] as $kind => $replacement) {
					$name = $mode . '_' . $family . '_rule_' . $kind;
					$operations['preg_' . $mode][$subject->name][$kind] = $find($name, [$list, $replacement, $subject, $word, $word],
						$result->canonical(true), ['pattern', 'replacement', 'subject', 'limit', 'count'], 7, 16);
				}
			}
		}
		if ($boxed_selection) {
			$mixed = library_value::mixed_box->canonical(true);
			$result = library_value::sentinel_mixed->canonical(true);
			foreach (['literal'=>$text, 'list'=>$list] as $kind => $replacement) {
				$operations['preg_filter']['mixed'][$kind] = $find('filter_mixed_rule_' . $kind,
					[$list, $replacement, $mixed, $word, $word], $result, ['pattern', 'replacement', 'subject', 'limit', 'count'], 3, 16);
			}
		}
		return [$operations, $readers];
	}

	/** Select the fixed arities of the installed fields roles.
	 * @return array<string,array{runtime_function,array<int,library_function>}>
	 */
	public static function runtime_fields(library_package $package): array
	{
		$roles = self::catalog('collections-v3');
		$text = type_string::instance();
		$list = library_value::strings->canonical(runtime_2: true);
		$word = type_int64::instance();
		$integer_keys = library_collection::for_identity('hash<string,int64>');
		$string_keys = library_collection::for_identity('hash<string,string>');
		$split = new runtime_function('explode', [$text, $text, $word], $list, 'fields.explode', '',
			required_parameters: 2, const_reference_mask: 3, synchronous_reader: true);
		$join = new runtime_function('implode', [$text, $list], $text, 'fields.implode', '',
			const_reference_mask: 3, synchronous_reader: true);
		$join_integers = new runtime_function('implode', [$text, $integer_keys], $text, 'fields.implode_integer_keys', '',
			const_reference_mask: 3, synchronous_reader: true);
		$join_strings = new runtime_function('implode', [$text, $string_keys], $text, 'fields.implode_string_keys', '',
			const_reference_mask: 3, synchronous_reader: true);
		$csv = new runtime_function('str_getcsv', [$text, $text, $text, $text], $list, 'fields.str_getcsv', '',
			required_parameters: 1, const_reference_mask: 15, synchronous_reader: true);
		$split_cpp = new runtime_function('split', [$text, $text, $word], $list, 'fields.split_cpp', '',
			required_parameters: 2, const_reference_mask: 3, synchronous_reader: true);
		$split_js = new runtime_function('split', [$text, $text, $word], $list, 'fields.split_js', '',
			required_parameters: 2, const_reference_mask: 3, synchronous_reader: true);
		$join_cpp = new runtime_function('join', [$list, $text], $text, 'fields.join_cpp', '',
			const_reference_mask: 3, synchronous_reader: true);
		$join_js = new runtime_function('join', [$list, $text], $text, 'fields.join_js', '',
			const_reference_mask: 3, synchronous_reader: true);
		$operations = [
			'php:func:explode' => [$split, $roles['php:func:explode']],
			'overload:2:vector<string>:php:func:implode' => [$join, $roles['overload:2:vector<string>:php:func:implode']],
			'overload:2:hash<string,int64>:php:func:implode' => [$join_integers, $roles['overload:2:hash<string,int64>:php:func:implode']],
			'overload:2:hash<string,string>:php:func:implode' => [$join_strings, $roles['overload:2:hash<string,string>:php:func:implode']],
			'php:func:str_getcsv' => [$csv, $roles['php:func:str_getcsv']],
			'cpp:string:split' => [$split_cpp, $roles['cpp:string:split']],
			'js:string:split' => [$split_js, $roles['js:string:split']],
			'cpp:func:join' => [$join_cpp, $roles['cpp:func:join']],
			'js:vector<string>:join' => [$join_js, $roles['js:vector<string>:join']],
		];
		if (isset($package->exports['func:fields\\validate_utf8'])) {
			$source = new runtime_function('string_utf8_is_valid', [$text], type_bool::instance(), 'fields.validate_utf8', '',
				const_reference_mask: 1, synchronous_reader: true);
			$operations['general:func:string_utf8_is_valid'] = [$source, ['validate_utf8']];
		}
		$byte_search = ['byte_predicate_first', 'byte_predicate_from'];
		$has_byte_search = array_any($byte_search, static fn(string $name): bool => isset($package->exports['func:fields\\' . $name]));
		if ($has_byte_search) {
			$source = new runtime_function('string_byte_find_if', [$text, callback_type_definition::byte_predicate(), $word],
				library_value::sentinel_word->canonical(runtime_2: true), 'fields.byte_predicate', '',
				required_parameters: 2, const_reference_mask: 1);
			$operations['general:func:string_byte_find_if'] = [$source, $byte_search];
		}
		$codepoints = [
			'count_codepoints' => ['string_utf8_codepoint_count', [$text], $word],
			'codepoint_at' => ['string_utf8_codepoint_at', [$text, $word], $word],
			'slice_codepoints' => ['string_utf8_slice_codepoints', [$text, $word, $word], $text],
		];
		foreach ($codepoints as $export => [$name, $parameters, $result]) {
			if (!isset($package->exports['func:fields\\' . $export])) continue;
			$source = new runtime_function($name, $parameters, $result, 'fields.' . $export, '',
				const_reference_mask: 1, synchronous_reader: true);
			$operations['general:func:' . $name] = [$source, [$export]];
		}
		if (isset($package->exports['func:fields\\digest_hex'])) {
			$source = new runtime_function('content_sha256', [$text], $text, 'fields.digest_hex', '',
				const_reference_mask: 1, synchronous_reader: true);
			$operations['general:func:content_sha256'] = [$source, ['digest_hex']];
		}
		if (isset($package->exports['func:fields\\fingerprint_hex'])) {
			$source = new runtime_function('hash_string', [$text], $text, 'fields.fingerprint_hex', '',
				const_reference_mask: 1, synchronous_reader: true);
			$operations['general:func:hash_string'] = [$source, ['fingerprint_hex']];
		}
		$decode = $roles['php:func:hex2bin'];
		if (isset($package->exports['func:fields\\' . $decode[0]])) {
			$sentinel = library_value::sentinel_text->canonical(runtime_2: true);
			$source = new runtime_function('hex2bin', [$text], $sentinel, 'fields.hex2bin', '',
				const_reference_mask: 1, synchronous_reader: true);
			$operations['php:func:hex2bin'] = [$source, $decode];
		}
		$decrement = $roles['php:func:str_decrement'];
		$decrement_export = $package->exports['func:fields\\' . $decrement[0]] ?? null;
		if ($decrement_export instanceof library_function) {
			$source = new runtime_function('str_decrement', [$text], $text, 'fields.str_decrement', '',
				const_reference_mask: 1, parameter_names: ['string'], synchronous_reader: true);
			$operations['php:func:str_decrement'] = [$source, $decrement];
		}
		$html = $roles['php:func:htmlspecialchars'];
		$has_html = array_any($html, static fn($name) => isset($package->exports['func:fields\\' . $name]));
		if ($has_html) {
			$source = new runtime_function('htmlspecialchars', [$text, $word, type_nullable_string::instance(), type_bool::instance()],
				$text, 'fields.htmlspecialchars', '', required_parameters: 1, const_reference_mask: 5, synchronous_reader: true);
			$operations['php:func:htmlspecialchars'] = [$source, $html];
		}
		$replace_first = $roles['php:func:str_replace_first'];
		if (isset($package->exports['func:fields\\' . $replace_first[0]])) {
			$source = new runtime_function('str_replace_first', [$text, $text, $text], $text, 'fields.str_replace_first', '',
				const_reference_mask: 7, synchronous_reader: true);
			$operations['php:func:str_replace_first'] = [$source, $replace_first];
		}
		$sentinel = library_value::sentinel_text->canonical(runtime_2: true);
		foreach (['stristr', 'strstr', 'strchr', 'strrchr'] as $name) {
			$key = 'php:func:' . $name;
			$search = $roles[$key];
			if (!array_any($search, static fn($export) => isset($package->exports['func:fields\\' . $export]))) continue;
			$source = new runtime_function($name, [$text, $text, type_bool::instance()], $sentinel, 'fields.' . $name, '',
				required_parameters: 2, const_reference_mask: 3, parameter_names: ['haystack', 'needle', 'before_needle'],
				synchronous_reader: true);
			$operations[$key] = [$source, $search];
		}
		$byte_set = $roles['php:func:strpbrk'];
		$has_byte_set = isset($package->exports['func:fields\\' . $byte_set[0]]);
		if ($has_byte_set) {
			$source = new runtime_function('strpbrk', [$text, $text], $sentinel, 'fields.strpbrk', '',
				const_reference_mask: 3, parameter_names: ['string', 'characters'], synchronous_reader: true);
			$operations['php:func:strpbrk'] = [$source, $byte_set];
		}
		$invalid = new \RuntimeException('Incompatible Runtime 2 fields exports');
		$services = $package->services ?? [];
		// Ordinary exports remain available through an explicit package import. Only the fixed table grants roles.
		if ($package->records || array_any($package->exports, static fn($export) => !$export instanceof library_function)
			|| !isset($package->providers['collections'])
			|| !in_array('canonical-string', $services, true)
			|| in_array('authored-root-throw', $services, true) !== ($decrement_export instanceof library_function || $has_html || $has_byte_search || $has_byte_set)
			|| ($decrement_export instanceof library_function && $decrement_export->parameter_names !== ['string'])) throw $invalid;
		$bindings = [];
		foreach ($operations as $key => [$source, $names]) {
			$targets = [];
			foreach ($names as $offset => $name) {
				$arity = $source->required_parameters + $offset;
				$target = $package->exports['func:fields\\' . $name] ?? null;
				if (!($target instanceof library_function) || $target->parameters !== array_slice($source->parameters, 0, $arity)
					|| $target->return_type_def() !== $source->return_type_def()) throw $invalid;
				foreach ($target->parameters as $slot => $_) {
					if ($target->is_reference($slot) || $target->is_const_reference($slot) !== $source->is_const_reference($slot)) {
						throw $invalid;
					}
				}
				$targets[$arity] = $target;
			}
			$bindings[$key] = [$source, $targets];
		}
		return $bindings;
	}

	/** Only the authorized module operation may project its trailing arguments into a formatter. */
	public static function sink(runtime_function $source): ?runtime_function
	{
		if ($source->service_name !== 'io:write_csv') return null;
		$sink = runtime_functions::resolve('general:func:io_write');
		if (!$sink instanceof runtime_function || $sink->required_module !== $source->required_module
			|| $sink->parameters !== [$source->parameters[0], type_string::instance()]
			|| $sink->return_type_def() !== $source->return_type_def()
			|| !$sink->is_const_reference(0) || !$sink->is_const_reference(1) || !$source->is_const_reference(0)) {
			throw new \RuntimeException('Incompatible SDK write sink');
		}
		return $sink;
	}

	/**
	 * Validate every enabled alias against generated source facts and ordinary package declarations.
	 * @param array<string,list<string>> $enabled Export names in increasing supplied arity.
	 * @param array<string,library_function|library_generic> $exports
	 * @param array<string,array<int,string>> $native
	 * @return array<string,array<int,string>>
	 */
	public static function bind(array $enabled /** array<string,list<string>> */, array $exports /** array<string,library_function|library_generic> */,
		array $native /** array<string,array<uint32,string>> */): array /** array<string,array<uint32,string>> */
	{
		$aliases = [];
		$roles = self::catalog();
		foreach ($enabled as $key => $names) {
			if (($roles[$key] ?? null) !== $names || !is_array($names)) throw new \RuntimeException('Unknown SDK field alias');
			[$source, $selected] = str_starts_with($key, 'overload:') ? runtime_overloads::published_variant($key) : [runtime_functions::resolve($key), null];
			$sink = $source instanceof runtime_function ? self::sink($source) : null;
			$skip = (int)($sink !== null);
			if (!$source instanceof runtime_function || ($source->required_module !== null && !$sink)
				|| count($names) !== ($selected === null ? count($source->parameters) - $source->required_parameters + 1 : 1)) {
				throw new \RuntimeException("Incompatible SDK field alias: $key");
			}
			foreach ($names as $offset => $name) {
				if (!is_string($name)) throw new \RuntimeException('Expected SDK field export name');
				$arity = $selected ?? $source->required_parameters + $offset;
				if (isset($native[$source->role_key()][$arity])) throw new \RuntimeException("Conflicting SDK field provider: $key");
				$export = 'func:fields\\' . $name;
				$fn = $exports[$export] ?? null;
				if (!$fn instanceof library_function || ($sink ? $sink->parameters[1] : $source->return_type_def()) !== $fn->return_type_def()
					|| array_slice($source->parameters, $skip, $arity - $skip) !== $fn->parameters) {
					throw new \RuntimeException("Incompatible SDK field export: $name");
				}
				foreach ($fn->parameters as $slot => $type) {
					if ($source->is_reference($slot + $skip) !== $fn->is_reference($slot) || $source->is_const_reference($slot + $skip) !== $fn->is_const_reference($slot)) {
						throw new \RuntimeException("Incompatible SDK field parameter: $name");
					}
				}
				$existing = $aliases[$source->role_key()][$arity] ?? null;
				if ($existing !== null && $existing !== $export) throw new \RuntimeException("Conflicting SDK field alias: $key");
				$aliases[$source->role_key()][$arity] = $export;
			}
		}
		return $aliases;
	}
}
