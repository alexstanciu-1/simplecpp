<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Capture each argument at its written position and bind completed values to physical parameter slots.
 * Stage 3: preserve the original slot lifetime when combining concrete and projected inputs.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::LIFETIME)]
#[MigrationPending('M09')]
trait Lowering_Arguments
{
	/**
	 * Move staged values into independent parameter slots, preserving each moved-from object's lifetime.
	 * @param array<int,array{record_type_definition,scalar_place}> $staged_records
	 * @param array<int,scalar_place|string|int> $args
	 * Stage 3: complete each staged record before transferring it to either calling convention.
	 */
	#[Migrated('M09')]
	#[Action('stage_arguments')]
	#[Consumes(Contract::SEMANTIC_CALL)]
	#[Produces(Contract::PHYSICAL_CALL)]
	private function move_staged_arguments(
		array &$staged_records /** array<uint32,array{record_type_definition,scalar_place}> */,
		array &$args /** array<uint32,scalar_place|string|int> */
	): void
	{
		foreach ($staged_records as $slot => [$type, $staged]) {
			$args[$slot] = $this->record_slot($type);
			$this->copy_record($args[$slot], $staged, physical_operation::acquire, move_strings: true);
			$this->complete_record($type, $args[$slot]);
		}
		$staged_records = [];
	}

	/**
	 * Finish independent copies before the final trivial operand when its evaluation is observable.
	 * @param array[] $staged Pending record snapshots by source slot.
	 * @param array $ordered Captured values by formal position.
	 */
	private function stage_before_operand(array &$staged /** array<uint32,array{record_type_definition,scalar_place}> */,
		array &$ordered /** array<int|string,scalar_place|array|string|int> */, int $index /** uint32 */,
		?int $last_effect /** uint32 */, ast_expression $operand): void
	{
		if ($staged && $index === $last_effect && $operand->type_def()->cpp_trivial_value()) {
			$this->move_staged_arguments($staged, $ordered);
		}
	}

	/**
	 * Retain a by-value record until the final ordered operand has completed.
	 * @param array[] $staged Pending record snapshots by source slot.
	 */
	private function capture_ordinary_input(array &$staged /** array<uint32,array{record_type_definition,scalar_place}> */,
		int $index /** uint32 */, type_definition $type, passing_mode $mode, ast_expression $operand,
		int $conversion /** uint16 */, ?int $last_effect /** uint32 */, type_definition $formal): scalar_place
	{
		$place = $this->ordinary_input_place($type, $mode, $operand, $conversion);
		if ($formal instanceof symbolic_nullable_type && isset(lowered_layout::NARROW_NULLABLE_PAYLOADS[$place->type])) {
			$this->carrier_layout('ir_nullable_int64');
			$wide = $this->function->place('ir_nullable_int64');
			$this->copy_integer_optional($wide, $place);
			return $wide;
		}
		return $mode === passing_mode::value ? $this->stage_input($staged, $index, $type, $place, $last_effect) : $place;
	}

	/**
	 * Keep completed snapshots live through later effects. A borrowed argument never enters this list.
	 * @param array<int,array{record_type_definition,scalar_place}> $staged
	 */
	private function stage_input(array &$staged /** array<uint32,array{record_type_definition,scalar_place}> */,
		int $index /** uint32 */, type_definition $type, scalar_place $place, ?int $last_effect /** uint32 */): scalar_place
	{
		if ($last_effect !== null && $this->observable_staging_copy($type)) {
			$staged[$index] = [$type, $place];
		}
		return $place;
	}

	/**
	 * Preserve the prepared address through later arguments and the call.
	 * Scoped projections retain their owner. Narrow and symbolic words keep their descriptor paths.
	 */
	private function borrowed_input(ast_expression $operand, ?passing_mode $mode, int $conversion /** uint16 */): ?scalar_place
	{
		if ($mode === passing_mode::value) {
			return null;
		}
		if (($operand->access === expression_access::scoped_element)
			|| (($operand instanceof ast_field_expression) && $operand->call_borrow)) {
			return $this->assignable_place($operand, retain_shared: true);
		}
		if (($mode === null) || ($conversion !== value_conversion::identity)
			|| !$operand->access->can_borrow($mode === passing_mode::readonly_reference)) {
			return null;
		}
		return $operand->type_def()->signed_word_scalar() ? $this->reference($operand) : null;
	}

	/** A by-value nullable input owns a snapshot. Both reference modes observe the original storage. */
	private function nullable_input(nullable_record_type_definition $type, ast_expression $operand,
		int $conversion /** uint16 */, bool $copy): scalar_place
	{
		return $copy ? $this->optional_record_argument($type, $operand, $conversion)
			: $this->optional_record_operand($operand)->storage;
	}

	/** Select an imported alias or callback before later effects. Null leaves ordinary delivery to the caller. */
	private function library_input(ast_call_expression $site, library_function $target, scalar_signature $signature,
		int $slot /** uint32 */, type_definition $parameter_type, ast_expression $operand, int $conversion /** uint16 */,
		int $written /** uint32 */, bool $last): scalar_place|int|string|null /** scalar_place|int64|string|null */
	{
		if ($parameter_type instanceof inline_box_type_definition) {
			return $signature->inputs[$slot] === 'snapshot'
				? $this->boxed_input($parameter_type, $operand, $conversion) : $this->reference($operand);
		}
		// Scoped references select their original slot before any later argument can rebind its owner.
		if ($parameter_type instanceof native_snapshot_value && $signature->reference_input($slot)) {
			return $this->collection_place($operand);
		}
		if ($parameter_type instanceof owned_callable_type) {
			// The importer only admits the regex callable type for its verified archive slot.
			if ($operand instanceof ast_name_expression && ($lexical_type = $operand->type_def()) instanceof lexical_callable_source) {
				$regex = $site->library_alias ? Library_Regex_Callback::slot('runtime-regex', $target->name(), $slot, true) : null;
				$lexical_binding = $operand->local_binding();
				if ($regex === null || Library_Regex_Callback::signature_identity($lexical_type->invocation_signature()) !== $regex
					|| !$lexical_binding instanceof ast_local_declaration || !($initializer = $lexical_type->saved_initializer($lexical_binding))
					|| ($initializer->type_def()->has_capture && !$initializer->regex_capture_snapshot)) Scalar_Lowering::unsupported($operand);
			}
			return $this->owner_snapshot(builtin_drop::shared, $operand, $conversion);
		}
		if (isset($signature->callbacks[$slot])) {
			return $this->callback_operand($operand, $signature->callbacks[$slot]);
		}
		if (!$site->library_alias || $signature->inputs[$slot] === 'place' || $parameter_type instanceof carrier_type_definition)
			return null;

		// Flavor aliases pass values to a synchronous reader. Preserve each value before later effects.
		$stable = $last || self::reader_borrow($site, $written);
		if ($parameter_type instanceof record_type_definition) {
			if ($conversion & value_conversion::EXTRACT) {
				$owner = $this->checked_record_payload($operand);
				return $stable ? $owner : $this->stage_record($owner);
			}
			return $stable ? $this->record_source($operand) : $this->snapshot_record($parameter_type, $operand);
		}
		if (($signature->parameter_types[$slot] ?? '') === 'string') return $this->reader_string($operand, $conversion, $stable);
		return $this->word_operand($parameter_type, $operand, $conversion);
	}

	/** Capture descriptor-backed arguments. A fixed input falls through to the ordinary representation. */
	private function generic_input(generic_call_binding $target, scalar_signature $signature, int $slot /** uint32 */,
		ast_expression $operand, int $conversion /** uint16 */, bool $single): ?scalar_place
	{
		// A specialized word call receives ordinary values in the prepared formal order.
		if ($target->adapter) return null;
		$input = $target->parameter_type($slot);
		if ($this->requirements?->provides('composed-elements') && $signature->shared !== null
			&& !$target->receiver && !$signature->forwarded && $signature->inputs[$slot] === 'value'
			&& !isset($signature->shared->writes[$slot]) && $conversion === value_conversion::identity
			&& $input instanceof record_type_definition && Lowered_Declarations::nested_drop_value($input)) {
			// Acquire the parameter through the same range callback that retires a completed prefix.
			$from = $this->record_source($operand);
			$copy = $this->function->place($from->type);
			$descriptor = new lowered_descriptor(descriptor_role::element, $copy->type);
			$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::acquire, $copy, $from, $descriptor);
			$this->guard_element($copy, $descriptor);
			return $copy;
		}
		if ($input instanceof callback_type_definition) {
			return $this->callback_operand($operand, bound_shared: isset($signature->adapters[$slot]));
		}
		if ($signature->forwarded && $this->function->signature->shared->whole && $signature->shared->inputs[$slot] !== -1) {
			return $signature->inputs[$slot] === 'view' ? $this->reference($operand) : $this->element_acquire($operand);
		}
		if ($signature->forwarded && generic_call_binding::collection($input)) {
			return $this->reference($operand);
		}
		if ($signature->forwarded && $signature->shared->collection === generic_collection_projection::table
			&& $input === $target->parameter_type(0)->key_type && $signature->inputs[$slot] === 'value') {
			return $this->element_acquire($operand, 'd1');
		}
		if ($input instanceof generic_parameter_type) {
			// A callee that writes an Integer parameter takes its own private copy.
			if ($this->integer_element($input)
				&& !$this->function->signature->shared->record && !$this->function->signature->shared->whole
				&& $single && !$signature->shared->destinations) {
				$operand = self::moved_source($operand) ?? $operand;
			}
			return $operand instanceof ast_name_expression && ($signature->inputs[$slot] === 'view' || ($this->integer_element($input) && !$signature->shared->destinations))
				? $this->reference($operand) : $this->element_acquire($operand);
		}
		// This is the committed generic argument after callback and open-binder delivery.
		// Only a directly bound slot can require its own address or by-value snapshot.
		$plan = $target->shared_plan;
		$collection = generic_call_binding::collection($input);
		$bound_input = !$target->receiver && $plan && !$plan->record && (!$plan->whole || !$plan->shapes)
			&& ($plan->inputs[$slot] ?? -1) >= 0 && !$collection && $input->scalar_kind() !== value_kind::string;
		if ($bound_input && $signature->inputs[$slot] === 'view') {
			$optional = Element_Provider::nullable_reserved_element($input) || Element_Provider::nullable_inline_element($input);
			return $optional ? $this->optional_record_operand($operand)->storage : $this->reference($operand);
		}
		if ($signature->inputs[$slot] === 'value' && $input instanceof hash_type_definition && ($table = self::table_drop($input))) {
			return $this->hash_snapshot($input, $table, $operand);
		}
		if (($bound_input && $input instanceof native_snapshot_value) || ($signature->inputs[$slot] === 'value' && self::collection_slot($input) !== null)) {
			return $this->native_snapshot($input, $operand, $conversion);
		}
		if ($bound_input || $collection) {
			return $signature->inputs[$slot] === 'value'
				? $this->physical_input($input, $operand, $conversion) : $this->collection_place($operand);
		}
		return null;
	}

	/** Match the projected collection owner to its reserved or split transport and keep cleanup with that storage. */
	private function projected_value_input(?record_type_definition $owner, type_definition $parameter_type,
		ast_expression $operand, int $conversion /** uint16 */): scalar_place
	{
		if (Lowered_Declarations::collection_record($owner) && $parameter_type instanceof nullable_record_type_definition) {
			$layout = $this->optional_record_layout($parameter_type, $operand);
			if ($layout->reserved_owner !== null) {
				// The backing encodes absence. Arm cleanup before acquiring the argument.
				$optional = $this->new_optional_record($layout);
				$this->initialize_optional_record($optional, $operand, $conversion);
				return $optional->storage;
			} else {
				// Private split transport owns member resources without arming payload retirement.
				$storage = $this->record_layout_slot($layout);
				$this->function->store($this->function->field($storage, 'present'), 0);
				$this->initialize_optional_record($storage, $operand, $conversion);
				return $storage;
			}
		} elseif ($parameter_type instanceof record_type_definition && $owner && isset(Collection_Roles::of($owner)['List'])
			&& ($parameter_type->storage_facts() & Value_Storage::AUTHORED_DROP_MASK)) {
			return $this->snapshot_record($parameter_type, $operand);
		} else return $this->physical_input($parameter_type, $operand, $conversion);
	}

	/** Borrow a declared collection or prepare its independent value. Null leaves other representations untouched. */
	private function declared_input(type_definition $input, passing_mode $mode, string $type,
		ast_expression $operand, int $conversion /** uint16 */): ?scalar_place
	{
		$copy = $mode === passing_mode::value;
		if (isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$type])) {
			if (!$copy) return $this->collection_place($operand);
			$slot = $this->native_value_slot($type);
			$this->function->define(scalar_opcode::error_assign, [$slot, $this->optional_operand($operand, $type, $conversion)]);
			return $slot;
		}
		if (vector_storage_kind::tryFrom($type)?->native_slot() || self::published_text_collection($input)
			|| $input instanceof native_snapshot_value || self::native_scalar_result($input)) {
			return $copy ? $this->native_snapshot($input, $operand, $conversion) : $this->collection_place($operand);
		}
		if (in_array($type, lowered_layout::APPLICATION_HASH_MEMBERS, true)) {
			if (!$copy) return $this->collection_place($operand);
			$slot = $this->function->place($type);
			$this->initialize_hash($slot, builtin_drop::from($type), $operand);
			return $slot;
		}
		if ($type === 'sequence') return $copy ? $this->owned_sequence_value($input, $operand) : $this->reference($operand);
		if (($kind = self::record_hash($input)) !== null)
			return $copy ? $this->hash_snapshot($input, $kind, $operand) : $this->reference($operand);
		if (($hash = self::word_hash_storage($input)) !== null)
			return $copy ? $this->hash_snapshot($input, $hash, $operand) : $this->collection_place($operand);
		if ($input instanceof boxed_type_definition)
			return $copy ? $this->boxed_input($input, $operand, $conversion) : $this->reference($operand);
		return null;
	}

	/** Deliver a converted carrier at the written position. Other inputs have no carrier action. */
	private function carrier_input(scalar_signature $signature, int $slot /** uint32 */, ?type_definition $parameter_type,
		ast_expression $operand, int $conversion /** uint16 */, ?library_function $alias, bool $single): scalar_place|int|string|null /** scalar_place|int64|string|null */
	{
		$type = $signature->parameter_types[$slot] ?? '';
		if ($conversion === value_conversion::boxed_nullable_argument && lowered_carrier_descriptor::boxed_argument($type)
			&& $parameter_type instanceof carrier_type_definition
			&& ($boxed = $operand->type_def()) instanceof inline_box_type_definition) {
			if ($type === 'nullable_string') return $this->boxed_nullable_text_argument($operand, $boxed);
			else {
				$out = $this->boxed_nullable_word_argument($operand, $boxed, $parameter_type->payload_type, $type);
				return $signature->inputs[$slot] === 'view' ? $out : $this->function->load($out);
			}
		}
		if ($conversion === value_conversion::boxed_nullable_argument && lowered_carrier_descriptor::boxed_argument($type)) {
			$recipe = $parameter_type->cpp_conversion_adapter($conversion, $operand->type_def()) ?? Scalar_Lowering::unsupported($operand);
			$box = $this->box_operand($operand);
			if ($type === 'nullable_string') $out = $this->native_value_slot($type);
			else {
				$this->carrier_layout($type);
				$out = $this->function->place($type);
			}
			$this->numeric_recipe($recipe, [new lowered_runtime_argument($box->type, $box)], $out);
			return $type === 'nullable_string' || $signature->inputs[$slot] === 'view' ? $out : $this->function->load($out);
		}
		if ($alias && $parameter_type instanceof carrier_type_definition) {
			// A single exact readonly operand has no later argument effects. Borrow its existing carrier or the one expression temporary.
			$storage = carrier_storage::of($parameter_type);
			if ($single && $alias->is_const_reference($slot) && $conversion === value_conversion::identity
				&& $operand->type_def() === $parameter_type && ($storage === carrier_storage::nullable_text || $storage === carrier_storage::split)) {
				return $this->evaluate_carrier($operand, $storage)->place();
			}
			// Builtin inputs are values. Materialize the converted value before later argument effects.
			$out = $type === 'nullable_string' ? $this->native_value_slot($type) : $this->function->place($type);
			$this->write_direct_carrier($out, $operand, $conversion);
			return $out;
		}
		if ($type === 'nullable_string' || (($signature->inputs[$slot] ?? null) === 'value' && lowered_layout::carrier_layout_name($type))) {
			return in_array($signature->inputs[$slot], ['snapshot', 'value'], true)
				? $this->carrier_snapshot($type, $operand, $conversion) : $this->reference($operand);
		}
		return null;
	}

	/**
	 * Fill omitted defaults in formal order after every explicit input has been captured.
	 * @param array<int,scalar_place|string|int> $args
	 * @return list<scalar_place|string|int>
	 */
	private function order_arguments(ast_invocation_expression $site, scalar_signature $signature, bool $has_receiver,
		array $args /** array<uint32,scalar_place|string|int64> */, callable_signature|ast_lambda_expression|null $default_source): array /** list<scalar_place|string|int64> */
	{
		$ordered = [];
		$count = count($signature->inputs) - (int)$has_receiver - (int)($has_receiver && $signature->receiver_control_input());
		for ($i = 0; $i < $count; ++$i) {
			if (isset($args[$i])) {
				$actual = $args[$i];
				// Concrete reference parameters access the original address. A wider load or store
				// would reach adjacent storage. Shared bodies already select their own descriptor.
				if ($actual instanceof scalar_place && !$signature->shared && !$signature->projected
					&& $signature->reference_input($i)
					&& in_array($actual->type, ['bool', ...lowered_layout::NARROW_WORDS], true)
					&& ($signature->parameter_types[$i] ?? 'i64') === 'i64') {
					throw new diagnostic($site->source(), $site->byte_start(), "Unavailable reference storage conversion from $actual->type to i64");
				}
				$ordered[] = $actual;
			} elseif ($default_source instanceof ast_lambda_expression && isset($default_source->entry_providers[$i])) {
				$parameter = $default_source->parameters[$i];
				$ordered[] = $this->element_acquire($parameter->effective_default(), target: $parameter->type_def());
			} elseif ($signature->projected?->shared->record && $default_source instanceof ast_function_declaration) {
				$ordered[] = $this->projected_default($default_source->parameters[$i], $signature->projected->shared->record, $i);
			} elseif (($default_source instanceof ast_function_declaration || $default_source instanceof ast_lambda_expression)
				&& ($default = ($parameter = $default_source->parameters[$i])->effective_default()) instanceof ast_new_expression) {
				$ordered[] = $this->shared_argument($default, $parameter->default_conversion());
			} else {
				if (!array_key_exists($i, $signature->defaults)) Scalar_Lowering::unsupported($site);
				$parameter = $default_source instanceof ast_function_declaration ? $default_source->parameters[$i] : null;
				$kind = $signature->parameter_types[$i] ?? '';
				$empty = $signature->defaults[$i] === null;
				if ($empty && (($kind === 'nullable_string' && carrier_storage::reserved_layout($kind) !== null)
					|| isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$kind]))) {
					$ordered[] = $this->native_value_slot($kind);
				} elseif ($empty && $parameter && (self::native_nullable_handle_signature($type = $parameter->type_def())
					|| self::nullable_native_vector($type) || self::nullable_hash($type) || $type instanceof type_nullable_string)) {
					$ordered[] = $this->opaque_slot($type);
				} else $ordered[] = $this->default_operand($signature, $i, $parameter);
			}
		}
		return $ordered;
	}

	/** Materialize a native snapshot or lend its original address. Null leaves scalar delivery to the caller. */
	private function native_input(scalar_signature $signature, int $slot /** uint32 */, ?type_definition $parameter_type,
		ast_expression $operand, int $conversion /** uint16 */, ?library_function $alias, bool $single,
		?callback_type_definition $callback, bool $declared): scalar_place|int|string|null /** scalar_place|int64|string|null */
	{
		$type = $signature->parameter_types[$slot] ?? '';
		if (!$declared && ($signature->inputs[$slot] ?? null) === 'snapshot'
			&& ($table = self::native_integer_hash($operand->type_def())) !== null && $type === $table->value) {
			return $this->hash_snapshot($operand->type_def(), $table, $operand);
		}
		if ($type === 'vector' && ($signature->inputs[$slot] ?? null) === 'snapshot') {
			$vector = $this->function->place('vector');
			$this->initialize_vector($vector, $operand);
			return $vector;
		}
		if ($type === 'vector_string' && ($conversion === value_conversion::identity
			|| ($signature->inputs[$slot] === 'snapshot' && self::native_extract($operand->value_type(), $operand, $conversion) && vector_storage_kind::of($operand->value_type()) === vector_storage_kind::strings))) {
			return $signature->inputs[$slot] === 'snapshot' || $signature->inputs[$slot] === 'value'
				? $this->string_vector_operand($operand, true) : $this->reference($operand);
		}
		$actual = $this->carrier_input($signature, $slot, $parameter_type, $operand, $conversion, $alias, $single);
		if ($actual !== null) return $actual;
		if (($callback?->inputs[$slot] ?? null) instanceof inline_box_type_definition && $conversion === value_conversion::identity
			&& $signature->inputs[$slot] === 'snapshot') {
			return $this->boxed_input($callback->inputs[$slot], $operand);
		}
		if (($signature->inputs[$slot] ?? null) === 'snapshot') {
			$native = $parameter_type;
			if ($native === null) {
				$native = $operand->type_def();
				if (!($native instanceof native_snapshot_value) || self::native_value_name($native) !== $type) Scalar_Lowering::unsupported($operand);
			}
			return $operand instanceof ast_name_expression && $conversion === value_conversion::identity
				? $this->opaque_slot($native, $this->reference($operand))
				: $this->native_snapshot($native, $operand, $conversion);
		}
		return null;
	}

	/** Apply the prepared word conversion or capture the fixed owner. Null leaves identity and pack delivery. */
	private function fixed_argument(scalar_signature $signature, int $slot /** uint32 */, ?type_definition $parameter_type,
		ast_expression $operand, int $conversion /** uint16 */, ?callable_signature $target,
		?ast_parameter_declaration $parameter, ?callback_type_definition $callback,
		?int $tail /** uint32 */, ?passing_mode $mode): scalar_place|int|string|null /** scalar_place|int64|string|null */
	{
		$type = $signature->parameter_types[$slot] ?? '';
		$required = $target instanceof generic_call_binding ? $target->parameter_type($slot) : ($parameter_type ?? ($callback->inputs[$slot] ?? null));
		$integer_input = $required === null ? null : Lowered_Declarations::integer_word_storage($required);
		if ($required !== null && $slot !== $tail && $mode === passing_mode::value && (self::word_scalar($required)
			|| ($integer_input === 'u64' && $conversion === value_conversion::identity)
			|| ($required instanceof enum_type_definition && Lowered_Declarations::integer($required))
			|| ($integer_input === 'i64' && (self::word_scalar($operand->type_def())
				|| (($conversion & value_conversion::EXTRACT) && $operand->type_def() instanceof carrier_type_definition))))) {
			return $this->word_operand($required, $operand, $conversion);
		}
		if (isset(type_registry::BOXED_STORAGE[$type]) && $conversion === value_conversion::identity) {
			return $this->boxed_input($operand->type_def(), $operand);
		}
		if ($parameter !== null && self::string_hash($parameter_type) && $signature->reference_input($slot)) {
			return $this->collection_place($operand);
		}
		if (Lowered_Callables::capture_row($type) && $conversion === value_conversion::identity) {
			$copy = $this->opaque_slot($operand->type_def());
			$this->write_native_value($copy, $operand->type_def(), $operand, $conversion);
			return $copy;
		}
		if ($type === 'exception') {
			$src = $this->error_value($operand, $type, $conversion);
			if ($signature->inputs[$slot] !== 'value') return $src;
			$copy = $this->native_value_slot($type);
			$this->function->define(scalar_opcode::error_assign, [$copy, $src]);
			return $copy;
		}
		if (isset($signature->owner_payloads[$slot]) && $signature->inputs[$slot] === 'value'
			&& ($tail === null || $slot < $tail)) {
			$kind = builtin_drop::from($type);
			if (!$this->owner_argument_conversion($kind, $signature->owner_payloads[$slot], $conversion)) Scalar_Lowering::unsupported($operand);
			return $this->owner_snapshot($kind, $operand, $conversion);
		}
		return null;
	}
}
