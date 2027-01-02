<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../native/carrier_recipes.php';

/**
 * Selected once from the materialized source, before either backend runs.
 * Stage 3: choose replacement from the captured source before publishing to a live wrapper.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::ASSIGNMENTS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::LIFETIME)]
#[MigrationPending('M07')]
enum nullable_string_write
{
	case clear;
	case wrap;
	case assign;
}

/**
 * Preserve the native wrapper and any outstanding borrows across replacement.
 * Stage 3: preserve wrapper identity and outstanding borrows during text replacement.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::ASSIGNMENTS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::LIFETIME)]
#[MigrationPending('M07')]
final class lowered_nullable_string_write implements lowered_operation
{
	public private(set) nullable_string_write $op;
	public private(set) scalar_place $destination;
	public private(set) ?scalar_place $source;

	/** Bind the physical operation once for emission and unwind planning. */
	public function __construct(scalar_place $destination, ?scalar_place $source)
	{
		$this->destination = $destination;
		$this->source = $source;
		$this->op = match ($source?->type) {
			null => nullable_string_write::clear,
			'string' => nullable_string_write::wrap,
			'nullable_string' => nullable_string_write::assign,
		};
	}

	public function may_throw(): bool
	{
		return $this->op !== nullable_string_write::clear;
	}
}

/**
 * Logical slots for a tagged result carrying one exact payload word.
 * Stage 3: preserve carrier state and payload layout for applied and direct slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::STORAGE)]
#[MigrationPending('M02')]
final class lowered_word_result
{
	private function __construct(public private(set) string $value, private type_definition $payload, private string $service)
	{
	}

	public function payload(): type_definition
	{
		return $this->payload;
	}

	public function service(): string
	{
		return $this->service;
	}

	/** Only generated scalar identities have word slots. Cache the exact conversion target with its provider. */
	public static function tryFrom(string $slot): ?self
	{
		$publication = type_registry::WORD_RESULTS[$slot] ?? null;
		if ($publication === null) return null;
		static $slots = [];
		return $slots[$slot] ??= new self($slot,
			type_registry::resolve(type_registry::scalar_source_spelling($publication['payload'])), $publication['service']);
	}

	/** Require the exact canonical payload published for this result slot. */
	public static function of(type_definition $type): ?self
	{
		if (!$type instanceof carrier_type_definition || $type instanceof aggregate_result_type_definition
			|| !$type->result_protocol()?->has_error_alternative()) return null;
		$payload = $type->payload_type;
		if (!$payload->signed_word_scalar() && !Generic_Policy::projected_locals()) return null;
		if (operation_requirements::integer_result($type)) return self::tryFrom('result_int64');
		$slot = self::tryFrom('result_' . $payload->name);
		return $slot?->payload === $payload ? $slot : null;
	}
}

/**
 * Shared physical operations for admitted values. Layout names stay on slots and signatures.
 * Stage 3: preserve carrier state and payload layout for applied and direct slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::STORAGE)]
#[MigrationPending('M02')]
enum carrier_storage
{
	case split;
	case nullable_text;
	case aggregate;
	case native_scalar;
	/** Native publications outside the direct scalar and structured result layouts. */
	case opaque;
	case result_word;
	case result_text;
	case owner;
	case exception;

	/** Classify a canonical value without retaining it or changing the source contract. */
	public static function of(type_definition $type): ?self
	{
		if (type_exception::uses_handle($type)) return self::exception;
		if ($type instanceof record_handle_definition) return self::owner;
		if (!$type instanceof carrier_type_definition) return null;
		if (lowered_word_result::of($type) !== null) return self::result_word;
		if (Generic_Policy::projected_locals() && $type->result_protocol()?->projection->has_sentinel()) {
			$payload = $type->payload_type;
			if ($payload->scalar_kind() === value_kind::floating || ($type->false_only_sentinel()
				&& type_registry::is_integer_provider($payload) && $payload->integer_fits_int64())) return self::split;
		}
		// Weak keys cannot retain old generations. Owner ancestry and use-site proofs stay outside this cache.
		/** @var \WeakMap<carrier_type_definition,self|null> $storage */
		static $storage = new \WeakMap();
		return $storage[$type] ??= self::classify($type);
	}

	/** Carrier shape depends only on the immutable protocol and payload identity. */
	private static function classify(carrier_type_definition $type): ?self
	{
		if ($type instanceof aggregate_result_type_definition || $type instanceof nullable_record_type_definition) return self::aggregate;
		$payload = $type->operand_payload();
		$kind = $payload->scalar_kind();
		if ($type->accepts_empty()) {
			if ($type instanceof symbolic_nullable_type) return self::split;
			if ($kind === value_kind::string) return self::nullable_text;
			return $payload instanceof enum_type_definition || $kind === value_kind::boolean || $kind === value_kind::floating
				|| $payload->integer_fits_int64() ? self::split : null;
		}
		if ($type->result_protocol()?->has_error_alternative()) {
			return match ($kind) {
				value_kind::string => self::result_text,
				value_kind::boolean, value_kind::floating => self::native_scalar,
				default => null,
			};
		}
		if (!$type->result_protocol()?->projection->has_sentinel()) return null;
		if ($kind === value_kind::boolean || $payload->integer_value_bits() === 63) return self::split;
		// Published scalar wrappers use the same storage convention for either sentinel protocol.
		return $kind === value_kind::floating || $kind === value_kind::string ? self::native_scalar : null;
	}

	/**
	 * A direct slot stores either the split value or the managed nullable text itself.
	 * Stage 3: preserve split and managed layouts when sharing carrier operations.
	 */
	#[Migrated('M02')]
	#[Action('carrier_storage')]
	#[Consumes(Contract::SEMANTIC_TYPE)]
	#[Produces(Contract::PHYSICAL_TYPE)]
	public static function direct_name(type_definition $type): ?string
	{
		if (!$type instanceof carrier_type_definition) return null;
		return self::of($type)?->direct_slot($type);
	}

	/** Reuse the selected representation when publishing the carrier descriptor. */
	public function direct_slot(carrier_type_definition $type): ?string
	{
		return match ($this) {
			self::nullable_text => 'nullable_string',
			self::split => self::word_layout($type),
			default => null,
		};
	}

	/** Read the storage described by the installed target. @return array<string,mixed>|null */
	public static function reserved_layout(string $slot): ?array
	{
		return nullable_type_definition::reserved_layout($slot);
	}

	/** Preserve the existing split ABI, including enum identity and exact narrow integer width. */
	private static function word_layout(carrier_type_definition $type): string
	{
		$payload = $type->operand_payload();
		if (!$type->accepts_empty()) {
			$prefix = $type->false_only_sentinel() ? 'ir_false_' : 'ir_bool_sentinel_';
			return $prefix . match ($payload->scalar_kind()) {
				value_kind::boolean => 'bool',
				value_kind::floating => 'float64',
				default => Lowered_Declarations::subword_integer($payload) ? $payload->name : 'int64',
			};
		}
		if ($payload instanceof enum_type_definition) return 'ir_nullable_int64';
		return 'ir_nullable_' . match ($payload->scalar_kind()) {
			value_kind::floating => 'float64',
			value_kind::boolean => 'bool_t',
			default => Lowered_Declarations::subword_integer($payload) ? Lowered_Declarations::integer_layout_kind($payload) : 'int64',
		};
	}

	/** Only these slots use the structured error assignment operations. */
	public function error_slot(type_definition $type): ?string
	{
		return match ($this) {
			self::exception => 'exception',
			self::result_word => lowered_word_result::of($type)?->value,
			default => null,
		};
	}
}

/**
 * Physical carrier facts shared by places and signatures. No use-site proofs or AST references.
 * Stage 3: share carrier layout facts between signatures and slots without caching use-site proofs.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::DESCRIPTORS)]
#[MigrationPending('M02')]
final class lowered_carrier_descriptor
{
	/** PROPERTIES */
	public private(set) ?carrier_storage $storage;
	public private(set) ?string $direct;
	public private(set) ?string $aggregate;
	public private(set) ?string $native_input;

	/** CONSTRUCTOR */
	/** Only published readonly runtime arguments have an adapter from these internal slots. */
	public function __construct(carrier_type_definition $type)
	{
		$this->storage = carrier_storage::of($type);
		$this->direct = $this->storage?->direct_slot($type);
		$this->aggregate = $this->storage === carrier_storage::aggregate ? Lowered_Declarations::optional_record_name($type) : null;
		$this->native_input = match ($this->direct) {
			'ir_nullable_bool_t' => 'nullable_bool_t',
			'ir_nullable_int64' => 'nullable_int64',
			'ir_nullable_float64' => 'nullable_float64',
			'nullable_string' => 'nullable_string',
			default => null,
		};
	}

	/** METHODS */
	public function split(): ?string
	{
		return $this->storage === carrier_storage::split ? $this->direct : null;
	}

	/** STATIC METHODS */
	/** Layouts with a checked native box-to-parameter delivery convention. */
	public static function boxed_argument(?string $layout): bool
	{
		return in_array($layout, ['nullable_string', 'ir_nullable_int64', 'ir_nullable_bool_t'], true);
	}
}

/**
 * A borrowed lowering-time view of one evaluation. The surrounding scope owns any temporary.
 * Stage 3: keep the captured operand live through checked extraction on either storage path.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::LIFETIME)]
#[MigrationPending('M06')]
final class lowered_carrier_operand
{
	public function __construct(public private(set) ast_expression $source, public private(set) carrier_storage $storage,
		public private(set) scalar_place|lowered_optional_record $slot)
	{
	}

	public function place(): scalar_place
	{
		return $this->slot instanceof lowered_optional_record ? $this->slot->storage : $this->slot;
	}
}

/**
 * Storage adapters for prepared carrier operations.
 * Stage 3: apply the prepared state operation consistently to split and managed carriers.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M03')]
trait Lowered_Carriers
{
	/** Adapt only active payloads between the shared word pair and an exact-width local. */
	private function copy_integer_optional(scalar_place $destination, scalar_place $source): void
	{
		$this->begin_flow();
		$present = $this->carrier_presence($source, false);
		$this->short_selection($present, function () use ($destination, $source) {
			$word = $this->function->load($this->function->field($source, 'payload'));
			$this->function->store($this->function->field($destination, 'payload'), $word);
			$this->function->store($this->function->field($destination, 'present'), 1);
		}, fn() => $this->clear_direct_carrier($destination));
	}

	/** A managed snapshot owns cleanup. A split value is passed directly in the IR. */
	private function carrier_snapshot(string $layout, ast_expression $source, int $conversion /** uint16 */, ?type_definition $payload = null): scalar_place|string
	{
		if ($layout !== 'nullable_string') return $this->carrier_value($layout, $source, $conversion, $payload);
		$slot = $this->native_value_slot($layout);
		$this->write_nullable_string($slot, $source, $conversion);
		return $slot;
	}

	/** Commit an admitted conversion to an existing direct slot. */
	private function write_direct_carrier(scalar_place $slot, ast_expression $source, int $conversion /** uint16 */, ?type_definition $target = null): void
	{
		if ($source->completion() === return_behavior::no_continuation) $this->discard_expression($source);
		elseif ($slot->type === 'nullable_string') $this->write_nullable_string($slot, $source, $conversion);
		else $this->function->store($slot, $this->carrier_value($slot->type, $source, $conversion,
			$target instanceof symbolic_nullable_type ? $target->payload_type : null));
	}

	/** Only managed writes need an expression scope for temporary cleanup. */
	private function commit_direct_carrier(scalar_place $slot, ast_expression $source, int $conversion /** uint16 */, ?type_definition $target = null): void
	{
		if ($slot->type === 'nullable_string') $this->scoped(fn() => $this->write_direct_carrier($slot, $source, $conversion));
		else $this->write_direct_carrier($slot, $source, $conversion, $target);
	}

	/** Construct the destination before evaluating an initializer that could unwind. */
	private function direct_carrier_local(ast_local_declaration $local, string $layout): void
	{
		$managed = $layout === 'nullable_string';
		$slot = $this->locals[spl_object_id($local)] = $managed ? $this->native_value_slot($layout) : $this->function->place($layout);
		$this->commit_direct_carrier($slot, $local->initializer, $local->initialization(), $local->type_def());
	}

	/** Test the selected slot before evaluating a lazy RHS. Compound operations require split storage. */
	private function assign_direct_carrier(ast_assignment_statement $statement): void
	{
		$local = $statement->local_def();
		$slot = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($local)];
		if ($statement->operator === binary_operator::coalesce) {
			$this->write_absent_carrier($slot, fn() => $this->write_direct_carrier($slot, $statement->value, $statement->conversion(), $local->type_def()));
		} elseif ($statement->operator === null) {
			$this->commit_direct_carrier($slot, $statement->value, $statement->conversion(), $local->type_def());
		} else {
			$this->scalar_compound($statement, $slot, $local->type_def());
		}
	}

	/** Empty split values also clear the payload used by truth tests. */
	private function clear_direct_carrier(scalar_place $slot): void
	{
		if ($slot->type === 'nullable_string') {
			$this->function->instructions[] = new lowered_nullable_string_write($slot, null);
			return;
		}
		$this->function->store($this->function->field($slot, 'present'), 0);
		$this->function->store($this->function->field($slot, 'payload'), 0);
	}

	/** Storage shared by vectors and hashes of published nullable values. */
	public static function optional_collection_element(type_definition $type): ?string
	{
		if (!$type instanceof nullable_type_definition
			|| !$type->supports_collection_copy()) return null;
		if (self::nullable_native_vector($type)) return self::native_value_name($type);
		return carrier_storage::direct_name($type);
	}

	/** Stage an owned element before a collection operation that may fail. */
	private function optional_collection_value(type_definition $type, ast_expression $value, int $conversion): scalar_place
	{
		$storage = self::optional_collection_element($type) ?? Scalar_Lowering::unsupported($value);
		if ($storage === 'nullable_string') {
			$slot = $this->native_value_slot($storage);
			$this->write_nullable_string($slot, $value, $conversion);
		} elseif (isset(lowered_layout::NATIVE_POINTER_FIELDS[$storage])) {
			$slot = $this->opaque_slot($type);
			$this->write_native_value($slot, $type, $value, $conversion);
		} else {
			$this->carrier_layout($storage);
			$slot = $this->function->place($storage);
			$this->function->store($slot, $this->carrier_value($storage, $value, $conversion));
		}
		return $slot;
	}

	/** The optional owns an inline vector or table snapshot, including an empty one. */
	public static function owner_optional(type_definition $type): ?string
	{
		if (!$type instanceof nullable_owner_collection_type) return null;
		return $type->payload_type instanceof vector_type_definition ? 'optional_sequence' : 'optional_owner_hash';
	}

	/** Stage an optional owner collection and preserve the distinction between absent and empty. */
	private function optional_operand(ast_expression $e, string $kind, int $conversion): scalar_place
	{
		if ($conversion === value_conversion::identity && ($e instanceof ast_name_expression || $e instanceof ast_field_expression)) return $this->collection_place($e);
		$slot = $this->native_value_slot($kind);
		$this->scoped(function () use ($e, $kind, $conversion, $slot) {
			if ($conversion === value_conversion::empty_carrier) {
				$this->value($e);
				return;
			}
			if ($conversion === value_conversion::identity && $e instanceof ast_call_expression) {
				$this->call($e, $slot);
				return;
			}
			if ($conversion !== (value_conversion::WRAP | value_conversion::identity)) Scalar_Lowering::unsupported($e);
			$payload = $kind === 'optional_sequence' ? $this->sequence_source($e) : $this->scalar_collection_operand($e);
			$this->function->define(scalar_opcode::result_success, [$slot, $payload]);
		});
		return $slot;
	}

	public static function boxed_carrier(type_definition $type): bool
	{
		return $type instanceof carrier_type_definition && !$type instanceof aggregate_result_type_definition
			&& ($type->result_protocol()?->has_error_alternative() || $type->false_only_sentinel())
			&& self::box_kind($type->payload_type) !== null;
	}

	private static function extracted_cast(ast_expression $expr): bool
	{
		return $expr instanceof ast_cast_expression && (($expr->conversion() & value_conversion::EXTRACT) !== 0
			|| ($expr->operand->has_projected_sentinel() && $expr->alternative_conversion !== null));
	}

	/** Read the exact scalar before later operands, keeping native temporaries scoped to this read. */
	private function payload_word(ast_expression $source, ?carrier_storage $read = null): string
	{
		$read ??= carrier_storage::of($source->type_def());
		if ($read === carrier_storage::aggregate || $read === carrier_storage::split) {
			return $this->carrier_word($this->evaluate_carrier($source, $read), $source->nullable_present);
		}
		if ($read === carrier_storage::result_word) return $this->observe_result($source, payload: true);
		$out = $this->function->place();
		$this->scoped(fn() => $this->write_carrier_conversion($out, $source->value_type(), $source,
			value_conversion::EXTRACT | value_conversion::identity, $read));
		return $this->function->load($out);
	}

	/** A comparison can supply its captured operand after the state branch selects the payload. */
	private function write_carrier_conversion(scalar_place $out, type_definition $target, ast_expression|lowered_carrier_operand $value,
		int $conversion /** uint16 */, ?carrier_storage $read = null): void
	{
		$operand = $value instanceof lowered_carrier_operand ? $value : null;
		$source = $operand?->source ?? $value;
		$type = $source->type_def();
		if (!$type instanceof carrier_type_definition || !($conversion & value_conversion::EXTRACT)) Scalar_Lowering::unsupported($source);
		$operand ??= $this->evaluate_carrier($source, $read);
		$payload_conversion = $conversion & ~value_conversion::EXTRACT;
		if ($operand->slot instanceof lowered_optional_record && $target instanceof inline_box_type_definition
			&& $target === $type->payload_type && $payload_conversion === value_conversion::identity) {
			$this->require_aggregate_success($operand);
			$this->transfer_success($out, $operand->slot, false);
			return;
		}
		if (self::boxed_result_slot($type) !== null && $target === $type->payload_type && $payload_conversion === value_conversion::identity) {
			$this->function->define(scalar_opcode::result_copy_payload, [$out, $operand->place()]);
			return;
		}
		$formatter = $target->scalar_kind() === value_kind::string ? match ($payload_conversion) {
			value_conversion::format_bool_t => 'bool',
			value_conversion::format_uint8 => 'uint8',
			value_conversion::format_int64 => 'int64',
			value_conversion::format_float64 => 'binary64',
			default => null,
		} : null;
		$split = $operand->storage === carrier_storage::split;
		$numeric = in_array($target->scalar_kind(), [value_kind::boolean, value_kind::integer, value_kind::floating], true);
		$authored = $operand->storage === carrier_storage::result_word && $this->authored_word_result($operand->place()->type);
		if ($split || ($authored && ($formatter !== null || $numeric))) {
			$input = $type->payload_type;
			// A nullable presence proof cannot discharge a result's error check.
			$word = $this->carrier_word($operand, $split && $source->nullable_present);
			$nullable = $type instanceof nullable_type_definition;
			$direct = $authored || $this->split_sentinel($type);
			if ($formatter !== null && ($direct || $nullable)) {
				if ($formatter === 'binary64') $this->requirements?->need('binary64-text');
				$this->function->instructions[] = new lowered_string_format($out, $formatter, $word);
				return;
			}
			$nullable_scalar = $nullable && ($input->signed_word_scalar() || self::word_scalar($input));
			if (($numeric && ($direct || $nullable_scalar))
				|| ($target->signed_word_scalar() && $payload_conversion === value_conversion::boolean_integer)) {
				$this->function->store($out, $this->convert_word($target, $input, $payload_conversion, $word));
				return;
			}
			$kind = self::payload_argument($input);
			$argument = new lowered_runtime_argument($kind, $word);
			$mode = cpp_adapter_mode::value;
			$conversion = $payload_conversion;
		} else {
			$input = $type;
			$slot = $operand->place();
			$argument = new lowered_runtime_argument($slot->type, $slot);
			$mode = cpp_adapter_mode::const_reference;
		}
		$recipe = Native_Carrier_Recipes::conversion($input, $target, $mode, $conversion, $source);
		$this->numeric_recipe($recipe, [$argument], $out, $target->scalar_kind() === value_kind::floating);
	}

	/** Extract a checked scalar payload or apply the prepared cast recipe. */
	private function converted_carrier_word(ast_cast_expression $cast): string
	{
		if (($cast->conversion() & value_conversion::OPERATION_MASK) === value_conversion::decimal_text) {
			return $this->from_string($cast->type_def(), $cast->operand, $cast->conversion());
		}
		if ($cast->alternative_conversion === null) return $this->word_operand($cast->type_def(), $cast->operand, $cast->conversion());
		// Split integer results store the active integer or the sentinel's normalized 0/1 word.
		$conversion = $cast->conversion();
		$alternate = $cast->alternative_conversion;
		if ((($conversion === (value_conversion::EXTRACT | value_conversion::identity) && $alternate === value_conversion::boolean_integer)
			|| ($conversion === (value_conversion::EXTRACT | value_conversion::numeric_floating) && $alternate === value_conversion::numeric_floating))
			&& !$cast->operand->has_projected_sentinel() && carrier_storage::of($cast->operand->type_def()) === carrier_storage::split) {
			$word = $this->function->load($this->function->field($this->carrier_operand($cast->operand), 'payload'));
			return $this->promote_word($word, $conversion);
		}
		$out = $this->function->place();
		$this->scoped(fn() => $this->convert_active_value($out, $cast));
		return $this->function->load($out);
	}

	/** Only split carriers with a boolean alternative can format that alternative as text. */
	private function split_sentinel(type_definition $type): bool
	{
		return ($type->result_protocol()?->projection->has_sentinel() ?? false) && $this->carrier_name($type) !== null;
	}

	/** Apply the explicit conversion of the active boolean alternative. */
	private function convert_sentinel(scalar_place $out, ast_cast_expression $cast, int|string $word): void
	{
		$target = $cast->type_def();
		if ($cast->alternative_conversion === value_conversion::format_bool_t
			&& ($this->split_sentinel($cast->operand->type_def())
				|| ($cast->operand->has_projected_sentinel() && $this->requirements?->provides('canonical-string')))) {
			$this->function->instructions[] = new lowered_string_format($out, 'bool', $word);
			return;
		}
		$recipe = Native_Carrier_Recipes::alternative($target, $cast->alternative_conversion);
		$this->numeric_recipe($recipe, [new lowered_runtime_argument('bool', $word)], $out, $target->scalar_kind() === value_kind::floating);
	}

	/** Join the two prepared conversions after evaluating a sentinel result once. */
	private function convert_active_value(scalar_place $out, ast_cast_expression $cast): void
	{
		$source = $cast->operand;
		$type = $source->type_def();
		$target = $cast->type_def();
		$bool = type_bool::instance();
		$conversion = $cast->conversion();
		$alternate = $cast->alternative_conversion;
		if ($source->has_projected_sentinel() || $this->split_sentinel($type)) {
			$this->active_result($source, fn() => $this->function->store($out, $this->word_operand($target, $source, $conversion)),
				fn($word) => $this->function->store($out, $this->convert_word($target, $bool, $alternate, $word)));
			return;
		}
		$parameters = $args = [];
		$split = $this->bind_input($type, $this->native_payload_operand($source), $parameters, $args);
		$recipe = Native_Carrier_Recipes::active($type, $target, $parameters, $split, $conversion, $alternate, $source);
		$this->numeric_recipe($recipe, $args, $out, $target->scalar_kind() === value_kind::floating);
	}

	/** Read the previous payload before the RHS, then publish only after append succeeds. */
	private function append_carried_string(ast_assignment_statement $statement, scalar_place $target): void
	{
		$value = $this->string_literal_slot('');
		$this->function->define(scalar_opcode::result_copy_payload, [$value, $target]);
		$this->append_operand($value, $statement->value, $statement->conversion());
		$this->function->instructions[] = new lowered_nullable_string_write($target, $value);
	}

	/** Borrow stable nullable text storage or materialize the operand in a fresh slot. */
	private function nullable_string_operand(ast_expression $source): scalar_place
	{
		if (($selected = $this->selected_operand($source)) !== null) return $selected;
		if ($source instanceof ast_name_expression || (carrier_storage::reserved_layout('nullable_string') !== null
			&& $source instanceof ast_field_expression && !self::published_field($source))) {
			return $this->reference($source);
		}
		$slot = $this->native_value_slot('nullable_string');
		$this->write_nullable_string($slot, $source, value_conversion::identity);
		return $slot;
	}

	/** Both text destinations test the saved bytes once. Only a plain destination extracts them. */
	private function short_string(scalar_place $target, ast_ternary_expression $site, \Closure $write): void
	{
		$this->begin_flow();
		$this->scoped(function () use ($target, $site, $write) {
			$type = $site->condition->type_def();
			if ($type instanceof nullable_type_definition) {
				$left = $this->nullable_string_operand($site->condition);
				$truth = $this->native_truth($type, new lowered_runtime_argument($left->type, $left), cpp_adapter_mode::const_reference);
			} else {
				$left = $this->string_operand($site->condition);
				$truth = $this->byte_truth($site->condition, $left);
			}
			$this->short_selection($truth, function () use ($target, $left, $site) {
				if ($site->true_conversion & value_conversion::EXTRACT) {
					$this->function->define(scalar_opcode::result_copy_payload, [$target, $left]);
				} elseif ($target->type === 'nullable_string') {
					$this->function->instructions[] = new lowered_nullable_string_write($target, $left);
				} else $this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $target, $left);
			}, fn() => $write($site->when_false, $site->false_conversion));
		});
	}

	/** Assign presence and string payload together at the destination. */
	private function write_nullable_string(scalar_place $destination, ast_expression $source, int $conversion): void
	{
		$source = $this->awaited_operand($source);
		if ($conversion === value_conversion::identity && carrier_storage::reserved_layout($destination->type) !== null
			&& ($moved = self::moved_source($source)) !== null) {
			$this->function->define(scalar_opcode::collection_move_replace, [$destination, $this->reference($moved)]);
			return;
		}
		if ($source instanceof ast_call_expression && ($lookup = $source->runtime_binding()) instanceof prepared_map_lookup) {
			$this->map_read($lookup, $destination);
			return;
		}
		if ($source instanceof prepared_mutation && $conversion === value_conversion::identity) {
			$snapshot = $this->mutation_snapshot($source, function (scalar_place $target, $write) {
				if ($write->string_append ?? false) {
					$this->append_carried_string($write, $target);
					return $target;
				}
				$commit = fn() => $this->write_nullable_string($target, $write->value, $write->conversion());
				if (($write->operator ?? null) === binary_operator::coalesce) $this->write_absent_carrier($target, $commit);
				else $commit();
				return $target;
			});
			$this->function->instructions[] = new lowered_nullable_string_write($destination, $snapshot);
			return;
		}
		if ($source->checked_result !== null && $conversion === value_conversion::identity) {
			$this->function->instructions[] = new lowered_nullable_string_write($destination, $this->checked_record_payload($source));
			return;
		}
		if ($source instanceof ast_call_expression && $conversion === value_conversion::identity && $this->copied_hash_lookup($source, $destination)) return;
		$source = $this->awaited_operand($source);
		if ($conversion === value_conversion::identity && $source instanceof ast_selection_expression) {
			$write = fn(ast_expression $arm, int $convert) => $this->write_nullable_string($destination, $arm, $convert);
			if ($source instanceof ast_ternary_expression && $source->when_true === null) $this->short_string($destination, $source, $write);
			else $this->write_conditional($source, $write);
			return;
		}
		if ($conversion === value_conversion::identity && $this->declarations->carrier($source->type_def())?->storage === carrier_storage::nullable_text) {
			if ($source instanceof ast_nullsafe_member) {
				$selected = $this->native_value_slot('nullable_string');
				$this->with_present_receiver($source, function (scalar_place $receiver) use ($selected, $source) {
					if ($source->enum_property === null) {
						$this->write_nullable_string($selected, $source->operand, $source->conversion);
						return;
					}
					$text = $this->function->place('string');
					$this->function->instructions[] = $this->enum_text($text, $source->guarded_member->receiver->type_def()->payload_type,
						$this->function->load($receiver), $source->enum_property === dependency_use::enum_name);
					$this->guard_native_slot($text);
					$this->function->instructions[] = new lowered_nullable_string_write($selected, $text);
				});
				$this->function->instructions[] = new lowered_nullable_string_write($destination, $selected);
				return;
			}
			if (self::buffer_read($source)) {
				$this->buffer_operation($source, $destination);
				return;
			}
			if ($source instanceof ast_call_expression && $source->reference_origin() === null
				&& ($source->callable_binding() !== null || ($source->has_direct_signature()
					&& ($source->implementation() instanceof ast_function_declaration || $source->implementation() instanceof generic_call_binding
						|| $source->implementation() instanceof library_function)))) {
				$this->call($source, $destination);
				return;
			}
			if ($source instanceof ast_index_expression && $source->coalescing_lookup !== null
				&& self::optional_hash_entry($source->receiver->type_def())) {
				if (self::published_optional_collection($source->receiver->type_def())) {
					$table = $this->hash_lookup_receiver($source->receiver);
					$this->published_optional_lookup($source, $table, $this->hash_key($source->index), $destination);
				} else $this->probe_application_hash($source, $destination);
				return;
			}
			if ($source instanceof ast_index_expression
				&& lowered_hash_storage::tryFrom(self::application_hash_field($source->receiver->type_def()) ?? '')?->entry_lifetime() === builtin_drop::nullable_string) {
				$this->hash_read_into($source, $destination);
				return;
			}
			if ($source instanceof ast_index_expression && self::native_collection($source->receiver->type_def())) {
				$this->function->instructions[] = $this->native_collection_call($source->receiver, 'at', $source->index, $destination);
				return;
			}
			if ($source instanceof ast_index_expression && $source->receiver->type_def() instanceof vector_type_definition
				&& self::optional_collection_element($source->type_def()) === 'nullable_string') {
				$this->function->instructions[] = new lowered_nullable_string_write($destination, $this->sequence_source($source));
				return;
			}
			if ($source instanceof ast_field_expression && self::published_field($source)) {
				$this->function->instructions[] = $this->native_field($source, $destination);
				return;
			}
			if ($source instanceof ast_call_expression && ($binding = $this->runtime_binding($source, $source->type_def())) !== null) {
				$this->function->instructions[] = $this->runtime_call($binding, $source, $destination);
				return;
			}
			$operand = $this->reference($source);
		} elseif ($conversion === value_conversion::empty_carrier && $source->type_def()->scalar_kind() === value_kind::null) {
			$this->value($source);
			$operand = null;
		} elseif ($conversion === (value_conversion::WRAP | value_conversion::identity) && $source->type_def()->scalar_kind() === value_kind::string) {
			$operand = $this->string_operand($source);
		} elseif (($conversion & value_conversion::WRAP) && $conversion !== (value_conversion::WRAP | value_conversion::identity)) {
			$operand = $this->materialize_string($source, $conversion & ~value_conversion::WRAP);
		} else Scalar_Lowering::unsupported($source);
		$this->function->instructions[] = new lowered_nullable_string_write($destination, $operand);
	}

	/** A checked extraction writes only after the source has produced a present string. */
	private function extract_string(scalar_place $destination, ast_expression $source): void
	{
		$carrier = $this->native_payload_operand($source);
		$this->function->define(scalar_opcode::result_copy_payload, [$destination, $carrier]);
	}

	/** Materialize once. An outer protocol check precedes projection of a nested nullable or owner. */
	private function evaluate_carrier(ast_expression $source, ?carrier_storage $storage = null, bool $outer = false): lowered_carrier_operand
	{
		$type = $outer ? $source->checked_result ?? $source->type_def() : $source->type_def();
		$storage ??= carrier_storage::of($type) ?? carrier_storage::opaque;
		$slot = $outer || $storage === carrier_storage::aggregate ? null : $this->selected_operand($source);
		$slot ??= match ($storage) {
			carrier_storage::result_word => $this->error_value($source, self::error_type($type)),
			carrier_storage::result_text, carrier_storage::native_scalar, carrier_storage::opaque => $this->runtime_carrier_operand($source),
			carrier_storage::split => $this->carrier_operand($source),
			carrier_storage::nullable_text => $this->nullable_string_operand($source),
			carrier_storage::aggregate => $this->optional_record_operand($source, $outer),
			carrier_storage::owner => $this->owner_read_place($source, Lowered_Declarations::owner_kind($source->type_def())),
			carrier_storage::exception => $this->error_value($source, 'exception'),
		};
		return new lowered_carrier_operand($source, $storage, $slot);
	}

	private function observe_presence(ast_expression $source): string
	{
		return $this->carrier_success($this->evaluate_carrier($source));
	}

	/** Some published wrappers provide their observation through a native recipe. */
	private static function native_observation(type_definition $type, bool $success): bool
	{
		if ($type instanceof aggregate_result_type_definition && $type->has_reserved_text_alternatives()) return false;
		return self::text_result($type) || self::reserved_text_sentinel($type) || ($type instanceof carrier_type_definition && ($success || $type->result_protocol()?->has_error_alternative())
			&& (self::native_handle($type->payload_type) || self::boxed_carrier($type)));
	}

	/** Whole-result success and isset differ for a true sentinel. */
	private function observe_success(ast_expression $source): string
	{
		return self::native_observation($source->type_def(), true)
			? $this->native_carrier_presence($source, success: true) : $this->observe_presence($source);
	}

	/** A comparison already owns its snapshot. Read it without evaluating the source again. */
	private function snapshot_success(lowered_carrier_operand $operand): string
	{
		return in_array($operand->storage, [carrier_storage::split, carrier_storage::aggregate], true) ? $this->carrier_success($operand)
			: $this->native_carrier_presence($operand->source, $operand->place(), success: true);
	}

	/** Entry and owner checks have already selected their own access paths. */
	private function observe_isset(ast_expression $source): string
	{
		$type = $source->type_def();
		if (self::native_observation($type, false) || self::nullable_native_vector($type) || self::nullable_hash($type)) {
			return $this->native_carrier_presence($source);
		}
		$storage = carrier_storage::of($type);
		if ($storage === carrier_storage::result_word) return $this->observe_result($source);
		if ($storage === carrier_storage::nullable_text && carrier_storage::reserved_layout('nullable_string') !== null) {
			return $this->observe_presence($source);
		}
		if ($storage === carrier_storage::split) return $this->carrier_presence($this->carrier_operand($source), value_projection::resolve($type) === value_projection::bool_sentinel);
		if (self::native_nullable_handle_signature($type) || ($type->result_protocol()?->has_error_alternative() && self::native_scalar_result($type))) {
			return $this->observe_presence($source);
		}
		if (self::opaque_falseable($type) || $type instanceof type_nullable_json_parse_error) {
			return $this->function->define(scalar_opcode::result_present, [$this->reference($source)]);
		}
		Scalar_Lowering::unsupported($source);
	}

	/** Success excludes both sentinel states, even when the active boolean is true. */
	private function carrier_success(lowered_carrier_operand $operand): string
	{
		return $this->slot_presence($operand->slot, $operand->storage);
	}

	/** The alternate word is meaningful only on the failed edge. */
	private function sentinel_word(lowered_carrier_operand $operand): int|string
	{
		$slot = $operand->slot;
		if ($slot instanceof lowered_optional_record) {
			return $slot->storage->type === 'ir_bool_text'
				? $this->function->define(scalar_opcode::result_alternate, [$slot->storage])
				: $this->function->load($slot->alternate);
		}
		if ($operand->source->type_def()->false_only_sentinel()) return 0;
		return $operand->storage === carrier_storage::split ? $this->function->load($this->function->field($slot, 'payload'))
			: $this->native_carrier_presence($operand->source, $slot);
	}

	/** Read a direct word only after success, or use the checked split operation when required. */
	private function carrier_word(lowered_carrier_operand $operand, bool $proven): string
	{
		$slot = $operand->slot;
		if ($slot instanceof lowered_optional_record) {
			if (!$proven) $this->require_aggregate_success($operand);
			return $this->function->load($slot->payload);
		}
		if ($operand->storage !== carrier_storage::split) {
			return $this->function->define(scalar_opcode::result_payload,
				$proven && $operand->storage === carrier_storage::result_word && $this->authored_word_result($slot->type) ? [$slot, 1] : [$slot]);
		}
		return $proven ? $this->function->load($this->function->field($slot, 'payload')) : $this->checked_payload($slot);
	}

	/** Coalescing preserves the materialized slot for the selected arm. */
	private function slot_presence(scalar_place|lowered_optional_record $slot, carrier_storage $read): string
	{
		return match ($read) {
			carrier_storage::aggregate => $this->optional_record_presence($slot),
			carrier_storage::split => $this->carrier_presence($slot, false),
			carrier_storage::nullable_text, carrier_storage::native_scalar, carrier_storage::opaque, carrier_storage::result_word, carrier_storage::result_text => $this->function->define(scalar_opcode::result_present, [$slot]),
			carrier_storage::owner => $this->function->define(scalar_opcode::owner_present, [$slot]),
			carrier_storage::exception => $this->function->define(scalar_opcode::error_present, [$slot]),
		};
	}

	/** Existing layout consumers need just the physical split name. */
	private function carrier_name(type_definition $type): ?string
	{
		return $this->declarations->carrier($type)?->split();
	}

	/** Bind matching parameters and arguments. Return true for a split pair carrying both words, including sentinels.
	 * @param list<cpp_adapter_parameter> $parameters
	 * @param list<lowered_runtime_argument> $args */
	private function bind_input(type_definition $type, scalar_place $slot, array &$parameters, array &$args,
		?string $peer = null): bool
	{
		if ($this->carrier_name($type) === null) {
			$parameters[] = new cpp_adapter_parameter($type, $peer ?? 'input', cpp_adapter_mode::const_reference);
			$args[] = new lowered_runtime_argument($slot->type, $slot);
			return false;
		}
		$payload = $type->payload_type;
		$parameters[] = new cpp_adapter_parameter(type_bool::instance(), $peer === null ? 'present' : $peer . '_present', cpp_adapter_mode::value);
		$parameters[] = new cpp_adapter_parameter($payload, $peer === null ? 'input' : $peer . '_value', cpp_adapter_mode::value);
		$args[] = new lowered_runtime_argument('bool', $this->function->load($this->function->field($slot, 'present')));
		$args[] = new lowered_runtime_argument(self::payload_argument($payload), $this->function->load($this->function->field($slot, 'payload')));
		return true;
	}

	/** Transport scalar arguments and split payloads without losing floating-point bits. */
	public static function payload_argument(type_definition $payload, string $integer = 'int'): string
	{
		return match ($payload->scalar_kind()) {
			value_kind::floating => 'float64_bits',
			value_kind::boolean => 'bool',
			default => $integer,
		};
	}

	private function carrier_layout(string $name): void
	{
		$this->function->layouts[$name] ??= $this->declarations->split_layout($name);
	}

	/** Ask the published carrier whether its state counts as present, including true sentinels. */
	private function native_carrier_presence(ast_expression $source, ?scalar_place $slot = null, bool $success = false): string
	{
		$type = $source->type_def();
		if (self::reserved_text_sentinel($type)) {
			return $this->function->define(scalar_opcode::result_present, [$slot ?? $this->runtime_carrier_operand($source)]);
		}
		if (carrier_storage::of($type) === carrier_storage::nullable_text && carrier_storage::reserved_layout('nullable_string') !== null) {
			return $this->function->define(scalar_opcode::result_present, [$slot ?? $this->nullable_string_operand($source)]);
		}
		if (self::boxed_result_slot($type) !== null || ($this->authored_text_result() && self::string_result_carrier($type))) {
			return $this->function->define(scalar_opcode::result_present, [$slot ?? $this->runtime_carrier_operand($source)]);
		}
		$out = $this->function->place();
		$this->scoped(function () use ($source, $type, $out, $slot, $success) {
			$slot ??= $this->runtime_carrier_operand($source);
			$recipe = Native_Carrier_Recipes::presence($type, $success);
			$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
				[new lowered_runtime_argument($success ? 'native_result' : $slot->type, $slot)], $out, adapter: new lowered_native_adapter($recipe));
		});
		return $this->function->load($out);
	}

	private function carrier_presence(scalar_place $place, bool $include_true): string
	{
		$present = $this->function->load($this->function->field($place, 'present'));
		if (!$include_true) return $present;
		$payload = $this->function->load($this->function->field($place, 'payload'));
		$zero = $this->function->define(scalar_opcode::is_zero, [$this->function->define(scalar_opcode::bit_or, [$present, $payload])]);
		return $this->function->define(scalar_opcode::is_zero, [$zero]);
	}

	/** Locate or materialize the carrier before inspecting its components. */
	private function carrier_operand(ast_expression $source): scalar_place
	{
		if (($moved = self::moved_source($source)) !== null)
			return $this->reference($moved);
		if (($selected = $this->selected_operand($source)) !== null) return $selected;
		$source = $this->awaited_operand($source);
		if ($source instanceof ast_index_expression && $source->receiver->type_def() instanceof vector_type_definition
			&& self::optional_collection_element($source->type_def()) !== null) return $this->sequence_source($source);
		if ($source instanceof ast_index_expression && self::optional_word_hash($source->receiver->type_def()) !== null) {
			$slot = $this->optional_word_slot($source->type_def());
			$this->hash_read_into($source, $slot);
			return $slot;
		}
		if ($source instanceof ast_nullsafe_member) {
			$name = $this->carrier_name($source->type_def()) ?? Scalar_Lowering::unsupported($source);
			$this->carrier_layout($name);
			$out = $this->function->place($name);
			$this->clear_direct_carrier($out);
			$this->with_present_receiver($source, function (scalar_place $receiver) use ($source, $name, $out) {
				if ($source->enum_property === dependency_use::enum_value) {
					$this->function->store($this->function->field($out, 'present'), 1);
					$this->function->store($this->function->field($out, 'payload'), $this->function->load($receiver));
				} else $this->function->store($out, $this->carrier_value($name, $source->operand, $source->conversion));
			});
			return $out;
		}
		if ($source instanceof ast_field_expression || $source instanceof ast_name_expression || ($source instanceof ast_call_expression && $source->reference_origin() !== null)) return $this->reference($source);
		if ($source instanceof prepared_mutation) {
			$place = $this->function->place($this->carrier_name($source->type_def()) ?? Scalar_Lowering::unsupported($source));
			$this->function->store($place, $this->mutation_word($source));
			return $place;
		}
		if ($source instanceof ast_selection_expression) {
			$name = $this->carrier_name($source->type_def()) ?? Scalar_Lowering::unsupported($source);
			$this->carrier_layout($name);
			$place = $this->function->place($name);
			$write = function (ast_expression $arm, int $conversion) use ($place, $name, $source) {
				if ($arm->completion() === return_behavior::no_continuation) {
					$this->write_selected_value($place, $arm);
					return;
				}
				$this->function->store($place, $this->carrier_value($name, $arm, $conversion,
					$source->type_def() instanceof symbolic_nullable_type ? $source->type_def()->payload_type : null));
			};
			if ($source instanceof ast_ternary_expression && $source->when_true === null) {
				$this->begin_flow();
				$write($source->condition, $source->true_conversion);
				$this->short_selection($this->split_truth($place, $source->type_def()->operand_payload()),
					null, fn() => $write($source->when_false, $source->false_conversion));
			} else $this->write_conditional($source, $write);
			return $place;
		}
		if (!$source instanceof ast_call_expression) Scalar_Lowering::unsupported($source);
		$name = $this->carrier_name($source->type_def()) ?? Scalar_Lowering::unsupported($source);
		$this->carrier_layout($name);
		$place = $this->function->place($name);
		if (($lookup = $source->runtime_binding()) instanceof prepared_map_lookup) {
			$this->map_read($lookup, $place);
			return $place;
		}
		$target = $source->has_direct_signature() ? $source->implementation() : null;
		// Closed instantiations retain the shared output convention in their projected signature.
		$normalized_output = $target instanceof generic_call_binding
			? $target->generic_family->declaration()->return_type_def() instanceof symbolic_nullable_type
			: $target && ($this->signatures[spl_object_id($target)] ?? null)?->projected?->output === 'ir_nullable_int64';
		if ($normalized_output) {
			$this->carrier_layout('ir_nullable_int64');
			$normalized = $name === 'ir_nullable_int64' ? $place : $this->function->place('ir_nullable_int64');
			$this->scoped(fn() => $this->function->store($normalized, $this->call($source)));
			if ($normalized !== $place) $this->copy_integer_optional($place, $normalized);
			return $place;
		}
		if ($target instanceof generic_call_binding && !$target->receiver) {
			$this->scoped(fn() => $this->call($source, $place));
			return $place;
		}
		if ($lookup instanceof position_lookup_function) {
			$key = $lookup->parameters[1];
			$index = $this->reference($source->receiver);
			$this->function->instructions[] = new lowered_position_lookup($place, $index, $key->name,
				$this->word_operand($key, $source->arguments[0], $source->conversion(1)));
			return $place;
		}
		if ($this->copied_hash_lookup($source, $place)) return $place;
		if ($source->type_def() instanceof nullable_enum_type_definition && $source->runtime_binding()?->name() === 'enum_try_from_value') {
			$tag = $this->lookup_string_enum($source->type_def()->payload_type, $source, true);
			$miss = $this->function->define(scalar_opcode::is_zero, [$this->function->define(scalar_opcode::add, [$tag, 1])]);
			$present = $this->function->define(scalar_opcode::is_zero, [$miss]);
			$this->function->store($this->function->field($place, 'present'), $present);
			$this->function->store($this->function->field($place, 'payload'), $tag);
			return $place;
		}
		if (in_array($name, ['ir_nullable_int64', 'ir_false_int64'], true) && ($fn = $this->runtime_binding($source, $source->type_def())) !== null) {
			$this->scoped(fn() => $this->function->instructions[] = $this->runtime_call($fn, $source, $place));
		} else $this->function->store($place, $this->call($source));
		return $place;
	}

	/** Adapt scalar slots and native carriers to the prepared peer comparison. Snapshot each operand at its read. */
	private function prepared_carrier_comparison(ast_binary_expression $site, lowered_label $yes, lowered_label $no): void
	{
		$arguments = $parameters = $split = [];
		foreach (['left', 'right'] as $name) {
			$operand = $site->$name;
			$type = value_projection::comparison_type($operand);
			if ($type instanceof carrier_type_definition || $type->scalar_kind() === value_kind::string) {
				$from = $this->comparison_snapshot($operand, $type, $site->peer_equality->$name, $name === 'left' ? $site->right : null);
				if ($this->bind_input($type, $from, $parameters, $arguments, $name)) $split[$name] = true;
			} elseif ($type->scalar_kind() === value_kind::null) {
				$this->value($operand);
			} else {
				if (!$type->signed_word_scalar() && !self::word_scalar($type)) Scalar_Lowering::unsupported($operand);
				$parameters[] = new cpp_adapter_parameter($type, $name, cpp_adapter_mode::value);
				$kind = self::payload_argument($type);
				$arguments[] = new lowered_runtime_argument($kind, $this->comparison_word($operand, $type));
			}
		}
		$recipe = Native_Carrier_Recipes::comparison($site, $parameters, $split);
		$out = $this->function->place();
		$this->numeric_recipe($recipe, $arguments, $out);
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($out), 0, $yes, $no);
	}

	/** Compare only present, byte-compatible payloads. Null observes the state without copying. */
	private function nullable_text_comparison(ast_binary_expression $site, string $predicate, lowered_label $yes, lowered_label $no): bool
	{
		$left = value_projection::comparison_type($site->left);
		$right = value_projection::comparison_type($site->right);
		$plain = [value_kind::string, value_kind::null];
		$nullable = static fn(type_definition $type): bool => carrier_storage::of($type) === carrier_storage::nullable_text;
		if (!$nullable($left) && !$nullable($right)) return false;
		if ((!$nullable($left) && !in_array($left->scalar_kind(), $plain, true))
			|| (!$nullable($right) && !in_array($right->scalar_kind(), $plain, true))) return false;
		if ($left->scalar_kind() === value_kind::null || $right->scalar_kind() === value_kind::null) {
			$presence = fn(ast_expression $operand, type_definition $type) =>
				$type->scalar_kind() === value_kind::null ? $this->value($operand) : $this->observe_presence($operand);
			$this->function->instructions[] = new lowered_branch($predicate,
				$presence($site->left, $left), $presence($site->right, $right), $yes, $no);
			return true;
		}
		$peer = $site->peer_equality;
		if ($peer?->execution?->scalar_kind() !== value_kind::string || $peer->left_conversion !== value_conversion::identity
			|| $peer->right_conversion !== value_conversion::identity) return false;
		$states = $slots = [];
		foreach (['left' => $left, 'right' => $right] as $side => $type) {
			$operand = $site->$side;
			if (!$nullable($type)) {
				$slots[] = $this->comparison_snapshot($operand, $type);
				continue;
			}
			$slot = $this->comparison_snapshot($operand, $type, $peer->$side, $side === 'left' ? $site->right : null);
			$states[] = [$this->function->define(scalar_opcode::result_present, [$slot]), null];
			$slots[] = new scalar_place($slot->name, 'string');
		}
		if ($this->comparison_states($states, null, $predicate, $yes, $no)) {
			$word = $this->function->define(scalar_opcode::string_compare, $slots);
			$this->function->instructions[] = new lowered_branch($predicate, $word, 0, $yes, $no);
		}
		return true;
	}

	/** Check and retain authored result text before evaluating the other operand. */
	private function checked_text_comparison(ast_binary_expression $site, string $predicate, lowered_label $yes, lowered_label $no): bool
	{
		$peer = $site->peer_equality;
		$text = $peer?->execution;
		if ($text?->scalar_kind() !== value_kind::string || $peer->left_conversion !== value_conversion::identity
			|| $peer->right_conversion !== value_conversion::identity) return false;
		$left = $site->left->type_def();
		$right = $site->right->type_def();
		$left_checked = carrier_storage::of($left) === carrier_storage::result_text && $peer->left === value_projection::checked;
		$right_checked = carrier_storage::of($right) === carrier_storage::result_text && $peer->right === value_projection::checked;
		if ((!$left_checked && !$right_checked) || (!$left_checked && $left !== $text) || (!$right_checked && $right !== $text)) return false;
		$checked = value_conversion::EXTRACT | value_conversion::identity;
		$conversion = $left_checked ? $checked : value_conversion::identity;
		if ($site->right instanceof ast_string_expression) $first = $this->string_operator_operand($site->left, $conversion);
		else {
			$first = $this->function->place('string');
			$this->initialize_string_operator_operand($first, $site->left, $conversion);
		}
		$second = $this->string_operator_operand($site->right, $right_checked ? $checked : value_conversion::identity);
		$order = $this->function->define(scalar_opcode::string_compare, [$first, $second]);
		$this->function->instructions[] = new lowered_branch($predicate, $order, 0, $yes, $no);
		return true;
	}

	/** Compare two-state carriers. Snapshot each operand before its sibling can mutate its slot. */
	private function carrier_comparison(ast_binary_expression $e, string $predicate, lowered_label $yes, lowered_label $no): bool
	{
		if ($this->authored_text_result() && $this->checked_text_comparison($e, $predicate, $yes, $no)) return true;
		if (carrier_storage::reserved_layout('nullable_string') !== null
			&& $this->nullable_text_comparison($e, $predicate, $yes, $no)) return true;
		$left = value_projection::comparison_type($e->left);
		$right = value_projection::comparison_type($e->right);
		if ((self::owner_optional($left) !== null && $right->scalar_kind() === value_kind::null) || (self::owner_optional($right) !== null && $left->scalar_kind() === value_kind::null)) {
			$presence = fn(ast_expression $operand) => ($kind = self::owner_optional($operand->type_def())) !== null
				? $this->function->define(scalar_opcode::result_present, [$this->optional_operand($operand, $kind, value_conversion::identity)]) : $this->value($operand);
			$this->function->instructions[] = new lowered_branch($predicate, $presence($e->left), $presence($e->right), $yes, $no);
			return true;
		}
		$native_nullable = static fn(type_definition $type): bool =>
			self::nullable_native_vector($type) || $type instanceof type_nullable_json_parse_error || self::nullable_hash($type);
		if (($native_nullable($left) && $right->scalar_kind() === value_kind::null) || ($native_nullable($right) && $left->scalar_kind() === value_kind::null)) {
			$presence = fn(ast_expression $operand) => $native_nullable($operand->type_def())
				? $this->native_carrier_presence($operand) : $this->value($operand);
			$this->function->instructions[] = new lowered_branch($predicate, $presence($e->left), $presence($e->right), $yes, $no);
			return true;
		}
		$peer = $e->peer_equality;
		if ($peer === null) return false;
		$execution = $peer->execution;
		// Complete both checked operands in source order before emitting the fixed strict result.
		if ($execution === null && $peer->observation === null && $peer->left === value_projection::checked
			&& $peer->right === value_projection::checked && $this->authored_text_result()) {
			$first = $e->left->type_def();
			$second = $e->right->type_def();
			if ((self::string_result_carrier($first) && $this->authored_word_result(self::error_type($second)))
				|| (self::string_result_carrier($second) && $this->authored_word_result(self::error_type($first)))) {
				foreach ([$e->left, $e->right] as $source) {
					$operand = $this->evaluate_carrier($source);
					$this->function->define(scalar_opcode::carrier_checked, [$this->carrier_success($operand), 0]);
				}
				$this->jump($predicate === 'eq' ? $no : $yes);
				return true;
			}
		}
		if ($peer->observation === result_observation::null_payload) {
			$carrier_first = $right->scalar_kind() === value_kind::null;
			$result = $carrier_first ? $left : $right;
			if (($slot = self::boxed_result_slot($result)) !== null) {
				if (!$carrier_first) $this->value($e->left);
				$source = $carrier_first ? $e->left : $e->right;
				$carrier = $this->error_value($source, $slot);
				$payload = new scalar_place($this->function->define(scalar_opcode::result_payload, [$carrier]), $result->payload_type->name);
				$present = $this->boxed_present($result->payload_type, $payload);
				if ($carrier_first) $this->value($e->right);
				$this->function->instructions[] = new lowered_branch($predicate, $present, 0, $yes, $no);
				return true;
			}
			// A split sentinel and its scalar payload are both distinct from null.
			if ($this->carrier_name($result) === null || $result->can_hold_null_payload()) return false;
			$execution = null;
		}
		if ($execution !== null) {
			if (!value_conversion::predicate_inputs($peer->left_conversion, $peer->right_conversion)) return false;
			if (!$execution instanceof enum_type_definition && !$execution->integer_fits_int64()
				&& !in_array($execution->scalar_kind(), [value_kind::floating, value_kind::boolean], true)) return false;
		}
		$types = ['left' => $left, 'right' => $right];
		$layouts = [];
		foreach ($types as $name => $type) {
			if ($type->scalar_kind() === value_kind::string) return false;
			if (!$type instanceof carrier_type_definition) continue;
			$storage = carrier_storage::of($type);
			if (!in_array($storage, [carrier_storage::split, carrier_storage::native_scalar, carrier_storage::nullable_text], true)
				&& !($storage === carrier_storage::result_word && $this->authored_word_result(self::error_type($type)))) return false;
			$layouts[$name] = $storage;
		}
		$states = $words = $native = [];
		$boolean = null;
		$boolean_peer = $execution === null && ($peer->left->has_sentinel() || $peer->right->has_sentinel());
		foreach ($types as $name => $type) {
			$operand = $e->$name;
			if (!isset($layouts[$name])) {
				$words[$name] = $type->scalar_kind() === value_kind::null ? $this->value($operand) : $this->comparison_word($operand, $type);
				if ($boolean_peer && $type->scalar_kind() === value_kind::boolean) $boolean = $words[$name];
				continue;
			}
			$storage = $layouts[$name];
			if ($storage === carrier_storage::result_word) {
				$words[$name] = $this->carrier_word($this->evaluate_carrier($operand, $storage), false);
				continue;
			}
			if ($storage === carrier_storage::split) {
				$input = $this->evaluate_carrier($operand, $storage);
				$words[$name] = $this->carrier_word($input, true);
				$present = $this->carrier_success($input);
			} else {
				// Freeze the left value before any mutating RHS. Extract only on the payload edge.
				$slot = $this->comparison_snapshot($operand, $type, $peer->$name, $name === 'left' ? $e->right : null);
				$input = new lowered_carrier_operand($operand, $storage, $slot);
				$native[$name] = $input;
				$present = $storage === carrier_storage::nullable_text
					? $this->native_carrier_presence($operand, $slot) : $this->snapshot_success($input);
			}
			if ($boolean_peer && $type->operand_payload()->scalar_kind() === value_kind::boolean) {
				// A present optional boolean can match the other operand's boolean alternative.
				$states[] = [$this->function->define(scalar_opcode::is_zero, [$present]), $words[$name]];
			} else $states[] = [$present, $peer->$name->has_sentinel() ? $this->sentinel_word($input) : null];
		}
		if (!$this->comparison_states($states, $boolean, $predicate, $yes, $no)) return true;
		if ($execution === null) {
			$this->jump($predicate === 'eq' ? $no : $yes);
			return true;
		}
		foreach ($native as $name => $input) {
			$out = $this->function->place();
			$this->write_carrier_conversion($out, $input->source->value_type(), $input, value_conversion::EXTRACT | value_conversion::identity);
			$words[$name] = $this->function->load($out);
		}
		$this->function->instructions[] = new lowered_branch(self::predicate($e->operator, $execution),
			$this->promote_word($words['left'], $peer->left_conversion), $this->promote_word($words['right'], $peer->right_conversion), $yes, $no);
		return true;
	}

	/** Evaluate a scalar carrier payload under the requested conversion. */
	private function carrier_value(string $name, ast_expression $source, int $conversion, ?type_definition $payload_type = null): string
	{
		$this->carrier_layout($name);
		if ($conversion === value_conversion::identity && $this->carrier_name($source->type_def()) === $name) {
			return $this->function->load($this->carrier_operand($source));
		}
		$present = (bool)($conversion & value_conversion::WRAP);
		if (!$present && $source->type_def()->scalar_kind() === value_kind::null) $this->value($source);
		elseif (!$present && !$source instanceof ast_keyword_expression) Scalar_Lowering::unsupported($source);
		if (!$present && !in_array($conversion, [value_conversion::empty_carrier, value_conversion::sentinel_carrier], true)) Scalar_Lowering::unsupported($source);
		$payload = $present
			? $this->word_operand($payload_type ?? lowered_layout::SPLIT_PAYLOADS[$name]::instance(), $source, $conversion & ~value_conversion::WRAP)
			: (int)($conversion === value_conversion::sentinel_carrier && $source->type_def()->state === 'true');
		$place = $this->function->place($name);
		$this->function->store($this->function->field($place, 'present'), (int)$present);
		$this->function->store($this->function->field($place, 'payload'), $payload);
		return $this->function->load($place);
	}

	/** Publish one successful extraction using the payload's existing transfer contract. */
	private function transfer_carrier_payload(lowered_carrier_operand $operand, scalar_place $out, bool $fresh = false, ?ast_local_binding $binding = null): void
	{
		$slot = $operand->slot;
		if ($slot instanceof lowered_optional_record) {
			$type = $operand->source->type_def();
			if ($payload = $this->projected_payloads[$slot->storage->type] ?? null) {
				// Even a fresh take destination holds a guarded empty owner until success.
				$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::replace,
					$out, $slot->payload, $this->descriptor_for($payload));
				return;
			}
			if ($type->payload_type instanceof record_type_definition) {
				// A direct checked call owns a fresh carrier. Transfer its payload before retiring the carrier.
				if (Generic_Policy::projected_locals() && $type->result_protocol()?->has_error_alternative() && $operand->source instanceof ast_call_expression
					&& $type->payload_type->supports_value_move() && Value_Storage::can_replace($type->payload_type->storage_facts())
					&& !isset($this->staged_operands[spl_object_id($operand->source)])) {
					$this->transfer_success($out, $slot, consume: true, fresh: $fresh);
				} elseif ($fresh) $this->copy_record($out, $slot->payload);
				else $this->replace_record($out, $slot->payload);
			} elseif ($fresh && $type->payload_type instanceof nullable_record_type_definition) {
				$this->copy_optional_record($this->optional_record_parts($out), $this->optional_record_parts($slot->payload), fresh: true);
			} else $this->transfer_success($out, $slot, $type->consumes_payload());
		} elseif ($operand->storage === carrier_storage::split || $operand->storage === carrier_storage::result_word) {
			$word = $this->carrier_word($operand, true);
			if ($binding && $this->integer_element($binding->type_def())) {
				$destination = $this->destination_provider($binding);
				$this->checked_integer_store($binding->type_def(), $out, $word,
					$destination ?? $this->iteration_destination($binding), $destination !== null);
			} else $this->function->store($out, $word);
		} else $this->function->define(scalar_opcode::result_copy_payload, [$out, $slot]);
	}

	/** The optional diagnostic output receives the original error or an empty exception on success. */
	private function publish_carrier_error(lowered_carrier_operand $operand, scalar_place $out): void
	{
		$slot = $operand->slot;
		if ($slot instanceof lowered_optional_record) $this->function->define(scalar_opcode::error_assign, [$out, $slot->error]);
		else $this->function->define(scalar_opcode::result_error, [$out, $slot]);
	}

	/** Transfer only the live alternative. Arm authored cleanup after the scoped transfer succeeds. */
	private function on_success(int|string $present, \Closure $transfer, ?scalar_place $guard = null): void
	{
		$write = $this->label('take_value');
		$done = $this->label('take_status');
		$this->function->instructions[] = new lowered_branch('ne', $present, 0, $write, $done);
		$this->function->instructions[] = $write;
		$this->scoped($transfer);
		if ($guard !== null) $this->function->store($guard, 1);
		$this->jump($done);
		$this->function->instructions[] = $done;
	}

	/** Take evaluates its input once and preserves an existing destination on a miss. */
	private function take_value(ast_take_expression $take): string
	{
		// Branching materializes SSA locals. Capture the writable places afterwards.
		$this->begin_flow();
		$slots = [];
		foreach ($take->slots as $binding) {
			$id = spl_object_id($binding);
			$slots[] = $this->aliases[$binding->declaration_key()] ?? $this->locals[$id] ?? $this->optional_records[$id]->storage
				?? Scalar_Lowering::unsupported($take);
		}
		$status = $this->function->place();
		$this->scoped(function () use ($take, $slots, $status) {
			$source = $this->evaluate_carrier($take->input);
			$present = $this->carrier_success($source);
			$this->function->store($status, $present);
			$fresh = $take->outputs[0] instanceof ast_produced_binding && !$take->parent instanceof ast_while_statement;
			$this->on_success($present, fn() => $this->transfer_carrier_payload($source, $slots[0], $fresh, $take->slots[0]),
				$this->take_record_presence[spl_object_id($take->slots[0])] ?? null);
			if (isset($slots[1]) && $slots[1]->type === 'exception') $this->publish_carrier_error($source, $slots[1]);
			$last = end($slots);
			if (count($slots) > 1 && $last->type === 'i64') $this->function->store($last, $present);
		});
		return $this->function->load($status);
	}

	private function checked_payload(scalar_place $place, scalar_opcode $check = scalar_opcode::carrier_checked): string
	{
		return $this->function->define($check, [
			$this->function->load($this->function->field($place, 'present')),
			$this->function->load($this->function->field($place, 'payload')),
		]);
	}

	/** Resolve native storage once for checked reads, comparisons and whole-state observations. */
	private function native_payload_operand(ast_expression $source, ?carrier_storage $storage = null): scalar_place
	{
		return $this->evaluate_carrier($source, $storage)->place();
	}

	/** Copy a payload only after its carrier has passed the appropriate presence check. */
	private function write_native_coalesce(scalar_place $result, ast_binary_expression $source, ?scalar_place $carrier = null): void
	{
		$this->begin_flow();
		$carrier ??= $this->native_payload_operand($source->left);
		$this->short_selection($this->function->define(scalar_opcode::result_present, [$carrier]),
			fn() => $this->function->define(scalar_opcode::result_copy_payload, [$result, $carrier]),
			function () use ($result, $source) {
				$right = $source->right;
				if ($right->completion() === return_behavior::no_continuation) {
					$this->write_selected_value($result, $right);
				} elseif ($right->type_def() instanceof carrier_type_definition) {
					$fallback = $this->native_payload_operand($right);
					$present = $this->function->define(scalar_opcode::result_present, [$fallback]);
					$this->function->define(scalar_opcode::coalesce_checked, [$present, 0]);
					$this->function->define(scalar_opcode::result_copy_payload, [$result, $fallback]);
				} elseif ($source->type_def()->scalar_kind() === value_kind::string) {
					$this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $result, $this->string_operand($right));
				} else {
					$this->function->store($result, $this->word_operand($source->type_def(), $right, value_conversion::identity));
				}
			});
	}

	/** Evaluate the right operand and its conversion only on the absent edge. */
	private function write_absent_carrier(scalar_place $slot, \Closure $write): void
	{
		$this->begin_flow();
		$present = lowered_layout::carrier_layout_name($slot->type) ? $this->carrier_presence($slot, false)
			: $this->function->define(scalar_opcode::result_present, [$slot]);
		$this->short_selection($present, null, $write);
	}

	/** Branch on presence before evaluating the fallback scalar. */
	private function coalesce_scalar(ast_binary_expression $source): string
	{
		$floating = $source->type_def()->scalar_kind() === value_kind::floating;
		if ($this->carrier_name($source->left->type_def()) === null) {
			$result = $this->function->place($floating ? 'f64' : 'i64');
			$this->scoped(fn() => $this->write_native_coalesce($result, $source));
			return $this->function->load($result);
		}
		$throws = $source->right->completion() === return_behavior::no_continuation;
		$same_carrier = !$throws && $source->left->type_def() === $source->right->type_def();
		if ((!$floating && !$this->integer_element($source->type_def()) && !Lowered_Declarations::integer($source->type_def()) && !Lowered_Declarations::narrow_integer($source->type_def())
				&& $source->type_def()->scalar_kind() !== value_kind::boolean && !Physical_Storage::byte_member($source->type_def()))
			|| (!$throws && !$same_carrier && $source->right->type_def() !== $source->type_def())) Scalar_Lowering::unsupported($source);
		$this->begin_flow();
		$value = $this->evaluate_carrier($source->left);
		$result = $this->function->place();
		$this->short_selection($this->carrier_success($value),
			fn() => $this->function->store($result, $this->carrier_word($value, true)),
			function () use ($source, $result, $same_carrier, $floating, $throws) {
				if ($same_carrier) $this->function->store($result, $this->checked_payload($this->carrier_operand($source->right), scalar_opcode::coalesce_checked));
				elseif ($floating && !$throws) $this->function->store($result, $this->float_operand($source->right));
				else $this->write_selected_value($result, $source->right);
			});
		return $this->function->load($result);
	}
}
