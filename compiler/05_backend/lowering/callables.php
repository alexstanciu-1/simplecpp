<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Runtime entry available for an already admitted lambda used as a callback. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::PROVIDERS)]
#[MigrationPending('M05')]
enum callback_entry
{
	case lexical;
	case word;
	case named_required;
}

/**
 * Map a prepared function pointer to its return and positional value or borrow contracts.
 * Stage 3: bind the same return and borrow modes for direct and projected function pointers.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::ARGUMENTS)]
#[MigrationPending('M05')]
final class Lowered_Callables
{
	public const string SYNCHRONOUS_NAMED = 'synchronous-named-callables';
	public const string COLLECTION_READER = 'owned-collection-readers';
	public const string SYNCHRONOUS_CALLBACK = 'synchronous-named-callbacks';

	/** The named service also accepts a direct word entry and the lexical byte predicate. */
	public static function lambda_entry(lambda_type_definition $type, ?scalar_signature $contract, ?Runtime_Requirements $requirements): callback_entry
	{
		if (!$contract?->synchronous_named_callback || !$requirements?->provides(self::SYNCHRONOUS_CALLBACK)) return callback_entry::lexical;
		$signature = $type->signature;
		if ($type->admits_pointer() && !$type->has_defaults && $signature->unary_value_result()
			&& $signature->result->signed_word_scalar() && $signature->inputs[0]->signed_word_scalar()
			&& $signature->input_mode(0) === passing_mode::value) return callback_entry::word;
		return $signature->matches(callback_type_definition::byte_predicate()) ? callback_entry::lexical : callback_entry::named_required;
	}

	/** An owned environment can retain one verified record or one canonical vector of shared handles. */
	public static function owned_managed_capture(ast_lambda_expression $expression): bool
	{
		$type = $expression->type_def();
		if ($type->borrows_receiver || $type->has_borrow || $type->has_defaults
			|| !Type_Resolution::managed_record_callback($type->signature) || count($expression->captures) !== 1) return false;
		$capture = $expression->captures[0]->type_def();
		if (Library_Opaque_Record::has_single_owner_layout($capture)) return true;
		if (Type_Resolution::process_output_callback($type->signature) && Library_Inline_Record::is_process_output($capture)) return true;
		if (!$capture instanceof record_type_definition) return false;
		$arguments = $capture->standard_arguments();
		return $arguments && $arguments->collection_key() === null && Resolved_Value::storage_mode($arguments->collection_element()) === value_storage_mode::shared;
	}

	/** Named adapters may use the ordinary synchronous word and record-owner transport. */
	public static function synchronous_named(callback_type_definition $type, bool $collections = false, bool $owned = false, bool $scoped_regex = false): bool
	{
		if ($type->variadic_slot !== null || $type->reference_origin !== null) return false;
		if ($type->matches(callback_type_definition::byte_predicate())) return true;
		if ($collections && Type_Resolution::borrowed_collection_callback($type)) return true;
		if ($owned && Type_Resolution::boolean_observer($type)) return true;
		if ($owned && Type_Resolution::managed_record_callback($type)) return true;
		if ($owned && $collections && $scoped_regex && Library_Regex_Callback::signature_identity($type) !== null) return true;
		// A vector predicate uses the same readonly slot as a word reader. Boolean delivery uses the tagged word result.
		if (!$owned && $collections && $type->result->scalar_kind() === value_kind::boolean && count($type->inputs) === 1
			&& $type->input_mode(0) === passing_mode::readonly_reference
			&& ($input = $type->inputs[0]) instanceof record_type_definition
			&& Collection_Roles::standard($input, Generic_Capabilities::POSITIONAL)
			&& Type_Resolution::authored_readonly_callback_collection($input)) return true;
		$single_word_reader = $type->result->signed_word_scalar() && count($type->inputs) === 1;
		foreach ($type->inputs as $i => $input) {
			$mode = $type->input_mode($i);
			if ($mode === passing_mode::readonly_reference && $collections
				&& (Type_Resolution::authored_callback_hash($input)
					|| ($single_word_reader && Type_Resolution::authored_readonly_callback_collection($input)))) continue;
			if ($owned && $single_word_reader && $mode === passing_mode::readonly_reference
				&& Lowered_Declarations::scalar_value_record($input)) continue;
			if ($mode !== passing_mode::value || (!self::synchronous_value($input, $collections) && !Physical_Storage::byte_member($input))) return false;
		}
		return $type->result->return_behavior() === return_behavior::no_value || self::synchronous_value($type->result, $collections)
			|| ($type->result instanceof stored_callable_source && !$owned)
			|| ($owned && $type->result->scalar_kind() === value_kind::string && count($type->inputs) === 1
				&& $type->input_mode(0) === passing_mode::value && Type_Resolution::authored_callback_collection($type->inputs[0]));
	}

	/** Two scalar values are already staged in source order before the tagged comparison. */
	public static function synchronous_scalar_comparator(callback_type_definition $type): bool
	{
		$input = $type->inputs[0] ?? null;
		return $type->result->signed_word_scalar() && $type->inputs === [$input, $input]
			&& ($input->signed_word_scalar() || $input->scalar_kind() === value_kind::string)
			&& $type->input_mode(0) === passing_mode::value && $type->input_mode(1) === passing_mode::value
			&& $type->reference_origin === null && $type->variadic_slot === null;
	}

	/** Borrow a single writable unique slot and return the same prepared origin. */
	public static function synchronous_unique_reference(callback_type_definition $type): bool
	{
		return $type->variadic_slot === null && $type->reference_origin === 0
			&& Resolved_Value::storage_mode($type->result) === value_storage_mode::unique
			&& $type->inputs === [$type->result] && $type->input_mode(0) === passing_mode::reference;
	}

	/** A named scalar editor receives the original writable place and returns a checked word. */
	private static function synchronous_scalar_editor(callback_type_definition $type): bool
	{
		return $type->variadic_slot === null && $type->reference_origin === null
			&& $type->result->signed_word_scalar() && count($type->inputs) === 1
			&& $type->input_mode(0) === passing_mode::reference
			&& Lowered_Declarations::word_value($type->inputs[0])
			&& Lowered_Declarations::scalar_storage($type->inputs[0]) !== null;
	}

	/** Two writable integer inputs use their original places even when they alias. */
	public static function synchronous_scalar_pair_editor(callback_type_definition $type): bool
	{
		$word = $type->inputs[0] ?? null;
		return $type->result->return_behavior() === return_behavior::no_value && $word?->signed_word_scalar() && $type->inputs === [$word, $word]
			&& $type->input_mode(0) === passing_mode::reference && $type->input_mode(1) === passing_mode::reference
			&& $type->reference_origin === null && $type->variadic_slot === null;
	}

	/** Reference modes and dedicated carriers use different call contracts. */
	private static function synchronous_value(type_definition $type, bool $collections): bool
	{
		return $type->signed_word_scalar() || ($collections && Type_Resolution::authored_callback_collection($type))
			|| ($type instanceof record_handle_definition && Lowered_Declarations::signature_owner($type) !== null);
	}

	/** Published regex capture rows are passed through caller-owned storage. */
	public static function capture_row(?string $type): bool
	{
		return in_array($type, ['mixed', 'dynamic', 'vector_string', 'hash_string_string', 'vector_nullable_string', 'hash_nullable_string_string',
			'vector_regex_offset_capture', 'hash_regex_offset_capture_string',
			'vector_regex_nullable_offset_capture', 'hash_regex_nullable_offset_capture_string'], true);
	}

	/** A prepared collection reference uses its writable input representation on return. */
	public static function collection_reference(type_definition $type): bool
	{
		return Lowered_Declarations::collection_record($type) || Lowered_Declarations::collection_borrow($type, passing_mode::reference) !== null;
	}

	/** Read input modes and the reference-result origin before releasing preparation. */
	public static function signature(callback_type_definition $type, ast_node $site, bool $closure = false, bool $local_closure = false): scalar_signature
	{
		$lambda = $site instanceof ast_lambda_expression ? $site : null;
		$providers = $local_closure ? ($lambda?->entry_providers ?? []) : [];
		$void = $type->result->return_behavior() === return_behavior::no_value;
		$string_output = $closure && $type->result->scalar_kind() === value_kind::string;
		$boxed_output = $closure && $type->reference_origin === null && Scalar_Function_Lowering::box_kind($type->result) !== null;
		$record_output = $type->reference_origin === null && $type->result instanceof record_type_definition
			&& ($closure || Lowered_Declarations::collection_record($type->result))
			&& $type->result->declaration->method('__destruct') === null;
		$owner_output = Lowered_Declarations::retained_owner($type->result);
		$carrier_output = $local_closure && $type->reference_origin === null && $type->result instanceof nullable_type_definition
			? carrier_storage::direct_name($type->result) : null;
		$native_output = $closure && $type->reference_origin === null && Scalar_Function_Lowering::callback_snapshot($type->result);
		$collection_reference = $type->reference_origin !== null && self::collection_reference($type->result);
		if (!isset($providers['result']) && !$collection_reference && $carrier_output === null && !$void && !$record_output && !$boxed_output && !$string_output && $owner_output === null && !$native_output
			&& !Lowered_Declarations::word_value($type->result)) Scalar_Lowering::unsupported($site);
		$inputs = [];
		$types = [];
		$owners = [];
		$authored_int_pack = false;
		$native_headers = $native_output ? $type->result->cpp_headers() : [];
		$managed_callback = $closure && Type_Resolution::managed_record_callback($type);
		foreach ($type->inputs as $i => $input) {
			if (isset($providers[$i])) {
				// Value arguments arrive in caller snapshots. References use the original slot.
				$types[$i] = 'element';
				$inputs[] = 'view';
				continue;
			}
			if ($closure && $input instanceof inline_box_type_definition
				&& (Type_Resolution::boxed_transform_callback($type) || (Library_Regex_Callback::signature_identity($type) === Library_Regex_Callback::BOXED
					&& $site->root()->type_availability->allows_scoped_regex_callback($input)))) {
				$types[$i] = $input->name;
				$inputs[] = 'snapshot';
				continue;
			}
			$pack_record = $type->variadic_slot === $i && Lowered_Declarations::managed_record($input);
			if ($type->variadic_slot === $i && !$pack_record) {
				if (($closure && !$local_closure) || vector_storage_kind::of($input) !== vector_storage_kind::integers || $type->input_mode($i) !== passing_mode::value) Scalar_Lowering::unsupported($site);
				$inputs[] = 'pack';
				continue;
			}
			if ($local_closure && $type->input_mode($i) === passing_mode::value && $input instanceof nullable_type_definition
				&& ($layout = carrier_storage::direct_name($input)) !== null) {
				$types[$i] = $layout;
				$inputs[] = lowered_layout::carrier_layout_name($layout) ? 'value' : 'snapshot';
				continue;
			}
			if (($local_closure || $pack_record || Lowered_Declarations::collection_record($input) || $managed_callback) && $type->input_mode($i) === passing_mode::value
				&& Lowered_Declarations::managed_record($input)
				&& $input->declaration->method('__destruct') === null) {
				$types[$i] = 'r_' . Lowered_Declarations::symbol($input->name);
				$inputs[] = 'snapshot';
				if ($pack_record) $authored_int_pack = $local_closure && Type_Resolution::authored_int_pack($input);
				continue;
			}
			if ($closure && $type->input_mode($i) === passing_mode::value && Scalar_Function_Lowering::callback_snapshot($input)) {
				$types[$i] = Scalar_Function_Lowering::native_value_name($input);
				$inputs[] = 'snapshot';
				array_push($native_headers, ...$input->cpp_headers());
				continue;
			}
			if ((!$closure || $local_closure) && $type->input_mode($i) === passing_mode::value) {
				$storage = Lowered_Declarations::native_vector_storage($input);
				if ($local_closure) $storage ??= Scalar_Function_Lowering::native_integer_hash($input)?->value;
				// Published capture rows already own the parameter delivered by their adapter.
				if ($storage !== null && (!$closure || !self::capture_row($storage))) {
					$types[$i] = $storage;
					$inputs[] = 'snapshot';
					continue;
				}
			}
			if (($borrow = Lowered_Declarations::collection_borrow($input, $type->input_mode($i))) !== null) {
				[$types[$i], $mode] = $borrow;
				$inputs[] = $mode;
				if ($input instanceof hash_type_definition) array_push($native_headers, ...$input->cpp_headers());
				continue;
			}
			$mode = $type->input_mode($i);
			if (($kind = Lowered_Declarations::signature_owner($input)) !== null) {
				$types[$i] = $kind->value;
				$owners[$i] = $input->payload->name;
			} elseif (($closure || Lowered_Declarations::collection_record($input)) && $input instanceof record_type_definition && $mode !== passing_mode::value) {
				$types[$i] = 'r_' . Lowered_Declarations::symbol($input->declaration->name());
			} elseif ($closure && $input instanceof record_type_definition && $mode === passing_mode::value
				&& $input->declaration->method('__destruct') === null) {
				$types[$i] = 'r_' . Lowered_Declarations::symbol($input->declaration->name());
			} else {
				$row = $closure ? ltrim($input->cpp_type(), ':') : '';
				if ($closure && $input->scalar_kind() === value_kind::string) $types[$i] = 'string';
				elseif ($mode === passing_mode::value && str_starts_with($row, 'scpp::') && self::capture_row(substr($row, 6))) $types[$i] = substr($row, 6);
				elseif (!Lowered_Declarations::word_value($input)) Scalar_Lowering::unsupported($site);
				elseif ($mode !== passing_mode::value && ($kind = Lowered_Declarations::reference_word($input)) !== null) $types[$i] = $kind;
			}
			$inputs[] = match ($mode) {
				passing_mode::value => 'value',
				passing_mode::reference => 'place',
				passing_mode::readonly_reference => 'view',
			};
		}
		$output = match (true) {
			isset($providers['result']) => 'element',
			$type->reference_origin !== null => $types[$type->reference_origin] ?? 'i64',
			$carrier_output !== null => $carrier_output,
			$record_output => 'r_' . Lowered_Declarations::symbol($type->result->declaration->name()),
			$boxed_output => $type->result->name,
			$string_output => 'string',
			$owner_output !== null => $owner_output->value,
			$native_output => Scalar_Function_Lowering::native_value_name($type->result),
			default => 'i64',
		};
		$defaults = $symbols = [];
		if ($lambda) {
			foreach ($lambda->parameters as $i => $parameter) {
				if ($parameter->default_value === null || $parameter->default_value instanceof ast_new_expression) continue;
				if (isset($owners[$i]) && $parameter->default_conversion() === value_conversion::empty_owner) {
					$defaults[$i] = null;
					continue;
				}
				Scalar_Lowering::constant_default($parameter, $i, $defaults, $symbols);
			}
		}
		return new scalar_signature('callback', $inputs, $type->reference_origin, $void, $types, $output, $defaults, variadic: $type->variadic_slot,
			owner_payloads: $owners, owner_result_payload: $owner_output !== null ? Resolved_Value::payload($type->result)->name : null,
			native_headers: array_unique($native_headers), default_symbols: $symbols,
			native_result_storage: $native_output ? $type->result : null,
			record_result: $record_output && Lowered_Declarations::managed_record($type->result),
			synchronous_named_callback: !$closure && (self::synchronous_named($type, collections: true)
				|| self::synchronous_unique_reference($type) || self::synchronous_scalar_editor($type)
				|| self::synchronous_scalar_pair_editor($type)), authored_int_pack: $authored_int_pack);
	}
}

/**
 * A local closure binds its captures once. Mutable input destinations follow them at invocation.
 * Stage 3: retain capture modes across ordinary and projected invocations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CLOSURES)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::SIGNATURES, Responsibility::LIFETIME)]
#[MigrationPending('M13')]
final class lowered_closure
{
	/** PROPERTIES */
	public private(set) scalar_signature $entry;
	public private(set) scalar_signature $contract;
	/** @var array Captured operands in physical order. */
	public private(set) array $captures /** list<int|string|scalar_place> */;
	/** @var int[] Writable source positions requiring an invocation-local descriptor. */
	public private(set) array $reference_slots /** list<uint32> */;

	/** CONSTRUCTOR */
	/**
	 * @param array $captures Captured operands in physical order.
	 * @param int[] $reference_slots Writable source positions.
	 */
	public function __construct(scalar_signature $entry, scalar_signature $contract,
		array $captures /** list<int|string|scalar_place> */, array $reference_slots /** list<uint32> */ = [])
	{
		if ($entry !== $contract) $entry->map_environment(count($contract->inputs), count($captures), $reference_slots);
		$this->entry = $entry;
		$this->contract = $contract;
		$this->captures = $captures;
		$this->reference_slots = $reference_slots;
	}

	/** METHODS */
	/**
	 * Append captured values only after every written argument has been evaluated.
	 * @param array $arguments Ordered source arguments.
	 * @param scalar_place[] $destinations Invocation-local writable descriptors.
	 * @return array
	 */
	public function operands(array $arguments /** list<int|string|scalar_place> */,
		array $destinations /** list<scalar_place> */ = []): array /** list<int|string|scalar_place> */
	{
		if (count($arguments) !== count($this->contract->inputs) || count($destinations) !== count($this->reference_slots)) {
			throw new \LogicException('Unbound closure operands');
		}
		return [...$arguments, ...$this->captures, ...$destinations];
	}
}

/**
 * The environment is borrowed for the synchronous call and can be forwarded unchanged.
 * Stage 3: forward the borrowed environment only within its synchronous lifetime.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CLOSURES)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::LIFETIME)]
#[MigrationPending('M13')]
final readonly class lowered_callback_view implements lowered_operation
{
	public function __construct(public scalar_place $frame, public lowered_closure $closure)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * Invoke a borrowed callable through its captured frame.
 * Stage 3: retain the borrowed frame through invocation without acquiring its captures.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::LIFETIME)]
#[MigrationPending('M09')]
final readonly class lowered_view_invoke implements lowered_operation
{
	public function __construct(public scalar_place $view)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Publish a closure body with explicit parameters for captured values and borrowed slots.
 * Stage 3: retain capture modes across ordinary and projected invocations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CLOSURES)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::SIGNATURES, Responsibility::LIFETIME)]
#[MigrationPending('M13')]
trait Lowered_Closures
{
	/** Reuse the physical copy operations for private, read-only lexical snapshots. */
	private function collection_capture(ast_closure_capture $capture, native_index_storage_type $type): scalar_place
	{
		$source = $capture->initializer;
		$kind = vector_storage_kind::of($type);
		if ($kind === vector_storage_kind::integers) {
			$slot = $this->function->place($kind->value);
			$this->initialize_vector($slot, $source);
			return $slot;
		}
		if ($kind === vector_storage_kind::strings) return $this->string_vector_operand($source, true);
		if ($kind === vector_storage_kind::sequence) return $this->sequence_snapshot($type, $source);
		if ($kind?->native_slot() || self::published_text_collection($type) || self::string_hash($type)) return $this->native_snapshot($type, $source, $capture->initialization());
		$drop = self::table_drop($type);
		return $this->hash_snapshot($type, $drop ?? Scalar_Lowering::unsupported($capture), $source);
	}

	/** Select capture transport once for all direct uses of the same lexical entry. */
	private static function lexical_entry(ast_lambda_expression $lambda): bool
	{
		if ($lambda->lexical_capture_call) return true;
		if (!$lambda->local_invocation || !Generic_Policy::projected_locals()) return false;
		$signature = $lambda->type_def()->signature;
		return $signature->variadic_slot === null && $signature->reference_origin === null
			&& Type_Resolution::lexical_value_transport($signature->result)
			&& array_all($signature->inputs, Type_Resolution::lexical_value_transport(...))
			&& Type_Resolution::lexical_capture_transport($lambda);
	}

	/** A capture-free inferred collection reader can share the synchronous owner entry. */
	private static function direct_collection_entry(ast_lambda_expression $lambda): bool
	{
		if (!$lambda->local_invocation || !Generic_Policy::projected_locals()
			|| $lambda->source()->flavor !== flavor::php || !$lambda->inferred_local()) return false;
		$type = $lambda->type_def();
		$signature = $type->signature;
		return !$type->has_capture && !$type->has_defaults
			&& $signature->result->signed_word_scalar() && $signature->reference_origin === null
			&& $signature->variadic_slot === null && count($signature->inputs) === 1
			&& $signature->input_mode(0) === passing_mode::value
			&& ($input = library_collection::authored($signature->inputs[0])) !== null
			&& $input->collection_key() === null && $input->collection_element()->signed_word_scalar();
	}

	/**
	 * Snapshot value captures and select the original slot for each lexical borrow.
	 * Stage 3: capture concrete and projected bindings with the same borrow origins.
	 */
	#[Migrated('M13')]
	#[Action('closure')]
	#[Consumes(Contract::SEMANTIC_CLOSURE)]
	#[Produces(Contract::PHYSICAL_CLOSURE)]
	private function closure(ast_lambda_expression $e, bool $bound_pointer_callback = false): lowered_closure
	{
		$lexical_entry = self::lexical_entry($e);
		$contract = Lowered_Callables::signature($e->type_def()->signature, $e, closure: true, local_closure: true);
		$inputs = $contract->inputs;
		$types = $contract->parameter_types;
		$rows = $captures = $providers = $destinations = [];
		$owner_slots = $e->local_owner_slots;
		// Captures, inputs and the result can share a binder. Forward each descriptor once.
		foreach ($e->entry_providers as $binder) $providers[$this->element_descriptor($binder->parameter)] = $binder;
		foreach ($e->captures as $capture) {
			$type = $capture->type_def();
			if ($capture->row_slots) {
				$fields = $capture->by_reference ? $this->field_source($capture->initializer) : $this->acquire_fields($capture->initializer);
				foreach ($capture->row_slots as $field => $position) {
					$owner_slots[$position] = true;
					$rows[spl_object_id($capture)][$field] = new scalar_place('p' . count($inputs), 'element');
					$types[count($inputs)] = 'element';
					$inputs[] = $capture->by_reference ? 'place' : 'view';
					$captures[] = $fields[$field];
				}
				continue;
			}
			if ($capture->owner_slots) {
				$types[count($inputs)] = 'element';
				$inputs[] = $capture->by_reference ? 'place' : 'view';
				$slot = $this->reference($capture->initializer);
				$captures[] = $capture->by_reference ? $slot : $this->copy_leaf($slot, $type);
				$owner_slots += $capture->owner_slots;
				continue;
			}
			if ($capture->provider) {
				$descriptor = $this->element_descriptor($type);
				$providers[$descriptor] = $capture->provider;
				$slot = $this->reference($capture->initializer);
				if ($capture->by_reference) {
					$source = $capture->initializer->local_def();
					if ($source && ($destination = $this->destination_provider($source)) !== null)
						$destinations[spl_object_id($capture)] = $destination;
				} elseif (!$capture->provider->integer()) {
					$slot = $this->copy_leaf($slot, $type);
				} else {
					$copy = $this->function->place('element');
					$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::acquire, $copy, $slot, $descriptor, word: true);
					$slot = $copy;
				}
				$types[count($inputs)] = 'element';
				$inputs[] = $capture->by_reference ? 'place' : 'view';
				$captures[] = $slot;
				continue;
			}
			if (($owner = Lowered_Declarations::retained_owner($type)) !== null) {
				$types[count($inputs)] = $owner->value;
				$inputs[] = Readonly_Access::readonly_origin($capture) === null ? 'place' : 'view';
				$captures[] = $capture->by_reference ? $this->reference($capture->initializer)
					: $this->owner_snapshot($owner, $capture->initializer, $capture->initialization());
				continue;
			}
			// A prepared foreach borrow retains its selected record slot, including through nested reference captures.
			if (Lowered_Declarations::managed_record($type) || $type instanceof native_index_storage_type
				|| ($type instanceof record_type_definition && ($lexical_entry || ast_writable_element::origin($capture) !== null))) {
				$slot = match (true) {
					$capture->by_reference => $this->reference($capture->initializer),
					$type instanceof record_type_definition => $this->snapshot_record($type, $capture->initializer),
					default => $this->collection_capture($capture, $type),
				};
				$types[count($inputs)] = $slot->type;
				$inputs[] = $capture->by_reference && Readonly_Access::readonly_origin($capture) === null ? 'place' : 'view';
				$captures[] = $slot;
				continue;
			}
			if (!$capture->by_reference && self::callback_snapshot($type)) {
				$types[count($inputs)] = self::native_value_name($type);
				$inputs[] = 'place';
				$place = $this->opaque_slot($type);
				$this->write_native_value($place, $type, $capture->initializer, $capture->initialization());
				$captures[] = $place;
				continue;
			}
			if ($capture->type_def()->scalar_kind() === value_kind::string) {
				$types[count($inputs)] = 'string';
				$inputs[] = $capture->by_reference ? 'place' : 'value';
				if ($capture->by_reference) $place = $this->reference($capture->initializer);
				else {
					$place = $this->materialize_string($capture->initializer);
				}
				$captures[] = $place;
				continue;
			}
			if (!Lowered_Declarations::word_value($type)) Scalar_Lowering::unsupported($capture);
			// A lexical capture has a single known source. Preserve the selected physical slot through recapture.
			if ($capture->by_reference) {
				$place = $this->reference($capture->initializer);
				if ($place->type !== 'i64') $types[count($inputs)] = $place->type;
				$inputs[] = 'place';
				$captures[] = $place;
			} else {
				$inputs[] = 'value';
				$captures[] = $this->value($capture->initializer);
			}
		}
		$type = $e->type_def();
		// A bound function pointer calls this entry without captured slots or defaults.
		$pointer_callback_entry = $bound_pointer_callback && !$type->has_capture && !$type->has_defaults;
		$lexical_owner_closure = $this->requirements?->provides('lexical-owner-closures')
			&& !$type->borrows_receiver
			&& ($owner_slots || $providers || $lexical_entry || self::direct_collection_entry($e) || $e->regex_capture_snapshot
				|| $pointer_callback_entry || self::lexical_owner_slots($e, $contract, $captures));
		$worker = new self($this->signatures, $this->declarations, requirements: $lexical_owner_closure ? $this->requirements : null);
		$worker->shared_owners = $this->shared_owners;
		$worker->field_places = $rows;
		if ($owner_slots || $providers) $worker->lexical_storage = $this->function->signature->shared?->record ?? $this->lexical_storage;
		// Hidden views follow all written captures. Nested entries forward their own names.
		foreach ($providers as $descriptor => $binder) {
			$worker->binders[$binder->slot] = $binder->parameter;
			$worker->body_projections['p' . count($inputs)] = $binder->projection(generic_projection::element);
			$inputs[] = 'view';
			$captures[] = new scalar_place($descriptor);
		}
		// Forward equality separately from the value descriptor, including for borrowed inputs.
		if ($owner_slots || $providers) foreach ($this->body_projections as $name => $projection) {
			$equality = $projection->kind === generic_projection::equality && isset($worker->binders[$projection->slot]);
			if ((!$equality && !isset($owner_slots[$projection->slot])) || isset($providers[$name])
				|| $projection->destination !== null || $projection->table_input()) continue;
			if (isset($this->binders[$projection->slot])) $worker->binders[$projection->slot] = $this->binders[$projection->slot];
			$worker->body_projections['p' . count($inputs)] = $projection;
			$inputs[] = 'view';
			$captures[] = new scalar_place($name);
		}
		// The binder describes value bytes. Each reference keeps its caller's storage width.
		foreach ($destinations as $id => $destination) {
			$worker->capture_destinations[$id] = 'p' . count($inputs);
			$inputs[] = 'view';
			$captures[] = new scalar_place($destination);
		}
		if ($e->type_def()->borrows_receiver && ($receiver = $this->receiver) !== null
			&& !$this->exception_receiver && isset($this->declarations->required_layouts[$receiver->type])) {
			// Borrow the method's selected record and its existing ownership control for synchronous calls.
			if ($this->receiver_control) {
				$worker->receiver_control = new scalar_place('p' . count($inputs), 'shared');
				$types[count($inputs)] = 'shared';
				$inputs[] = 'view';
				$captures[] = $this->receiver_control;
			}
			$worker->receiver = new scalar_place('p' . count($inputs), $receiver->type);
			$types[count($inputs)] = $receiver->type;
			$inputs[] = 'place';
			$captures[] = $receiver;
		}
		// Different invocations can supply different physical destinations for the same parameter.
		$reference_slots = [];
		foreach ($e->parameters as $i => $parameter) {
			if (!isset($e->entry_providers[$i]) || $parameter->mode !== passing_mode::reference) continue;
			$reference_slots[] = $i;
			$worker->capture_destinations[spl_object_id($parameter)] = 'p' . count($inputs);
			$inputs[] = 'view';
		}
		$name = 'Q_lambda_' . bin2hex($this->function->signature->name) . '_' . count($this->function->closures);
		$entry = new scalar_signature($name, $inputs, $contract->return_origin, $contract->void, $types, $contract->output,
			variadic: $contract->variadic, owner_payloads: $contract->owner_payloads,
			owner_result_payload: $contract->owner_result_payload, native_headers: $contract->native_headers, record_result: $contract->record_result,
			native_result_storage: $contract->native_result_storage, lexical_owner_closure: $lexical_owner_closure,
			authored_int_pack: $contract->authored_int_pack);
		$this->function->closures[] = $worker->closure_body($e, $entry);
		$this->function->signatures[$name] = $entry;
		return new lowered_closure($entry, $contract, $captures, $reference_slots);
	}

	/** Runtime 2 borrows lexical capture slots or receives staged by-value owner inputs.
	 * @param list<int|string|scalar_place> $captures
	 */
	private static function lexical_owner_slots(ast_lambda_expression $e, scalar_signature $contract, array $captures): bool
	{
		$type = $e->type_def();
		// Inferred locals can be converted to an owned query without a prior lexical call.
		if ($contract->inputs === [] && $contract->return_origin === null && $contract->variadic === null
			&& $type->signature->result->signed_word_scalar() && self::owned_value_capture($e)) return true;
		if (!$type->has_capture && $type->signature->matches(callback_type_definition::byte_predicate())) return true;
		if (!$type->has_capture && (Type_Resolution::process_output_callback($type->signature)
			|| Type_Resolution::borrowed_collection_callback($type->signature))) return true;
		if (Library_Regex_Callback::signature_identity($type->signature) === Library_Regex_Callback::BOXED) {
			if (!$type->has_borrow) return true;
			// A direct mixed-row renderer may borrow one original writable integer local.
			return $e->parent instanceof ast_local_declaration && $e->parent->type_reference === null
				&& $e->parent->initializer === $e && count($e->captures) === 1
				&& $contract->inputs === ['snapshot'] && $contract->parameter_types === ['mixed']
				&& $e->captures[0]->by_reference && $e->captures[0]->type_def()->signed_word_scalar()
				&& $e->captures[0]->initializer->local_def() instanceof ast_local_declaration
				&& Readonly_Access::readonly_origin($e->captures[0]) === null
				&& $captures[0] instanceof scalar_place && $captures[0]->type === 'i64';
		}
		if (!$type->has_capture && $contract->return_origin === 0 && $contract->inputs === ['place']
			&& isset($contract->owner_payloads[0])) return true;
		if (!$type->has_capture && !$contract->void && $contract->inputs === []
			&& $contract->variadic === null && $contract->output === 'unique' && $contract->owner_result()) return true;
		if (!$type->has_capture && !$contract->void && $contract->owner_payloads !== []
			&& in_array($contract->output, ['i64', 'shared'], true) && Lowered_Callables::synchronous_named($type->signature)) return true;
		if ($contract->inputs === ['value'] && count($type->signature->inputs) === 1 && $type->signature->inputs[0]->signed_word_scalar()
			&& $type->signature->result->signed_word_scalar() && $contract->return_origin === null && $contract->variadic === null
			&& $e->parent instanceof ast_local_declaration && $e->parent->type_reference === null && $e->parent->initializer === $e
			&& ((!$type->has_capture && $e->body instanceof ast_expression)
				|| (count($e->captures) === 1 && $e->captures[0]->type_def()->signed_word_scalar()))) return true;
		if ($contract->authored_int_pack && $type->signature->result->signed_word_scalar() && $contract->return_origin === null
			&& !$type->has_borrow && $e->parent instanceof ast_local_declaration && $e->parent->type_reference === null
			&& $e->parent->initializer === $e) {
			return array_all(array_slice($type->signature->inputs, 0, $contract->variadic),
				static fn(type_definition $input, int $i) => $input->signed_word_scalar() && $contract->inputs[$i] === 'value')
				&& array_all($e->captures, static fn(ast_closure_capture $capture) => $capture->type_def()->signed_word_scalar());
		}
		if (!$contract->void && ($contract->output !== 'i64' || $contract->return_origin !== null)) return false;
		if ($captures !== []) {
			return $contract->inputs === []
				&& array_all($captures, static fn($capture) => $capture instanceof scalar_place
					&& in_array($capture->type, ['shared', 'weak', 'unique'], true));
		}
		return $contract->inputs !== [] && $contract->variadic === null
			&& count($contract->owner_payloads) === count($contract->inputs)
			&& array_all($contract->inputs, static fn(string $mode) => $mode === 'value');
	}

	/** The public capture header is shared by every implementation of this callable signature. */
	private function callable_header(scalar_signature $contract): lowered_layout
	{
		$id = 'Q_callable_' . ($contract->void ? 'void' : $contract->output) . '_' . implode('_', $contract->inputs) . ($contract->parameter_types ? '_' . implode('_', $contract->parameter_types) : '');
		if ($contract->return_origin !== null) $id .= '_ref_' . $contract->return_origin;
		$call = new scalar_signature('invoke', [...$contract->inputs, 'place'], $contract->return_origin, $contract->void, $contract->parameter_types + [count($contract->inputs) => $id], $contract->output, owner_payloads: $contract->owner_payloads, owner_result_payload: $contract->owner_result_payload, native_headers: $contract->native_headers, record_result: $contract->record_result, native_result_storage: $contract->native_result_storage);
		return $this->function->layouts[$id] ??= new lowered_layout($id, ['@method_invoke' => 'method'], ['@method_invoke' => $call]);
	}

	/** Register the layouts reached through the named callback's ABI in this unit. */
	private function register_callback_layouts(callback_type_definition $callback): void
	{
		foreach ([$callback->result, ...$callback->inputs] as $component) {
			if (Type_Resolution::authored_callback_collection($component)
				|| ($component instanceof record_type_definition && $component === $callback->inputs[0]
					&& Library_Regex_Callback::signature_identity($callback) !== null)) {
				$this->declarations->layout($component, $this->function, true);
			}
		}
	}

	/** A synchronous named callback needs only its existing entry. */
	private function named_closure(ast_callable_reference $reference): lowered_closure
	{
		$entry = $this->function->signatures[$this->callback_operand($reference)->name];
		return new lowered_closure($entry, $entry, []);
	}

	/** An inline transform captures here. A local predicate reuses its original environment. */
	private function transform_closure(ast_expression $operand): ?lowered_closure
	{
		if ($operand instanceof ast_callable_reference) return $this->named_closure($operand);
		if ($operand instanceof ast_lambda_expression) return $this->closure($operand);
		if (!$operand instanceof ast_name_expression || !$operand->type_def() instanceof lambda_type_definition) return null;
		$closure = $this->locals[spl_object_id($operand->local_binding())] ?? null;
		return $closure instanceof lowered_closure ? $closure : Scalar_Lowering::unsupported($operand);
	}

	/** A named function has no captures. Its adapter consumes the callable header receiver. */
	private function owned_function_reference(scalar_place $slot, ast_callable_reference $reference, bool $initialize): void
	{
		$target = $this->signatures[spl_object_id($reference->implementation())] ?? Scalar_Lowering::unsupported($reference);
		$first = $reference->type_def()->inputs[0] ?? null;
		$renderer = $target->string_result() && $target->inputs === ['snapshot']
			&& (Lowered_Callables::capture_row($target->parameter_types[0] ?? null)
				|| Lowered_Declarations::collection_record($first));
		$result = $reference->type_def()->result;
		$collection_reference = $target->return_origin !== null && Lowered_Callables::collection_reference($result);
		$process_output = Type_Resolution::process_output_callback($reference->type_def());
		$record_result = $target->record_result && (Lowered_Declarations::collection_record($result) || $process_output);
		$native_result = $target->native_result_storage !== null && self::callback_snapshot($result);
		if ($target->async || ($target->variadic !== null && $target->inputs[$target->variadic] !== 'snapshot')
			|| (!$renderer && !$record_result && !$native_result && !$collection_reference && $target->output !== 'i64' && $target->owner_result_payload === null)
			|| $target->callbacks) Scalar_Lowering::unsupported($reference);
		// A callback owns the incoming row. The named target borrows that private snapshot.
		$contract = $renderer ? Lowered_Callables::signature($reference->type_def(), $reference, closure: true) : $target;
		$header = $this->callable_header($contract);
		$name = 'Q_named_' . bin2hex($this->function->signature->name) . '_' . count($this->function->closures);
		$entry = new scalar_signature($name, [...$contract->inputs, 'place'], $target->return_origin, $target->void,
			$target->parameter_types + [count($target->inputs) => $header->name], $target->output,
			owner_payloads: $target->owner_payloads, owner_result_payload: $target->owner_result_payload, record_result: $record_result,
			native_headers: $target->native_headers, native_result_storage: $target->native_result_storage,
			synchronous_named_callable: $this->requirements?->provides(Lowered_Callables::SYNCHRONOUS_NAMED)
				&& (Lowered_Callables::synchronous_unique_reference($reference->type_def())
					|| Lowered_Callables::synchronous_named($reference->type_def(), collections: true, owned: true,
						scoped_regex: $reference->root()->type_availability->allows_scoped_regex_callback($first))));
		$adapter = new scalar_function($entry);
		$adapter->layouts[$header->name] = $header;
		$args = [];
		foreach ($target->inputs as $i => $mode) {
			$type = $target->parameter_types[$i] ?? 'i64';
			$input = $reference->type_def()->inputs[$i];
			if (Lowered_Declarations::collection_record($input) || ($process_output && Library_Inline_Record::is_process_output($input))) {
				$this->declarations->layout($input, $this->function, true);
				$this->declarations->layout($input, $adapter, true);
				$args[] = new scalar_place("p$i", $type);
				continue;
			}
			if ($renderer || isset($target->owner_payloads[$i]) || ($mode === 'snapshot' && self::callback_snapshot($input))
				|| Lowered_Declarations::collection_borrow($input, $reference->type_def()->input_mode($i)) !== null) {
				$args[] = new scalar_place("p$i", $type);
				continue;
			}
			if (!in_array($type, ['i64', 'f64', ...lowered_layout::NARROW_WORDS], true)) {
				if ($mode === 'value' || !isset($this->declarations->required_layouts[$type])) Scalar_Lowering::unsupported($reference);
				$adapter->layouts += $this->declarations->required_layouts[$type];
				$this->function->layouts += $this->declarations->required_layouts[$type];
			}
			$args[] = $mode === 'value' ? "p$i" : new scalar_place("p$i", $type);
		}
		if ($record_result) {
			$this->declarations->layout($result, $this->function, true);
			$this->declarations->layout($result, $adapter, true);
			$adapter->define(scalar_opcode::call, $args, $target, new scalar_place('result', $target->output));
			$adapter->return_kind = scalar_return::absent;
		} elseif ($target->owner_result() || $renderer || $native_result) {
			$adapter->instructions[] = new lowered_region();
			$result = $adapter->place($target->output);
			$adapter->instructions[] = match (true) {
				$native_result => new lowered_field_lifetime($result, physical_operation::initialize, standalone: true),
				$renderer => new lowered_string_result($result),
				default => new lowered_owner_write($result, owner_opcode::empty, null, null, true),
			};
			if ($native_result) $adapter->instructions[] = lowered_cleanup_local::owned_storage($result);
			$adapter->define(scalar_opcode::call, $args, $target, $result);
			if (!$native_result) $adapter->instructions[] = $renderer ? lowered_cleanup_local::owned_storage($result) : new lowered_cleanup_local(builtin_drop::from($target->output), $result);
			$kind = $native_result ? scalar_return::result : ($renderer ? scalar_return::string : scalar_return::owner);
			$adapter->instructions[] = new lowered_exit($adapter->signature, $kind, $result);
			$adapter->instructions[] = lowered_scope::leave;
			$adapter->return_kind = scalar_return::unreachable;
			$adapter->instructions = (new Cleanup_Planner())->body($adapter->instructions);
		} else {
			$result = $adapter->define(scalar_opcode::call, $args, $target);
			$adapter->return_value = $target->return_origin !== null ? new scalar_place($result, $target->output) : $result;
			$adapter->return_kind = $target->return_origin !== null ? scalar_return::reference : ($target->void ? scalar_return::absent : scalar_return::integer);
		}
		$this->bind_capture_free_callable($slot, $adapter, $header, $initialize);
	}

	/** Store a capture-free entry in the ordinary callable header. */
	private function bind_capture_free_callable(scalar_place $slot, scalar_function $body, lowered_layout $header, bool $initialize): void
	{
		$entry = $body->signature;
		$this->function->closures[] = $body;
		$this->function->signatures[$entry->name] = $entry;
		$payload = $this->function->place($header->name);
		$this->function->instructions[] = new lowered_method_binding($this->function->field($payload, '@method_invoke'), $entry);
		$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::allocate, null, null, $initialize, $payload);
	}

	/** Qualified collection callables use the synchronous entry ABI with no capture storage. */
	private function capture_free_collection_callable(ast_lambda_expression $expression): bool
	{
		$type = $expression->type_def();
		$signature = $type->signature;
		$scoped_regex = $expression->root()->type_availability->allows_scoped_regex_callback($signature->inputs[0] ?? null);
		if (!$type->has_capture && $this->requirements?->provides(Lowered_Callables::SYNCHRONOUS_NAMED)
			&& (Type_Resolution::boxed_transform_callback($signature) || Type_Resolution::process_output_callback($signature))) return true;
		if (!$this->requirements?->provides(Lowered_Callables::SYNCHRONOUS_NAMED) || $type->has_capture
			|| !Lowered_Callables::synchronous_named($signature, collections: true, owned: true, scoped_regex: $scoped_regex)) return false;
		if (Type_Resolution::borrowed_collection_callback($signature)) return !$type->has_borrow && !$type->has_defaults;
		if ($scoped_regex && Library_Regex_Callback::signature_identity($signature) !== null) return true;
		if ($signature->result->signed_word_scalar()) {
			if (count($signature->inputs) !== 1) return false;
			$input = $signature->inputs[0];
			if ($signature->input_mode(0) === passing_mode::value) return Type_Resolution::authored_callback_collection($input);
			return $signature->input_mode(0) === passing_mode::readonly_reference
				&& Type_Resolution::authored_readonly_callback_collection($input);
		}
		if ($signature->result->scalar_kind() === value_kind::string) {
			return count($signature->inputs) === 1 && $signature->input_mode(0) === passing_mode::value
				&& Type_Resolution::authored_callback_collection($signature->inputs[0]);
		}
		if ($signature->inputs === [$signature->result] && $signature->input_mode(0) === passing_mode::value) {
			return Type_Resolution::authored_callback_collection($signature->result);
		}
		return count($signature->inputs) === 1 && $signature->inputs[0]->signed_word_scalar()
			&& library_collection::authored_vector($signature->result, $signature->inputs[0]);
	}

	/** A staged collection reader returns owning text through the ordinary tagged call. */
	private static function collection_reader_signature(callback_type_definition $type): bool
	{
		return $type->result->scalar_kind() === value_kind::string && count($type->inputs) === 1 && $type->inputs[0]->signed_word_scalar()
			&& $type->input_mode(0) === passing_mode::value && $type->reference_origin === null && $type->variadic_slot === null;
	}

	/** Use the owned reader environment for qualified immutable collection snapshots. */
	private function collection_reader_body(ast_lambda_expression $e): bool
	{
		$type = $e->type_def();
		if (!$this->requirements?->provides(Lowered_Callables::COLLECTION_READER)
			|| !$this->requirements->provides(Lowered_Callables::SYNCHRONOUS_NAMED) || $type->borrows_receiver
			|| !self::collection_reader_signature($type->signature) || !in_array(count($e->captures), [1, 2], true)) return false;
		$kinds = [];
		foreach ($e->captures as $capture) {
			if ($capture->by_reference) return false;
			$kinds[] = self::collection_reader_capture_kind($capture->type_def());
		}
		sort($kinds);
		return in_array($kinds, [
			['vector<int64>'],
			['vector<string>'],
			['vector<uint8>'],
			['hash<string,string>', 'vector<string>'],
			['hash<int64,string>', 'vector<string>'],
			['hash<string,int64>', 'vector<string>'],
			['hash<uint8,string>', 'vector<string>'],
			['hash<string,string>', 'vector<uint8>'],
			['hash<string,string>', 'vector<int64>'],
		], true);
	}

	/** Recognize compact byte-bearing captures without broadening published collection signatures. */
	private static function collection_reader_capture_kind(type_definition $type): ?string
	{
		if (($collection = library_collection::authored($type)) !== null) return $collection->name;
		$arguments = $type instanceof record_type_definition ? $type->source_arguments() : null;
		if (!$arguments || !Generic_Policy::compact_buffers() || !Lowered_Declarations::managed_record($type) || !$type->supports_value_copy()
			|| $arguments->collection_element() !== type_uint8::instance()) return null;
		return match ($arguments->collection_key()) {
			null => 'vector<uint8>',
			type_string::instance() => 'hash<uint8,string>',
			default => null,
		};
	}

	/** An inferred local already holds the lexical snapshots taken at its declaration. */
	private function write_lexical_callable(scalar_place $slot, ast_name_expression $operand, bool $initialize): void
	{
		$binding = $operand->local_binding();
		$type = $operand->type_def();
		if ($slot->type !== 'shared' || !$type instanceof lexical_callable_source
			|| !$binding instanceof ast_local_declaration || !($lambda = $type->saved_initializer($binding))
			|| $lambda->type_def()->borrows_receiver || $lambda->type_def()->has_borrow || $lambda->type_def()->has_defaults
			|| !($lexical = $this->locals[spl_object_id($binding)] ?? null) instanceof lowered_closure) Scalar_Lowering::unsupported($operand);
		$this->owned_closure($slot, $lambda, $initialize, $lexical);
	}

	/** The existing owned callable payload can retain one immutable integer. */
	private function owned_word_mapper(ast_lambda_expression $expression): bool
	{
		$type = $expression->type_def();
		$signature = $type->signature;
		return $this->requirements?->provides(Lowered_Callables::SYNCHRONOUS_NAMED)
			&& !$type->borrows_receiver && !$type->has_borrow && !$type->has_defaults
			&& ((count($signature->inputs) === 1 && $signature->inputs[0]->signed_word_scalar() && $signature->input_mode(0) === passing_mode::value)
				|| Type_Resolution::borrowed_collection_callback($signature))
			&& $signature->reference_origin === null && $signature->variadic_slot === null
			&& ($signature->result->signed_word_scalar() || $signature->result->scalar_kind() === value_kind::string)
			&& count($expression->captures) === 1 && $expression->captures[0]->type_def()->signed_word_scalar();
	}

	/** A query uses only the owned callable environment and the tagged Boolean result. */
	private function owned_boolean_query(callback_type_definition $signature): bool
	{
		return $signature->inputs === [] && $signature->result->scalar_kind() === value_kind::boolean
			&& $signature->reference_origin === null && $signature->variadic_slot === null;
	}

	/** A checked editor can own the same single scalar capture as a mapper. */
	private function owned_scalar_pair_editor(ast_lambda_expression $e): bool
	{
		$type = $e->type_def();
		return $this->requirements?->provides(Lowered_Callables::SYNCHRONOUS_NAMED)
			&& !$type->borrows_receiver && !$type->has_borrow && !$type->has_defaults
			&& Lowered_Callables::synchronous_scalar_pair_editor($type->signature)
			&& count($e->captures) === 1 && $e->captures[0]->type_def()->signed_word_scalar();
	}

	/** A by-value observer argument uses the ordinary staged weak slot and tagged Boolean. */
	private function owned_weak_predicate(callback_type_definition $signature): bool
	{
		return $signature->result->scalar_kind() === value_kind::boolean && count($signature->inputs) === 1
			&& Resolved_Value::storage_mode($signature->inputs[0]) === value_storage_mode::weak && $signature->input_mode(0) === passing_mode::value
			&& $signature->reference_origin === null && $signature->variadic_slot === null;
	}

	/** Scalar readers and comparators borrow the caller-staged strong owners. */
	private function owned_shared_reader(callback_type_definition $signature): bool
	{
		$input = $signature->inputs[0] ?? null;
		return $signature->result->signed_word_scalar() && $input !== null && Resolved_Value::storage_mode($input) === value_storage_mode::shared
			&& !Resolved_Value::allows_absence($input) && Lowered_Declarations::signature_owner($input) === builtin_drop::shared
			&& ($signature->inputs === [$input] || $signature->inputs === [$input, $input])
			&& array_all(array_keys($signature->inputs), static fn(int $i) => $signature->input_mode($i) === passing_mode::value)
			&& $signature->reference_origin === null && $signature->variadic_slot === null;
	}

	/** A consuming unique callable uses the same controlled payload at input and result. */
	private function owned_unique_transfer(callback_type_definition $signature): bool
	{
		return Resolved_Value::storage_mode($signature->result) === value_storage_mode::unique && $signature->inputs === [$signature->result]
			&& $signature->input_mode(0) === passing_mode::value && $signature->reference_origin === null && $signature->variadic_slot === null;
	}

	/** Copy one weak observer into an escaping query without retaining its strong owner. */
	private function owned_weak_query(ast_lambda_expression $expression): bool
	{
		$type = $expression->type_def();
		return !$type->borrows_receiver && !$type->has_borrow && !$type->has_defaults
			&& $this->owned_boolean_query($type->signature) && count($expression->captures) === 1
			&& !$expression->captures[0]->by_reference && Resolved_Value::storage_mode($expression->captures[0]->type_def()) === value_storage_mode::weak;
	}

	/** Concrete Integer snapshots use the existing normalized private call word. */
	private static function captured_integer_word(type_definition $type): bool
	{
		return $type->integer_fits_int64() && $type->scalar_kind() === value_kind::integer && type_registry::is_numeric_scalar($type);
	}

	/** A word observer can own independent snapshots. Other callback shapes keep their single receiver. */
	private static function owned_value_capture(ast_lambda_expression $expression): bool
	{
		$type = $expression->type_def();
		$signature = $type->signature;
		if ($type->borrows_receiver || $type->has_borrow || $type->has_defaults
			|| $signature->reference_origin !== null || $signature->variadic_slot !== null
			|| !$expression->captures) return false;
		if ($signature->inputs === [] && $signature->result->signed_word_scalar()) {
			foreach ($expression->captures as $binding) {
				if ($binding->by_reference) return false;
				if ($binding->provider) continue;
				$capture = $binding->type_def();
				if ($capture instanceof published_collection_application && ($arguments = $capture->standard_arguments())
					&& $arguments->collection_key() === null) {
					$element = $arguments->collection_element();
					if (self::captured_integer_word($element) || Resolved_Value::storage_mode($element) === value_storage_mode::shared
						|| ($binding->owner_slots && $element instanceof generic_parameter_type
						&& $element->promises(Generic_Capabilities::ELEMENT))) continue;
				}
				if (!self::captured_integer_word($capture) && Resolved_Value::storage_mode($capture) !== value_storage_mode::shared) return false;
			}
			return true;
		}
		if (count($expression->captures) !== 1) return false;
		$capture = $expression->captures[0]->type_def();
		if ($signature->inputs === []) {
			return Resolved_Value::storage_mode($capture) === value_storage_mode::shared && $signature->result === $capture
				&& Lowered_Declarations::signature_owner($capture) === builtin_drop::shared;
		}
		return $signature->result->signed_word_scalar() && count($signature->inputs) === 1 && $signature->inputs[0]->signed_word_scalar()
			&& $signature->input_mode(0) === passing_mode::value && Resolved_Value::storage_mode($capture) === value_storage_mode::shared
			&& Lowered_Declarations::signature_owner($capture) === builtin_drop::shared;
	}

	/** Place immutable captures and the entry point together in the returned allocation. */
	private function owned_closure(scalar_place $slot, ast_lambda_expression $e, bool $initialize, ?lowered_closure $lexical = null): void
	{
		$type = $e->type_def();
		$observer = $this->requirements?->provides(Lowered_Callables::SYNCHRONOUS_NAMED)
			&& !$type->borrows_receiver && !$type->has_borrow && !$type->has_defaults
			&& Type_Resolution::boolean_observer($type->signature);
		$capture_free_owner = $this->requirements?->provides(Lowered_Callables::SYNCHRONOUS_NAMED) && !$type->has_capture
			&& !$type->borrows_receiver && !$type->has_borrow && !$type->has_defaults
			&& ($this->owned_weak_predicate($type->signature) || $this->owned_unique_transfer($type->signature)
				|| $this->owned_shared_reader($type->signature) || Lowered_Callables::synchronous_scalar_comparator($type->signature));
		$capture_free = ($observer && !$type->has_capture) || $capture_free_owner || $this->capture_free_collection_callable($e);
		$collection_reader = $this->collection_reader_body($e);
		$word_mapper = $this->owned_word_mapper($e);
		$pair_editor = $this->owned_scalar_pair_editor($e);
		$managed_capture = $this->requirements?->provides(Lowered_Callables::SYNCHRONOUS_NAMED)
			&& Lowered_Callables::owned_managed_capture($e);
		$regex_capture = $e->regex_capture_snapshot && $this->requirements?->provides(Lowered_Callables::SYNCHRONOUS_NAMED);
		$weak_query = $this->requirements?->provides(Lowered_Callables::SYNCHRONOUS_NAMED) && $this->owned_weak_query($e);
		$value_capture = $this->requirements?->provides(Lowered_Callables::SYNCHRONOUS_NAMED) && self::owned_value_capture($e);
		$element_captures = $descriptors = $owners = [];
		$observer_capture = $observer && count($e->captures) === 1 && !$e->captures[0]->by_reference
			&& $e->captures[0]->type_def()->scalar_kind() === value_kind::boolean;
		$runtime_body = $collection_reader || $regex_capture || $word_mapper || $pair_editor || $managed_capture || $weak_query || $value_capture || $observer_capture;
		if ($collection_reader) $this->requirements->need(Lowered_Callables::COLLECTION_READER);
		elseif (!$capture_free && !$runtime_body) $this->requirements?->require_at('closures', $e);
		$contract = Lowered_Callables::signature($e->type_def()->signature, $e, closure: true);
		if ($contract->return_origin !== null && $contract->owner_result_payload === null
			&& !Lowered_Callables::collection_reference($e->type_def()->signature->result)
			&& !$e->type_def()->signature->result->signed_word_scalar() && $e->type_def()->signature->result->scalar_kind() !== value_kind::string) Scalar_Lowering::unsupported($e);
		$name = 'Q_lambda_' . bin2hex($this->function->signature->name) . '_' . count($this->function->closures);
		$header = $this->callable_header($contract);
		if ($capture_free) {
			$this->register_callback_layouts($e->type_def()->signature);
			$entry = new scalar_signature($name, [...$contract->inputs, 'place'], null, $contract->void,
				$contract->parameter_types + [count($contract->inputs) => $header->name], $contract->output,
				owner_payloads: $contract->owner_payloads, owner_result_payload: $contract->owner_result_payload,
				record_result: $contract->record_result, synchronous_named_callable: true);
			$worker = new self($this->signatures, $this->declarations, requirements: $this->requirements);
			$this->bind_capture_free_callable($slot, $worker->closure_body($e, $entry, $header, $header), $header, $initialize);
			return;
		}
		if ($regex_capture) $this->register_callback_layouts($e->type_def()->signature);
		$fields = [lowered_layout::BASE => $header->name];
		$sequence_elements = [];
		$records = [];
		foreach ($e->captures as $i => $capture) {
			if ($capture->by_reference) Scalar_Lowering::unsupported($capture);
			$field = 'capture_' . $i;
			$type = $capture->type_def();
			if ($value_capture && ($capture->provider || $capture->owner_slots)) {
				// A vector snapshot owns the complete header and its copied payload.
				$owners += $capture->owner_slots;
				$word = $capture->provider?->integer() ?? false;
				$fields[$field] = $word ? 'i64' : 'element';
				$fields['descriptor_' . $i] = $word ? 'i64' : 'descriptor';
				$descriptors[$field] = $this->element_descriptor($type);
				if (!$word) $element_captures[$field] = 'descriptor_' . $i;
				continue;
			}
			if ($type instanceof vector_type_definition && ($element = Lowered_Declarations::sequence_handle($type->element_type)) !== null) {
				$fields[$field] = 'sequence';
				$sequence_elements[$field] = $element->value;
				continue;
			}
			if (Lowered_Declarations::collection_record($type) || $managed_capture) {
				$fields[$field] = $this->declarations->layout($type, $this->function, true)->name;
				$records[$i] = $type;
				continue;
			}
			$fields[$field] = match (true) {
				self::captured_integer_word($type) || $type->scalar_kind() === value_kind::boolean => 'i64',
				$capture->type_def()->scalar_kind() === value_kind::string => 'string',
				vector_storage_kind::of($type) === vector_storage_kind::integers => 'vector',
				($box = self::box_kind($type)) !== null => $box->value,
				($owner = Lowered_Declarations::retained_owner($type)) !== null => $owner->value,
				self::callback_snapshot($capture->type_def()) => self::native_value_name($capture->type_def()),
				default => Scalar_Lowering::unsupported($capture),
			};
		}
		// Retain the immutable operation tables needed by a projected owner, never caller destinations.
		$views = [];
		if ($owners) foreach ($this->body_projections as $name_in => $projection) {
			if (!isset($owners[$projection->slot]) || $projection->destination !== null || $projection->table_input()
				|| in_array($name_in, $descriptors, true)) continue;
			$view = 'view_' . count($views);
			$views[$view] = $name_in;
			$fields[$view] = 'i64';
		}
		$env = $this->function->layouts[$name . '_env'] = new lowered_layout($name . '_env', $fields, sequence_elements: $sequence_elements, owned_member: (bool)$records, element_captures: $element_captures);
		$entry = new scalar_signature($name, [...$contract->inputs, 'place'], $contract->return_origin, $contract->void, $contract->parameter_types + [count($contract->inputs) => $env->name], $contract->output, owner_payloads: $contract->owner_payloads, owner_result_payload: $contract->owner_result_payload, native_headers: $contract->native_headers, record_result: $contract->record_result, native_result_storage: $contract->native_result_storage,
			synchronous_named_callable: $runtime_body);
		$worker = new self($this->signatures, $this->declarations, requirements: $runtime_body ? $this->requirements : null);
		foreach ($e->captures as $i => $capture) {
			if (!isset($descriptors['capture_' . $i])) continue;
			if ($capture->owner_slots) {
				$worker->lexical_storage = $this->function->signature->shared?->record ?? $this->lexical_storage;
				$worker->binders = $this->binders;
				$worker->body_projections['descriptor_' . $i] = $this->body_projections[$descriptors['capture_' . $i]];
				continue;
			}
			$binder = $capture->provider;
			$worker->binders[$binder->slot] = $binder->parameter;
			$worker->body_projections['descriptor_' . $i] = $binder->projection(generic_projection::element);
		}
		foreach ($views as $view => $name_in) $worker->body_projections[$view] = $this->body_projections[$name_in];
		$this->function->closures[] = $worker->closure_body($e, $entry, $env, $header);
		$this->function->signatures[$name] = $entry;
		$managed = $env->needs_owner_initialization();
		if ($managed) {
			$this->register_owned_layout($env);
			$tmp = $this->function->place('shared');
			$this->function->instructions[] = new lowered_owner_write($tmp, owner_opcode::allocate, null, null, true, default_layout: $env, capture_descriptors: array_intersect_key($descriptors, $element_captures));
			$this->guard_owner_slot($tmp);
			$payload = $this->function->require_owner($tmp, $env);
		} else $payload = $this->function->place($env->name);
		foreach ($views as $view => $name_in) {
			$this->function->instructions[] = new lowered_capture_descriptor($this->function->field($payload, $view), $name_in, false);
		}
		foreach ($e->captures as $i => $capture) {
			$field = $this->function->field($payload, 'capture_' . $i);
			if (isset($descriptors['capture_' . $i])) {
				$descriptor = $descriptors['capture_' . $i];
				$source = $lexical === null ? $this->reference($capture->initializer) : $lexical->captures[$i];
				if (!$source instanceof scalar_place) Scalar_Lowering::unsupported($capture);
				$word = $capture->provider?->integer() ?? false;
				if ($word) $this->function->store($field, 0);
				$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::acquire, $field, $source, $descriptor, word: $word);
				$this->function->instructions[] = new lowered_capture_descriptor($this->function->field($payload, 'descriptor_' . $i), $descriptor, false);
			} elseif ($lexical !== null) {
				$this->copy_lexical_capture($capture, $field, $lexical->captures[$i], isset($records[$i]), $sequence_elements['capture_' . $i] ?? null);
			} elseif (isset($records[$i])) $this->initialize_record_value($field, $capture->initializer);
			elseif (Lowered_Declarations::retained_owner($capture->type_def()) !== null) $this->write_owner($field, $capture->initializer, false);
			elseif ($field->type === 'string') $this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $field, $this->string_operand($capture->initializer));
			elseif ($field->type === 'vector') $this->function->define(scalar_opcode::collection_assign, [$field, $this->scalar_collection_operand($capture->initializer)]);
			elseif ($field->type === 'sequence') $this->function->instructions[] = new lowered_sequence_assignment(sequence_assignment::copy,
				$sequence_elements['capture_' . $i], $field, $this->sequence_source($capture->initializer));
			elseif (self::box_kind($capture->type_def()) !== null) $this->function->define(scalar_opcode::box_assign, [$field, $this->box_operand($capture->initializer)]);
			elseif (self::callback_snapshot($capture->type_def())) $this->write_native_value($field, $capture->type_def(), $capture->initializer, value_conversion::identity);
			else $this->function->store($field, $this->value($capture->initializer));
		}
		$this->function->instructions[] = new lowered_method_binding($this->function->field($payload, '@method_invoke'), $entry);
		$this->function->instructions[] = $managed
			? new lowered_owner_write($slot, owner_opcode::take, $tmp, null, $initialize)
			: new lowered_owner_write($slot, owner_opcode::allocate, null, null, $initialize, $payload);
	}

	/** Copy only the prepared snapshot into the ordinary owned environment. */
	private function copy_lexical_capture(ast_closure_capture $capture, scalar_place $field, int|string|scalar_place $source, bool $record, ?string $element): void
	{
		if ($field->type === 'i64') {
			$this->function->store($field, $source instanceof scalar_place ? $this->function->load($source) : $source);
			return;
		}
		if (!$source instanceof scalar_place || $source->type !== $field->type) Scalar_Lowering::unsupported($capture);
		if ($record) {
			$this->copy_record($field, $source);
			return;
		}
		if ($field->type === 'vector' || self::callback_snapshot($capture->type_def())) {
			$this->function->define($field->type === 'vector' ? scalar_opcode::collection_assign : scalar_opcode::error_assign, [$field, $source]);
			return;
		}
		$this->function->instructions[] = match ($field->type) {
			'string' => new lowered_string_transfer(string_transfer::replace, $field, $source),
			'shared', 'weak' => new lowered_owner_write($field, owner_opcode::retain, $source, null, false),
			'sequence' => new lowered_sequence_assignment(sequence_assignment::copy, $element, $field, $source),
			default => Scalar_Lowering::unsupported($capture),
		};
	}

	/** Keep the originally selected environment live while evaluating arguments and invoking user code. */
	private function invoke_owned(ast_call_expression $site, ast_local_binding|ast_expression $binding, ?scalar_place $destination): string|scalar_place
	{
		$type = $binding->type_def()->signature;
		$scan = $site->parent instanceof ast_call_expression ? $site->parent->runtime_binding() : null;
		$collection_callback = ($scan instanceof prepared_collection_scan || $scan instanceof prepared_boxed_collection_transform)
			&& $scan->callback === $binding;
		if ($this->requirements?->provides(Lowered_Callables::SYNCHRONOUS_NAMED)) {
			if ($collection_callback || $this->owned_boolean_query($type) || $this->owned_weak_predicate($type)
				|| Lowered_Callables::synchronous_unique_reference($type)
				|| Lowered_Callables::synchronous_scalar_comparator($type)
				|| Lowered_Callables::synchronous_scalar_pair_editor($type)
				|| Lowered_Callables::synchronous_named($type, collections: true, owned: true,
				scoped_regex: $site->root()->type_availability->allows_scoped_regex_callback($type->inputs[0] ?? null))) {
				$this->requirements->need(Lowered_Callables::SYNCHRONOUS_NAMED);
			} elseif ($this->requirements->provides(Lowered_Callables::COLLECTION_READER) && self::collection_reader_signature($type)) {
				$this->requirements->need(Lowered_Callables::COLLECTION_READER);
			} else Scalar_Lowering::unsupported($site);
		}
		$contract = Lowered_Callables::signature($type, $site, closure: true);
		if ($contract->return_origin !== null && $contract->owner_result_payload === null
			&& !Lowered_Callables::collection_reference($site->type_def())
			&& !$site->type_def()->signed_word_scalar() && $site->type_def()->scalar_kind() !== value_kind::string) Scalar_Lowering::unsupported($site);
		if ($contract->record_result && $destination === null) return $this->record_source($site);
		if ($contract->string_result() && $destination === null) return $this->string_operand($site);
		if ($contract->owner_result() && $destination === null) return $this->owner_snapshot(builtin_drop::from($contract->output), $site);
		if ($contract->return_origin === null && $destination === null && self::callback_snapshot($site->type_def())) {
			$slot = $this->opaque_slot($site->type_def());
			$this->invoke_owned($site, $binding, $slot);
			return $slot;
		}
		$result = $contract->void ? null : ($destination ?? $this->function->place($contract->return_origin !== null ? 'ref_' . $contract->output : 'i64'));
		$this->scoped(function () use ($binding, $contract, $site, $result, $destination) {
			if (!$binding instanceof ast_local_binding) $selected = $this->owner_snapshot(builtin_drop::shared, $binding);
			else {
				$source = $this->aliases[$binding->declaration_key()] ?? $this->locals[spl_object_id($binding)];
				$selected = $this->function->place('shared');
				$this->function->instructions[] = new lowered_owner_write($selected, owner_opcode::retain, $source, null, true);
				$this->guard_owner_slot($selected);
			}
			$args = $this->arguments($site, $contract, false);
			$header = $this->callable_header($contract);
			$payload = $this->function->require_owner($selected, $header, true);
			$method = $this->function->field($payload, '@method_invoke');
			$invoke = $header->slots['@method_invoke'];
			$value = $this->function->define(scalar_opcode::call, [...$args, $payload], $invoke, $destination, $method);
			if ($result !== null && $destination === null) $this->function->store($result, $value);
		});
		if ($contract->return_origin !== null) return new scalar_place($this->function->load($result), $contract->output);
		return $destination ?? ($result === null ? '' : $this->function->load($result));
	}

	/** Adapt an owned callable to a synchronous native callback. Check the selected owner on invocation. */
	private function runtime_renderer(ast_expression $argument, owned_callable_type $type, ?scalar_place $table = null): lowered_closure
	{
		$contract = Lowered_Callables::signature($type->signature, $argument, closure: true);
		$simple_input = $contract->parameter_types === [] || in_array($contract->parameter_types, [['string'], ['mixed'], ['dynamic']], true);
		$word = $contract->output === 'i64' && !$contract->void && $contract->return_origin === null && $simple_input;
		$row = $type->signature->inputs[0] ?? null;
		$record = $contract->string_result() && $contract->inputs === ['snapshot'] && Lowered_Declarations::collection_record($row);
		if (!$record && ($contract->inputs !== ['value'] || !($word || ($contract->boxed_result() && $simple_input) || ($contract->string_result() && ($simple_input || Lowered_Callables::capture_row($contract->parameter_types[0] ?? null)))))) Scalar_Lowering::unsupported($argument);
		$selected = $table ?? $this->owner_snapshot(builtin_drop::shared, $argument);
		$header = $this->callable_header($contract);
		$name = 'Q_renderer_' . bin2hex($this->function->signature->name) . '_' . count($this->function->closures);
		$entry = new scalar_signature($name, [$record ? 'snapshot' : 'value', 'place'], null, false, $contract->parameter_types + [1 => 'shared'], $contract->output);
		$worker = new self($this->signatures, $this->declarations);
		$fn = $worker->function = new scalar_function($entry);
		$fn->layouts[$header->name] = $header;
		if ($record) $this->declarations->layout($row, $fn, true);
		$worker->begin_flow();
		$worker->scoped(function () use ($fn, $header, $contract, $word) {
			$payload = $fn->require_owner(new scalar_place('p1', 'shared'), $header, true);
			$method = $fn->field($payload, '@method_invoke');
			$arg = isset($contract->parameter_types[0]) ? new scalar_place('p0', $contract->parameter_types[0]) : 'p0';
			if ($word) {
				$fn->return_value = $fn->define(scalar_opcode::call, [$arg, $payload], $header->slots['@method_invoke'], null, $method);
				$fn->return_kind = scalar_return::integer;
				return;
			}
			if ($contract->boxed_result()) {
				$result = $fn->place($contract->output);
				$fn->define(scalar_opcode::box_null, [$result]);
				$fn->instructions[] = new lowered_cleanup_local(builtin_drop::from($contract->output), $result);
				$fn->define(scalar_opcode::call, [$arg, $payload], $header->slots['@method_invoke'], $result, $method);
				$fn->return_value = $result;
				$fn->return_kind = scalar_return::result;
				return;
			}
			$result = $fn->place('string');
			$fn->instructions[] = new lowered_string_result($result);
			$fn->define(scalar_opcode::call, [$arg, $payload], $header->slots['@method_invoke'], $result, $method);
			$fn->instructions[] = lowered_cleanup_local::owned_storage($result);
			$fn->return_value = $result;
			$fn->return_kind = scalar_return::string;
		});
		$fn->return_kind = scalar_return::unreachable;
		$fn->instructions = (new Cleanup_Planner())->body($fn->instructions);
		$this->function->closures[] = $fn;
		$this->function->signatures[$name] = $entry;
		return new lowered_closure($entry, $contract, [$selected]);
	}

	/** Ordinary operations and the cleanup planner are shared with named bodies. */
	private function closure_body(ast_lambda_expression $e, scalar_signature $entry, ?lowered_layout $env = null, ?lowered_layout $header = null): scalar_function
	{
		$payload = $env ? new scalar_place('p' . count($e->parameters), $env->name) : null;
		$this->function = new scalar_function($entry, $this->body_projections, $this->lexical_storage, $payload);
		if ($this->receiver) $this->declarations->use_layout($this->receiver->type, $this->function);
		$result_type = $e->type_def()->signature->result;
		if ($entry->output === 'element') $this->lexical_result = $result_type;
		if (lowered_layout::carrier_layout_name($entry->output)) $this->carrier_layout($entry->output);
		if ($entry->return_origin === null && Lowered_Declarations::word_value($result_type)) $this->word_result = $result_type;
		if ($entry->indirect_result() && self::callback_snapshot($result_type)) $this->native_return_storage = $result_type;
		if ($entry->return_origin === null && $result_type instanceof record_type_definition) {
			$layout = $this->declarations->layout($result_type, $this->function, $entry->record_result);
			if (!$entry->record_result && !$layout->scalar_fields_only($this->function->layouts)) Scalar_Lowering::unsupported($e);
		}
		$this->begin_flow();
		if ($env !== null) {
			$this->function->layouts[$header->name] = $header;
			foreach ($e->captures as $capture) {
				$type = $capture->type_def();
				if (!$capture->owner_slots && $type instanceof record_type_definition) $this->declarations->layout($type, $this->function, true);
			}
			$this->function->layouts[$env->name] = $env;
			foreach ($e->captures as $i => $capture) {
				$this->locals[spl_object_id($capture)] = $this->function->field($payload, 'capture_' . $i);
				if ($capture->owner_slots) {
					$this->field_places[spl_object_id($capture)] = $this->owner_fields($capture->type_def(), $this->locals[spl_object_id($capture)]);
				}
			}
		}
		$extra = 0;
		foreach (($env === null ? [...$e->parameters, ...$e->captures] : $e->parameters) as $i => $binding) {
			if ($binding instanceof ast_closure_capture && $binding->row_slots) {
				$extra += count($binding->row_slots) - 1;
				continue;
			}
			$i += $extra;
			if ($binding instanceof ast_closure_capture && $binding->owner_slots) {
				$slot = $this->locals[spl_object_id($binding)] = new scalar_place("p$i", 'element');
				$this->field_places[spl_object_id($binding)] = $this->owner_fields($binding->type_def(), $slot);
			} elseif ($i === $entry->variadic && $entry->inputs[$i] === 'pack') {
				$this->locals[spl_object_id($binding)] = "p$i";
			} elseif (lowered_layout::direct_carrier($kind = $entry->parameter_types[$i] ?? '')) {
				if ($entry->inputs[$i] === 'snapshot') $this->locals[spl_object_id($binding)] = new scalar_place("p$i", $kind);
				else {
					$this->carrier_layout($kind);
					$this->locals[spl_object_id($binding)] = $this->function->place($kind);
					$this->initialize($binding, "p$i");
				}
			} elseif ($binding->type_def() instanceof record_type_definition && ($entry->inputs[$i] !== 'value' || $binding instanceof ast_closure_capture)) {
				$layout = $this->declarations->layout($binding->type_def(), $this->function, true);
				$this->locals[spl_object_id($binding)] = new scalar_place("p$i", $layout->name);
			} elseif ($binding->type_def() instanceof record_type_definition && $entry->inputs[$i] === 'value') {
				$layout = $this->declarations->layout($binding->type_def(), $this->function);
				if (!$layout->scalar_fields_only($this->function->layouts)) Scalar_Lowering::unsupported($binding);
				$place = $this->locals[spl_object_id($binding)] = $this->function->place($layout->name);
				$this->function->store($place, "p$i");
			} elseif ((in_array($entry->parameter_types[$i] ?? null, ['shared', 'weak', 'unique', 'string', 'vector'], true) || Lowered_Callables::capture_row($entry->parameter_types[$i] ?? null)
				|| self::callback_snapshot($binding->type_def()))) $this->locals[spl_object_id($binding)] = new scalar_place("p$i", $entry->parameter_types[$i]);
			elseif (($entry->parameter_types[$i] ?? null) === 'segment') $this->locals[spl_object_id($binding)] = new scalar_place("p$i", 'segment');
			elseif ($entry->inputs[$i] === 'value') $this->initialize($binding, "p$i");
			else $this->locals[spl_object_id($binding)] = new scalar_place("p$i", $entry->parameter_types[$i] ?? 'i64');
		}
		$pack = $entry->variadic === null ? null : $e->parameters[$entry->variadic];
		$mutable_pack = $pack !== null && $entry->inputs[$entry->variadic] === 'pack' && !$pack->is_readonly_pack();
		$block = $e->body instanceof ast_block;
		if ($block || $mutable_pack) {
			$this->scoped(function () use ($e, $entry, $result_type, $pack, $mutable_pack, $block) {
				if ($mutable_pack) $this->copy_mutable_pack($pack, $entry->variadic);
				if ($block) $this->block_statements($e->body);
				else $this->closure_expression($e, $entry, $result_type);
			});
			$this->function->return_kind = $block && $entry->void ? scalar_return::absent : scalar_return::unreachable;
		} else $this->closure_expression($e, $entry, $result_type);
		if ($this->next_guard > 0) (new Cleanup_Planner())->finish($this->function);
		return $this->function;
	}

	/** Lower an arrow result through the active capture and pack lifetimes. */
	private function closure_expression(ast_lambda_expression $e, scalar_signature $entry, type_definition $result_type): void
	{
		if ($entry->output === 'element') {
			$this->scoped(function () use ($e, $result_type) {
				$this->element_construct(new scalar_place('out', 'element'), $e->body, $result_type);
				$this->function->return_kind = scalar_return::absent;
			});
			$this->function->return_kind = scalar_return::unreachable;
		} elseif (lowered_layout::direct_carrier($entry->output)) {
			$this->scoped(fn() => $this->return_direct_carrier($entry->output, $e->body, $e->conversion));
			$this->function->return_kind = scalar_return::unreachable;
		} elseif ($entry->record_result) {
			$this->scoped(function () use ($e, $entry) {
				$this->initialize_record_value(new scalar_place('result', $entry->output), $e->body);
				$this->function->return_kind = scalar_return::absent;
			});
			$this->function->return_kind = scalar_return::unreachable;
		} elseif ($entry->owner_result()) {
			$this->scoped(function () use ($e, $entry) {
				$this->function->return_value = $this->owner_snapshot(builtin_drop::from($entry->output), $e->body, $e->conversion);
				$this->function->return_kind = scalar_return::owner;
			});
			$this->function->return_kind = scalar_return::unreachable;
		} elseif ($this->native_return_storage !== null) {
			$this->scoped(function () use ($e, $result_type) {
				$slot = $this->opaque_slot($result_type);
				$this->write_native_value($slot, $result_type, $e->body, $e->conversion);
				$this->function->return_value = $slot;
				$this->function->return_kind = scalar_return::result;
			});
			$this->function->return_kind = scalar_return::unreachable;
		} elseif ($entry->boxed_result()) {
			$this->scoped(function () use ($e, $result_type) {
				$this->function->return_value = $e->conversion === value_conversion::identity
					? $this->box_operand($e->body) : $this->boxed_input($result_type, $e->body, $e->conversion);
				$this->function->return_kind = scalar_return::result;
			});
			$this->function->return_kind = scalar_return::unreachable;
		} elseif ($entry->string_result()) {
			if ($e->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($e);
			$this->scoped(function () use ($e) {
				$this->function->return_value = $this->string_operand($e->body);
				$this->function->return_kind = scalar_return::string;
			});
			$this->function->return_kind = scalar_return::unreachable;
		} else {
			if ($this->word_result !== null) $this->function->return_value = $this->word_operand($this->word_result, $e->body, $e->conversion);
			elseif ($e->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($e);
			else $this->function->return_value = $entry->return_origin !== null ? $this->reference($e->body) : $this->value($e->body);
			$this->function->return_kind = $entry->return_origin !== null ? scalar_return::reference : scalar_return::integer;
		}
	}
}
