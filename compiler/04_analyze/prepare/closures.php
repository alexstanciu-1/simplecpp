<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Prepares lambda signatures, captures and executable bodies.
 * Stage 3. Apply the same capture checks under ordinary and substituted callback signatures.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::CLOSURES)]
#[Responsibilities(Responsibility::TYPES, Responsibility::BORROWING, Responsibility::EVALUATION)]
#[MigrationPending('M13')]
trait Preparation_Closures
{
	/**
	 * A lambda body uses the enclosing work owner, with a fresh lexical and value environment.
	 * Stage 3. Apply the same capture checks under ordinary and substituted callback signatures.
	 */
	#[Action('closure')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CLOSURE)]
	private function lambda(ast_lambda_expression $lambda, ?callback_type_definition $expected, ?type_definition $transform_element = null): void
	{
		$function = $this->owner->parent;
		$variadic = $lambda->variadic_slot();
		if ($expected !== null && (count($lambda->parameters) !== count($expected->inputs) || $variadic !== $expected->variadic_slot)) {
			throw new diagnostic($lambda->source(), $lambda->byte_start(), 'Expected exact callback signature ' . $expected->name);
		}
		$result = $lambda->result === null
			? ($expected?->result ?? throw new diagnostic($lambda->source(), $lambda->byte_start(), 'Lambda requires an explicit result type without a callback context'))
			: Type_Resolution::signature($lambda->result, $this->symbols, $function, $this->dependencies, true, $this->owner);
		$boxed_element = $transform_element ?? $expected?->inputs[0] ?? null;
		$boxed_transform = $boxed_element instanceof inline_box_type_definition && inline_box_type_definition::has_private_packed_history()
			&& count($lambda->parameters) === 1 && !$lambda->returns_reference && $variadic === null
			&& ($result === $boxed_element || $result->scalar_kind() === value_kind::boolean);
		$managed_callback = $expected !== null && $expected->result === $result
			&& !$lambda->returns_reference && Type_Resolution::managed_record_callback($expected);
		$infer_process_callback = $expected === null && Library_Inline_Record::is_process_output($result);
		if (!$boxed_transform && !$managed_callback && !$infer_process_callback && !Type_Resolution::callback_component($result)
			&& !($transform_element !== null && $result instanceof record_type_definition)) {
			throw new diagnostic($lambda->result->source(), $lambda->result->byte_start(), 'Lambda requires a supported result type');
		}
		$locals = [];
		$inputs = [];
		$modes = [];
		$optional = false;
		$writable_collection = null;
		foreach ($lambda->parameters as $index => $parameter) {
			$name = $parameter->declaration_key();
			if (isset($locals[$name])) {
				$reason = $lambda->parent instanceof ast_inline_job ? 'Duplicate inline job binding: ' : 'Duplicate lambda parameter: ';
				throw new diagnostic($parameter->source(), $parameter->byte_start(), $reason . $name);
			}
			$syntax = $parameter->type_reference;
			$type = ($syntax === null || ($index === $variadic && $syntax->first_child === null))
				? ($expected?->inputs[$index] ?? $transform_element ?? throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Lambda requires an explicit parameter type without a callback context'))
				: Type_Resolution::signature($syntax, $this->symbols, $function, $this->dependencies, watcher: $this->owner);
			if ($type !== null) Type_Resolution::require_parameter($type, $parameter);
			if ($index === $variadic && !($expected === null && $lambda->source()->flavor === flavor::php
				&& $parameter->mode === passing_mode::value && Type_Resolution::authored_int_pack($type))) {
				Function_Preparation::require_pack_type($parameter, $type);
			}
			if ($parameter->mode === passing_mode::readonly_reference && $type->return_behavior() === return_behavior::no_value) {
				throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Read-only callable references require a value input');
			}
			if ($index !== $variadic && !Type_Resolution::callback_component($type, $parameter->mode) && !($transform_element !== null && $type instanceof record_type_definition)) {
				$regex_row = $result->scalar_kind() === value_kind::string && count($lambda->parameters) === 1 && !$lambda->returns_reference
					&& $parameter->mode === passing_mode::value && $lambda->root()->type_availability->allows_scoped_regex_callback($type);
				$boxed_parameter = $boxed_transform && $type === $boxed_element && $parameter->mode === passing_mode::value;
				$managed_parameter = $managed_callback && $type === $expected->inputs[$index]
					&& $parameter->mode === $expected->input_mode($index);
				$writable_parameter = $parameter->mode === passing_mode::reference && Type_Resolution::writable_callback_collection($type);
				if ($writable_parameter) $writable_collection = $parameter;
				if (!$regex_row && !$boxed_parameter && !$managed_parameter && !$writable_parameter
					&& !($infer_process_callback && $type === $result && $parameter->mode === passing_mode::value)) {
					throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Lambda requires supported value or mutable reference parameters');
				}
			}
			$parameter->settle_type($type);
			if ($index !== $variadic && ($optional || $parameter->default_value !== null)) {
				Function_Preparation::parameter_default($parameter, $this->symbols, $this->owner, $this->dependencies);
				$optional = true;
			}
			$locals[$name] = $parameter;
			$inputs[] = $type;
			if ($parameter->mode !== passing_mode::value) $modes[$index] = $parameter->mode;
		}
		$borrowed /** array<uint32,ast_closure_capture> */ = [];
		$writes /** list<uint32> */ = [];
		foreach ($lambda->captures as $capture) {
			$name = $capture->declaration_key();
			if (isset($locals[$name])) {
				$reason = $locals[$name] instanceof ast_closure_capture ? 'Duplicate closure capture: ' : 'Capture conflicts with closure parameter: ';
				throw new diagnostic($capture->source(), $capture->byte_start(), $reason . $name);
			}
			$this->value($capture->initializer);
			$origin = $capture->initializer->local_def();
			if (!$capture->by_reference && $origin instanceof ast_closure_capture && ast_writable_element::origin($origin) !== null) {
				throw new diagnostic($capture->source(), $capture->byte_start(), 'Nested by-value capture of a borrowed foreach element is deferred');
			}
			$capture_type = $capture->initializer->type_def();
			if ($capture_type->result_protocol() !== null) {
				throw new diagnostic($capture->source(), $capture->byte_start(), 'Extract the result payload before closure capture');
			}
			$conversion = $capture->by_reference ? value_conversion::identity : $this->prepare_local_initialization($capture, $capture_type);
			$capture->settle_type($capture_type, constant_evaluation::unavailable, true, $conversion);
			$this->demands?->record(demand_kind::capture, $capture);
			$capture->bind_provider($origin instanceof ast_closure_capture ? $origin->provider
				: $this->requirements?->capture_provider($capture_type));
			if ($capture->by_reference) {
				// Different capture names can borrow the same slot through local aliases.
				$this->require_collection_available($capture, $origin);
				if (ast_writable_element::origin($origin) !== null && (!($lambda->parent instanceof ast_local_declaration)
					|| $lambda->parent->type_reference !== null || $lambda->parent->initializer !== $lambda)) {
					throw new diagnostic($capture->source(), $capture->byte_start(), 'A borrowed foreach element requires an inferred local closure');
				}
				$id = $origin->storage_id();
				if (!isset($borrowed[$id])) {
					$borrowed[$id] = $capture;
					if (Readonly_Access::readonly_origin($origin) === null) $writes[] = $id;
				}
				$locals[$name] = $borrowed[$id];
			} else {
				$locals[$name] = $capture;
			}
		}
		$scope = new self();
		$scope->owner = $this->owner;
		$scope->symbols = $this->symbols;
		$scope->dependencies = $this->dependencies;
		$scope->local_frames = [$locals];
		$scope->enclosing_lambda = $lambda;
		// A lexical body contributes call edges to its enclosing shared definition.
		$scope->demands = $this->demands;
		$this->demands?->record(demand_kind::lambda_entry, $lambda);
		$entry = [];
		if ($this->requirements) {
			foreach ($inputs + ['result'=>$result] as $index => $type) {
				if ($provider = $this->requirements->capture_provider($type)) $entry[$index] = $provider;
			}
			$lambda->bind_entry($entry);
		}
		$projected = $this->requirements && ($entry || array_any($lambda->captures,
			static fn($capture) => Generic_Capabilities::symbolic($capture->type_def())));
		if ($projected) {
			$scope->requirements = $this->requirements;
		}
		$scope->regex_box_locals = $result->scalar_kind() === value_kind::string && count($inputs) === 1
			&& $modes === [] && !$lambda->returns_reference && $variadic === null
			&& Library_Regex_Callback::row_identity($inputs[0]) === Library_Regex_Callback::BOXED
			&& $lambda->root()->type_availability->allows_scoped_regex_callback($inputs[0]);
		if ($boxed_transform) $scope->boxed_transform_locals = $boxed_element;
		$scope->borrows_receiver = $lambda->explicit_receiver;
		$origin = $lambda->returns_reference ? Function_Preparation::reference_return_origin($lambda, $result) : null;
		$this->dependencies?->begin_lambda($this->owner, $lambda);
		$conversion = value_conversion::identity;
		if ($lambda->body instanceof ast_expression) {
			if ($origin === null) $conversion = $scope->return_conversion($lambda->body, $result);
			else $scope->reference_return($lambda->body, $lambda->parameters[$origin], $lambda->body);
			$scope->publish_input($lambda->body);
		}
		if ($scope->borrows_receiver) $this->borrow_receiver($lambda);
		$signature = new callback_type_definition($result, $inputs, $modes, $origin, $variadic);
		if ($infer_process_callback && !Type_Resolution::process_output_callback($signature)) {
			throw new diagnostic($lambda->source(), $lambda->byte_start(), 'Lambda requires a supported process output signature');
		}
		if ($writable_collection !== null && !Type_Resolution::borrowed_collection_callback($signature)) {
			throw new diagnostic($writable_collection->source(), $writable_collection->byte_start(), 'Lambda requires a supported writable collection signature');
		}
		$type = new lambda_type_definition($signature, $lambda->captures !== [],
			$scope->borrows_receiver, $scope->borrows_receiver || $borrowed !== [], $optional);
		$lambda->settle_lambda($type, $conversion, $writes);
		if ($lambda->body instanceof ast_block) {
			$errors = Declaration_Diagnostics::locals($lambda->body);
			if ($errors !== []) throw new diagnostic_group($errors);
			$completion = $scope->sequence($lambda->body->statements, $lambda->source(), null, $lambda);
			if ($result->return_behavior() !== return_behavior::no_value && ($completion & statement_completion::fallthrough) !== 0) {
				throw new diagnostic($lambda->source(), $lambda->lexical_root()->byte_at($lambda->body->end - 1),
					'Non-void closure requires a value return');
			}
		}
		$this->demands?->record(demand_kind::lambda_exit, $lambda);
		if ($projected && !$scope->requirements) {
			$this->requirements = null;
			$this->generic_failure ??= $scope->generic_failure;
		}
		$this->statement_visits += $scope->statement_visits;
		$this->expression_visits += $scope->expression_visits;
		$this->name_lookups += $scope->name_lookups;
		if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->environment($lambda), $this->generic_failure))
			$this->requirements = null;
	}

	/** Watch both missing and existing targets without inspecting their bodies. */
	private function callback_reference(ast_callable_reference $site, ?callback_type_definition $signature, ?type_definition $element = null): void
	{
		$this->name_lookups++;
		$file = $site->lexical_root();
		$first = strpos($site->name, '\\');
		if ($file->source()->flavor === flavor::js && $first !== false && $first > 0
			&& $this->find_local(substr($site->name, 0, $first)) !== null) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Instance method callback references are deferred');
		}
		$explicit = strrpos($site->name, '::');
		$symbol = $explicit === false ? $this->symbols->entry($file->function_key($site->name)) : null;
		if ($symbol !== null) $this->dependencies?->watch($symbol, $this->owner);
		$target = $symbol?->declaration();
		$record = null;
		if ($target === null) {
			$separator = $explicit !== false ? $explicit : strrpos($site->name, '\\');
			if ($separator !== false && $separator > 0 && ($explicit !== false || $file->source()->flavor !== flavor::php)) {
				$type = $this->symbols->entry($file->type_key(substr($site->name, 0, $separator)));
				$record = $type->declaration();
				if ($record instanceof ast_record_declaration) {
					$name = substr($site->name, $separator + ($explicit !== false ? 2 : 1));
					$symbol = $this->symbols->entry('method:' . $record->name() . '::' . $name);
					$this->dependencies?->watch($symbol, $this->owner);
					// Exact declarations have a stable method contract even when their record is reparsed.
					if ($symbol->declaration() === null) {
						$symbol = $record->definition->method_symbol($name, $this->symbols, $this->owner, $this->dependencies);
					}
					$target = $symbol?->declaration();
				} else {
					$this->dependencies?->watch($type, $this->owner);
				}
			}
		}
		if (!($target instanceof ast_function_declaration) || $target->has_receiver()
			|| $target->is_abstract || $target->is_async || $target->is_implicit_entry || $target->is_constructor() || $target->is_destructor()
			|| $target->is_generic_template()) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Callback requires a source free function or static method: ' . $site->name);
		}
		$target->require_access($this->owner->parent->parent, $site, null, $this->access_watcher());
		$signature ??= new callback_type_definition($target->return_type_def(), $element !== null ? [$element]
			: array_map(static fn(ast_parameter_declaration $parameter): type_definition => $parameter->type_def(), $target->parameters));
		$signature->require_target($site, $target);
		if ($record instanceof ast_record_declaration && $this->dependencies !== null) {
			$symbol = $this->dependencies->static_call($this->owner, $symbol, $type);
		}
		$site->settle_target($symbol, $signature);
		$this->dependencies?->callable_site($this->owner, $site);
	}
}
