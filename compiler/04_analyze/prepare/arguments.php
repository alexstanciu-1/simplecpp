<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Binds written arguments and checks the conversions and borrows consumed at invocation.
 * Stage 3. Check declared and substituted inputs in the same source-order traversal.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::BORROWING, Responsibility::CONVERSIONS, Responsibility::EVALUATION)]
#[MigrationPending('M09')]
trait Preparation_Arguments
{
	/**
	 * Share arity, conversions and reference effects between functions and constructors.
	 * Stage 3. Preserve named argument order and borrow checks when binding substituted signatures.
	 * @return int[]
	 */
	#[Migrated('M09')]
	#[Action('bind_arguments')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CALL)]
	private function bind_arguments(ast_invocation_expression $call, argument_signature $function,
		?string $initializing, ?ast_expression $prepared = null, ?generic_call_binding $binding = null): array /** list<uint16> */
	{
		$supplied = count($call->arguments);
		if ($call instanceof ast_collection_call && $call->parent instanceof ast_binary_expression && $call->parent->operator->membership()) {
			$prepared = $call->parent->left;
		}
		$inputs = $binding ?? $function;
		$variadic = $function->variadic_slot();
		$unpacked = $call->unpacked ?? false;
		if ($unpacked && ($variadic === null || $supplied !== $variadic + 1)) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Unpacking requires one vector after all fixed arguments of a variadic target');
		}
		if (isset($call->named)) {
			if (!$function instanceof named_argument_signature) throw new diagnostic($call->source(), $call->byte_start(), 'Typed callback calls require positional arguments');
			// Inference has already bound the labels to locate its prepared operand.
			if ($prepared === null) $call->named->bind_slots($call, $function, $variadic);
		}
		$this->require_argument_count($call, $function, $supplied);
		$conversions = [];
		$writes = [];
		foreach ($call->arguments as $index => $argument) {
			$slot = $call->formal_slot($index);
			if ($variadic !== null && $slot >= $variadic) $slot = $variadic;
			$type = $inputs->parameter_type($slot);
			if ($slot === $variadic && !$unpacked) $type = Type_Resolution::pack_element($type);
			if ($type instanceof callback_view_type) {
				// The first binding accounts for the closure’s writes. Forwarding carries that same view.
				$local = $argument::class === ast_name_expression::class && !$argument->constant_only && $argument->name !== $initializing
					? $this->find_local($argument->name) : null;
				if ($local instanceof ast_local_declaration && $local->type_reference === null && $local->type_def() instanceof lambda_type_definition
					&& $local->initializer instanceof ast_lambda_expression && $type->signature->matches($local->type_def()->signature)) {
					$this->dependencies?->closure_call($this->enclosing_lambda ?? $this->owner, $local->initializer);
					array_push($writes, ...$local->initializer->borrowed_writes);
				} elseif (!($local instanceof ast_parameter_declaration && $local->type_def() instanceof callback_view_type)) {
					throw new diagnostic($argument->source(), $argument->byte_start(), 'A callback view requires a named local closure with the exact void() signature or a callback view parameter');
				}
				$this->expression_visits++;
				$this->name_lookups++;
				$argument->settle_local($local, unknown: true);
				$conversions[] = value_conversion::identity;
				continue;
			}
			$mode = $function->input_mode($slot);
			if ($argument !== $prepared) {
				$cooperative_argument = $argument instanceof ast_await_expression
					&& $type->signed_word_scalar() && $binding === null && $function instanceof ast_function_declaration
					&& $call instanceof ast_call_expression && $this->prepare_cooperative_argument($call, $function, $index);
				$this->prepare_argument($argument, $type, $mode, $initializing, $cooperative_argument);
			}
			// A terminal operand ends evaluation before conversion or dispatch, even with a substituted signature.
			if ($argument->completion() === return_behavior::no_continuation && $call instanceof ast_call_expression
				&& $function instanceof ast_function_declaration && !$function->has_receiver() && $call->receiver === null
				&& $variadic === null) {
				$call->stop_at_argument($index);
				$conversions[] = value_conversion::identity;
				continue;
			}
			if ($slot === 0 && $call instanceof ast_collection_call) self::prepare_collection_key($call, $argument, $type);
			if ($unpacked && $slot === $variadic && $argument->type_def() !== $type) {
				throw new diagnostic($argument->source(), $argument->byte_start(), 'Unpacked argument requires ' . $type->diagnostic_name());
			}
			if (value_delivery::of($argument, $mode) === value_delivery::borrow) {
				foreach (Semantic_Destination::leaves($argument) as $leaf) {
					if ($leaf->reference_origin() !== null) $borrows[] = $leaf;
				}
				if ($this->bind_reference($argument, $type, $writes, $mode === passing_mode::readonly_reference,
					$function instanceof ast_function_declaration ? $function : null)) $projected[] = $index;
				$conversions[] = value_conversion::identity;
			}
			else {
				$conversions[] = $this->value_argument($argument, $type);
			}
		}
		if ($variadic !== null && !$unpacked) {
			$vector = $inputs->parameter_type($variadic);
			$pack = ast_collection_expression::argument_tail($call, $variadic);
			if ($vector instanceof record_type_definition) {
				self::standard_literal($pack, $vector, null, $this->symbols, $this->owner, $this->dependencies,
					array_slice($conversions, $variadic));
			} else {
				$pack->settle_collection($vector, array_slice($conversions, $variadic));
			}
			$call->settle_pack($pack);
		}
		foreach ($projected ?? [] as $selected) {
			$proof = new Storage_Stability(storage_interval::reference, $call->arguments[$selected], $this->dependencies !== null);
			$live = ast_writable_element::projection($call->arguments[$selected]);
			if ($live !== null && (!$call instanceof ast_call_expression || $call->receiver !== null
				|| $function->parent instanceof ast_method_owner || $call->terminal_argument !== null)) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Iteration field borrowing requires a direct free function');
			}
			$shared = $live !== null;
			$owner = null;
			foreach (Semantic_Destination::leaves($call->arguments[$selected]) as $leaf) {
				if ($live === null && ast_writable_element::projection($leaf) !== null) {
					throw new diagnostic($leaf->source(), $leaf->byte_start(), 'Cannot prove a single writable iteration borrow');
				}
				if (self::projection_root($leaf, $owner) === record_access::checked_shared) $shared = true;
				if ($leaf !== $call->arguments[$selected] || $live !== null) $owner = null;
			}
			foreach ($call->arguments as $index => $argument) {
				if ($index === $selected) continue;
				$slot = $call->formal_slot($index);
				// The caller keeps this exact slot alive. Releasing its by-value copy cannot retire the owner.
				$retained = $owner !== null && $index > $selected && $argument->direct_local_read()
					&& Storage_Origin::frame($argument) === $owner && $conversions[$index] === value_conversion::identity;
				if (($function->parameters[$slot]->mode ?? null) !== passing_mode::value
					|| ($shared && !$retained && !Storage_Stability::plain($argument->type_def()))
					|| (($live !== null || $index > $selected) && (!$proof->observe($argument) || !$proof->conversion($conversions[$index])))) {
					throw new diagnostic($argument->source(), $argument->byte_start(), 'Cannot prove the projected reference survives the call');
				}
			}
			$this->check_borrow_defaults($call, $function, $proof);
			if ($shared) $this->require_projection_call($call);
			$proof->publish($this->owner, $this->dependencies);
			if ($live !== null) $call->borrow_iteration($live);
		}
		// A reference selected earlier must still name a live value when invocation begins.
		foreach ($borrows ?? [] as $borrow) $this->require_storage_available($borrow, $borrow->reference_origin());
		// Invocation follows every argument evaluation. Preserve earlier snapshots, invalidate future reads.
		if ($writes !== []) $this->invalidate_references($call, $writes);
		// Check the edge after ordinary admission even when a prior operation prevented a shared summary.
		if ($function instanceof ast_function_declaration && ($caller = $this->owner->parent)->is_symbolic_generic()) {
			if ($binding?->receiver && $function->generic_method_origin && $caller->generic_method_origin === $function->generic_method_origin
				&& $binding->generic_arguments !== record_projection::binders($caller)) {
				throw new diagnostic($call->source(), $call->byte_start(),
					'Recursive generic method calls cannot change the specialization: ' . $function->generic_method_origin->name());
			}
			if ($function->physical_specialization && !$caller->physical_specialization && !$binding?->closed_specialization()
				&& !(Generic_Policy::projected_locals() && !$caller->exported
					&& $binding?->select_adapter(record_projection::binders($caller), count($call->arguments)))) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Shared generic call requires a physical adapter for specialized target: ' . $call->name);
			}
		}
		return $conversions;
	}

	/** Runtime operands can include the receiver, so each caller supplies its own operand count. */
	private function require_argument_count(ast_invocation_expression $call, call_inputs $function, int $supplied /** uint32 */): void
	{
		if (!$function->accepts_argument_count($supplied)) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Argument count mismatch for function: ' . ($function instanceof ast_function_declaration ? $function->name() : $call->name));
		}
	}

	/** Exact provider inputs can permit a callback without contextualizing a literal or conversion. */
	private function prepare_argument(ast_expression $argument, type_definition $type, passing_mode $mode = passing_mode::value,
		?string $initializing = null, bool $cooperative_argument = false, bool $contextual = true): void
	{
		$this->value($argument, $initializing, allow_callback: $type instanceof callback_type_definition,
			destination: $contextual ? $type : null, cooperative_argument: $cooperative_argument, use: match ($mode) {
				passing_mode::value => expression_use::construction,
				passing_mode::reference => expression_use::mutable_reference,
				passing_mode::readonly_reference => expression_use::readonly_reference,
			});
	}

	/**
	 * Bind exact stable storage. Report an interior borrow that needs protection through the call.
	 * @param int[] $writes Local storage IDs invalidated by the call.
	 */
	private function bind_reference(ast_expression $argument, type_definition $type, array &$writes /** list<uint32> */, bool $readonly = false,
		?ast_function_declaration $target = null, string $label = '', bool $scoped = false): bool
	{
		if (Semantic_Destination::selection($argument)) {
			if ($argument->completion() !== return_behavior::value) {
				throw new diagnostic($argument->source(), $argument->byte_start(), 'Reference selection requires a normally completing storage alternative');
			}
			$projected = $retain = false;
			foreach (Semantic_Destination::leaves($argument) as $leaf) {
				$projected = $this->bind_reference($leaf, $type, $writes, $readonly, $target, $label, $scoped) || $projected;
				$retain = $retain || Semantic_Destination::retains_receiver($leaf);
			}
			$argument->settle_reference_selection($readonly, $retain);
			return $projected;
		}
		if ($target && !$target->has_receiver() && $target->supports_scoped_borrow() && $target->variadic_slot() === null
			&& $this->bind_projection($argument, $type, $readonly)) return true;
		$storage = $argument instanceof ast_name_expression ? $argument->declaration() : $argument->reference_origin();
		if (!$readonly && ($storage instanceof ast_constant_declaration || $storage instanceof runtime_integer_constant)) {
			throw new diagnostic($argument->source(), $argument->byte_start(), $label . 'Constant cannot bind a mutable reference');
		}
		if (!($storage instanceof ast_local_binding)) {
			// A declared whole field has stable storage while its selected receiver lives.
			if ($argument instanceof ast_field_expression && ($scoped || $target?->supports_scoped_borrow())) {
				$receiver = $argument->receiver;
				if (($receiver instanceof ast_this_expression && $receiver->type_def() instanceof record_type_definition)
					|| ($receiver instanceof ast_name_expression && $receiver->local_binding() !== null
						&& ($receiver->type_def() instanceof shared_record_type_definition
							|| ($readonly && $scoped && $type instanceof buffer_type_definition && $receiver->type_def() instanceof record_type_definition)))) {
					$field = Readonly_Access::field($argument);
					if ($field->type_def() !== $type || $field->storage_type() !== $type) {
						throw new diagnostic($argument->source(), $argument->byte_start(), 'Reference argument requires exact storage type ' . $type->diagnostic_name());
					}
					if (!$readonly) Readonly_Access::write($argument);
					$argument->select_access($readonly ? expression_access::readonly_slot : expression_access::mutable_slot);
					$argument->prepare_call_borrow();
					return false;
				}
			}
			throw new diagnostic($argument->source(), $argument->byte_start(),
				($label === '' ? 'Reference argument requires stable variable storage: a named local or parameter'
				: $label . 'requires a writable ' . $type->name . ' variable (named local or parameter), received ' . $argument->type_def()->name));
		}
		if (ast_writable_element::origin($storage) !== null && ($target === null
			|| $target->parent instanceof ast_method_owner || $target->is_async || $target->returns_reference)) {
			throw new diagnostic($argument->source(), $argument->byte_start(), $label . 'Writable foreach element cannot bind a reference parameter');
		}
		if (!$storage->type_def()->matches($type)) {
			throw new diagnostic($argument->source(), $argument->byte_start(), ($label === '' ? 'Reference argument requires exact storage type ' . $type->diagnostic_name() : $label . 'requires writable ' . $type->diagnostic_name() . ' storage')
				. ', received ' . $storage->type_def()->diagnostic_name());
		}
		if (!$readonly) {
			Readonly_Access::require_writable($argument, $storage);
			$writes[] = $storage->storage_id();
		}
		if ($argument->access === expression_access::detached && $argument->reference_origin() === $storage) {
			$argument->select_access($readonly ? expression_access::readonly_slot : expression_access::mutable_slot);
		}
		return false;
	}

	/** Prepare one declared by-value argument for native and source calls, including guarded object conversions. */
	private function value_argument(ast_expression $argument, type_definition $type, string $label = ''): int /** uint16 */
	{
		$this->require_inline_box_body($type, $argument);
		if ($type instanceof record_type_definition) $this->require_inline_cleanup($type, $argument);
		if ($type instanceof class_union_type_definition) $this->watch_union_source($argument);
		if ($type instanceof intersection_type_definition && $argument instanceof ast_name_expression
			&& ($local = $argument->local_binding()) !== null
			&& isset($this->guards[$local->storage_id()])) {
			$id = $local->storage_id();
			$guard = $this->guards[$id];
			$from = $local->type_def();
			if ($guard instanceof narrowed_record_view && ($payload = Resolved_Value::shared_payload($from)) !== null
				&& $payload->derives_from($type->base->payload)
				&& $guard->target_type()->payload->derives_from($type->capability->payload)
				&& (Resolved_Value::allows_absence($from) || !$payload->derives_from($type->capability->payload))) {
				$argument->settle_guard($guard);
				$this->guard_reads[$id] ??= $argument->start;
				return value_conversion::guarded_intersection;
			}
		}
		try {
			return $type->prepare_conversion($argument, conversion_context::value_argument);
		} catch (diagnostic $error) {
			if ($label === '') throw $error;
			$message = $label . 'requires ' . $type->diagnostic_name() . ', received ' . $argument->type_def()->diagnostic_name();
			try {
				$type->prepare_conversion($argument, conversion_context::explicit_cast);
				$message .= '. Use an explicit (' . $type->diagnostic_name() . ') cast for this conversion';
			} catch (diagnostic) {
				// No explicit cast is available either.
			}
			throw new diagnostic($argument->source(), $argument->byte_start(), $message);
		}
	}
}
