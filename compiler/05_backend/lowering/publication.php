<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/private_readers.php';

require_once __DIR__ . '/record_decoder.php';

/** An embedded integer can be referenced by identity without emitting storage. */
final readonly class lowered_constant
{
	public function __construct(public int $value, public ?string $backing_bytes = null, public string $type = 'i64')
	{
	}

	public function cpp_word(): string
	{
		return $this->value === PHP_INT_MIN ? 'INT64_MIN' : $this->value . 'LL';
	}

	public function dump(): string
	{
		return "constant.$this->type $this->value" . ($this->backing_bytes === null ? '' : ' bytes=' . bin2hex($this->backing_bytes)) . "\n";
	}

	public static function enum_case(ast_enum_case $case, ?int $ordinal = null): self
	{
		if ($case->initializer instanceof ast_string_expression) {
			$ordinal ??= array_search($case->short_name, array_keys($case->parent->cases), true);
			return new self($ordinal, $case->initializer->bytes());
		}
		return new self($case->initializer->constant());
	}
}

/** Prepared immutable member table, including the ordered values used in incremental publication. */
final class lowered_constant_table
{
	/** PROPERTIES */
	public private(set) string $name;
	/** @var int[]|string[] Ordered backing words or exact string bytes. */
	public private(set) array $values /** list<int>|list<string> */;
	public private(set) ?lowered_native_adapter $reader;
	private string $body;

	/** CONSTRUCTOR */
	/** @param int[]|string[] $values */
	private function __construct(string $name, array $values /** list<int>|list<string> */, ?cpp_inline_adapter $reader)
	{
		$this->name = $name;
		$this->values = $values;
		$this->reader = $reader ? new lowered_native_adapter($reader) : null;
		$this->body = $reader?->body ?? $name . ' ' . hash('sha256', serialize($values));
	}

	/** METHODS */
	public function dump(): string
	{
		return "constant.table " . $this->body . "\n";
	}

	/** STATIC METHODS */
	/** Publish a fixed table reader with the prepared backing values in declaration order. */
	public static function from(ast_member_table_constant $decl, bool $physical): self
	{
		$text = $decl->type_def()->element === type_string::instance();
		$entries = $values = [];
		foreach ($decl->initializer->elements as $item) {
			if ($text) {
				$values[] = $bytes = $item->bytes();
				if (!$physical) $entries[] = 'std::string_view{' . Cpp_String_Literals::bytes($bytes) . ', ' . strlen($bytes) . '}';
			} else {
				$case = lowered_constant::enum_case($item->declaration());
				$values[] = $case->value;
				if (!$physical) $entries[] = $case->cpp_word();
			}
		}
		$count = count($entries);
		$name = 'scpp_table_' . Lowered_Declarations::symbol(substr($decl->symbol_key(), strlen('const:')));
		if ($physical) return new self($name, $values, null);
		$storage = $text ? 'std::string_view' : 'scpp::int64';
		$body = "static constexpr std::array<$storage, $count> $name = {" . implode(', ', $entries) . "}; ";
		$read = $name . "[scpp::fixed_array_index(index, $count)]";
		$body .= $text ? "auto text = $read; return scpp::string{text.data(), static_cast<scpp::int64>(text.size())};" : "return $read;";
		$headers = $decl->type_def()->cpp_headers();
		if ($text) $headers[] = 'scpp/string.hpp';
		return new self($name, $values, new cpp_inline_adapter('constant_table_read', [new cpp_adapter_parameter(type_int64::instance(), 'index', cpp_adapter_mode::value)],
			$text ? type_string::instance() : type_int64::instance(), $body, false, headers: $headers));
	}
}

/** Prepared-generation owner of pending bodies. The units handed to emitters contain only lowered contracts and bodies. */
final class Lowering_Publication
{
	/** PROPERTIES */
	/** @var array<string,structured_unit> */
	public array $units = [];
	/** @var array<string,array<string,ast_function_declaration>> */
	private array $pending = [];
	/** @var array<string,array<string,ast_data_construction>> */
	private array $initializers = [];
	/** @var array<string,ast_function_declaration> Owner declarations for shared statement lowering. */
	private array $shared = [];
	/** @var array<int,int> Prepared file body identity to invocation-local marker. */
	private array $file_slots = [];
	/** @var array<int,scalar_signature> */
	private array $signatures = [];
	/** @var array<string,array{string,ast_function_declaration}> */
	private array $destructors = [];
	private Lowered_Declarations $layouts;
	/** @var array<string,ast_function_declaration> */
	private array $generators = [];
	private bool $cursor_plans_ready = false;
	/** @var list<lowered_global> Managed application globals in source and declaration order. */
	private array $startup_globals = [];

	/** @var array<string,array<string,Destination_Plan>> */
	private readonly array $destination_plans;

	/** CONSTRUCTOR */
	/** Publish every contract before a caller can request a body. @param array<string,array<string,Destination_Plan>> $destination_plans */
	public function __construct(private readonly prepared_entry|prepared_program $prepared, array $destination_plans = [],
		bool $entry_startup = false)
	{
		$this->destination_plans = $destination_plans;
		$prepared->require_prepared();
		$entry = $prepared instanceof prepared_entry ? $prepared : $prepared->entry;
		if (($main = $entry->file->main()) !== null && !$main->is_implicit_entry) throw new \LogicException('Expected implicit entry');
		$session = $prepared instanceof prepared_program ? $prepared->session : null;
		$weak_identity = $session?->runtime_weak_identity;
		$this->layouts = new Lowered_Declarations($session?->entry->root, $weak_identity !== null);
		foreach ($prepared instanceof prepared_entry ? ['' => $entry->file] : $prepared->files as $path => $file) {
			foreach ($file->file_calls as $call) {
				if ($call->once) $this->file_slots[spl_object_id($call->function_def())] ??= count($this->file_slots);
			}
			$visibility = $prepared instanceof prepared_program ? ($prepared->dependencies->generic_functions()?->visibility[$path] ?? null) : null;
			$unit = $this->units[$path] = new structured_unit($visibility, $prepared instanceof prepared_program ? $prepared->session?->primitives : null,
				$prepared instanceof prepared_program ? $prepared->session?->services : null);
			if ($prepared instanceof prepared_program) foreach ($prepared->dependencies->generic_functions()?->shared ?? [] as $name => $owner) {
				if (!$owner->generic_method_origin || $owner->generic_method_source() !== $file) continue;
				$unit->algorithms[$name] = $owner->shared_plan;
				$this->shared[$name] = $owner;
			}
			foreach ([...$file->declaration_nodes, ...array_values($file->generic_methods())] as $decl) {
				// Preparation publishes composed members on each consumer with their lexical bindings.
				if ($decl instanceof ast_trait_declaration || $decl->parent instanceof ast_trait_declaration) continue;
				if ($decl instanceof ast_function_declaration) {
					if ($decl->is_destructor()) continue;
					if (generator_type_definition::produces($decl)) {
						$type = $decl->return_type_def();
						$capture = $decl->parameters[0] ?? null;
						$direct_frame = $unit->requirements->provides('scalar-generator') && $type->iteration_key_type() === null
							&& in_array($type->iteration_value_type(), [type_int64::instance(), type_uint8::instance()], true);
						$single_value = $capture !== null && count($decl->parameters) === 1 && $capture->mode === passing_mode::value;
						$second = $decl->parameters[1] ?? null;
						$text_frame = $direct_frame && $unit->requirements->provides('canonical-string')
							&& (($single_value && $capture->type_def() === type_string::instance())
								|| (count($decl->parameters) === 2 && $type->iteration_value_type() === type_int64::instance()
									&& $capture->mode === passing_mode::value && $capture->type_def() === type_int64::instance()
									&& $second->mode === passing_mode::value && $second->type_def() === type_string::instance()));
						$scalar_frame = $direct_frame && ($capture === null || ($single_value && $capture->type_def() === type_int64::instance()));
						$capture_type = $capture?->type_def();
						$collection_frame = $unit->requirements->provides('scalar-generator') && count($decl->parameters) === 1
							&& $capture->mode === passing_mode::value
							&& in_array($type->iteration_key_type(), [null, type_int64::instance()], true)
							&& in_array($type->iteration_value_type(), [type_int64::instance(), type_uint8::instance()], true);
						$private_snapshot = $collection_frame && $capture_type instanceof record_type_definition
							? $this->cursor_collection_kind($capture_type, $decl) : null;
						if ($unit->requirements->provides('scalar-generator') && $capture !== null
							&& $type->admits_boxed_capture($decl, $capture, $capture_type)) {
							$private_snapshot = cursor_snapshot_kind::boxed_values;
						}
						$borrowed_collection = $collection_frame && $capture_type instanceof shared_record_type_definition
							&& $this->has_pinnable_collection_field($capture_type->payload, $decl);
						$yield_type = $type->iteration_value_type();
						$shared_yield = $unit->requirements->provides('scalar-generator') && $single_value
							&& $capture_type instanceof shared_record_type_definition && $type->iteration_key_type() === null
							&& $yield_type === $capture_type;
						$shared_field_yield = $unit->requirements->provides('scalar-generator') && $single_value
							&& $capture_type instanceof shared_record_type_definition && $type->iteration_key_type() === null
							&& $yield_type instanceof shared_record_type_definition && !$yield_type->required
							&& Scalar_Function_Lowering::error_type($yield_type) === null
							&& Scalar_Function_Lowering::error_type($capture_type) === null;
						$keyed_weak_capture = $unit->requirements->provides('scalar-generator')
							&& $type->iteration_key_type() === type_int64::instance() && $yield_type instanceof weak_record_type_definition
							&& $capture_type === $yield_type && $capture->mode === passing_mode::value
							&& count($decl->parameters) === 2 && $second->mode === passing_mode::value
							&& $second->type_def() === type_int64::instance();
						$weak_yield = $keyed_weak_capture || ($unit->requirements->provides('scalar-generator') && $yield_type instanceof weak_record_type_definition
							&& (($type->iteration_key_type() === null && ($capture === null || ($single_value && $capture_type === $yield_type)))
								|| ($single_value && $capture_type instanceof shared_record_type_definition && !$capture_type->required
									&& $capture_type->payload === $yield_type->payload
									&& Scalar_Function_Lowering::error_type($capture_type) === null
									&& ($type->iteration_key_type() === null || ($type->iteration_key_type() === type_string::instance()
										&& $unit->requirements->provides('canonical-string'))))));
						$shared_projection = $single_value && $capture_type instanceof shared_record_type_definition
							&& Scalar_Function_Lowering::error_type($capture_type) === null
							&& ($capture_type->required ? $yield_type === type_int64::instance() : $yield_type === type_uint8::instance());
						$unique_projection = $yield_type === type_int64::instance() && $capture_type instanceof unique_record_type_definition
							&& $capture->mode === passing_mode::value && $unit->requirements->provides('storage:unique')
							&& ($single_value || (count($decl->parameters) === 2 && $second->mode === passing_mode::value
								&& $second->type_def() === type_int64::instance()));
						$observer_projection = $single_value && $yield_type === type_int64::instance()
							&& $capture_type instanceof weak_record_type_definition;
						$shared_field_effects = $collection_frame && !$borrowed_collection && $single_value && $yield_type === type_int64::instance()
							&& $capture_type instanceof shared_record_type_definition && !$capture_type->required
							&& Scalar_Function_Lowering::error_type($capture_type) === null;
						$keyed_unique_capture = $unique_projection && $single_value && $type->iteration_key_type() === type_string::instance()
							&& $unit->requirements->provides('scalar-generator') && $unit->requirements->provides('canonical-string');
						$owned_word_capture = $keyed_weak_capture || $keyed_unique_capture || ($direct_frame && !$borrowed_collection
							&& ($shared_projection || $unique_projection || $observer_projection || $shared_field_effects));
						$shared_lock_yield = $unit->requirements->provides('scalar-generator') && $single_value
							&& $type->iteration_key_type() === null && $capture_type instanceof weak_record_type_definition
							&& $yield_type instanceof shared_record_type_definition && !$yield_type->required
							&& Scalar_Function_Lowering::error_type($yield_type) === null && $yield_type->payload === $capture_type->payload;
						$shared_text_fields = $unit->requirements->provides('scalar-generator') && $unit->requirements->provides('canonical-string')
							&& $single_value && $capture_type instanceof shared_record_type_definition
							&& Scalar_Function_Lowering::error_type($capture_type) === null
							&& (($yield_type === type_string::instance() && $type->iteration_key_type() === type_string::instance())
								|| (!$capture_type->required && (($yield_type === type_string::instance() && $type->iteration_key_type() === null)
									|| ($yield_type === type_int64::instance() && $type->iteration_key_type() === type_string::instance()))));
						$weak_text_key = $unit->requirements->provides('scalar-generator') && $unit->requirements->provides('canonical-string')
							&& $single_value && $yield_type === type_int64::instance() && $type->iteration_key_type() === type_string::instance()
							&& $capture_type instanceof weak_record_type_definition;
						$literal_text_key = $capture === null && $yield_type === type_int64::instance()
							&& $type->iteration_key_type() === type_string::instance()
							&& $unit->requirements->provides('scalar-generator') && $unit->requirements->provides('canonical-string');
						$temporary_text_field = $capture === null && $yield_type === type_string::instance() && $type->iteration_key_type() === null
							&& $unit->requirements->provides('scalar-generator') && $unit->requirements->provides('canonical-string')
							&& $unit->requirements->provides('storage:unique');
						$packed_weak_selection = $unit->requirements->provides('scalar-generator')
							&& $yield_type instanceof weak_record_type_definition && $type->iteration_key_type() === null
							&& count($decl->parameters) === 3 && $capture_type === type_bool::instance()
							&& $capture->mode === passing_mode::value && $second->mode === passing_mode::value
							&& $second->type_def() === $yield_type && $decl->parameters[2]->mode === passing_mode::value
							&& $decl->parameters[2]->type_def() === $yield_type;
						$packed_typed_capture = $packed_weak_selection || ($unit->requirements->provides('scalar-generator') && $yield_type === type_int64::instance()
							&& self::packed_typed_capture($decl, $unit->requirements, $type->iteration_key_type()));
						$direct = $scalar_frame || $text_frame || $private_snapshot !== null || $borrowed_collection
							|| $shared_yield || $shared_field_yield || $weak_yield || $owned_word_capture || $shared_field_effects
							|| $shared_lock_yield || $shared_text_fields || $temporary_text_field || $weak_text_key || $packed_typed_capture || $literal_text_key;
						$unit->requirements->require_at($direct ? 'scalar-generator' : 'generator', $decl);
						$value_type = match (true) {
							$type->iteration_value_type() === type_string::instance() => 'string',
							$type->iteration_value_type() === type_uint8::instance() => 'u8',
							Lowered_Declarations::word_value($type->iteration_value_type()) => 'i64',
							$type->iteration_value_type() instanceof shared_record_type_definition => 'shared',
							$type->iteration_value_type() instanceof weak_record_type_definition => 'weak',
							default => Scalar_Lowering::unsupported($decl),
						};
						if (!in_array($type->iteration_key_type(), [null, type_int64::instance(), type_string::instance()], true)
							|| ($value_type === 'u8' && $type->iteration_key_type() !== null)
							|| $decl->parent instanceof ast_method_owner) Scalar_Lowering::unsupported($decl);
						$first = $decl->parameters[0] ?? null;
						$record_collection = $first === null ? null : generator_record_collection::from($first->type_def());
						$captures = [];
						foreach ($decl->parameters as $p) {
							$input = $p->type_def();
							$owner = Lowered_Declarations::signature_owner($input);
							$scalar = Lowered_Declarations::word_value($input) ? (Lowered_Declarations::reference_word($input) ?? 'i64') : null;
							if ($p->mode !== passing_mode::value || (count($decl->parameters) > 1
								&& $scalar === null && $input !== type_string::instance() && $owner === null)) Scalar_Lowering::unsupported($p);
							$captures[] = match (true) {
								$record_collection !== null => 'record_collection',
								$input instanceof type_vector_int64 => 'vector',
								Scalar_Function_Lowering::native_integer_hash($input) === builtin_drop::hash_string => 'hash',
								$scalar !== null => $scalar,
								$input === type_string::instance() => 'string',
								$private_snapshot === cursor_snapshot_kind::boxed_values => 'shared',
								$input instanceof boxed_type_definition => $input->name,
								$owner !== null => $owner->value,
								lowered_cursor_contract::snapshot_type($input) !== null => 'shared',
								$input instanceof record_type_definition => 'record',
								default => Scalar_Lowering::unsupported($p),
							};
						}
						$key = $decl->symbol_key();
						$contract = $this->layouts->cursors[$key] = new lowered_cursor_contract(Lowered_Declarations::symbol($decl->name()), match ($type->iteration_key_type()) {
							type_int64::instance() => 'i64',
							type_string::instance() => 'string',
							default => null,
						}, $value_type, $captures, $record_collection, $private_snapshot, $borrowed_collection, $text_frame, $shared_yield, $weak_yield, $owned_word_capture, $shared_lock_yield, $shared_field_effects, $shared_text_fields, $temporary_text_field, $weak_text_key, $packed_typed_capture, $shared_field_yield);
						$unit->symbols[$key] = new lowered_generator($contract, $unit->requirements->provides('scalar-generator'));
						$this->generators[$key] = $decl;
						continue;
					}
					if ($decl->has_receiver() && !$decl->parent instanceof ast_enum_declaration) {
						$result = $decl->return_type_def();
						if (!$decl->parent instanceof ast_record_declaration
							|| ($decl->has_virtual_dispatch() && !$result instanceof type_never && !Lowered_Declarations::dispatch_result($result))) Scalar_Lowering::unsupported($decl);
					}
					if ($decl->shared_plan !== null) {
						$unit->algorithms[$decl->name()] = $decl->shared_plan;
						$this->shared[$decl->name()] = $decl;
					}
					$implementations = match (true) {
						$decl->is_generic_template() => $file->generic_implementations($decl),
						$decl->is_static => $file->static_implementations($decl),
						default => [$decl],
					};
					foreach ($implementations as $fn) {
						$signature = $this->signatures[spl_object_id($fn)] = Scalar_Lowering::signature($fn, $this->layouts);
						if ($weak_identity !== null && $file === $weak_identity->ast && !$fn->has_receiver()
							&& in_array($fn->short_name, ['put', 'has', 'remove', 'get_flag', 'get_owner', 'prune', 'begin', 'next'], true)) {
							$signature->bind_weak_identity_helper();
							$this->layouts->weak_identity[$fn->short_name] = $signature;
							if ($fn->short_name === 'begin') $this->layouts->weak_identity_cursor = $fn->parameters[1]->type_def();
						}
						if ($abstract = $fn->shared_body) {
							$plan = $abstract->shared_plan;
							$signature->project_fields($plan, $fn);
							$unit->algorithms[$plan->name] = $plan;
							$this->shared[$plan->name] = $abstract;
							continue;
						}
						if (($reader = Lowered_Private_Readers::signature($fn, $signature)) !== null) {
							$this->layouts->private_readers[spl_object_id($fn)] = $reader;
						}
						$called = $fn->instance?->called->declaration();
						$key = $called === null || $called === $fn->parent ? $fn->symbol_key() : 'method-body:' . $signature->name;
						$unit->symbols[$key] = new structured_function_symbol($signature, $fn->is_abstract);
						if ($fn->is_abstract) {
							$unit->requirements->need('abstract-method');
							continue;
						}
						$this->pending[$path][$key] = $fn;
					}
				} elseif ($decl instanceof ast_record_declaration) {
					if ($decl instanceof ast_generic_record_declaration) continue;
					if ($decl->kind === record_kind::interface_type) {
						// Interface handles carry the concrete owner; the contract has no instance storage.
						$this->layouts->required_layouts['r_' . Lowered_Declarations::symbol($decl->name())] = [];
						continue;
					}
					$required = [];
					$layout = $this->layouts->collect_layout($decl->definition, $required);
					$unit->requirements->layouts($required + [$layout->name => $layout]);
					$this->layouts->required_layouts[$layout->name] = $required;
					$method = $decl->method('__destruct');
					if ($method !== null) {
						$symbol = $this->layouts->destructors[$decl->name()] = new lowered_destructor($decl);
						$this->destructors[$decl->name()] = [$path, $method];
					} else {
						$symbol = new structured_record_symbol($layout, $required);
					}
					$unit->symbols[$decl->symbol_key()] = $symbol;
				} elseif ($decl instanceof ast_global_declaration) {
					$key = $decl->symbol_key();
					$global = $unit->symbols[$key] = Lowered_Declarations::storage($decl, $this->layouts);
					$unit->requirements->global_storage($global->type, $global->owner_global_service, $global->collection_layout() !== null);
					if ($global->collection_layout() !== null) {
						$unit->requirements->layouts($global->layouts);
						$unit->provider_layouts += $global->layouts;
					}
					if ($global->initializer !== null) $this->initializers[$path][$key] = $decl->initializer->record_call;
				} elseif ($decl instanceof ast_member_table_constant) {
					$unit->requirements->need('constant-table');
					$key = $decl->symbol_key();
					$unit->symbols[$key] = $this->layouts->constant_tables[$key] = lowered_constant_table::from(
						$decl, $unit->requirements->provides('constant-table'));
				} elseif ($decl instanceof ast_constant_declaration) {
					if ($decl->type_def() === type_string::instance()) $unit->requirements->need('string-constant');
					$key = $decl->symbol_key();
					$unit->symbols[$key] = $this->layouts->constants[$key] = match (true) {
						$decl->type_def() === type_string::instance() && $decl->initializer instanceof ast_string_expression => new lowered_constant(0, $decl->initializer->bytes(), 'string'),
						is_int($value = $decl->constant()) => new lowered_constant($value),
						is_float($value) => new lowered_constant(Scalar_Function_Lowering::float_bits($value), type: 'f64'),
						is_bool($value) => new lowered_constant((int)$value, type: 'bool'),
						$decl->type_def() === type_null::instance() => new lowered_constant(0, type: 'null'),
						default => Scalar_Lowering::unsupported($decl),
					};
				}
				elseif ($decl instanceof ast_enum_declaration) {
					$lookup = $this->layouts->publish_integer_enum_lookup($decl->definition);
					foreach (array_values($decl->cases) as $ordinal => $case) {
						$key = 'case:' . $decl->name() . '::' . $case->short_name;
						$value = lowered_constant::enum_case($case, $ordinal);
						$unit->symbols[$key] = $this->layouts->constants[$key] = $value;
						$lookup?->publish($case->short_name, $key, $value);
					}
				} else Scalar_Lowering::unsupported($decl);
			}
		}
		if ($entry_startup) $this->publish_startup_globals();
	}

	/** METHODS */
	/** Keep managed definitions in a participating unit in one retirement sequence. */
	private function publish_startup_globals(): void
	{
		foreach ($this->units as $unit) {
			if (!array_any($unit->symbols, static fn($symbol) => $symbol instanceof lowered_global
				&& (lowered_layout::owned_text_global_name($symbol->type) || $symbol->collection_layout() !== null))) continue;
			foreach ($unit->symbols as $symbol) {
				if (!$symbol instanceof lowered_global) continue;
				if ($symbol->owner_global_service === null && !lowered_layout::owned_text_global_name($symbol->type)
					&& !lowered_layout::owned_dynamic_global_name($symbol->type) && $symbol->collection_layout() === null) continue;
				$unit->entry_globals[$symbol->name] = true;
				$this->startup_globals[] = $symbol;
			}
		}
	}

	/** Stable entry inputs exclude literal payloads held in the defining unit.
	 * @return list<array{string,string,?string,?string}> */
	public function startup_shape(): array
	{
		return array_map(static fn(lowered_global $global) => [$global->name, $global->type, $global->owner_global_service,
			$global->initializer?->name],
			$this->startup_globals);
	}

	/** Request one body from this exact prepared generation. */
	public function body(string $path, string $key): scalar_function
	{
		$this->prepared->require_prepared();
		return $this->lower($path, $key);
	}

	/** Lower a native decoder requested through preparation's checked structural schema. */
	public function native_decoder(record_type_definition $type): lowered_record_decoder
	{
		return Record_Decode_Publication::publish($type, $this->layouts);
	}

	/** Materialize a callable definition from the current prepared generation. */
	private function lower(string $path, string $key): scalar_function
	{
		$symbol = $this->units[$path]->symbols[$key];
		if ($symbol->abstract) throw new \LogicException("Abstract method $key has no body");
		if (!isset($symbol->body)) {
			$fn = $this->pending[$path][$key];
			$symbol->body = (new Scalar_Function_Lowering($this->signatures, $this->layouts, $this->file_slots, $this->units[$path]->requirements))
				->body($fn, $this->destination_plans[$path][$fn->name()] ?? null,
					startup_globals: $fn->is_implicit_entry ? $this->startup_globals : []);
			if (($reader = $this->layouts->private_readers[spl_object_id($fn)] ?? null) !== null) {
				$companion = new structured_function_symbol($reader);
				$companion->body = $fn->body()->reads_parameter_without_copy($fn->parameters[0], $fn->parameters[1] ?? null)
					? (new Scalar_Function_Lowering($this->signatures, $this->layouts, $this->file_slots, $this->units[$path]->requirements))->body($fn, signature: $reader)
					: Lowered_Private_Readers::copying_body($reader, $symbol->contract);
				$this->units[$path]->collect_shared($companion->body);
				$this->units[$path]->symbols['reader:' . $key] = $companion;
			}
		}
		return $symbol->body;
	}

	/** Finish shared destructor contracts before publishing their callable bodies. */
	private function prepare_destructors(): void
	{
		foreach ($this->destructors as $name => [$path, $method]) {
			$drop = $this->layouts->destructors[$name];
			if (isset($drop->outputs)) continue;
			$drop->lower($method, $this->layouts->required_layouts[$drop->record] ?? []);
			if (array_any($drop->outputs, static fn($out) => !$out instanceof lowered_drop_field)) {
				$this->units[$path]->requirements->need('text-output', $name);
			}
			if ($drop->callable !== null) {
				$key = $method->symbol_key();
				$this->signatures[spl_object_id($method)] = $drop->callable;
				$this->units[$path]->symbols[$key] = new structured_function_symbol($drop->callable, false);
				$this->pending[$path][$key] = $method;
			}
		}
	}

	/** Accept only installed projection members backed by the qualified compact integer layouts.
	 * The hash's independently checked key and value reads do not inherit vector extent elision. */
	private function cursor_collection_kind(record_type_definition $type, ast_function_declaration $producer): ?cursor_snapshot_kind
	{
		if (Collection_Roles::sparse_cursor($type)) {
			$layouts /** array<string,lowered_layout> */ = [];
			$layout = $this->layouts->collect_layout($type, $layouts);
			$entry = $layouts[$layout->buffer_slot('slots')] ?? null;
			return $layout->sparse_field('slots') && !$layout->sparse_field('plan')
				&& $layout->buffer_slot('plan') === 'i64' && $entry?->fields === ['key'=>'i64', 'value'=>'i64']
				? cursor_snapshot_kind::checked_integer_sparse : null;
		}
		$application = $type->application;
		$family = $application?->origin->standard_family;
		$integer = type_int64::instance();
		$kind = match (true) {
			$family === 'vector' && $application->arguments === [$integer] => cursor_snapshot_kind::dense_integer_vector,
			$family === 'hash' && $application->arguments === [$integer, $integer] => cursor_snapshot_kind::checked_integer_hash,
			default => null,
		};
		if ($kind === null) return null;
		$projection = $producer->root()->type_availability->collection_projections[$family] ?? [];
		$layouts /** array<string,lowered_layout> */ = [];
		$layout = $this->layouts->collect_layout($type, $layouts);
		$value = $projection['values'] ?? null;
		if ($value === null || ($layout->fields[$value] ?? null) !== 'sequence') return null;
		if ($kind === cursor_snapshot_kind::dense_integer_vector) {
			if ($layout->fields !== [$value => 'sequence']) return null;
		} else {
			$key = $projection['keys'] ?? null;
			if ($key === null || $key === $value || ($layout->fields[$key] ?? null) !== 'sequence'
				|| count($layout->fields) !== 4) return null;
		}
		foreach ($layout->fields as $member => $storage) {
			if ($storage !== 'sequence' || $layout->buffer_slot($member) !== 'i64' || $layout->sparse_field($member)) return null;
		}
		return $kind;
	}

	/** The existing pin transports a shared receiver holding a qualified integer collection. */
	private function has_pinnable_collection_field(record_type_definition $receiver, ast_function_declaration $producer): bool
	{
		foreach ($receiver->declaration->fields as $field) {
			$type = $field->type_def();
			if ($type instanceof record_type_definition && $this->cursor_collection_kind($type, $producer) !== null) return true;
		}
		return false;
	}

	/** Publish producer facts before selecting affected caller units.
	 * @param array<string,bool> $selected
	 * @param array<string,lowered_cursor_frame_plan> $retained
	 * @return array<string,lowered_cursor_frame_plan>
	 */
	public function cursor_plans(array $selected, array $retained): array
	{
		$this->prepared->require_prepared();
		$this->prepare_destructors();
		$plans = [];
		foreach ($this->units as $path => $unit) foreach ($unit->symbols as $key => $symbol) {
			if (!$symbol instanceof lowered_generator) continue;
			$name = $symbol->contract->name;
			if (!isset($selected[$path]) && isset($retained[$name])) {
				$plans[$name] = $retained[$name];
				continue;
			}
			if (!$symbol->states) $this->lower_cursor($unit, $key, $symbol);
			if ($symbol->fits_scalar_frame() || $symbol->fits_integer_collection_frame()) $plans[$name] = new lowered_cursor_frame_plan($symbol);
		}
		ksort($plans, SORT_STRING);
		foreach ($this->units as $unit) $unit->cursor_plans = $plans;
		$this->cursor_plans_ready = true;
		return $plans;
	}

	/** Lower a selected producer and register its ordinary frame-borrowing helpers. */
	private function lower_cursor(structured_unit $unit, string $key, lowered_generator $symbol): void
	{
		$next_expression = 0;
		$constructors = [];
		$symbol->lower($this->generators[$key], $this->layouts, function (ast_expression|ast_statement $source, int $conversion /** uint16 */, ?builtin_drop $kind,
			array $types /** array<uint64,string> */, ?type_definition $destination, bool $condition,
			array $snapshots /** array<uint64,type_definition> */) use ($unit, &$next_expression, &$constructors, $symbol): scalar_signature {
			$payload = $kind === null ? null : ($destination ?? Resolved_Value::record_owner($source->type_def())?->payload
				?? Scalar_Lowering::unsupported($source))->name;
			$constructor = $kind !== null && $source instanceof ast_new_expression && !$source->arguments ? "$kind->value:$payload:$conversion" : null;
			if ($constructor !== null && isset($constructors[$constructor])) return $constructors[$constructor];
			$name = 'Q_cursor_operation_' . $symbol->contract->name . '_' . $next_expression++;
			$parameters = array_values($types);
			$text_result = $source instanceof ast_foreach_statement ? $destination === type_string::instance()
				: !$condition && $destination === null && $source instanceof ast_expression && $source->type_def() === type_string::instance();
			// The cursor already owns initialized output storage for a string copy or move.
			if ($text_result) array_unshift($parameters, 'string');
			$signature = new scalar_signature($name, array_fill(0, count($parameters), 'place'), null,
				$text_result || ($source instanceof ast_statement && !$source instanceof ast_foreach_statement), $parameters, $kind?->value ?? 'i64', owner_result_payload: $payload);
			$helper = new structured_function_symbol($signature);
			$requirements = $unit->requirements->provides('scalar-generator') ? $unit->requirements : null;
			$helper->body = (new Scalar_Function_Lowering($this->signatures, $this->layouts, $this->file_slots, $requirements))
				->cursor_operation($signature, $source, $conversion, $types, $destination, $condition, $snapshots);
			$unit->collect_shared($helper->body);
			$unit->symbols[$name] = $helper;
			if ($constructor !== null) $constructors[$constructor] = $signature;
			return $signature;
		});
		if ($unit->requirements->provides('scalar-generator') && !$symbol->fits_scalar_frame() && !$symbol->fits_integer_collection_frame()) {
			$unit->requirements->require_at('generator', $this->generators[$key]);
		}
	}

	/** Materialize the selected units against one verified generation; destructors publish shared contracts first.
	 * @param array<string,bool>|null $selected
	 * @return array<string,structured_unit>
	 */
	public function finish(?array $selected = null): array
	{
		$this->prepared->require_prepared();
		$this->prepare_destructors();
		if (!$this->cursor_plans_ready && $this->prepared instanceof prepared_program && $this->prepared->session?->runtime_2) {
			$this->cursor_plans($selected ?? array_fill_keys(array_keys($this->units), true), []);
		}
		$units = $selected === null ? $this->units : array_intersect_key($this->units, $selected);
		// Reuse a shared body's instructions and service uses in every unit that emits it.
		$lowered_bodies = [];
		$body_requirements = [];
		$session = $this->prepared instanceof prepared_program ? $this->prepared->session : null;
		$shared_services = $session?->runtime_2 ? $session->services : null;
		foreach ($units as $unit) {
			// A resident preparation can discover the same methods in a different edit order.
			if (count($unit->algorithms) > 1) ksort($unit->algorithms, SORT_STRING);
			foreach ($unit->algorithms + ($unit->visibility?->plans ?? []) as $name => $plan) {
				if (!isset($lowered_bodies[$name])) {
					$requirements = $shared_services === null ? null : new Runtime_Requirements($shared_services);
					$lowered_bodies[$name] = (new Scalar_Function_Lowering($this->signatures, $this->layouts, shared_throw_requirements: $requirements))
						->element_body($this->shared[$name], $this->shared);
					$body_requirements[$name] = $requirements?->all() ?? [];
				}
				$unit->operations[$name] = $lowered_bodies[$name];
				foreach ($body_requirements[$name] as $role => $origin) $unit->requirements->need($role, $origin);
				$unit->collect_shared($unit->operations[$name]);
				if (isset($unit->algorithms[$name]) && ($bindings = Sparse_Provider_Loop::bindings($plan, $unit->operations[$name]))) {
					$unit->provider_loops[$name] = $bindings;
				}
			}
			foreach ($unit->symbols as $key => $symbol) if ($symbol instanceof lowered_generator && !$symbol->states) {
				$this->lower_cursor($unit, $key, $symbol);
			}
		}
		foreach ($units as $path => $_unit) {
			foreach ($this->initializers[$path] ?? [] as $key => $construction) {
				$global = $_unit->symbols[$key];
				$helper = new structured_function_symbol($global->initializer);
				$helper->body = (new Scalar_Function_Lowering($this->signatures, $this->layouts))->initialize_static($global, $construction);
				$_unit->collect_shared($helper->body);
				$_unit->symbols[$global->initializer->name] = $helper;
			}
			$functions = $this->pending[$path] ?? [];
			foreach ($functions as $key => $_) $_unit->collect_shared($this->lower($path, $key));
			if ($_unit->algorithms || $_unit->operations || $_unit->descriptors) $_unit->requirements->need('generic-storage');
			foreach ($_unit->descriptors as $descriptor) {
				if (!$descriptor instanceof lowered_element_layout || !$descriptor->aggregate) continue;
				$name = $descriptor->copy;
				$layout = $_unit->provider_layouts[$name] ?? null;
				if ($layout?->composed_range) {
					$layout->require_range($_unit->provider_layouts);
					continue;
				}
				// Qualified nullable descriptors own the presence-aware lifetime themselves.
				if (!$layout?->managed_value || $layout->nullable_element()) continue;
				foreach ([physical_operation::acquire, physical_operation::retire] as $operation) {
					$binding = Physical_Resolver::resolve($operation, physical_target::record, $name, child: $layout);
					$_unit->record_providers[$name][] = (new Scalar_Function_Lowering([], $this->layouts))
						->record_provider($_unit->provider_layouts, $name, $binding);
				}
			}
		}
		return $units;
	}

	/** STATIC METHODS */
	/** Select the qualified packed scalar and managed capture forms. */
	private static function packed_typed_capture(ast_function_declaration $decl, Runtime_Requirements $requirements, ?type_definition $key): bool
	{
		$shape = [];
		foreach ($decl->parameters as $parameter) {
			if ($parameter->mode !== passing_mode::value) return false;
			$type = $parameter->type_def();
			$shape[] = match (true) {
				$type === type_int64::instance() => 'i64',
				$type === type_float64::instance() => 'f64',
				in_array($type, [type_int8::instance(), type_int16::instance(), type_int32::instance(),
					type_uint8::instance(), type_uint16::instance(), type_uint32::instance()], true) => $type->name,
				$type === type_bool::instance() => 'bool',
				$type === type_string::instance() => 'string',
				$type instanceof shared_record_type_definition && !$type->required && Scalar_Function_Lowering::error_type($type) === null => 'shared',
				$type instanceof weak_record_type_definition => 'weak',
				$type instanceof unique_record_type_definition && $requirements->provides('storage:unique') => 'unique',
				default => null,
			};
		}
		return match ($key) {
			null => in_array($shape, [['i64', 'shared', 'weak', 'unique', 'i64'], ['shared', 'i64', 'weak'], ['f64'],
				['shared', 'int8'], ['i64', 'i64']], true),
			type_int64::instance() => $shape === ['shared', 'int8', 'int16', 'int32', 'uint8', 'uint16', 'uint32', 'f64'],
			type_string::instance() => $requirements->provides('canonical-string') && $shape === ['string', 'shared', 'unique', 'string', 'bool'],
			default => false,
		};
	}
}
