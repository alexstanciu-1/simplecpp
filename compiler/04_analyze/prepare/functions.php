<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Settles function return types before body analysis and resets source-owned facts for sequential reanalysis. */
final class Function_Preparation
{
	/** Reset source-owned facts before a new sequential run; no foreign bodies are traversed. */
	public static function reset(ast_function_declaration $function): void
	{
		$function->reset_preparation();
		if ($function->optional_body() !== null) self::reset_body($function->body());
	}

	/** Reset every supported body fact before a new traversal, including expression occurrences. */
	public static function reset_body(ast_function_body $body): void
	{
		$body->root()->begin_preparation();
		$body->reset_preparation();
		self::reset_block($body);
	}

	/** Reset nested source syntax once; the function remains the only dependency/completion owner. */
	private static function reset_block(ast_statement_block $body): void
	{
		self::reset_statements($body->statements);
	}

	/** Reset one ordered list of owned body or header statements. @param ast_statement[] $statements */
	private static function reset_statements(array $statements /** list<ast_statement> */): void
	{
		foreach ($statements as $statement)
		{
			if ($statement instanceof ast_loop_transfer) {
				$statement->target = null;
				continue;
			}
			if ($statement instanceof ast_yield_statement) {
				$statement->conversion = $statement->key_conversion = null;
				self::expression($statement->value);
				if ($statement->key !== null) self::expression($statement->key);
				continue;
			}
			if ($statement instanceof ast_foreach_statement) {
				$statement->traversal(null, null, null);
				$statement->destination = null;
				$statement->conversion = null;
				$statement->keys_only = false;
				$statement->key?->reset_preparation();
				$statement->value->reset_preparation();
				self::expression($statement->source_value);
				self::reset_block($statement->body);
				continue;
			}
			if ($statement instanceof ast_loop_statement) {
				if ($statement instanceof ast_for_statement) {
					self::reset_statements($statement->initializers);
					foreach ($statement->conditions as $test) self::expression($test);
					self::reset_statements($statement->updates);
				} else self::expression($statement->condition);
				if ($statement instanceof ast_while_else_statement) self::reset_block($statement->otherwise);
				self::reset_block($statement->body);
				continue;
			}
			if ($statement instanceof ast_try_statement) {
				$statement->protected_completion = $statement->completion = null;
				$statement->suspending_handlers = false;
				$statement->break_target = $statement->continue_target = null;
				self::reset_block($statement->body);
				foreach ($statement->handlers as $handler) {
					$handler->binding->reset_preparation();
					self::reset_block($handler->body);
				}
				if ($statement->finalizer !== null) self::reset_block($statement->finalizer);
				continue;
			}
			if ($statement instanceof ast_throw_statement) {
				self::expression($statement->operation);
				continue;
			}
			if ($statement instanceof ast_block_statement) {
				self::reset_block($statement->body);
				continue;
			}
			if ($statement instanceof ast_branch_statement) {
				if ($statement instanceof ast_switch_statement) self::expression($statement->subject);
				foreach ($statement->arms as $arm) {
					if ($arm instanceof ast_switch_arm) $arm->falls_through = false;
					if ($arm->condition !== null) {
						self::expression($arm->condition);
					}
					self::reset_block($arm->body);
				}
				continue;
			}
			if ($statement instanceof ast_field_assignment) {
				$statement->select_write_destination(field_write_selection::after_rhs);
				$statement->transfer = false;
				$statement->select_replacement(null);
				$statement->conversion = null;
				self::expression($statement->target);
				self::expression($statement->value);
				continue;
			}
			if (($statement instanceof ast_append_statement) || ($statement instanceof ast_index_assignment)) {
				$statement->reset_preparation();
				self::expression($statement->receiver);
				if ($statement instanceof ast_index_assignment) {
					self::expression($statement->index);
				}
				self::expression($statement->value);
				continue;
			}
			if (($statement instanceof ast_local_declaration)
				|| ($statement instanceof ast_return_statement) || ($statement instanceof ast_storage_write)) {
				$statement->reset_preparation();
			}
			if ($statement instanceof ast_property_compound || $statement instanceof ast_index_compound || $statement instanceof ast_field_unset || $statement instanceof ast_property_update || $statement instanceof ast_index_update) self::expression($statement->target);
			if ($statement instanceof ast_local_declaration) {
				self::expression($statement->initializer);
			}
			elseif ($statement instanceof ast_echo_statement) {
				$statement->reset_preparation();
				foreach ($statement->values as $value) {
					self::expression($value);
				}
			}
			elseif (($statement instanceof ast_return_statement)
				|| ($statement instanceof ast_assignment_statement) || ($statement instanceof ast_delay_statement) || ($statement instanceof ast_discard_statement) || ($statement instanceof ast_take_statement) || ($statement instanceof ast_call_statement) || ($statement instanceof ast_base_statement)) {
				if ($statement->value !== null) {
					self::expression($statement->value);
				}
			}
		}
	}

	/** Reset expression occurrences recursively; invocation targets remain foreign read-only contracts. */
	private static function expression(ast_expression $value): void
	{
		$value->reset_preparation();
		if ($value instanceof ast_probe_word) {
			foreach ($value->args as $argument) self::expression($argument);
			return;
		}
		if ($value instanceof ast_update_expression && $value->update->selected !== null) {
			self::expression($value->update->selected);
			return;
		}
		if ($value instanceof ast_update_expression && $value->update instanceof ast_index_update) {
			$write = $value->update->coalescing_write;
			self::expression($value->update->target);
			if ($write !== null) {
				$write->reset_preparation();
				self::expression($write->value);
			}
			return;
		}
		if ($value instanceof ast_property_write_expression) {
			$value->write->reset_preparation();
			self::expression($value->write->target);
			if ($value->write instanceof ast_property_compound) self::expression($value->write->value);
			return;
		}
		if ($value instanceof ast_take_expression) {
			$value->slots = [];
			foreach ($value->outputs as $output) $output->reset_preparation();
			self::expression($value->input);
			return;
		}
		if ($value instanceof ast_lambda_expression) {
			foreach ($value->parameters as $parameter) $parameter->reset_preparation();
			foreach ($value->captures as $capture) {
				$capture->reset_preparation();
				$capture->initializer->reset_preparation();
			}
			if ($value->body instanceof ast_block) self::reset_block($value->body);
			else self::expression($value->body);
			return;
		}
		if ($value instanceof ast_condition_assignment) {
			self::expression($value->target);
			self::expression($value->value);
			return;
		}
		if ($value instanceof ast_ternary_expression) {
			$value->true_conversion = $value->false_conversion = value_conversion::identity;
			self::expression($value->condition);
			if ($value->when_true !== null) self::expression($value->when_true);
			self::expression($value->when_false);
			return;
		}
		if ($value instanceof ast_match_expression) {
			self::expression($value->subject);
			foreach ($value->arms as $arm) {
				foreach ($arm->labels as $label) self::expression($label);
				self::expression($arm->result);
			}
			return;
		}
		if ($value instanceof ast_keyed_collection_expression) {
			$value->record_call = null;
			foreach ($value->entries as $entry) {
				$entry->conversion = null;
				self::expression($entry->key);
				self::expression($entry->value);
			}
			return;
		}
		if ($value instanceof ast_collection_expression) {
			$value->record_call = null;
			foreach ($value->elements as $element) self::expression($element);
			return;
		}
		if ($value instanceof ast_interpolated_string) {
			foreach ($value->parts as $part) {
				self::expression($part);
			}
			return;
		}
		if (($value instanceof ast_await_expression) || ($value instanceof ast_object_access_expression) || ($value instanceof ast_ownership_expression) || ($value instanceof ast_isset_expression) || ($value instanceof ast_not_expression) || ($value instanceof ast_cast_expression) || ($value instanceof ast_interpolation_expression)
			|| ($value instanceof ast_key_hash) || ($value instanceof ast_nullsafe_member) || ($value instanceof ast_unary_expression) || ($value instanceof ast_throw_expression)) {
			self::expression($value->operand);
		}
		if ($value instanceof ast_field_expression || $value instanceof ast_qualified_data) {
			self::expression($value->receiver);
		}
		if ($value instanceof ast_index_expression) {
			self::expression($value->receiver);
			self::expression($value->index);
		}
		if ($value instanceof ast_comparison_chain) {
			foreach ($value->links as $link) self::expression($link);
			return;
		}
		if ($value instanceof ast_binary_expression) {
			if (!($value instanceof ast_continued_comparison)) self::expression($value->left);
			self::expression($value->right);
		}
		if ($value instanceof ast_inline_job && $value->iteration !== null) self::expression($value->iteration);
		if ($value instanceof ast_call_expression || $value instanceof ast_construction_expression) {
			if ($value instanceof ast_call_expression && $value->receiver !== null) {
				self::expression($value->receiver);
			}
			foreach ($value->arguments as $argument) {
				self::expression($argument);
			}
		}
	}

	/** Settle reset declarations before body work; callable recursion has no signature dependency cycle.
	 * @param array<string,diagnostic> $layout_errors */
	public static function declarations(scope $symbols, ?Dependency_Watches $dependencies = null, array $layout_errors /** array<string,diagnostic> */ = []): scope
	{
		$errors = Declaration_Diagnostics::ordered(Declaration_Diagnostics::published($symbols));
		if ($errors !== []) {
			throw new diagnostic_group($errors);
		}
		/** @var record_type_definition[] $iterators */
		$iterators = [];
		foreach ($symbols->declarations as $declaration)
		{
			if ($declaration instanceof ast_record_declaration && $declaration->interface_references !== []) {
				$iterators[] = $declaration->definition;
			}
			if (!($declaration instanceof ast_function_declaration)) {
				continue;
			}
			if ($declaration->return_type_ready()) {
				continue;
			}
			$types_only = $layout_errors !== [] && !self::independent_signature($declaration, $symbols);
			if (!$types_only) $dependencies?->forget($declaration);
			try {
				if ($declaration->is_generic_template()) Generic_Functions::settle_template($declaration);
				self::signature($declaration, $symbols, $declaration, $dependencies, $types_only);
			} catch (diagnostic|diagnostic_group $error) {
				diagnostic_group::collect($errors, $error);
			}
		}
		if ($layout_errors !== [] || $errors !== []) diagnostic_group::raise($layout_errors + $errors);
		foreach ($symbols->declarations as $declaration) {
			if (!($declaration instanceof ast_function_declaration)) continue;
			try {
				Method_Preparation::contract($declaration, $symbols, $dependencies);
			} catch (diagnostic|diagnostic_group $error) {
				diagnostic_group::collect($errors, $error);
			}
		}
		foreach ($symbols->declarations as $declaration) {
			if (!($declaration instanceof ast_record_declaration) || $declaration instanceof ast_generic_record_declaration) continue;
			try {
				Method_Preparation::record_contract($declaration->definition, $symbols, $dependencies);
			} catch (diagnostic|diagnostic_group $error) {
				diagnostic_group::collect($errors, $error);
			}
		}
		if ($errors !== []) diagnostic_group::raise($errors);
		foreach ($iterators as $iterator) $iterator->prepare_iterator($symbols);
		return $symbols;
	}

	/** On an unsuccessful layout pass, check only signatures whose input facts are available. */
	private static function independent_signature(ast_function_declaration $function, scope $symbols): bool
	{
		$owner = $function->parent;
		if ($owner instanceof ast_record_declaration && !$owner->definition->layout_ready()) return false;
		if (!self::signature_layouts_ready($function->return_type_reference, $symbols)) return false;
		foreach ($function->parameters as $parameter) {
			// A member-constant default may follow a base chain outside the written parameter type.
			if ($parameter->default_value instanceof ast_name_expression) return false;
			if (!self::signature_layouts_ready($parameter->type_reference, $symbols)) return false;
		}
		return true;
	}

	/** Inspect written type components only on the error path. Missing names still receive their own diagnostic. */
	private static function signature_layouts_ready(?ast_type_reference $type, scope $symbols): bool
	{
		if ($type === null) return true;
		$record = $symbols->resolve($type->lexical_root()->type_key($type->name));
		if ($record instanceof ast_record_declaration && !$record->definition->layout_ready()) return false;
		for ($part = $type->first_child; $part !== null; $part = $part->next_sibling) {
			if (!self::signature_layouts_ready($part, $symbols)) return false;
		}
		return true;
	}

	/** Settle ordinary callable syntax. Trait hook type dependencies belong to the consuming record contract. */
	public static function signature(ast_function_declaration $declaration, scope $symbols, dependency_watcher $watcher, ?Dependency_Watches $dependencies, bool $types_only = false): void
	{
		$errors = [];
		$type = null;
		$is_producer = ast_function_declaration::produces_iterator($declaration);
		if (!$types_only || self::signature_layouts_ready($declaration->return_type_reference, $symbols)) {
			try {
				$type = $declaration->return_type_reference === null ? null
					: Type_Resolution::signature($declaration->return_type_reference, $symbols, $declaration, $dependencies, true, $watcher);
				if ($type === null) {
					$syntax = $declaration->return_type_reference;
					$start = $syntax?->byte_start() ?? $declaration->lexical_root()->byte_at($declaration->return_type_position());
					throw new diagnostic($declaration->source(), $start,
						'Unknown or unsupported return type: ' . $syntax?->spelling(), $start, $syntax?->byte_end());
				}
				if ($type instanceof inline_box_type_definition && ($declaration->returns_reference || $declaration->has_virtual_dispatch())) {
					throw new diagnostic($declaration->source(), $declaration->byte_start(), 'Inline boxed scalar returns require direct by-value delivery');
				}
				if ($type instanceof nullable_record_type_definition && $declaration->returns_reference) {
					throw new diagnostic($declaration->source(), $declaration->byte_start(), 'Nullable records require a by-value return');
				}
				if ($declaration->is_async && $type->async_task() === null) {
					throw new diagnostic($declaration->source(), $declaration->byte_start(), 'Unpublished async result: ' . $type->name);
				}
				if ($declaration->is_async && async_task_binding::cooperative_words()
					&& ($declaration->exported || $declaration->parent instanceof ast_method_owner
						|| $declaration->generic_parameters || $declaration->returns_reference)) {
					throw new diagnostic($declaration->source(), $declaration->byte_start(), 'Cooperative word frames require a private, ordinary free function');
				}
			} catch (diagnostic|diagnostic_group $error) {
				diagnostic_group::collect($errors, $error);
			}
		}
		$optional = false;
		$first_parameter_unavailable = false;
		foreach ($declaration->parameters as $parameter) {
			if ($types_only && ($parameter instanceof ast_field_parameter || !self::signature_layouts_ready($parameter->type_reference, $symbols))) {
				if ($parameter === $declaration->parameters[0]) $first_parameter_unavailable = true;
				continue;
			}
			try {
				if ($is_producer && $parameter->mode !== passing_mode::value) {
					throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Yield producers require by-value parameters');
				}
				$parameter->reset_preparation();
				if ($parameter instanceof ast_field_parameter) {
					$field = $parameter->field() ?? throw new diagnostic($parameter->source(), $parameter->byte_start(), 'set: requires a declared instance field: ' . $parameter->short_name);
					$dependencies?->watch($symbols->entry($declaration->parent->symbol_key()), $watcher);
					$parameter_type = $field->type_def();
					if ($parameter_type instanceof fixed_array_type || !$parameter_type->supports_value_copy()) {
						throw new diagnostic($parameter->source(), $parameter->byte_start(), 'set: requires a copyable field: ' . $parameter->short_name);
					}
				} elseif (in_array($parameter->type_reference->name, ['segment', 'read_segment', 'hash_segment', 'read_hash_segment'], true) && $parameter->type_reference->first_child !== null) {
					$worker_pool = $declaration->root()->type_availability->runtime_worker_batch;
					$caller_segment = !type_registry::HAS_MT_SEGMENTS && $declaration->root()->type_availability->caller_vector_segment
						&& ($worker_pool || (in_array($parameter->type_reference->name, ['segment', 'read_segment'], true)
							&& count($declaration->parameters) === 1))
						&& !$declaration->exported && !$declaration->generic_parameters && !$declaration->returns_reference;
					if (!type_registry::HAS_MT_SEGMENTS && !$caller_segment) {
						throw new diagnostic($parameter->source(), $parameter->byte_start(), 'MT segments unavailable in this runtime');
					}
					$child = $parameter->type_reference->first_child;
					$hash = in_array($parameter->type_reference->name, ['hash_segment', 'read_hash_segment'], true);
					$key_syntax = $child->next_sibling;
					if (($key_syntax !== null) !== $hash || $key_syntax?->next_sibling !== null || $parameter->mode !== passing_mode::value
						|| $parameter->default_value !== null || $declaration->is_async || $is_producer || $declaration->parent instanceof ast_method_owner) {
						throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Segment requires an ordinary free-function parameter');
					}
					$element = Type_Resolution::signature($child, $symbols, $declaration, $dependencies, watcher: $watcher);
					if ($element === null) throw new diagnostic($child->source(), $child->byte_start(), 'Segment requires isolated inline elements');
					$key = $hash ? Type_Resolution::signature($key_syntax, $symbols, $declaration, $dependencies, watcher: $watcher) : null;
					if ($hash && !segment_type::supports_key($key))
						throw new diagnostic($key_syntax->source(), $key_syntax->byte_start(), 'Hash segment keys must be int or string');
					$parameter_type = new segment_type($element, str_starts_with($parameter->type_reference->name, 'read_'), $key);
					if (!thread_access::segment_element($element) && !($caller_segment && $worker_pool && $parameter_type->reads_vector_text())) {
						throw new diagnostic($child->source(), $child->byte_start(), 'Segment requires isolated inline elements');
					}
					if ($caller_segment && !$parameter_type->is_caller_grant($worker_pool)) {
						throw new diagnostic($parameter->source(), $parameter->byte_start(), $worker_pool
							? 'Caller job requires a supported vector or hash segment'
							: 'Caller job requires a vector segment of int');
					}
				} elseif ($parameter->type_reference->name === 'callback_view' && $parameter->type_reference->first_child !== null) {
					$flag = $declaration->parameters[0];
					// Conditional view admission needs both the result and the preceding flag.
					$conditional = count($declaration->parameters) === 2 && $declaration->parameters[1] === $parameter
						&& ($first_parameter_unavailable || $flag->type_def()->scalar_kind() === value_kind::boolean) && $flag->mode === passing_mode::value && $flag->default_value === null;
					if ($parameter->type_reference->spelling() !== 'callback_view<void>' || (count($declaration->parameters) !== 1 && !$conditional)
						|| $parameter->type_reference instanceof ast_variadic_type_reference
						|| $declaration->is_async || $declaration->returns_reference || ($type !== null && $type->return_behavior() !== return_behavior::no_value)
						|| $declaration->parent instanceof ast_method_owner || $parameter->mode !== passing_mode::value || $parameter->default_value !== null) {
						throw new diagnostic($parameter->source(), $parameter->byte_start(), 'A callback view requires a synchronous void free function with a required callback_view<void> parameter optionally preceded by a required by-value bool');
					}
					$parameter_type = new callback_view_type();
				} else $parameter_type = $parameter->type_reference->name === 'callback' && $parameter->type_reference->first_child !== null
					? Type_Resolution::callback($parameter, $symbols, $declaration, $watcher, $dependencies)
					: Type_Resolution::signature($parameter->type_reference, $symbols, $declaration, $dependencies, watcher: $watcher);
				if ($parameter_type === null) {
					$syntax = $parameter->type_reference;
					$start = $syntax->byte_start();
					throw new diagnostic($syntax->source(), $start, 'Unknown or unsupported parameter type: ' . $syntax->spelling(), $start, $syntax->byte_end());
				}
				if ($parameter_type instanceof inline_box_type_definition && (($is_producer
					&& !($type instanceof generator_type_definition && $type->admits_boxed_capture($declaration, $parameter, $parameter_type)))
					|| ($declaration->has_virtual_dispatch() && !self::boxed_dispatch_parameter($declaration, $parameter, $parameter_type)))) {
					throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Inline boxed scalar parameters require direct synchronous delivery');
				}
				Type_Resolution::require_parameter($parameter_type, $parameter);
				if ($parameter_type instanceof nullable_record_type_definition && $parameter->mode !== passing_mode::value) {
					// These borrows address the entire carrier with its presence state.
					$published = Type_Resolution::published_collection($parameter_type->payload_type);
					$availability = $declaration->root()->type_availability;
					$payload = $parameter_type->resolved_payload();
					$json_diagnostic = $parameter->mode === passing_mode::reference && ($declaration->exported
						? ($declaration->parameters[1] ?? null) === $parameter && $payload->name === Library_Inline_Record::JSON_PARSE_ERROR
							&& Library_Inline_Record::json_parse_output($availability->library, $declaration->name(), 1, Generic_Policy::projected_locals())
						: Library_Inline_Record::installed_json_parse_diagnostic($payload, $availability));
					if (!$json_diagnostic && nullable_record_type_definition::reserved_owner($parameter_type->payload_type) === null
						&& (!$published || !Type_Resolution::nullable_value($published))) {
						throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Nullable records require a synchronous by-value parameter');
					}
					if (!$declaration->supports_scoped_borrow()
						|| $parameter->default_value !== null || $parameter->type_reference instanceof ast_variadic_type_reference) {
						throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Nullable records require a by-value parameter');
					}
				}
				if ($parameter_type instanceof generator_type_definition && ($declaration->is_async || $declaration->returns_reference
					|| $declaration->parent instanceof ast_method_owner || $is_producer
					|| $parameter->mode === passing_mode::readonly_reference || $parameter->default_value !== null
					|| $parameter->type_reference instanceof ast_variadic_type_reference)) {
					throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Cursor parameters require an ordinary synchronous free function and a fixed owned or writable borrow parameter');
				}
				$cooperative_task = $declaration->is_async && async_task_binding::cooperative_words();
				$arguments = $cooperative_task && $parameter_type instanceof published_collection_application ? $parameter_type->standard_arguments() : null;
				$cooperative_collection = match ($arguments?->collection_family()) {
					'vector' => Collection_Transport::matches('cooperative', 'parameter_positions', $arguments->collection_element()),
					'hash' => Collection_Transport::matches('cooperative', 'parameter_entries', $arguments->collection_element(), $arguments->collection_key()),
					default => false,
				};
				$cooperative_record = $cooperative_task && $parameter_type instanceof record_type_definition
					&& $parameter_type->supports_cooperative_word_parameter();
				$cooperative_box = $cooperative_task && $parameter_type instanceof inline_box_type_definition
					&& inline_box_type_definition::has_private_packed_history();
				if ($declaration->is_async && ($parameter->mode !== passing_mode::value
					|| (!$parameter_type->supports_async_parameter() && !$cooperative_collection && !$cooperative_record && !$cooperative_box))) {
					throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Async parameters require a supported owned by-value type: '
						. $parameter->type_reference->spelling() . ' for parameter ' . $parameter->name());
				}
				if ($cooperative_task
					&& ((!$cooperative_collection && !$cooperative_record && !$cooperative_box
						&& !in_array($parameter_type, [type_int64::instance(), type_uint8::instance(), type_bool::instance(), type_float64::instance(), type_string::instance()], true)
						&& !$parameter_type instanceof type_nullable_int64 && !$parameter_type instanceof type_nullable_int16
						&& !$parameter_type instanceof type_nullable_bool_t
						&& !$parameter_type instanceof type_nullable_float64 && !$parameter_type instanceof type_nullable_string
						&& !$parameter_type instanceof shared_record_type_definition && !$parameter_type instanceof unique_record_type_definition
						&& !$parameter_type instanceof weak_record_type_definition
						&& !($parameter_type instanceof enum_type_definition && $parameter_type->prepared()
							&& in_array($parameter_type->backing(), [type_int64::instance(), type_string::instance()], true)))
						|| $parameter->type_reference instanceof ast_variadic_type_reference)) {
					throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Cooperative frames require an int, byte, bool, float, string, nullable int, nullable int16, nullable bool, nullable float, nullable string, int- or string-backed enum, shared record, unique record, weak record, flat scalar record, scalar payload enum, packed mixed or dynamic, vector<int>, vector<bool>, hash<int,int>, or hash<string,int> value parameter');
				}
				if ($is_producer && $parameter_type instanceof callback_type_definition) {
					throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Callback parameters on yield producers are deferred');
				}
				if (($parameter_type instanceof intersection_type_definition || $parameter_type instanceof class_union_type_definition) && ($parameter->mode !== passing_mode::value || $parameter->default_value !== null || $is_producer)) {
					throw new diagnostic($parameter->source(), $parameter->byte_start(), ($parameter_type instanceof class_union_type_definition ? 'Union' : 'Intersection') . ' requires an ordinary required by-value parameter');
				}
				if ($parameter_type instanceof record_type_definition && $parameter->mode === passing_mode::reference
					&& !($declaration->has_virtual_dispatch() && !$declaration->is_async && !$is_producer && !$declaration->returns_reference
							&& (Type_Resolution::published_collection($parameter_type) !== null
								|| Type_Resolution::authored_dispatch_reference($parameter, $parameter_type)))
					&& (!$parameter_type->supports_inline_layout() || !$declaration->supports_direct_borrow()
						|| ($declaration->returns_reference && $parameter_type->declaration instanceof ast_payload_enum_declaration))) {
					throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Writable inline record parameters require a direct synchronous call with an eligible borrow origin');
				}
				if ($parameter->type_reference instanceof ast_variadic_type_reference) {
					if (($declaration->parent instanceof ast_enum_declaration && !$declaration->is_static)
						|| $declaration->is_destructor() || $declaration->is_async || $is_producer) {
						throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Variadic parameters require a synchronous function or ordinary method with a supported vector element');
					}
					$source_pack = $declaration->source()->flavor === flavor::php && !$declaration->exported
						&& !$declaration->returns_reference && !$declaration->parent instanceof ast_method_owner
						&& !$declaration->generic_parameters && !$declaration->generic_arguments
						&& $parameter->mode === passing_mode::value
						&& Type_Resolution::authored_int_pack($parameter_type);
					if (!$source_pack) self::require_pack_type($parameter, $parameter_type);
				}
				$parameter->settle_type($parameter_type);
				if ($types_only) continue;
				if (($optional || $parameter->effective_default() !== null) && !($parameter->type_reference instanceof ast_variadic_type_reference)) {
					if ($parameter instanceof ast_field_parameter && $parameter->default_value === null && $field->initializer !== null) {
						$parameter->settle_default($field->conversion);
					} elseif ($parameter instanceof ast_field_parameter && ($parameter->default_value instanceof ast_collection_expression || $parameter->default_value instanceof ast_keyed_collection_expression)) {
						Preparation::field_collection($parameter->default_value, $parameter_type, $watcher, $symbols, $dependencies);
						$parameter->settle_default(value_conversion::identity);
					} else self::parameter_default($parameter, $symbols, $watcher, $dependencies);
					$optional = true;
				}
			} catch (diagnostic|diagnostic_group $error) {
				diagnostic_group::collect($errors, $error);
				if ($parameter === $declaration->parameters[0]) $first_parameter_unavailable = true;
			}
		}
		if ($errors === [] && !$types_only) {
			try {
				$reference_origin = $declaration->returns_reference ? self::reference_return_origin($declaration, $type) : null;
				$declaration->settle_return_type($type, $reference_origin);
				return;
			} catch (diagnostic|diagnostic_group $error) {
				diagnostic_group::collect($errors, $error);
			}
		}
		foreach ($declaration->parameters as $parameter) $parameter->reset_preparation();
		if ($errors !== []) diagnostic_group::raise($errors);
	}

	/** The packed PHP interface carries a caller-owned mixed snapshot through its ordinary slot. */
	private static function boxed_dispatch_parameter(ast_function_declaration $fn, ast_parameter_declaration $parameter,
		inline_box_type_definition $type): bool
	{
		return inline_box_type_definition::has_private_packed_history() && $type instanceof type_mixed
			&& $fn->source()->flavor === flavor::php && $fn->parent instanceof ast_record_declaration
			&& ($fn->parent->kind === record_kind::interface_type || $fn->is_override)
			&& $fn->has_receiver() && !$fn->is_async && !$fn->returns_reference && !$fn->exported && !$fn->generic_parameters
			&& $parameter->mode === passing_mode::value && $parameter->default_value === null
			&& !$parameter->type_reference instanceof ast_variadic_type_reference;
	}

	/** Named and contextual variadics share the same owned vector storage contract. */
	public static function require_pack_type(ast_parameter_declaration $parameter, ?type_definition $type): void
	{
		if (!Type_Resolution::supports_variadic_pack($type)) {
			throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Variadic parameter requires a supported vector element');
		}
	}

	/** Validate the optional suffix and prepare a default once against its declared type. */
	public static function parameter_default(ast_parameter_declaration $parameter, scope $symbols, dependency_watcher $watcher, ?Dependency_Watches $dependencies): void
	{
		$default = $parameter->default_value;
		if ($default === null) throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Required parameter follows optional parameter');
		$parameter_type = $parameter->type_def();
		if ($parameter->mode !== passing_mode::value) {
			throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Reference parameter defaults are deferred');
		}
		if ($default instanceof ast_new_expression && $default->source()->flavor === flavor::php) {
			$record = Type_Resolution::named($default->target, $symbols, $default->lexical_root()->scope->namespace, $watcher, $dependencies);
			if ($record === null || Resolved_Value::storage_mode($record) !== value_storage_mode::shared
				|| Resolved_Value::allows_absence($record) || Resolved_Value::record_owner($record)?->payload->declaration->kind !== record_kind::class_type
				|| $default->target instanceof ast_called_type_reference
				|| $default->arguments !== [] || $default->unpacked) {
				throw new diagnostic($default->source(), $default->byte_start(), 'Object parameter default requires new T() for a concrete class');
			}
			$payload = $record->payload;
			$payload->require_complete_value($default, true);
			$constructor = $payload->constructor();
			if ($constructor !== null) {
				$dependencies?->watch($symbols->entry($constructor->symbol_key()), $watcher);
				$context = $parameter->parent;
				while ($context->parent !== null && !($context instanceof ast_function_declaration)) $context = $context->parent;
				$constructor->require_access($context->parent ?? $context, $default, watcher: $watcher);
			}
			if ($payload->requires_constructor_inputs()) {
				throw new diagnostic($default->source(), $default->byte_start(), 'Object parameter default requires a constructor callable without arguments: ' . $payload->name);
			}
			if ($constructor !== null && $constructor->parameters !== []) {
				$dependencies?->watch($symbols->entry($payload->declaration->symbol_key()), $watcher, dependency_use::object_default_factory->value);
			}
			$default->settle_construction($record, []);
			$parameter->settle_default($parameter_type->prepare_conversion($default, conversion_context::typed_destination));
			return;
		}
		if ($default instanceof ast_collection_expression && !($default instanceof ast_tuple_expression) && $default->elements === []
			&& Preparation::collection_default_type($parameter_type)) {
			Preparation::field_collection($default, $parameter_type, $watcher, $symbols, $dependencies);
			$parameter->settle_default(value_conversion::identity);
			return;
		}
		if (Resolved_Value::payload($parameter_type) instanceof enum_type_definition
			&& (!Resolved_Value::allows_absence($parameter_type) || $default instanceof ast_name_expression)) {
			if (!($default instanceof ast_name_expression)
				|| !Enum_Preparation::reference($default, $symbols, $watcher, $dependencies)) {
				throw new diagnostic($default->source(), $default->byte_start(), 'Enum parameter default requires an enum case');
			}
		} elseif (!Literal_Declaration_Preparation::bind_member_default($default, $parameter->parent->parent, $symbols, $watcher, $dependencies)) {
			if (!(($default instanceof ast_integer_expression) || ($default instanceof ast_float_expression)
				|| ($default instanceof ast_keyword_expression) || ($default instanceof ast_string_expression))) {
				throw new diagnostic($default->source(), $default->byte_start(), 'Parameter defaults require literals');
			}
			type_registry::prepare_literal($default);
		}
		if ($default->type_def()->scalar_kind() === value_kind::null
			&& Resolved_Value::record_owner($parameter_type) === $parameter_type && $parameter_type->accepts_null_default()) {
			$parameter->settle_default(value_conversion::empty_owner);
			return;
		}
		$parameter->settle_default($parameter_type->prepare_conversion($default, conversion_context::typed_destination));
	}

	/** A reference result borrows exactly one fixed writable parameter of the same type. */
	public static function reference_return_origin(statement_return_target $declaration, type_definition $type): int /** uint32 */
	{
		if ($declaration instanceof ast_function_declaration && $declaration->parent instanceof ast_method_owner && !$declaration->is_direct_final_method()) {
			throw new diagnostic($declaration->source(), $declaration->byte_start(), 'Method reference return requires a final non-overriding instance method');
		}
		$origin = null;
		foreach ($declaration->parameters as $index => $parameter) {
			if ($parameter->mode !== passing_mode::reference) continue;
			if ($origin !== null || $parameter->type_def() !== $type) {
				throw new diagnostic($declaration->source(), $declaration->byte_start(), 'Reference return requires exactly one writable parameter of the return type');
			}
			$origin = $index;
		}
		return $origin ?? throw new diagnostic($declaration->source(), $declaration->byte_start(),
			'Reference return requires exactly one writable parameter of the return type');
	}

	/** Prepare only this source's bodies, reading foreign signatures but never foreign executable syntax. */
	public static function bodies(ast_file_node $file, scope $symbols, ?Dependency_Watches $dependencies = null): void
	{
		$errors = [];
		foreach ($file->functions() as $declaration) {
			if ($declaration->is_static) continue;
			$node = $declaration;
			$node->return_type_def();
			if ($node->optional_body() === null) continue;
			try {
				(new Preparation())->function_body($node->body(), $symbols, null, $dependencies);
			} catch (diagnostic|diagnostic_group $error) {
				diagnostic_group::collect($errors, $error);
			}
		}
		if ($errors !== []) diagnostic_group::raise($errors);
	}
}
