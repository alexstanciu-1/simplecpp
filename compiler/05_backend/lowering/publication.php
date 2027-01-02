<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/incremental.php';

require_once __DIR__ . '/lowering.php';

require_once __DIR__ . '/private_readers.php';

require_once __DIR__ . '/record_decoder.php';

/**
 * An embedded integer can be referenced by identity without emitting storage.
 * Stage 3: keep constant identity with the embedded value.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::REPRESENTATIONS)]
#[MigrationPending('M06')]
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

/**
 * Prepared immutable member table, including the ordered values used in incremental publication.
 * Stage 3: preserve the table reader and dependency order.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::STORAGE)]
#[MigrationPending('M08')]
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
		$text = $decl->type_def()->element->scalar_kind() === value_kind::string;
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

/**
 * Prepared-generation owner of pending bodies. The units handed to emitters contain only lowered contracts and bodies.
 * Stage 3: publish shared and concrete bodies only from the selected generation.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::INFRASTRUCTURE)]
#[Responsibilities(Responsibility::INVALIDATION, Responsibility::SIGNATURES)]
#[MigrationPending('M01')]
final class Lowering_Publication
{
	use Lowering_Incremental;

	use Lowering_Context;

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
					if (ast_function_declaration::produces_iterator($decl)) {
						$type = $decl->return_type_def();
						$yield_type = $type->iteration_value_type();
						$key_type = $type->iteration_key_type();
						$word_yield = $yield_type->signed_word_scalar() || Physical_Storage::byte_member($yield_type);
						$word_key = $key_type?->signed_word_scalar() === true;
						$text_key = $key_type?->scalar_kind() === value_kind::string;
						$capture = $decl->parameters[0] ?? null;
						$direct_frame = $unit->requirements->provides('scalar-generator') && $key_type === null
							&& $word_yield;
						$single_value = $capture !== null && count($decl->parameters) === 1 && $capture->mode === passing_mode::value;
						$second = $decl->parameters[1] ?? null;
						$text_frame = $direct_frame && $unit->requirements->provides('canonical-string')
							&& (($single_value && $capture->type_def()->scalar_kind() === value_kind::string)
								|| (count($decl->parameters) === 2 && $yield_type->signed_word_scalar()
									&& $capture->mode === passing_mode::value && $capture->type_def()->signed_word_scalar()
									&& $second->mode === passing_mode::value && $second->type_def()->scalar_kind() === value_kind::string));
						$scalar_frame = $direct_frame && ($capture === null || ($single_value && $capture->type_def()->signed_word_scalar()));
						$capture_type = $capture?->type_def();
						$capture_mode = Resolved_Value::owner_mode($capture_type);
						$yield_mode = Resolved_Value::owner_mode($yield_type);
						$same_payload = $capture_mode !== null && $yield_mode !== null && $capture_type->payload === $yield_type->payload;
						$collection_frame = $unit->requirements->provides('scalar-generator') && count($decl->parameters) === 1
							&& $capture->mode === passing_mode::value
							&& ($key_type === null || $word_key)
							&& $word_yield;
						$private_snapshot = $collection_frame && $capture_type instanceof record_type_definition
							? $this->cursor_collection_kind($capture_type, $decl) : null;
						if ($unit->requirements->provides('scalar-generator') && $capture !== null
							&& $type->admits_boxed_capture($decl, $capture, $capture_type)) {
							$private_snapshot = cursor_snapshot_kind::boxed_values;
						}
						$borrowed_collection = $collection_frame && $capture_mode === value_storage_mode::shared
							&& $this->has_pinnable_collection_field($capture_type->payload, $decl);
						$shared_yield = $unit->requirements->provides('scalar-generator') && $single_value
							&& $capture_mode === value_storage_mode::shared && $key_type === null
							&& $yield_type === $capture_type;
						$shared_field_yield = $unit->requirements->provides('scalar-generator') && $single_value
							&& $capture_mode === value_storage_mode::shared && $key_type === null
							&& $yield_mode === value_storage_mode::shared && Resolved_Value::allows_absence($yield_type)
							&& Scalar_Function_Lowering::error_type($yield_type) === null
							&& Scalar_Function_Lowering::error_type($capture_type) === null;
						$keyed_weak_capture = $unit->requirements->provides('scalar-generator')
							&& $word_key && $yield_mode === value_storage_mode::weak
							&& $capture_type === $yield_type && $capture->mode === passing_mode::value
							&& count($decl->parameters) === 2 && $second->mode === passing_mode::value
							&& $second->type_def()->signed_word_scalar();
						$weak_yield = $keyed_weak_capture || ($unit->requirements->provides('scalar-generator') && $yield_mode === value_storage_mode::weak
							&& (($key_type === null && ($capture === null || ($single_value && $capture_type === $yield_type)))
								|| ($single_value && $capture_mode === value_storage_mode::shared && Resolved_Value::allows_absence($capture_type)
									&& $same_payload
									&& Scalar_Function_Lowering::error_type($capture_type) === null
									&& ($key_type === null || ($text_key
										&& $unit->requirements->provides('canonical-string'))))));
						$shared_projection = $single_value && $capture_mode === value_storage_mode::shared
							&& Scalar_Function_Lowering::error_type($capture_type) === null
							&& (!Resolved_Value::allows_absence($capture_type) ? $yield_type->signed_word_scalar() : Physical_Storage::byte_member($yield_type));
						$unique_projection = $yield_type->signed_word_scalar() && $capture_mode === value_storage_mode::unique
							&& $capture->mode === passing_mode::value && $unit->requirements->provides('storage:unique')
							&& ($single_value || (count($decl->parameters) === 2 && $second->mode === passing_mode::value
								&& $second->type_def()->signed_word_scalar()));
						$observer_projection = $single_value && $yield_type->signed_word_scalar()
							&& $capture_mode === value_storage_mode::weak;
						$shared_field_effects = $collection_frame && !$borrowed_collection && $single_value && $yield_type->signed_word_scalar()
							&& $capture_mode === value_storage_mode::shared && Resolved_Value::allows_absence($capture_type)
							&& Scalar_Function_Lowering::error_type($capture_type) === null;
						$keyed_unique_capture = $unique_projection && $single_value && $text_key
							&& $unit->requirements->provides('scalar-generator') && $unit->requirements->provides('canonical-string');
						$owned_word_capture = $keyed_weak_capture || $keyed_unique_capture || ($direct_frame && !$borrowed_collection
							&& ($shared_projection || $unique_projection || $observer_projection || $shared_field_effects));
						$shared_lock_yield = $unit->requirements->provides('scalar-generator') && $single_value
							&& $key_type === null && $capture_mode === value_storage_mode::weak
							&& $yield_mode === value_storage_mode::shared && Resolved_Value::allows_absence($yield_type)
							&& Scalar_Function_Lowering::error_type($yield_type) === null && $same_payload;
						$shared_text_fields = $unit->requirements->provides('scalar-generator') && $unit->requirements->provides('canonical-string')
							&& $single_value && $capture_mode === value_storage_mode::shared
							&& Scalar_Function_Lowering::error_type($capture_type) === null
							&& (($yield_type->scalar_kind() === value_kind::string && $text_key)
								|| (Resolved_Value::allows_absence($capture_type) && (($yield_type->scalar_kind() === value_kind::string && $key_type === null)
									|| ($yield_type->signed_word_scalar() && $text_key))));
						$weak_text_key = $unit->requirements->provides('scalar-generator') && $unit->requirements->provides('canonical-string')
							&& $single_value && $yield_type->signed_word_scalar() && $text_key
							&& $capture_mode === value_storage_mode::weak;
						$literal_text_key = $capture === null && $yield_type->signed_word_scalar()
							&& $text_key
							&& $unit->requirements->provides('scalar-generator') && $unit->requirements->provides('canonical-string');
						$temporary_text_field = $capture === null && $yield_type->scalar_kind() === value_kind::string && $key_type === null
							&& $unit->requirements->provides('scalar-generator') && $unit->requirements->provides('canonical-string')
							&& $unit->requirements->provides('storage:unique');
						$packed_weak_selection = $unit->requirements->provides('scalar-generator')
							&& $yield_mode === value_storage_mode::weak && $key_type === null
							&& count($decl->parameters) === 3 && $capture_type?->scalar_kind() === value_kind::boolean
							&& $capture->mode === passing_mode::value && $second->mode === passing_mode::value
							&& $second->type_def() === $yield_type && $decl->parameters[2]->mode === passing_mode::value
							&& $decl->parameters[2]->type_def() === $yield_type;
						$packed_typed_capture = $packed_weak_selection || ($unit->requirements->provides('scalar-generator') && $yield_type->signed_word_scalar()
							&& self::packed_typed_capture($decl, $unit->requirements, $key_type));
						$direct = $scalar_frame || $text_frame || $private_snapshot !== null || $borrowed_collection
							|| $shared_yield || $shared_field_yield || $weak_yield || $owned_word_capture || $shared_field_effects
							|| $shared_lock_yield || $shared_text_fields || $temporary_text_field || $weak_text_key || $packed_typed_capture || $literal_text_key;
						$unit->requirements->require_at($direct ? 'scalar-generator' : 'generator', $decl);
						$value_type = match (true) {
							$yield_type->scalar_kind() === value_kind::string => 'string',
							Physical_Storage::byte_member($yield_type) => 'u8',
							Lowered_Declarations::word_value($yield_type) => 'i64',
							$yield_mode === value_storage_mode::shared => 'shared',
							$yield_mode === value_storage_mode::weak => 'weak',
							default => Scalar_Lowering::unsupported($decl),
						};
						if (($key_type !== null && !$word_key && !$text_key)
							|| ($value_type === 'u8' && $key_type !== null)
							|| $decl->parent instanceof ast_method_owner) Scalar_Lowering::unsupported($decl);
						$record_collection = $capture_type === null ? null : generator_record_collection::from($capture_type);
						$captures = [];
						foreach ($decl->parameters as $p) {
							$input = $p->type_def();
							$owner = Lowered_Declarations::signature_owner($input);
							$scalar = Lowered_Declarations::word_value($input) ? (Lowered_Declarations::reference_word($input) ?? 'i64') : null;
							if ($p->mode !== passing_mode::value || (count($decl->parameters) > 1
								&& $scalar === null && $input->scalar_kind() !== value_kind::string && $owner === null)) Scalar_Lowering::unsupported($p);
							$captures[] = match (true) {
								$record_collection !== null => 'record_collection',
								vector_storage_kind::of($input) === vector_storage_kind::integers => 'vector',
								Scalar_Function_Lowering::native_integer_hash($input) === builtin_drop::hash_string => 'hash',
								$scalar !== null => $scalar,
								$input->scalar_kind() === value_kind::string => 'string',
								$private_snapshot === cursor_snapshot_kind::boxed_values => 'shared',
								$input instanceof boxed_type_definition => $input->name,
								$owner !== null => $owner->value,
								lowered_cursor_contract::snapshot_type($input) !== null => 'shared',
								$input instanceof record_type_definition => 'record',
								default => Scalar_Lowering::unsupported($p),
							};
						}
						$key = $decl->symbol_key();
						$contract = $this->layouts->cursors[$key] = new lowered_cursor_contract(Lowered_Declarations::symbol($decl->name()), match (true) {
							$word_key => 'i64',
							$text_key => 'string',
							default => null,
						}, $value_type, $captures, $record_collection, $private_snapshot, $borrowed_collection, $text_frame, $shared_yield, $weak_yield, $owned_word_capture, $shared_lock_yield, $shared_field_effects, $shared_text_fields, $temporary_text_field, $weak_text_key, $packed_typed_capture, $shared_field_yield);
						$unit->symbols[$key] = new lowered_generator($contract, $unit->requirements->provides('scalar-generator'));
						$this->generators[$key] = $decl;
						continue;
					}
					if ($decl->has_receiver() && !$decl->parent instanceof ast_enum_declaration) {
						$result = $decl->return_type_def();
						if (!$decl->parent instanceof ast_record_declaration
							|| ($decl->has_virtual_dispatch() && $result->return_behavior() !== return_behavior::no_continuation && !Lowered_Declarations::dispatch_result($result))) Scalar_Lowering::unsupported($decl);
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
							&& in_array($fn->short_name, ['put', 'has', 'remove', 'get_word', 'get_owner', 'prune', 'begin', 'next'], true)) {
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
					$unit->elements->layouts($global->layouts);
					}
					if ($global->initializer !== null) $this->initializers[$path][$key] = $decl->initializer->record_call;
				} elseif ($decl instanceof ast_member_table_constant) {
					$unit->requirements->need('constant-table');
					$key = $decl->symbol_key();
					$unit->symbols[$key] = $this->layouts->constant_tables[$key] = lowered_constant_table::from(
						$decl, $unit->requirements->provides('constant-table'));
				} elseif ($decl instanceof ast_constant_declaration) {
					if ($decl->type_def()->scalar_kind() === value_kind::string) $unit->requirements->need('string-constant');
					$key = $decl->symbol_key();
					$unit->symbols[$key] = $this->layouts->constants[$key] = match (true) {
						$decl->type_def()->scalar_kind() === value_kind::string && $decl->initializer instanceof ast_string_expression => new lowered_constant(0, $decl->initializer->bytes(), 'string'),
						is_int($value = $decl->constant()) => new lowered_constant($value),
						is_float($value) => new lowered_constant(Scalar_Function_Lowering::float_bits($value), type: 'f64'),
						is_bool($value) => new lowered_constant((int)$value, type: 'bool'),
						$decl->type_def()->scalar_kind() === value_kind::null => new lowered_constant(0, type: 'null'),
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

	/** Lower a native decoder requested through preparation's checked structural schema. */
	public function native_decoder(record_type_definition $type): lowered_record_decoder
	{
		return Record_Decode_Publication::publish($type, $this->layouts);
	}

	/**
	 * Materialize a callable definition from the current prepared generation.
	 * Stage 3: publish a body and its private reader under the same generation.
	 */
	#[Migrated('M01')]
	#[Action('lower_implementation')]
	#[Consumes(Contract::SEMANTIC_FACTS)]
	#[Produces(Contract::PHYSICAL_PLAN)]
	private function lower(string $path, string $key): scalar_function
	{
		$symbol = $this->units[$path]->symbols[$key];
		if ($symbol->abstract) throw new \LogicException("Abstract method $key has no body");
		if (!isset($symbol->body)) {
			$fn = $this->pending[$path][$key];
			$body = $this->worker($this->units[$path]->requirements)
				->body($fn, $this->destination_plans[$path][$fn->name()] ?? null,
					startup_globals: $fn->is_implicit_entry ? $this->startup_globals : []);
			$this->units[$path]->validate_plan($body, $symbol->contract);
			if (($reader = $this->layouts->private_readers[spl_object_id($fn)] ?? null) !== null) {
				$companion = new structured_function_symbol($reader);
				$companion->body = $fn->body()->reads_parameter_without_copy($fn->parameters[0], $fn->parameters[1] ?? null)
					? $this->worker($this->units[$path]->requirements)->body($fn, signature: $reader)
					: Lowered_Private_Readers::copying_body($reader, $symbol->contract);
				$this->units[$path]->collect_shared($companion->body);
				$this->units[$path]->symbols['reader:' . $key] = $companion;
			}
			$symbol->body = $body;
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
		$projection = $type->collection_projection($producer->root()->type_availability) ?? [];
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
			$text_result = $source instanceof ast_foreach_statement ? $destination?->scalar_kind() === value_kind::string
				: !$condition && $destination === null && $source instanceof ast_expression && $source->type_def()->scalar_kind() === value_kind::string;
			// The cursor already owns initialized output storage for a string copy or move.
			if ($text_result) array_unshift($parameters, 'string');
			$signature = new scalar_signature($name, array_fill(0, count($parameters), 'place'), null,
				$text_result || ($source instanceof ast_statement && !$source instanceof ast_foreach_statement), $parameters, $kind?->value ?? 'i64', owner_result_payload: $payload);
			$helper = new structured_function_symbol($signature);
			$requirements = $unit->requirements->provides('scalar-generator') ? $unit->requirements : null;
			$helper->body = $this->worker($requirements)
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
		foreach ($units as $unit) {
			// A resident preparation can discover the same methods in a different edit order.
			if (count($unit->algorithms) > 1) ksort($unit->algorithms, SORT_STRING);
			foreach ($unit->algorithms + ($unit->visibility?->plans ?? []) as $name => $plan) {
				if (!isset($lowered_bodies[$name])) {
					$requirements = $unit->requirements->for_body();
					$lowered_bodies[$name] = $this->worker($requirements)
						->element_body($this->shared[$name], $this->shared);
					$body_requirements[$name] = $requirements;
				}
				$body = $lowered_bodies[$name];
				if ($body->signature->shared !== $plan) throw new \LogicException('Mismatched shared definition');
				$unit->collect_shared($body);
				$unit->operations[$name] = $body;
				$unit->requirements->merge($body_requirements[$name]);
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
				$helper->body = $this->worker($_unit->requirements)->initialize_static($global, $construction);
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
					$provider = (new Scalar_Function_Lowering([], $this->layouts))
						->record_provider($_unit->provider_layouts, $name, $binding);
					$_unit->validate_plan($provider);
					$_unit->record_providers[$name][] = $provider;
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
				$type->signed_word_scalar() => 'i64',
				$type->scalar_kind() === value_kind::floating => 'f64',
				type_registry::is_numeric_scalar($type) && Lowered_Declarations::subword_integer($type) => Lowered_Declarations::integer_layout_kind($type),
				$type->scalar_kind() === value_kind::boolean => 'bool',
				$type->scalar_kind() === value_kind::string => 'string',
				Resolved_Value::owner_mode($type) === value_storage_mode::shared && Resolved_Value::allows_absence($type) && Scalar_Function_Lowering::error_type($type) === null => 'shared',
				Resolved_Value::owner_mode($type) === value_storage_mode::weak => 'weak',
				Resolved_Value::owner_mode($type) === value_storage_mode::unique && $requirements->provides('storage:unique') => 'unique',
				default => null,
			};
		}
		return match (true) {
			$key === null => in_array($shape, [['i64', 'shared', 'weak', 'unique', 'i64'], ['shared', 'i64', 'weak'], ['f64'],
				['shared', 'i8'], ['i64', 'i64']], true),
			$key->signed_word_scalar() => $shape === ['shared', 'i8', 'i16', 'i32', 'u8', 'u16', 'u32', 'f64'],
			$key->scalar_kind() === value_kind::string => $requirements->provides('canonical-string') && $shape === ['string', 'shared', 'unique', 'string', 'bool'],
			default => false,
		};
	}
}
