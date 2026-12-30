<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/cooperative_archive.php';
require_once __DIR__ . '/sparse_provider.php';
require_once __DIR__ . '/worker_archive.php';
require_once __DIR__ . '/../../metadata/embedded_target.php';

/** Compiler-owned physical contracts. Projects cannot supply their own bindings. */
final class Llvm2_Target
{
	/** CONSTANTS */
	/** The optional math companion uses the target's binary64 C ABI. */
	public const array NUMERIC_POWER_EXTERNAL = ['float_power'=>['pow', 'double', ['double', 'double']]];

	/** Installer-owned system DSO plans indexed by private emitted bundle markers. */
	public const array SYSTEM_COMPANIONS = [
		'runtime_numeric_power_math' => [Runtime_Requirements::BINARY64_POWER, null, 'numeric_power_math', 'libm.so.6', 'numeric power system math'],
		'runtime_strtotime_math' => ['datetime-strtotime-companion', 'runtime-datetime-strtotime', 'datetime_strtotime_math', 'libm.so.6', 'strtotime system math'],
		'runtime_ui_gtk' => [Runtime_Requirements::UI_GTK, 'runtime-ui', 'ui_gtk3_library', 'libgtk-3.so.0', 'GTK 3'],
		'runtime_ui_gobject' => [Runtime_Requirements::UI_GTK, 'runtime-ui', 'ui_gobject_library', 'libgobject-2.0.so.0', 'GObject'],
		'runtime_ui_glib' => [Runtime_Requirements::UI_GTK, 'runtime-ui', 'ui_glib_library', 'libglib-2.0.so.0', 'GLib'],
		'runtime_webview_webkit' => [Runtime_Requirements::WEBVIEW_HOST, 'runtime-ui', 'webview_webkit_library', 'libwebkit2gtk-4.1.so.0', 'Webview webkit'],
		'runtime_webview_jsc' => [Runtime_Requirements::WEBVIEW_HOST, 'runtime-ui', 'webview_jsc_library', 'libjavascriptcoregtk-4.1.so.0', 'Webview jsc'],
		'runtime_webview_json' => [Runtime_Requirements::WEBVIEW_HOST, 'runtime-ui', 'webview_json_library', 'libjson-glib-1.0.so.0', 'Webview json'],
		'runtime_webview_gio' => [Runtime_Requirements::WEBVIEW_HOST, 'runtime-ui', 'webview_gio_library', 'libgio-2.0.so.0', 'Webview gio'],
		'runtime_fcgi_library' => [Runtime_Requirements::FCGI_HOST, 'runtime-fcgi', 'fcgi_library', 'libfcgi.so.0', 'FastCGI'],
		'runtime_curl_library' => ['curl-lifecycle-companion', 'runtime-curl', 'curl_lifecycle_library', 'libcurl.so.4', 'curl lifecycle'],
		'runtime_mysqli_library' => ['mysqli-connector-companion', 'runtime-mysqli', 'mysqli_connector_library', 'libmariadb.so.3', 'mysqli Connector/C'],
	];

	/** STATIC PROPERTIES */
	private static ?string $text_generation = null;
	private static ?string $embedded_target = null;
	private static ?string $target_bytes = null;

	/** STATIC METHODS */
	/** Select an allowlisted target before the private embedded publisher reads any facts. */
	public static function select_embedded(string $target): void
	{
		if (self::$target_bytes !== null || self::$embedded_target !== null) {
			throw new \RuntimeException('Invalid embedded target selection');
		}
		if ($target !== 'linux-x86_64') Embedded_Target::binding($target);
		self::$embedded_target = $target;
	}

	private static function target_bytes(): string
	{
		return self::$target_bytes ??= Embedded_Target::bytes(self::$embedded_target);
	}

	/** Validate the selected target against the compiler catalog. @return array<string,mixed> */
	public static function facts(?string $path = null): array
	{
		static $facts;
		$facts ??= json_decode(self::target_bytes(), true, flags: JSON_THROW_ON_ERROR);
		if ((self::$embedded_target === null && !Sdk_Target::buildable())
			|| ($path !== null && json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) !== $facts)) {
			throw new \RuntimeException('Incompatible runtime_2 target facts');
		}
		return $facts;
	}

	/** Attach intrinsic physical services only when the opt-in catalog publishes the families. @return array<string,string> */
	public static function services(): array
	{
		$services = array_fill_keys(self::facts()['services'], 'llvm');
		$services[Runtime_Requirements::BINARY64_POWER] = 'llvm';
		// Unsigned words reuse the published checked-result layout.
		$services['authored-result-uint8'] = 'llvm';
		$services['authored-result-uint32'] = 'llvm';
		if (self::has_compact_inline_text()) $services[Runtime_Requirements::COMPACT_INLINE_TEXT] = 'llvm';
		if (self::has_word_formatter(Library_Query::FLOAT_FORMAT, 'format_query_binary64')) $services[Library_Query::FLOAT_FORMAT] = 'llvm';
		if (self::has_word_formatter(Runtime_Requirements::JSON_PUBLICATION_FLOAT, 'format_json_publication_binary64')) {
			$services[Runtime_Requirements::JSON_PUBLICATION_FLOAT] = 'llvm';
		}
		$services['buffer-element:u64'] = 'llvm';
		$services[Runtime_Requirements::NULLABLE_HASH_RANGE_DISCARD] = 'llvm';
		$services[Runtime_Requirements::AUTHORED_HASH_RANGE] = 'llvm';
		if (inline_box_type_definition::has_private_packed_history()) $services['boxed-integer-complement-v1'] = 'llvm';
		$services[Runtime_Requirements::ARCHIVE_STDOUT] = 'llvm';
		$services[Runtime_Requirements::RESULT_DIAGNOSTICS] = 'llvm';
		$services[Runtime_Requirements::FORM_WARNING] = 'llvm';
		$services[Runtime_Requirements::RECORD_DIAGNOSTICS] = 'llvm';
		$services[Runtime_Requirements::SCALAR_DIAGNOSTICS] = 'llvm';
		$services[Runtime_Requirements::COLLECTION_DIAGNOSTICS] = 'llvm';
		$services[Runtime_Requirements::FILE_PIN] = 'llvm';
		$services[Runtime_Requirements::FILE_LOCK] = 'llvm';
		$services[Runtime_Requirements::REGEX_PREG_NUMBERED] = 'llvm';
		$services[Runtime_Requirements::PROCESS_SHELL] = 'llvm';
		$services[Runtime_Requirements::PROCESS_CHILD] = 'llvm';
		$services[Runtime_Requirements::PROCESS_CHANNEL] = 'llvm';
		$services[Runtime_Requirements::PROCESS_FRAGMENT] = 'llvm';
		if (isset(type_registry::AUTHORED_AGGREGATE_RESULTS['result_or_false<hash<string,string>>'])) {
			$services['authored-sentinel-hash-string'] = 'llvm';
		}
		if (isset(type_registry::AUTHORED_AGGREGATE_RESULTS[library_value::false_indexed_strings->value])) {
			$services['authored-sentinel-hash-int-string'] = 'llvm';
		}
		if (isset(type_registry::AUTHORED_AGGREGATE_RESULTS['result_or_false<vector<vector<string>>>'])) {
			$services['authored-sentinel-vector-string-rows'] = 'llvm';
		}
		if (isset(type_registry::AUTHORED_AGGREGATE_RESULTS['result_or_false<vector<hash<string,string>>>'])) {
			$services['authored-sentinel-vector-named-rows'] = 'llvm';
		}
		if (isset(type_registry::AUTHORED_AGGREGATE_RESULTS[Library_Regex_Offset::RESULT])) {
			$services[Library_Regex_Offset::SERVICE] = 'llvm';
		}
		$services['datetime-strtotime-companion'] = 'llvm';
		$services['curl-lifecycle-companion'] = 'llvm';
		$services[Runtime_Requirements::FCGI_HOST] = 'llvm';
		$services[Runtime_Requirements::UI_GTK] = 'llvm';
		$services[Runtime_Requirements::WEBVIEW_HOST] = 'llvm';
		$services['mysqli-connector-companion'] = 'llvm';
		$services[Runtime_Requirements::MYSQLI_CURSOR] = 'llvm';
		$services[mysqli_retained_binding::SERVICE] = 'llvm';
		$services[mysqli_id_slice_binding::SERVICE] = 'llvm';
		$services['mysqli-query-result'] = 'llvm';
		if (type_registry::INLINE_BOXED_SCALARS !== null) {
			$services['inline-boxed-scalars'] = 'llvm';
			foreach (array_keys(type_registry::BOXED_STORAGE) as $family) {
				$services["storage:$family"] = 'llvm';
				if (inline_box_type_definition::has_private_materialized()) $services["buffer-element:$family"] = 'llvm';
			}
		}
		if (library_value::boxed_archive(true)) $services[library_value::BOXED_SERVICE] = 'llvm';
		if (inline_box_type_definition::has_private_json_probe()) {
			$services['boxed-json-proof'] = 'llvm';
			$services[library_value::MIXED_RESULT_SERVICE] = 'llvm';
			$services[library_value::DYNAMIC_RESULT_SERVICE] = 'llvm';
		}
		if (inline_box_type_definition::has_private_packed_history()) {
			$services[library_value::MIXED_SENTINEL_SERVICE] = 'llvm';
			$services[Runtime_Requirements::BOXED_FAMILY_CONVERSION] = 'llvm';
		}
		return $services;
	}

	/** Verify both closed codec entries against the installed sealed text provider. */
	private static function has_compact_inline_text(): bool
	{
		try {
			$text = self::text();
		} catch (\RuntimeException) {
			return false;
		}
		foreach (['compact_buffer_text_pack', 'compact_buffer_text_unpack'] as $name) {
			$symbol = 'r2.' . library_function::identity('sdktext', $name, false);
			$role = ['name'=>$symbol, 'inputs'=>['place', 'view'], 'void'=>true, 'output'=>'i64'];
			if (($text['roles'][$name] ?? null) !== $role
				|| !is_string($text['ir'] ?? null)
				|| !str_contains($text['ir'], "\ndefine i64 @$symbol(ptr %p0, ptr %p1) {\n")) return false;
		}
		return true;
	}

	/** Verify optional numeric text roles against the installation's sealed generation. */
	private static function has_word_formatter(string $service, string $expected): bool
	{
		try {
			$text = self::text();
		} catch (\RuntimeException) {
			return false;
		}
		$name = $text['calls'][$service][1] ?? null;
		$role = $name === $expected ? ($text['roles'][$name] ?? null) : null;
		return ($role['inputs'] ?? null) === ['place', 'value'] && ($role['void'] ?? null) === true
			&& ($role['output'] ?? null) === 'i64';
	}

	/**
	 * Keep the I/O-only tagged errors independent of the Core target and value ABI.
	 * @return int[] Tagged status codes indexed by diagnostic text.
	 */
	public static function io_stream_diagnostics(): array
	{
		$facts = self::facts();
		$codes = self::stream_codes();
		self::io_stream_external();
		if (($facts['external']['filesystem_close'] ?? null) !== ['fclose', 'i32', ['ptr']]
			|| ($facts['external']['filesystem_write'] ?? null) !== ['fwrite', 'i64', ['ptr', 'i64', 'i64', 'ptr']]
			|| ($facts['external']['filesystem_read_error'] ?? null) !== ['ferror', 'i32', ['ptr']]
			|| array_intersect($codes, $facts['diagnostics']) || array_intersect_key($codes, $facts['diagnostics'])) {
			throw new \RuntimeException('Incompatible Runtime 2 file stream ABI');
		}
		return $codes;
	}

	/** Reserve diagnostic codes independently of native stream availability. @return array<string,int> */
	private static function stream_codes(): array
	{
		return ['unsupported stream mode'=>256, 'stream is closed'=>257, 'stream is not writable'=>258,
			'stream is not readable'=>259, 'invalid byte count'=>260, 'line width must be positive'=>261];
	}

	/** Keep PHP regex validation diagnostics outside the base target ABI.
	 * @return array<string,int> */
	public static function regex_preg_diagnostics(): array
	{
		$codes = [
			'unsupported match flags'=>272,
			'preg_match_all named rows require PREG_SET_ORDER'=>273,
			'preg_match_all named columns require PREG_PATTERN_ORDER'=>274,
			'regex limit must be -1 or nonnegative'=>275,
			'regex_split offset captures are unsupported'=>276,
			'preg_filter: invalid pattern'=>277,
			'preg_filter: matching failed'=>278,
			'capture flags do not match callback row'=>279,
			'capture flags do not match the output type'=>280,
			'capture rows require PREG_SET_ORDER'=>281,
			'capture columns require PREG_PATTERN_ORDER'=>282,
			'unsupported regex callback capture flags'=>283,
		];
		$target = self::facts()['diagnostics'];
		if (array_intersect($codes, $target) || array_intersect_key($codes, $target)) {
			throw new \RuntimeException('Incompatible Runtime 2 preg diagnostics');
		}
		return $codes;
	}

	/**
	 * Additional libc signatures qualified by the file stream publisher's C probe.
	 * @return array[] Qualified libc signatures keyed by role, each with a symbol, return type and argument types.
	 */
	public static function io_stream_external(): array
	{
		$facts = self::facts();
		$bindings = [];
		if (isset(Sdk_Target::descriptor()['services']['io'])) {
			$bindings = Sdk_Target::service('io', $facts)['external'];
			foreach ($bindings as $role => $binding) {
				if (($facts['external'][$role] ?? null) !== $binding) throw new \RuntimeException("Mismatched stream role $role");
			}
		} elseif (($facts['external']['filesystem_open'] ?? null) !== ['fopen', 'ptr', ['ptr', 'ptr']]) {
			throw new \RuntimeException('Incompatible SDK file stream open');
		}
		return $bindings + [
			'io_open'=>['fopen', 'ptr', ['ptr', 'ptr']],
			'io_tell'=>['ftell', 'i64', ['ptr']],
			'io_seek'=>['fseek', 'i32', ['ptr', 'i64', 'i32']],
			'io_clear'=>['clearerr', 'void', ['ptr']],
			'io_flush'=>['fflush', 'i32', ['ptr']],
			'io_eof'=>['feof', 'i32', ['ptr']],
			'io_read'=>['fread', 'i64', ['ptr', 'i64', 'i64', 'ptr']],
			'io_getc'=>['fgetc', 'i32', ['ptr']],
		];
	}

	/** @return array<string,array{string,string,int}> Pointer globals or borrowed stream accessors. */
	public static function io_standard_streams(): array
	{
		$target = self::facts();
		if (isset(Sdk_Target::descriptor()['services']['io'])) {
			$streams = Sdk_Target::service('io', $target)['stdio'];
			$symbol = self::io_stream_external()['io_standard_stream'][0];
			return array_map(static fn(int $index): array => [$symbol, 'accessor', $index], $streams);
		}
		$streams = Sdk_Target::descriptor()['stdio'] ?? null;
		if (!is_array($streams) || array_keys($streams) !== ['stdin', 'stdout', 'stderr']
			|| !array_all($streams, static fn($symbol) => is_string($symbol) && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $symbol))
			|| array_intersect(self::io_stdio_output_diagnostic(), $target['diagnostics'])) {
			throw new \RuntimeException('Incompatible Runtime 2 standard stream ABI');
		}
		return array_map(static fn(string $symbol): array => [$symbol, 'ptr', 8], $streams);
	}

	/** @return int[] Tagged status codes indexed by diagnostic text. */
	public static function io_stdio_output_diagnostic(): array
	{
		return ['echo: stdout write failed'=>262];
	}

	/** @return array[] Qualified formatting signatures keyed by role, with the symbol, return type and argument types. */
	public static function io_stdio_external(): array
	{
		if (isset(Sdk_Target::descriptor()['services']['io'])) return self::io_stream_external();
		return ['stdout_format_word'=>['snprintf', 'i32', ['ptr', 'i64', 'ptr', '...']]];
	}

	/**
	 * The isolated table profile's raw mutation guards cannot escape into the v3 ABI.
	 * @return int[] Tagged status codes indexed by diagnostic text.
	 */
	public static function boxed_json_diagnostics(): array
	{
		if (!inline_box_type_definition::has_private_json_probe()) return [];
		$codes = ['json_array_string_key'=>288, 'json_array_sparse_key'=>289];
		// Earlier archives in the materialized-table profile can still report this guard.
		if (inline_box_type_definition::has_private_materialized()) {
			$codes += ['json_array_remove_requires_reindex'=>290, 'invalid_empty_operand'=>291, 'boxed_missing_key'=>292, 'packed_append_key_limit'=>293];
		}
		if (inline_box_type_definition::has_private_packed_history()) {
			$codes += ['boxed_container_family_conversion'=>313, 'boxed_expected_integer'=>314];
		}
		$other = self::facts()['diagnostics'] + self::stream_codes()
			+ self::io_stdio_output_diagnostic() + self::regex_preg_diagnostics();
		if (array_intersect($codes, $other) || array_intersect_key($codes, $other)) {
			throw new \LogicException('Conflicting boxed JSON diagnostics');
		}
		return $codes;
	}

	/**
	 * Reserve Unix stream codes outside the existing runtime diagnostics.
	 * @return int[] Tagged status codes indexed by diagnostic text.
	 */
	public static function io_unix_diagnostics(): array
	{
		$codes = ['Invalid Unix stream timeout'=>296, 'Cannot set Unix stream timeout'=>297, 'Cannot write service message'=>298];
		$other = self::facts()['diagnostics'] + self::stream_codes() + self::io_stdio_output_diagnostic()
			+ self::regex_preg_diagnostics() + self::boxed_json_diagnostics();
		if (array_intersect($codes, $other) || array_intersect_key($codes, $other)) {
			throw new \LogicException('Conflicting Unix stream diagnostics');
		}
		return $codes;
	}

	/**
	 * Preserve the preview cursor's static diagnostics without publishing a new exception type.
	 * @return int[] Tagged status codes indexed by diagnostic text.
	 */
	public static function mysqli_cursor_diagnostics(): array
	{
		$codes = [];
		foreach (Runtime_Requirements::MYSQLI_CURSOR_CHECKS as [$message, $code]) $codes[$message] = $code;
		$other = self::facts()['diagnostics'] + self::stream_codes() + self::io_stdio_output_diagnostic()
			+ self::regex_preg_diagnostics() + self::boxed_json_diagnostics() + self::io_unix_diagnostics();
		if (array_intersect($codes, $other) || array_intersect_key($codes, $other)) {
			throw new \LogicException('Conflicting mysqli cursor diagnostics');
		}
		return $codes;
	}

	/** One stdout policy for the whole selected target, including independently published archives. */
	public static function buffered_stdout(): bool
	{
		return isset(self::facts()['io_stdout']);
	}

	/** @return array{string,string,int} Qualified libc stdout declaration. */
	public static function io_stdout(): array
	{
		$facts = self::facts();
		$stdout = $facts['io_stdout'] ?? null;
		if ($stdout !== ['stdout', 'ptr', 8]
			|| ($facts['external']['filesystem_write'] ?? null) !== ['fwrite', 'i64', ['ptr', 'i64', 'i64', 'ptr']]
			|| ($facts['external']['filesystem_read_error'] ?? null) !== ['ferror', 'i32', ['ptr']]
			|| ($facts['external']['stdout_flush'] ?? null) !== ['fflush', 'i32', ['ptr']]
			|| ($facts['external']['stdout_format_word'] ?? null) !== ['snprintf', 'i32', ['ptr', 'i64', 'ptr', '...']]
			|| !in_array('io-stdout-byte-sink', $facts['services'], true)
			|| !isset($facts['diagnostics']['echo: stdout write failed'])) {
			throw new \RuntimeException('Incompatible Runtime 2 stdout byte-sink ABI');
		}
		return $stdout;
	}

	/** Require the PCRE2-8 size, status and function contracts verified by the publisher. */
	public static function regex_pcre2(): void
	{
		$facts = self::facts();
		$external = [
			'regex_compile'=>['pcre2_compile_8', 'ptr', ['ptr', 'i64', 'i32', 'ptr', 'ptr', 'ptr']],
			'regex_match_data'=>['pcre2_match_data_create_8', 'ptr', ['i32', 'ptr']],
			'regex_match'=>['pcre2_match_8', 'i32', ['ptr', 'ptr', 'i64', 'i64', 'i32', 'ptr', 'ptr']],
			'regex_match_bounds'=>['pcre2_get_ovector_pointer_8', 'ptr', ['ptr']],
			'regex_match_data_free'=>['pcre2_match_data_free_8', 'void', ['ptr']],
			'regex_code_free'=>['pcre2_code_free_8', 'void', ['ptr']],
		];
		if (($facts['regex_pcre2'] ?? null) !== ['code_unit_bits'=>8, 'no_match'=>-1]
			|| array_intersect_key($facts['external'], $external) !== $external) {
			throw new \RuntimeException('Incompatible Runtime 2 PCRE2 API facts');
		}
	}

	/** Verify the optional PCRE2 JIT query without changing the existing regex ABI.
	 * @return array{config_jit:int,jit_complete:int,external:array<string,array{string,string,list<string>}>} */
	public static function regex_pcre2_jit(): array
	{
		self::regex_pcre2();
		$source = dirname(__DIR__, 2) . '/metadata/regex_pcre2_jit.json';
		$facts = json_decode((string)@file_get_contents($source), true);
		if ($facts !== [
			'config_jit'=>1, 'jit_complete'=>1, 'external'=>[
				'regex_config'=>['pcre2_config_8', 'i32', ['i32', 'ptr']],
				'regex_jit_compile'=>['pcre2_jit_compile_8', 'i32', ['ptr', 'i32']],
			],
		]) throw new \RuntimeException('Incompatible Runtime 2 PCRE2 JIT facts');
		return $facts;
	}

	/** Verify the optional capture prototypes without replacing the base scalar ABI.
	 * @return array<string,array{string,string,list<string>}> */
	public static function regex_pcre2_captures(): array
	{
		self::regex_pcre2();
		$source = dirname(__DIR__, 2) . '/metadata/regex_pcre2_captures.json';
		$facts = json_decode((string)@file_get_contents($source), true);
		$external = [
			'regex_match_data_from_pattern'=>['pcre2_match_data_create_from_pattern_8', 'ptr', ['ptr', 'ptr']],
			'regex_match_count'=>['pcre2_get_ovector_count_8', 'i32', ['ptr']],
		];
		if ($facts !== ['offset_bytes'=>8, 'byte_order'=>'little', 'external'=>$external]) {
			throw new \RuntimeException('Incompatible Runtime 2 PCRE2 capture facts');
		}
		return $external;
	}

	/** Validate the separately qualified name table without changing the existing regex ABI.
	 * @return array{count:int,stride:int,table:int,group_bytes:int,group_byte_order:string,external:array<string,array{string,string,list<string>}>} */
	public static function regex_pcre2_names(): array
	{
		$source = dirname(__DIR__, 2) . '/metadata/regex_pcre2_names.json';
		$facts = json_decode((string)@file_get_contents($source), true);
		if ($facts !== [
			'count'=>17, 'stride'=>18, 'table'=>19, 'group_bytes'=>2, 'group_byte_order'=>'big',
			'external'=>['regex_pattern_info'=>['pcre2_pattern_info_8', 'i32', ['ptr', 'i32', 'ptr']]],
		]) throw new \RuntimeException('Incompatible Runtime 2 PCRE2 name table facts');
		return $facts;
	}

	/** Verify the compiled option query and retry flags separately from scalar package facts.
	 * @return array{options:int,capture_count:int,utf:int,anchored:int,not_empty_at_start:int,external:array<string,array{string,string,list<string>}>} */
	public static function regex_pcre2_repeat(): array
	{
		$source = dirname(__DIR__, 2) . '/metadata/regex_pcre2_repeat.json';
		$facts = json_decode((string)@file_get_contents($source), true);
		if ($facts !== [
			'options'=>0, 'capture_count'=>4, 'utf'=>524288, 'anchored'=>2147483648, 'not_empty_at_start'=>8,
			'external'=>['regex_pattern_info'=>['pcre2_pattern_info_8', 'i32', ['ptr', 'i32', 'ptr']]],
		]) throw new \RuntimeException('Incompatible Runtime 2 PCRE2 repeated match facts');
		return $facts;
	}

	public static function strtotime_math_library(string $driver, string $directory): string
	{
		return self::system_companion('runtime_strtotime_math', $driver, $directory);
	}

	/** Resolve a selected system companion through the qualified SDK or link driver. */
	public static function system_companion(string $marker, string $driver, string $directory): string
	{
		[$service, , $name, $soname, $label] = self::SYSTEM_COMPANIONS[$marker]
			?? throw new \RuntimeException('Unknown Runtime 2 system companion');
		if (Sdk_Target::descriptor()['object']['format'] === 'macho') return Sdk_Target::system_library($service, self::facts());
		if (Sdk_Target::descriptor()['object']['format'] === 'coff') {
			require_once dirname(__DIR__, 2) . '/host/llvm_coff.php';
			$wide = Sdk_Target::service('wide', self::facts());
			return Llvm_Coff::startup_library($wide['startup_libraries'][$service] ?? '');
		}
		$source = dirname(__DIR__, 2) . "/metadata/$name.json";
		$facts = json_decode((string)@file_get_contents($source), true, flags: JSON_THROW_ON_ERROR);
		if ($facts !== [
			'service'=>$service, 'target'=>self::facts()['triple'], 'soname'=>$soname, 'elf'=>[2, 1, 3, Sdk_Target::descriptor()['object']['machine']],
		]) throw new \RuntimeException("Incompatible Runtime 2 $label target facts");
		$result = Native_Build::execute([$driver, '--no-default-config', '--target=' . $facts['target'],
			...Sdk_Target::driver_flags(), "-print-file-name=$soname"], $directory);
		$found = trim($result->stdout);
		$library = $result->exit_code === 0 && str_starts_with($found, '/') ? realpath($found) : false;
		$header = $library && is_file($library) ? @file_get_contents($library, false, null, 0, 20) : false;
		[$class, $encoding, $kind, $machine] = $facts['elf'];
		if ($header === false || basename($found) !== $soname
			|| substr($header, 0, 6) !== "\x7fELF" . chr($class) . chr($encoding)
			|| substr($header, 16, 4) !== pack('vv', $kind, $machine)) {
			throw new \RuntimeException("Missing qualified Runtime 2 $label library");
		}
		return $library;
	}

	/** Match the emitted LLVM control layout to the versioned target contract. */
	public static function owner_control(): void
	{
		if ((self::facts()['owner_control'] ?? null) !== [
			'version' => 3, 'size' => 24, 'alignment' => 8, 'strong_count_offset' => 0,
			'weak_count_offset' => 4, 'complete_offset' => 8, 'descriptor_offset' => 16,
			'descriptor' => ['size'=>24, 'alignment'=>8, 'finish_offset'=>0, 'types_offset'=>8, 'methods_offset'=>16],
		]) throw new \RuntimeException('Incompatible runtime_2 owner control layout');
	}

	/** Match the C probe and the external declaration used by the private UTC archive.
	 * @return array{time_t_bytes:int,time_t_alignment:int,time_t_signed:bool,tm_bytes:int,tm_alignment:int,tm_offsets:array<string,int>}
	 */
	public static function datetime_utc(): array
	{
		$facts = self::facts();
		$bound = isset(Sdk_Target::descriptor()['services']['wide']);
		if ($bound) Sdk_Target::service('wide', $facts);
		$calendar = $facts['datetime_utc'] ?? null;
		$compact = $bound && ($calendar['tm_bytes'] ?? null) === 36;
		$utc = $bound ? ($facts['external']['datetime_gmtime_r'][0] ?? '') : 'gmtime_r';
		if ($calendar !== [
			'time_t_bytes' => 8, 'time_t_alignment' => 8, 'time_t_signed' => true,
			'tm_bytes' => $compact ? 36 : 56, 'tm_alignment' => $compact ? 4 : 8,
			'tm_offsets' => ['year' => 20, 'month' => 16, 'day' => 12, 'hour' => 8, 'minute' => 4, 'second' => 0],
		] || ($facts['external']['datetime_gmtime_r'] ?? null) !== [$utc, 'ptr', ['ptr', 'ptr']]) {
			throw new \RuntimeException('Incompatible runtime_2 UTC calendar layout');
		}
		return $calendar;
	}

	/** Match the local calendar's external declaration against the qualified calendar geometry.
	 * @return array{time_t_bytes:int,time_t_alignment:int,time_t_signed:bool,tm_bytes:int,tm_alignment:int,tm_offsets:array<string,int>}
	 */
	public static function datetime_local(): array
	{
		$external = self::facts()['external'];
		$local = isset(Sdk_Target::descriptor()['services']['wide']) ? ($external['datetime_localtime_r'][0] ?? '') : 'localtime_r';
		if (($external['datetime_localtime_r'] ?? null) !== [$local, 'ptr', ['ptr', 'ptr']]) {
			throw new \RuntimeException('Incompatible runtime_2 local calendar layout');
		}
		return self::datetime_utc();
	}

	/**
	 * Extend the existing local geometry by the field qualified in the datetime publisher's C probe.
	 * @return array{time_t_bytes:int,time_t_alignment:int,time_t_signed:bool,tm_bytes:int,tm_alignment:int,tm_offsets:array<string,int>,tm_isdst_offset:int}
	 */
	public static function datetime_mktime(): array
	{
		$calendar = self::datetime_local();
		$binding = self::facts()['external']['datetime_mktime'] ?? null;
		if (($binding !== null || $calendar['tm_bytes'] === 36)
			&& (!isset(Sdk_Target::descriptor()['services']['wide']) || !isset($binding[0]) || $binding !== [$binding[0], 'i64', ['ptr']])) {
			throw new \RuntimeException('Incompatible runtime_2 calendar conversion');
		}
		return $calendar + ['tm_isdst_offset' => 32];
	}

	/** Private locale creation takes a category or a mask and optional base locale.
	 * @return array{numeric_mask:int,free_result:string,external:array<string,array{string,string,list<string>}>}
	 */
	public static function json_locale(): array
	{
		$target = Sdk_Target::descriptor();
		$invalid = new \RuntimeException('Incompatible SDK numeric locale ABI');
		if (isset($target['services']['json_locale'])) {
			$row = Sdk_Target::service('json_locale', self::facts())['json_locale'];
			$external = $row['external'] ?? [];
			if (($row['locale_bytes'] ?? null) !== 8 || ($row['numeric_category'] ?? null) !== 4
				|| $external !== [
					'json_locale_create'=>['_create_locale', 'ptr', ['i32', 'ptr']],
					'json_locale_free'=>['_free_locale', 'void', ['ptr']],
					'json_strtod_l'=>['_strtod_l', 'double', ['ptr', 'ptr', 'ptr']],
				]) throw $invalid;
			return ['numeric_mask'=>$row['numeric_category'], 'free_result'=>'void', 'external'=>$external];
		}
		$locale = $target['json_locale'] ?? null;
		if ($locale === null && $target['object']['format'] === 'elf') {
			$locale = ['numeric_mask'=>2, 'free_result'=>'void'];
		} elseif ($locale !== ['numeric_mask'=>16, 'free_result'=>'i32']) throw $invalid;
		return $locale + ['external'=>[
			'json_locale_create'=>['newlocale', 'ptr', ['i32', 'ptr', 'ptr']],
			'json_locale_free'=>['freelocale', $locale['free_result'], ['ptr']],
			'json_strtod_l'=>['strtod_l', 'double', ['ptr', 'ptr', 'ptr']],
		]];
	}

	/** @return array<string,mixed> Exact layouts from the installed Core catalog. */
	private static function core_services(): array
	{
		static $core;
		if (!isset(Sdk_Target::descriptor()['services']['core'])) return [];
		return $core ??= Sdk_Target::service('core', self::facts());
	}

	/** Verify the opaque pthread objects and fixed POSIX entry points used by the private bridge.
	 * @return array{thread_bytes:int,thread_alignment:int,mutex_bytes:int,mutex_alignment:int,condition_bytes:int,condition_alignment:int,online_processors:int}
	 */
	public static function worker_host(): array
	{
		$facts = self::facts();
		$layout = $facts['worker_host'] ?? null;
		$expected = [
			'environment' => ['getenv', 'ptr', ['ptr']],
			'worker_wait_match' => ['strcmp', 'i32', ['ptr', 'ptr']],
			'worker_thread_start' => ['pthread_create', 'i32', ['ptr', 'ptr', 'ptr', 'ptr']],
			'worker_thread_join' => ['pthread_join', 'i32', ['i64', 'ptr']],
			'worker_mutex_init' => ['pthread_mutex_init', 'i32', ['ptr', 'ptr']],
			'worker_mutex_destroy' => ['pthread_mutex_destroy', 'i32', ['ptr']],
			'worker_mutex_lock' => ['pthread_mutex_lock', 'i32', ['ptr']],
			'worker_mutex_unlock' => ['pthread_mutex_unlock', 'i32', ['ptr']],
			'worker_condition_init' => ['pthread_cond_init', 'i32', ['ptr', 'ptr']],
			'worker_condition_destroy' => ['pthread_cond_destroy', 'i32', ['ptr']],
			'worker_condition_park' => ['pthread_cond_wait', 'i32', ['ptr', 'ptr']],
			'worker_condition_wake_one' => ['pthread_cond_signal', 'i32', ['ptr']],
			'worker_condition_wake_all' => ['pthread_cond_broadcast', 'i32', ['ptr']],
			'process_current_sysconf' => ['sysconf', 'i64', ['i32']],
		];
		$core = self::core_services();
		$thread = $facts['external']['worker_thread_join'][2][0] ?? null;
		if ($core && in_array($thread, ['ptr', 'i64'], true)) $expected['worker_thread_join'][2][0] = $thread;
		$online = $core['worker_host']['online_processors'] ?? 84;
		$unavailable = $core['worker_startup_status']['resource_unavailable'] ?? 11;
		$mutex = Sdk_Target::descriptor()['workers']['mutex_bytes'] ?? null;
		if (!is_int($online) || !is_int($unavailable) || $unavailable <= 1
			|| !in_array($mutex, $core ? [40, 48, 64] : [40, 48], true) || $layout !== [
			'thread_bytes' => 8, 'thread_alignment' => 8, 'mutex_bytes' => $mutex, 'mutex_alignment' => 8,
			'condition_bytes' => 48, 'condition_alignment' => 8, 'online_processors' => $online,
		] || ($facts['worker_startup_status'] ?? null) !== ['resource_unavailable'=>$unavailable, 'operation_not_permitted'=>1]) {
			throw new \RuntimeException('Incompatible private Runtime 2 worker storage');
		}
		foreach ($expected as $role => $binding) {
			if ($core && isset($facts['external'][$role][0])) $binding[0] = $facts['external'][$role][0];
			if (($facts['external'][$role] ?? null) !== $binding) {
				throw new \RuntimeException("Incompatible private Runtime 2 worker binding: $role");
			}
		}
		return $layout;
	}

	/** Select the native failure channel independently of the clock selector and sample layout.
	 * @return array{source:string,domain:string}
	 */
	public static function datetime_error(string $operation): array
	{
		$facts = self::facts();
		$core = self::core_services();
		$error = $facts['datetime_clock']['error'] ?? null;
		$binding = $facts['external']['datetime_clock_error'] ?? null;
		$name = $core ? ($binding[0] ?? null) : '__errno_location';
		$posix = ['read'=>'errno', 'sleep'=>'direct', 'domain'=>'Posix'];
		$native = ['read'=>'last_error', 'sleep'=>'last_error', 'domain'=>'Win32'];
		if (!in_array($operation, ['read', 'sleep'], true)
			|| ($error !== $posix && (!$core || $error !== $native))
			|| $binding !== [$name, $error === $posix ? 'ptr' : 'i32', []]) {
			throw new \RuntimeException('Incompatible Runtime 2 clock error service');
		}
		return ['source'=>$error[$operation], 'domain'=>$error['domain']];
	}

	/** Match the clock ABI probe and the external declaration used by the private clock archive.
	 * @return array{realtime:int,monotonic:int,timespec_bytes:int,timespec_alignment:int,seconds_offset:int,nanos_offset:int,interrupted:int}
	 */
	public static function datetime_clock(): array
	{
		$facts = self::facts();
		self::datetime_error('read');
		$clock = $facts['datetime_clock'];
		unset($clock['error']);
		$core = self::core_services();
		$monotonic = $core['datetime_clock']['monotonic'] ?? 1;
		$now = $core ? $facts['external']['datetime_clock_gettime'][0] : 'clock_gettime';
		$sleep = $core ? $facts['external']['datetime_clock_nanosleep'][0] : 'clock_nanosleep';
		if (!is_int($monotonic) || $monotonic === 0 || $clock !== [
			'realtime' => 0, 'monotonic' => $monotonic, 'timespec_bytes' => 16, 'timespec_alignment' => 8,
			'seconds_offset' => 0, 'nanos_offset' => 8, 'interrupted' => 4,
		] || ($facts['external']['datetime_clock_gettime'] ?? null) !== [$now, 'i32', ['i32', 'ptr']]
			|| ($facts['external']['datetime_clock_nanosleep'] ?? null) !== [$sleep, 'i32', ['i32', 'i32', 'ptr', 'ptr']]) {
			throw new \RuntimeException('Incompatible runtime_2 host clock layout');
		}
		return $clock;
	}

	/** Match one qualified peak observation or the direct resource-usage record.
	 * @return array{sample:string}|array{selector:int,record_size:int,record_alignment:int,peak_offset:int,peak_size:int,peak_signed:bool}
	 */
	public static function process_peak_rss(): array
	{
		$facts = self::facts();
		$usage = $facts['process_peak_rss'] ?? null;
		if (isset($usage['sample'])) {
			$wide = Sdk_Target::service('wide', $facts);
			if ($usage !== ($wide['process_peak_rss'] ?? null) || $usage !== ['sample'=>'process_peak_kib']
				|| array_slice($facts['external'][$usage['sample']] ?? [], 1) !== ['i64', []]) {
				throw new \RuntimeException('Incompatible SDK peak RSS sample');
			}
			return $usage;
		}
		if ($usage !== [
			'selector' => 0, 'record_size' => 144, 'record_alignment' => 8,
			'peak_offset' => 32, 'peak_size' => 8, 'peak_signed' => true,
		] || ($facts['external']['process_peak_getrusage'] ?? null) !== ['getrusage', 'i32', ['i32', 'ptr']]) {
			throw new \RuntimeException('Incompatible private Runtime 2 peak RSS facts');
		}
		return $usage;
	}

	/** Match the signed resident-page observation and its output word.
	 * @return array{sample:string}|array{page_size_selector:int,word_size:int,word_alignment:int}
	 */
	public static function process_current_rss(): array
	{
		$facts = self::facts();
		$layout = $facts['process_current_rss'] ?? null;
		if (isset($layout['sample'])) {
			$wide = Sdk_Target::service('wide', $facts);
			if ($layout !== ($wide['process_current_rss'] ?? null) || $layout !== ['sample'=>'process_current_pages']
				|| array_slice($facts['external'][$layout['sample']] ?? [], 1) !== ['i64', ['ptr']]) {
				throw new \RuntimeException('Incompatible SDK current RSS sample');
			}
			return $layout;
		}
		$external = $facts['external'];
		if ($layout !== ['page_size_selector' => 30, 'word_size' => 8, 'word_alignment' => 8]
			|| ($external['filesystem_open'] ?? null) !== ['fopen', 'ptr', ['ptr', 'ptr']]
			|| ($external['filesystem_close'] ?? null) !== ['fclose', 'i32', ['ptr']]
			|| ($external['process_current_sysconf'] ?? null) !== ['sysconf', 'i64', ['i32']]
			|| ($external['process_current_scan'] ?? null) !== ['__isoc99_fscanf', 'i32', ['ptr', 'ptr', '...']]) {
			throw new \RuntimeException('Incompatible Runtime 2 current RSS facts');
		}
		return $layout;
	}

	/**
	 * Qualify the selected popen mode with the existing counted stdio readers.
	 * @return array{target:string,mode:string,chunk_bytes:int,external:array<string,array{string,string,list<string>}>}
	 */
	public static function process_shell(): array
	{
		$target = self::facts();
		if (isset($target['process_shell'])) {
			$facts = Sdk_Target::service('wide', $target)['process_shell'];
			$mode = $facts['mode'] ?? null;
			$open = $facts['external']['process_pipe_open'][0] ?? null;
			$close = $facts['external']['process_pipe_close'][0] ?? null;
			if (!in_array($mode, ['r', 'rb'], true) || !is_string($open) || !is_string($close)
				|| !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $open) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $close)) {
				throw new \RuntimeException('Invalid SDK process pipe binding');
			}
		} else {
			$source = dirname(__DIR__, 2) . '/metadata/process_shell.json';
			$facts = json_decode((string)@file_get_contents($source), true);
			$mode = 're';
			$open = 'popen';
			$close = 'pclose';
		}
		if ($facts !== [
			'target'=>$target['triple'], 'mode'=>$mode, 'chunk_bytes'=>8192,
			'external'=>[
				'process_pipe_open'=>[$open, 'ptr', ['ptr', 'ptr']],
				'process_pipe_close'=>[$close, 'i32', ['ptr']],
			],
		] || ($target['external']['filesystem_read'] ?? null) !== ['fread', 'i64', ['ptr', 'i64', 'i64', 'ptr']]
			|| ($target['external']['filesystem_read_error'] ?? null) !== ['ferror', 'i32', ['ptr']]) {
			throw new \RuntimeException('Incompatible Runtime 2 process shell facts');
		}
		return $facts;
	}

	/** Select the qualified thread-local error accessor. */
	private static function filesystem_errno(): string
	{
		$symbol = Sdk_Target::descriptor()['services']['filesystem']['errno'] ?? '__errno_location';
		if (!in_array($symbol, ['__error', '__errno_location', '_errno'], true)) throw new \RuntimeException('Unknown filesystem errno ABI');
		return $symbol;
	}

	/** Match the verified directory record and private iteration calls.
	 * @return array<string,int>
	 */
	public static function filesystem_directory(): array
	{
		$facts = self::facts();
		$layout = $facts['filesystem_directory'] ?? null;
		$directory = self::filesystem_layout()['filesystem_directory'] ?? [];
		$offset = $directory['name_offset'] ?? 19;
		$length = $directory['record_length_offset'] ?? 16;
		$services = Sdk_Target::descriptor()['services']['filesystem']['external'] ?? [];
		$external = $facts['external'];
		if ($layout !== ['record_length_offset' => $length, 'record_length_bytes' => 2, 'record_length_alignment' => 2,
			'name_offset' => $offset, 'errno_bytes' => 4, 'errno_alignment' => 4]
			|| ($external['filesystem_scan_open'] ?? null) !== [$services['filesystem_scan_open'][0] ?? 'opendir', 'ptr', ['ptr']]
			|| ($external['filesystem_scan_next'] ?? null) !== [$services['filesystem_scan_next'][0] ?? 'readdir', 'ptr', ['ptr']]
			|| ($external['filesystem_scan_close'] ?? null) !== [$services['filesystem_scan_close'][0] ?? 'closedir', 'i32', ['ptr']]
			|| ($external['filesystem_scan_errno'] ?? null) !== [self::filesystem_errno(), 'ptr', []]
			|| ($external['find_byte'] ?? null) !== ['memchr', 'ptr', ['ptr', 'i32', 'i64']]) {
			throw new \RuntimeException('Incompatible private Runtime 2 directory layout');
		}
		return $layout;
	}

	/**
	 * Check the selected file operations together before emitting any record access.
	 * The original x86-64 target bytes omit the supplemental lock constants.
	 * @return array[] Qualified integer fields grouped by filesystem operation.
	 */
	private static function filesystem_layout(): array /** array<string,array<string,int32>> */
	{
		static $layout;
		return $layout ??= Sdk_Target::service('filesystem', self::facts());
	}

	/**
	 * Verify the selected status boundary and the corresponding observation layout.
	 * @return array{stat_bytes:int,stat_alignment:int,mode_offset:int,mode_bytes:int,size_offset:int,mtime_seconds_offset:int,word_alignment:int,current_directory?:int,no_follow:int,type_mask:int,regular:int,directory:int,symbolic_link:int}
	 */
	public static function filesystem_status(): array
	{
		$facts = self::facts();
		$status = self::filesystem_layout()['filesystem_status'];
		$adapter = Sdk_Target::descriptor()['services']['filesystem']['status'] ?? null;
		if ($adapter !== null) {
			if (($facts['external']['filesystem_status'] ?? null) !== $adapter || $status['stat_bytes'] !== 40
				|| $status['stat_alignment'] !== 8 || $status['word_alignment'] !== 8 || $status['mode_bytes'] !== 4
				|| $status['mode_offset'] !== 0 || $status['mtime_seconds_offset'] !== 8 || $status['size_offset'] !== 16) {
				throw new \RuntimeException('Incompatible SDK file status projection');
			}
			return $status;
		}
		if (($facts['external']['filesystem_fstatat'] ?? null) !== ['fstatat', 'i32', ['i32', 'ptr', 'ptr', 'i32']]) {
			throw new \RuntimeException('Incompatible runtime_2 filesystem status layout');
		}
		return $status;
	}

	/**
	 * Match the descriptor, identity and signed read contract tested by the publisher.
	 * @return int[] Checked snapshot and stat facts indexed by field.
	 */
	public static function filesystem_snapshot(): array
	{
		$facts = self::facts();
		$snapshot = self::filesystem_layout()['filesystem_snapshot'];
		$external = $facts['external'];
		$bindings = Sdk_Target::descriptor()['services']['filesystem']['external'] ?? [];
		if (isset($bindings['filesystem_snapshot_open'])) {
			foreach (['open', 'lstat', 'fstat', 'read', 'close', 'errno'] as $name) {
				$role = "filesystem_snapshot_$name";
				if (($external[$role] ?? null) !== $bindings[$role]) throw new \RuntimeException("Invalid snapshot binding $role");
			}
			if ($snapshot['device_offset'] !== 24 || $snapshot['inode_offset'] !== 32 || $snapshot['identity_alignment'] !== 8) {
				throw new \RuntimeException('Incompatible SDK file identity projection');
			}
			return $snapshot + self::filesystem_status();
		}
		if (($external['filesystem_snapshot_open'] ?? null) !== ['open', 'i32', ['ptr', 'i32', '...']]
			|| ($external['filesystem_snapshot_lstat'] ?? null) !== ['lstat', 'i32', ['ptr', 'ptr']]
			|| ($external['filesystem_snapshot_fstat'] ?? null) !== ['fstat', 'i32', ['i32', 'ptr']]
			|| ($external['filesystem_snapshot_read'] ?? null) !== ['read', 'i64', ['i32', 'ptr', 'i64']]
			|| ($external['filesystem_snapshot_close'] ?? null) !== ['close', 'i32', ['i32']]
			|| ($external['filesystem_snapshot_errno'] ?? null) !== [self::filesystem_errno(), 'ptr', []]) {
			throw new \RuntimeException('Incompatible private Runtime 2 filesystem snapshot facts');
		}
		return $snapshot + self::filesystem_status();
	}

	/**
	 * Supplemental target signatures checked by the pin publisher.
	 * @return array[] Qualified libc signatures keyed by role, each with a symbol, return type and argument types.
	 */
	public static function filesystem_pin_external(): array
	{
		$service = Sdk_Target::descriptor()['services']['filesystem'];
		$result = $service['strerror_result'] ?? 'ptr';
		if (!in_array($result, ['ptr', 'i32'], true)) throw new \RuntimeException('Invalid pin error ABI');
		return [
			'pin_pread'=>$service['external']['pin_pread'] ?? ['pread', 'i64', ['i32', 'ptr', 'i64', 'i64']],
			'pin_strerror'=>$service['external']['pin_strerror'] ?? ['strerror_r', $result, ['i32', 'ptr', 'i64']],
			'pin_strlen'=>['strlen', 'i64', ['ptr']],
		];
	}

	/**
	 * Supplemental target signatures checked by the lock publisher.
	 * @return array[] Qualified libc signatures keyed by role, each with a symbol, return type and argument types.
	 */
	public static function filesystem_lock_external(): array
	{
		$bindings = Sdk_Target::descriptor()['services']['filesystem']['external'] ?? [];
		if (isset($bindings['lock_open'])) return array_intersect_key($bindings, array_flip(['lock_open', 'lock_flock', 'lock_getpid']));
		return ['lock_flock'=>['flock', 'i32', ['i32', 'i32']], 'lock_getpid'=>['getpid', 'i32', []]];
	}

	/**
	 * Verify the descriptor operations used after copy has compared both physical identities.
	 * @return int[] Checked copy and snapshot facts indexed by field.
	 */
	public static function filesystem_copy(): array
	{
		$facts = self::facts();
		$copy = self::filesystem_layout()['filesystem_copy'];
		$external = $facts['external'];
		if (($external['filesystem_copy_truncate'] ?? null) !== ['ftruncate', 'i32', ['i32', 'i64']]
			|| ($external['filesystem_copy_chmod'] ?? null) !== ['fchmod', 'i32', ['i32', self::filesystem_mode_type()]]
			|| ($external['write'] ?? null) !== ['write', 'i64', ['i32', 'ptr', 'i64']]) {
			throw new \RuntimeException('Incompatible Runtime 2 filesystem copy facts');
		}
		return $copy + self::filesystem_snapshot();
	}

	/**
	 * Share the qualified open flags and identity layout with the advisory lock provider.
	 * @return int[] Target-specific access flags and creation mode indexed by field.
	 */
	public static function filesystem_lock(): array /** array<string,int32> */
	{
		$layout = self::filesystem_layout()['filesystem_lock'];
		return $layout + (isset($layout['open_create']) ? self::filesystem_snapshot() : self::filesystem_copy());
	}

	/** Reuse the qualified descriptor operations and require atomic close-on-exec creation. */
	public static function filesystem_stage_flags(): ?int
	{
		$facts = self::facts();
		$services = Sdk_Target::descriptor()['services']['filesystem'];
		if (($services['stage_separator_flag'] ?? false) === true) {
			foreach (['filesystem_stage_reserve', 'filesystem_snapshot_close'] as $name) {
				if (($facts['external'][$name] ?? null) !== $services['external'][$name]) {
					throw new \RuntimeException('Incompatible SDK reservation operation');
				}
			}
			return null;
		}
		if (($facts['external']['filesystem_stage_reserve'] ?? null) !== ['mkostemp', 'i32', ['ptr', 'i32']]
			|| ($facts['external']['filesystem_unlink'] ?? null) !== ['unlink', 'i32', ['ptr']]) {
			throw new \RuntimeException('Incompatible private Runtime 2 filesystem reservation facts');
		}
		return self::filesystem_snapshot()['open_close_on_exec'];
	}

	/**
	 * Validate the Linux timestamp update and append-only creation boundary.
	 * @return int[] Checked touch, snapshot and clock facts indexed by field.
	 */
	public static function filesystem_touch(): array
	{
		$facts = self::facts();
		$external = $facts['external'];
		$touch = $facts['filesystem_touch'] ?? null;
		if ($touch !== (self::filesystem_layout()['filesystem_touch']
				?? ['no_entry' => 2, 'time_now' => 1073741823, 'time_omit' => 1073741822])
			|| ($external['filesystem_utimensat'] ?? null) !== ['utimensat', 'i32', ['i32', 'ptr', 'ptr', 'i32']]
			|| ($external['filesystem_open'] ?? null) !== ['fopen', 'ptr', ['ptr', 'ptr']]
			|| ($external['filesystem_close'] ?? null) !== ['fclose', 'i32', ['ptr']]) {
			throw new \RuntimeException('Incompatible Runtime 2 filesystem touch facts');
		}
		return $touch + self::filesystem_snapshot() + self::datetime_clock();
	}

	private static function filesystem_mode_type(): string
	{
		return match (self::filesystem_status()['mode_bytes']) {
			2 => 'i16 zeroext',
			4 => 'i32',
			default => throw new \RuntimeException('Invalid filesystem mode width'),
		};
	}

	/** POSIX mkdir starts at 0777 and leaves the process umask to libc. */
	public static function filesystem_mkdir_mode(): int
	{
		$facts = self::facts();
		$mutation = $facts['filesystem_mutation'] ?? null;
		if ($mutation !== ['mkdir_mode' => 0777]
			|| ($facts['external']['filesystem_mkdir'] ?? null) !== ['mkdir', 'i32', ['ptr', self::filesystem_mode_type()]]) {
			throw new \RuntimeException('Incompatible runtime_2 mkdir target facts');
		}
		return $mutation['mkdir_mode'];
	}

	/** Bind the target digest to the selected boxed storage contract. */
	public static function abi(): string
	{
		$target = hash('sha256', self::target_bytes());
		// The profile pins row interpretation and owner history as well as slot geometry.
		if (inline_box_type_definition::has_private_packed_history()) {
			$target = hash('sha256', $target . ':boxed-packed-history-proof-v1');
		} elseif (inline_box_type_definition::has_private_materialized()) {
			$target = hash('sha256', $target . ':boxed-materialized-proof-v1');
		} elseif (inline_box_type_definition::has_private_json_probe()) {
			$target = hash('sha256', $target . ':boxed-json-proof-v1');
		} elseif (inline_box_type_definition::has_private_owned_text()) {
			$target = hash('sha256', $target . ':boxed-text-v3');
		} elseif (inline_box_type_definition::has_private_string_keys()) {
			$target = hash('sha256', $target . ':boxed-string-keys-v2');
		}
		return 'runtime_2-' . $target;
	}

	/** Load only the compiler installation's private, sealed module. @return array<string,mixed> */
	public static function text(): array
	{
		static $provider;
		if ($provider !== null) return $provider;
		$file = dirname(__DIR__, 2) . '/generated/text.json';
		$bytes = @file_get_contents($file);
		if (!$bytes || ($generation = hash('sha256', $bytes)) !== @file_get_contents("$file.sha256")) {
			throw new \RuntimeException('Missing or damaged canonical-string provider');
		}
		$data = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
		if ($data['abi'] !== self::abi() || ($data['builder_key'] ?? null) !== library_value::bytes_builder->fields()['bytes']
			|| ($data['parts_builder_key'] ?? null) !== library_value::parts_builder->fields()['parts']) {
			throw new \RuntimeException('Incompatible canonical-string provider');
		}
		self::$text_generation = $generation;
		return $provider = $data;
	}

	/** The provider generation verified with its complete sealed package. */
	public static function text_generation(): string
	{
		self::text();
		return self::$text_generation;
	}

	/** Invalidate incremental output after ABI, catalog or renderer changes. */
	public static function identity(): string
	{
		$root = dirname(__DIR__, 2);
		$stamp = @file_get_contents($root . '/generated/fundamentals.json');
		$published = [
			'catalog' => hash_file('sha256', $root . '/metadata/fundamental.json'),
			'target' => hash('sha256', self::target_bytes()),
		];
		if (self::$embedded_target === null && ($receipt = Sdk_Target::fingerprint()) !== null) {
			$published['sdk_target'] = $receipt;
		}
		if (async_task_binding::cooperative_words()) {
			$published['profile'] = 'cooperative-word-v1';
			$published['registry'] = hash_file('sha256', $root . '/generated/types/registry.php');
		}
		if (type_registry::INLINE_BOXED_SCALARS !== null) {
			$box_catalog = $root . '/generated/types/boxed.php';
			$published['inline_boxed_scalars'] = hash('sha256', file_get_contents($box_catalog)
				. file_get_contents($root . '/generated/types/registry.php'));
		}
		if (!$stamp || json_decode($stamp, true) !== $published) {
			throw new \RuntimeException('Republish the standalone runtime_2 compiler catalog');
		}
		return hash('sha256', self::abi() . $stamp
			. (@hash_file('sha256', "$root/generated/text.json") ?: '')
			. (@file_get_contents("$root/generated/text.json.sha256") ?: '')
			. hash_file('sha256', __DIR__ . '/ownership.php')
			. hash_file('sha256', __DIR__ . '/numeric.php')
			. hash_file('sha256', __DIR__ . '/boxed.php')
			. hash_file('sha256', __DIR__ . '/boxed_tables.php')
			. hash_file('sha256', __DIR__ . '/text.php')
			. hash_file('sha256', __DIR__ . '/nullable.php')
			. hash_file('sha256', __DIR__ . '/managed.php')
			. hash_file('sha256', __DIR__ . '/composition.php')
			. hash_file('sha256', __DIR__ . '/descriptors.php')
			. hash_file('sha256', __DIR__ . '/keys.php')
			. hash_file('sha256', __DIR__ . '/buffers.php')
			. hash_file('sha256', __DIR__ . '/mutation.php')
			. hash_file('sha256', __DIR__ . '/returns.php')
			. hash_file('sha256', __DIR__ . '/datetime.php')
			. hash_file('sha256', __DIR__ . '/curl.php')
			. hash_file('sha256', __DIR__ . '/process_peak_rss.php')
			. hash_file('sha256', __DIR__ . '/process_current_rss.php')
			. hash_file('sha256', __DIR__ . '/process_shell.php')
			. hash_file('sha256', __DIR__ . '/process_child.php')
			. hash_file('sha256', __DIR__ . '/io_stdout.php')
			. hash_file('sha256', __DIR__ . '/io_stream_owner.php')
			. hash_file('sha256', __DIR__ . '/filesystem.php')
			. hash_file('sha256', __DIR__ . '/filesystem_scan_bridge.php')
			. hash_file('sha256', __DIR__ . '/filesystem_snapshot.php')
			. hash_file('sha256', __DIR__ . '/filesystem_copy.php')
			. hash_file('sha256', __DIR__ . '/filesystem_stage.php')
			. hash_file('sha256', __DIR__ . '/word_result.php')
			. hash_file('sha256', __DIR__ . '/cooperative_words.php')
			. hash_file('sha256', __DIR__ . '/cooperative_archive.php')
			. hash_file('sha256', __DIR__ . '/../lowering/task_frame.php')
			. hash_file('sha256', __FILE__) . hash_file('sha256', __DIR__ . '/renderer.php')
			. hash_file('sha256', __DIR__ . '/../emit_llvm/structured.php'));
	}
}
