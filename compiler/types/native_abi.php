<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../host/path.php';

/** An opaque word belongs to one private SDK object. Only the owner may invoke its native operations. */
final class native_handle_operation extends runtime_function
{
	/** @param array<string,array{unit:string,field:string,method:string}> $owners */
	public function __construct(runtime_function $binding, private string $effect, private array $owners, private int $empty)
	{
		if (!$owners || !in_array($effect, ['acquire', 'attach', 'borrow', 'close', 'drop'], true)
			|| (in_array($effect, ['acquire', 'attach'], true) ? $binding->return_type_def() : ($binding->parameters[0] ?? null)) !== type_int64::instance()
			|| !in_array($empty, [-1, 0], true) || $binding->is_reference(0)) {
			throw new \LogicException('Invalid native handle signature');
		}
		parent::__construct($binding->name(), $binding->parameters, $binding->return_type_def(), $binding->symbol, $binding->header,
			reference_mask: $binding->reference_mask, const_reference_mask: $binding->const_reference_mask,
			fresh_owner: $binding->fresh_owner, synchronous_reader: $binding->synchronous_reader, service_name: $binding->service_name);
	}

	/** Check the nominal receiver before passing its physical word to existing lowering. */
	public function check(ast_call_expression $call, ast_function_declaration $method, bool $closure): void
	{
		$owner = $method->parent;
		$plan = $owner instanceof ast_record_declaration ? ($this->owners[$owner->name()] ?? null) : null;
		$field = $plan ? ($owner->fields[$plan['field']] ?? null) : null;
		$site = $call->parent;
		$operand = in_array($this->effect, ['acquire', 'attach'], true)
			? ($site instanceof ast_field_assignment && $site->value === $call ? $site->target : null)
			: ($call->arguments[0] ?? null);
		if (!$field || !$field->is_private || $field->type_def() !== type_int64::instance()
			|| $field->initializer?->constant() !== $this->empty || $owner->kind !== record_kind::class_type
			|| $owner->base_reference || $owner->generic_origin || $owner->exported || !$owner->method('__destruct')
			|| $closure || $method->is_async || ast_function_declaration::produces_iterator($method) || !$method->has_receiver()
			|| ($this->effect === 'drop') !== $method->is_destructor() || $method->short_name !== $plan['method']
			|| $owner->root() !== $call->root() || basename($call->source()->path) !== $plan['unit']
			|| !$operand instanceof ast_field_expression || !$operand->receiver instanceof ast_this_expression
			|| $operand->field_record?->declaration !== $owner || $operand->field !== $plan['field']) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Expected the private SDK handle owner for native ' . $this->effect);
		}
	}
}

/** Verified C signature and source projections. Only the SDK loader creates these bindings. */
final class native_abi_function extends runtime_function
{
	/** @param array<string,mixed> $plan @param string[] $headers */
	public function __construct(public private(set) array $plan, public private(set) array $headers, buffer_type_definition|record_type_definition|null $output = null)
	{
		$parameters = array_map(static fn(string $kind): type_definition => match ($kind) {
			'int' => type_int64::instance(),
			'string', 'ReadableBytes' => type_string::instance(),
			'float64' => type_float64::instance(),
			'WritableRecord' => $output ?? type_int64::instance(),
			'WritableBytes' => $output ?? type_uint8::instance()->buffer_type(),
		}, $plan['inputs']);
		parent::__construct(substr($plan['key'], 5), $parameters, type_int64::instance(), $plan['symbol'], $headers[0],
			reference_mask: isset($plan['output']) ? 1 << $plan['output']['parameter'] : 0, service_name: $plan['service'] ?? null);
	}

	/** Resolve the concrete owner policy without changing the cached SDK declaration. */
	public function bind_output(ast_expression $argument): self
	{
		$type = $argument->type_def();
		if ($this->plan['inputs'] === ['WritableRecord']) {
			$record = $type instanceof record_type_definition ? $type->declaration : null;
			$plan = $this->plan['record'];
			if (!$argument instanceof ast_name_expression || !$argument->local_binding() || !$record
				|| $record->root() !== $argument->root() || $record->name() !== $plan['name']
				|| !$record->is_data || $record->kind !== record_kind::structure || $record->is_readonly
				|| $record->base_reference || $record->is_restricted_union || $record->generic_origin
				|| $record->methods || $record->exported || array_keys($record->fields) !== array_keys($plan['offsets'])) {
				throw new diagnostic($argument->source(), $argument->byte_start(), 'Expected a private native output record matching the SDK declaration');
			}
			foreach ($record->fields as $field) {
				if ($field->type_def() !== type_int64::instance() || $field->is_private || $field->is_protected
					|| $field->is_readonly || $field->is_private_set) {
					throw new diagnostic($argument->source(), $argument->byte_start(), 'Native output fields must be public writable signed words');
				}
			}
			return new self($this->plan, $this->headers, $type);
		}
		if (!$type instanceof buffer_type_definition || !$type->byte_storage() || !Generic_Policy::compact_buffers()) {
			throw new diagnostic($argument->source(), $argument->byte_start(), 'WritableBytes requires a dense descriptor-free byte buffer');
		}
		return new self($this->plan, $this->headers, $type);
	}
}

/** Internal SDK publication. An application manifest never selects its own privilege or bindings. */
final class native_abi_package
{
	/** PROPERTIES */
	/** @var array<string,native_abi_function> */
	private array $bindings = [];

	/** CONSTRUCTOR */
	/** @param string[] $inputs @param string[] $libraries @param array<string,mixed> $publication */
	private function __construct(public private(set) string $fingerprint, public private(set) array $inputs,
		public private(set) array $libraries, private array $publication)
	{
	}

	/** METHODS */
	public function allows(source_unit $unit): bool
	{
		return in_array($unit->path, $this->publication['units'], true) && Host_Path::is_canonical($unit->disk_path);
	}

	public function resolve(string $key): ?native_abi_function
	{
		if (!isset($this->publication['calls'][$key])) return null;
		return $this->bindings[$key] ??= new native_abi_function($this->publication['calls'][$key], $this->publication['headers']);
	}

	/** STATIC METHODS */
	/** The runtime publisher links these operations into its core archive.
	 * @param array<string,mixed> $plan
	 * @param string[] $inputs
	 */
	public static function embedded(array $plan /** array<string,mixed> */, array $inputs /** string[] */): self
	{
		$digest = hash('sha256', json_encode([$plan, array_map(static fn(string $file): string => hash_file('sha256', $file), $inputs)], JSON_THROW_ON_ERROR));
		return new self($digest, $inputs, [], $plan);
	}

	/** A qualified C selector and a dense record of signed words. Commit only on zero status.
	 * @param array{string,string,string[]} $binding
	 * @param array<string,int> $selectors
	 * @param array<string,int> $offsets
	 */
	public static function record_service(string $unit, string $probe, array $selectors, array $binding,
		string $record, int $size, int $alignment, array $offsets, string $service): self
	{
		if (!preg_match('/^[a-z][a-z0-9_]*[.]phs$/D', $unit) || !$selectors
			|| !is_string($binding[0] ?? null) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $binding[0])
			|| $binding !== [$binding[0], 'i32', ['i32', 'ptr']]
			|| !$offsets || $alignment !== 8 || $size !== 8 * count($offsets) || array_values($offsets) !== range(0, $size - 8, 8)) {
			throw new \RuntimeException('Invalid native record service');
		}
		$calls = [];
		foreach ($selectors as $name => $selector) {
			if (!is_string($name) || !str_starts_with($name, 'scpp\\native\\') || !is_int($selector)
				|| $selector < -2147483648 || $selector > 2147483647) {
				throw new \RuntimeException('Invalid native record selector');
			}
			$key = 'func:' . $name;
			$calls[$key] = ['key'=>$key, 'service'=>$service, 'symbol'=>$binding[0], 'inputs'=>['WritableRecord'], 'result'=>'i32',
				'args'=>[['i32', ['constant'=>$selector]], ['ptr', 'record']], 'release'=>null, 'read'=>null, 'write'=>[],
				'record'=>['name'=>$record, 'size'=>$size, 'alignment'=>$alignment, 'offsets'=>$offsets],
				'output'=>['parameter'=>0, 'success'=>'zero']];
		}
		return self::embedded(['units'=>[$unit], 'headers'=>[basename($probe)], 'calls'=>$calls], [$probe]);
	}

	/** Load signed-word observations with an optional call-scoped writable suffix. */
	public static function scalar_services(string $metadata, string $header, ?string $path = null): self
	{
		$row = json_decode(file_get_contents($metadata), true, flags: JSON_THROW_ON_ERROR);
		$namespace = $row['namespace'] ?? '';
		$unit = $row['unit'] ?? '';
		if (!in_array($row['revision'] ?? null, [1, 2], true) || !is_string($unit) || !preg_match('/^[a-z][a-z0-9_]*[.]phs$/D', $unit)
			|| !is_string($namespace) || !str_starts_with($namespace, 'scpp\\native\\')
			|| !preg_match('/^[a-z][a-z0-9_]*$/D', substr($namespace, strlen('scpp\\native\\'))) || !is_array($row['calls'] ?? null) || !$row['calls']) {
			throw new \RuntimeException('Invalid native observation catalog');
		}
		if ($path !== null && basename($path) !== $unit) throw new \RuntimeException('Mismatched native observation unit');
		$calls = [];
		foreach ($row['calls'] as $name => $binding) {
			$writes = $row['revision'] === 2 && ($binding[2] ?? null) === ['WritableBytes'];
			if (!is_string($name) || !preg_match('/^[a-z][a-z0-9_]*$/D', $name)
				|| !is_string($binding[0] ?? null) || !preg_match('/^scpp_[a-z0-9_]+$/D', $binding[0])
				|| $binding !== [$binding[0], 'i64', $writes ? ['WritableBytes'] : []]) throw new \RuntimeException('Invalid native observation binding');
			$key = 'func:' . $namespace . '\\' . $name;
			$calls[$key] = ['key'=>$key, 'symbol'=>$binding[0], 'inputs'=>$binding[2], 'result'=>'i64',
				'args'=>$writes ? [['ptr', 'output_data:0'], ['i64', 'output_limit:0']] : [],
				'release'=>null, 'read'=>null, 'record'=>null, 'write'=>[],
				'output'=>$writes ? ['parameter'=>0, 'limit'=>'available'] : null];
		}
		return self::embedded(['units'=>[$path ?? $unit], 'headers'=>[basename($header)], 'calls'=>$calls], [$metadata, $header]);
	}

	/** Resolve only installed SDK manifests and check the offline qualification digest. */
	public static function load(module $entry): ?self
	{
		$root = dirname(__DIR__, 2);
		$sdk = $root . '/runtime_next';
		if ($entry->manifest === null || dirname($entry->root) !== $sdk . '/src') return null;
		$profile = basename($entry->root);
		if (!in_array($entry->manifest, [$entry->root . '/module.json', $entry->root . '/library.json'], true) || $entry->name !== 'sdk-' . $profile) return null;
		$metadata = "$sdk/metadata/$profile.json";
		$path = "$root/build/clang/runtime_next/$profile/abi.json";
		if (!is_file($path)) throw new \RuntimeException("Build scpp_abi_$profile before compiling the SDK module");
		$bytes = file_get_contents($path);
		$plan = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
		if (hash_file('sha256', $metadata) !== $plan['digest']
			|| hash_file('sha256', "$sdk/qualify.php") !== $plan['qualifier']) throw new \RuntimeException("Stale ABI publication for $profile");
		return new self(hash('sha256', $bytes), [$metadata, $path], $plan['libraries'], $plan);
	}
}
