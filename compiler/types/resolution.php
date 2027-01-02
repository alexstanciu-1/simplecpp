<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Resolve written types once at declaration/cast boundaries; generated registration owns available families and exports. */
final class Type_Resolution
{
	private const string VARIADIC_FAMILY = 'vector';

	/** Contextual packs must have the same canonical storage as a written T... signature. */
	public static function supports_variadic_pack(?type_definition $type): bool
	{
		if ($type === null) return false;
		$published = self::published_collection($type) ?? $type;
		return $published instanceof sequence_initializer_type
			&& self::collection(self::VARIADIC_FAMILY, $published->write_type(), null) === $published;
	}

	/** Runtime 2 builds this pack as the ordinary authored integer vector. */
	public static function authored_int_pack(?type_definition $type): bool
	{
		return Generic_Policy::projected_locals() && library_collection::authored_vector($type, type_int64::instance());
	}

	/** Pack eligibility belongs to the source publication. Use the actual element identity in the body. */
	public static function pack_element(type_definition $type): type_definition
	{
		if ($type instanceof published_collection_application) {
			return $type->standard_arguments()?->collection_element() ?? throw new \LogicException('Unpublished variadic pack');
		}
		return $type instanceof standard_collection_arguments ? $type->collection_element() : $type->write_type();
	}

	/** Runtime types resolve directly. Application types register a body watch even when lookup fails. */
	public static function local(ast_type_reference $syntax, scope $symbols, ast_function_body $body, ?Dependency_Watches $dependencies): ?type_definition
	{
		return self::storage($syntax, $symbols, $body->scope->namespace, $body, $dependencies);
	}

	/** Fixed extents currently have inline local and field storage only. */
	public static function storage(ast_type_reference $syntax, scope $symbols, ?string $namespace, dependency_watcher $watcher,
		?Dependency_Watches $dependencies): ?type_definition
	{
		if ($syntax->name === 'function' && $syntax->first_child !== null) {
			return callable_signature_index::element(self::callback_signature($syntax, $symbols, $namespace, $watcher, $dependencies));
		}
		$bound = $syntax->first_child?->next_sibling;
		if ($syntax->name !== 'buffer' && $bound instanceof ast_extent_reference) {
			$element = self::storage($syntax->first_child, $symbols, $namespace, $watcher, $dependencies);
			if ($element !== type_uint8::instance() && !($element instanceof fixed_array_type)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Inline fixed-array storage requires byte elements');
			}
			if ($bound instanceof ast_extent_literal) {
				$extent = $bound->extent;
			} else {
				$entry = $symbols->entry($bound->lexical_root()->constant_key($bound->name));
				$dependencies?->watch($entry, $watcher);
				$constant = $entry->declaration();
				if (!($constant instanceof ast_constant_declaration) || $constant->type_def() !== type_int64::instance()) {
					throw new diagnostic($bound->source(), $bound->byte_start(), 'Fixed-array extent requires a namespace integer constant: ' . $bound->name);
				}
				$extent = $constant->constant();
				if ($extent < 0) {
					throw new diagnostic($bound->source(), $bound->byte_start(), 'Fixed-array extent must be non-negative');
				}
			}
			return fixed_array_type::resolve($element, $bound, $extent);
		}
		$type = self::named($syntax, $symbols, $namespace, $watcher, $dependencies);
		if ($watcher instanceof record_type_definition && $type?->result_protocol() !== null) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Result protocols cannot be stored in fields or static properties');
		}
		return $type;
	}

	/** Resolve runtime signature types directly; callables watch the nominal records named in their signatures. */
	public static function signature(ast_type_reference $syntax, scope $symbols, ast_function_declaration $function,
		?Dependency_Watches $dependencies, bool $allow_void = false, ?dependency_watcher $watcher = null): ?type_definition
	{
		$watcher ??= $function;
		if ($syntax->first_child?->next_sibling instanceof ast_extent_reference && $syntax->parent instanceof ast_parameter_declaration
			&& $syntax->parent->mode === passing_mode::readonly_reference) {
			return self::storage($syntax, $symbols, $function->namespace, $watcher, $dependencies);
		}
		if ($syntax->name === 'function' && $syntax->first_child !== null) {
			$parameter = $syntax->parent;
			$is_parameter = $parameter instanceof ast_parameter_declaration && $parameter->parent === $function;
			if ($is_parameter && ($parameter->mode === passing_mode::reference || $parameter->default_value !== null)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Owned callable parameters require a value or readonly input without a default');
			}
			if ($is_parameter || ($syntax === $function->return_type_reference && !$function->returns_reference)) {
				$function->watch_signature($dependencies);
				return callable_signature_index::element(self::callback_signature($syntax, $symbols, $function->namespace, $watcher, $dependencies));
			}
		}
		if ($syntax instanceof ast_compound_type_reference) {
			if ($syntax->name === '|') {
				if ($watcher === $function) $function->watch_signature($dependencies);
				return self::class_union($syntax, $symbols, $function->namespace, $watcher, $dependencies);
			}
			$left = self::signature($syntax->first_child, $symbols, $function, $dependencies, watcher: $watcher);
			$right = self::signature($syntax->first_child->next_sibling, $symbols, $function, $dependencies, watcher: $watcher);

			if (Resolved_Value::required_shared_payload($left) !== null && Resolved_Value::required_shared_payload($right) !== null) {
				if ($left->payload->declaration->kind === record_kind::interface_type) [$left, $right] = [$right, $left];
				if ($left->payload->declaration->kind === record_kind::class_type && $right->payload->declaration->kind === record_kind::interface_type) {
					return $left->payload->intersection($right);
				}
			}
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Intersection requires one required class and one interface');
		}
		if ($allow_void && $syntax->name === 'never' && $syntax->first_child === null && $syntax->source()->flavor === flavor::php) {
			if ($function->is_async || $function->returns_reference || $function->has_virtual_dispatch()
				|| $function instanceof ast_file_body) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'never requires a direct synchronous by-value function or method');
			}
			return type_never::instance();
		}
		if ($allow_void && $syntax->name === Iterator_Contract::NAME) {
			if ($function->parent instanceof ast_method_owner) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Yield producers must be free functions');
			}
			$first = $syntax->first_child;
			$second = $first?->next_sibling;
			if ($first === null || $second?->next_sibling !== null) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Expected Iterator<Value> or Iterator<Value,Key>');
			}
			$element = self::signature($first, $symbols, $function, $dependencies);
			$key = $second === null ? null : self::signature($second, $symbols, $function, $dependencies);
			if ($element === null || ($second !== null && $key === null)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unknown yield output type');
			}
			if ($element instanceof inline_box_type_definition || $key instanceof inline_box_type_definition) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Inline boxed scalars have no published yield transport');
			}
			if ($element instanceof record_type_definition || $key instanceof record_type_definition) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Inline struct yield outputs are deferred');
			}
			return new generator_type_definition($function, $element, $key);
		}
		if ($syntax->name === 'cursor' && $syntax->first_child !== null && $syntax->source()->flavor === flavor::php) {
			$parameter = $syntax->parent;
			$name = $syntax->first_child;
			$is_parameter = $parameter instanceof ast_parameter_declaration && $parameter->parent === $function;
			$is_result = $allow_void && $syntax === $function->return_type_reference;
			if ((!$is_parameter && !$is_result) || $name->next_sibling !== null || $name->first_child !== null
				|| ($is_result && ($function->is_async || $function->returns_reference || $function->parent instanceof ast_method_owner))) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'cursor<producer> requires a function parameter or a synchronous free-function value return');
			}
			$entry = $symbols->entry($name->lexical_root()->function_key($name->name));
			if ($watcher === $function) $function->watch_signature($dependencies);
			$dependencies?->watch($entry, $watcher);
			$producer = $entry->declaration();
			if (!$producer instanceof ast_function_declaration || $producer->is_async || $producer->is_generic_template()
				|| !ast_function_declaration::produces_iterator($producer)) {
				throw new diagnostic($name->source(), $name->byte_start(), 'cursor requires a named synchronous yield producer');
			}
			return self::signature($producer->return_type_reference, $symbols, $producer, $dependencies, true, $watcher);
		}
		if (in_array($syntax->name, ['shared', 'weak', 'unique', 'value'], true) && $syntax->first_child !== null) {
			if ($watcher === $function) $function->watch_signature($dependencies);
			return self::record_storage($syntax, $symbols, $function->namespace, $watcher, $dependencies);
		}
		if ($syntax->name === 'nullable' && $watcher === $function) $function->watch_signature($dependencies);
		$optional = self::optional_type($syntax, $symbols, $function->namespace, $watcher, $dependencies);
		if ($optional !== null) return $optional;
		if ($syntax->first_child !== null && $watcher === $function) $function->watch_signature($dependencies);
		$type = self::resolve($syntax, $allow_void, $symbols, $function->namespace, $watcher, $dependencies);
		if ($type instanceof aggregate_result_type_definition && $allow_void) {
			if ($function->returns_reference) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Authored result storage requires a by-value return');
			}
			if (aggregate_result_type_definition::authored_unique($type->family, $type->payload_type)) {
				$cooperative = $type->supports_cooperative_unique_result();
				if (($function->is_async && (!$cooperative || $function->parent instanceof ast_method_owner))
					|| $function->generic_parameters || $function->exported
					|| $function->parent instanceof ast_record_declaration || $function->optional_body() === null) {
					$message = $function->is_async && $cooperative
						? 'Unique results require a private non-generic source-defined free function'
						: 'Unique results require a synchronous source-defined free function';
					throw new diagnostic($syntax->source(), $syntax->byte_start(), $message);
				}
			}
		}
		if ($type !== null) return $type;
		if ($watcher === $function) $function->watch_signature($dependencies);
		$type = self::application($syntax, $symbols, $watcher, $dependencies);
		if ($type instanceof record_type_definition) $type->require_complete_value($syntax);
		return $type;
	}

	/** Resolve union arms through stable nominal entries after all class ancestry has settled. */
	public static function class_union(ast_compound_type_reference $syntax, scope $symbols, ?string $namespace,
		dependency_watcher $watcher, ?Dependency_Watches $dependencies): class_union_type_definition
	{
		$first = $syntax->first_child;
		$left = self::named($first, $symbols, $namespace, $watcher, $dependencies);
		$right = self::named($first->next_sibling, $symbols, $namespace, $watcher, $dependencies);
		if (Resolved_Value::required_shared_payload($left) !== null && Resolved_Value::required_shared_payload($right) !== null
			&& $left !== $right
			&& $left->payload->declaration->kind === record_kind::class_type && $right->payload->declaration->kind === record_kind::class_type) {
			$union = $left->payload->class_union($right->payload);
			if ($union !== null) return $union;
		}
		throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Union requires two distinct required classes with a common class base');
	}

	/** Settle one signature at the parameter boundary with the same component lookup as a direct function. */
	public static function callback(ast_parameter_declaration $parameter, scope $symbols, ast_function_declaration $function,
		dependency_watcher $watcher, ?Dependency_Watches $dependencies): callback_type_definition
	{
		$syntax = $parameter->type_reference;
		if ($parameter->mode !== passing_mode::value || $parameter->default_value !== null || $function->has_receiver()) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Callback parameters must be required by-value parameters of free functions or static methods');
		}
		if ($watcher === $function) $function->watch_signature($dependencies);
		return self::callback_signature($syntax, $symbols, $function->namespace, $watcher, $dependencies);
	}

	/** Resolve the ordered components shared by function-pointer callbacks and owned callable locals. */
	private static function callback_signature(ast_type_reference $syntax, scope $symbols, ?string $namespace,
		dependency_watcher $watcher, ?Dependency_Watches $dependencies): callback_type_definition
	{
		$types = [];
		$modes = [];
		$variadic = null;
		$boxed_part = $owner_part = $collection_part = null;
		for ($part = $syntax->first_child; $part !== null; $part = $part->next_sibling) {
			$type = self::named($part, $symbols, $namespace, $watcher, $dependencies, $types === [], allow_owned_callable: $types === []);
			if ($types !== [] && $type !== null) self::require_parameter($type, $part);
			if ($part instanceof ast_variadic_type_reference) {
				if ($types === [] || !self::supports_variadic_pack($type)) {
					throw new diagnostic($part->source(), $part->byte_start(), 'Variadic marker requires a trailing input with a supported vector element');
				}
				$variadic = count($types) - 1;
			}
			if (!$part instanceof ast_variadic_type_reference && !self::callback_component($type, $part instanceof ast_callable_reference_component ? $part->mode : passing_mode::value)) {
				$regex_row = $syntax->name === 'function' && count($types) === 1 && $types[0] === type_string::instance()
					&& $part->next_sibling === null && !$part instanceof ast_callable_reference_component
					&& !$syntax->first_child instanceof ast_callable_reference_component
					&& $syntax->root()->type_availability->allows_scoped_regex_callback($type);
				$boxed_row = $syntax->name === 'function' && $type instanceof inline_box_type_definition
					&& inline_box_type_definition::has_private_packed_history();
				$owned_record = $syntax->name === 'function' && !$part instanceof ast_callable_reference_component
					&& (Library_Opaque_Record::has_single_owner_layout($type) || Library_Inline_Record::is_process_output($type));
				$writable_collection = $part instanceof ast_callable_reference_component
					&& $part->mode === passing_mode::reference && self::writable_callback_collection($type);
				if ($boxed_row && !$regex_row) $boxed_part = $part;
				if ($owned_record) $owner_part = $part;
				if ($writable_collection) $collection_part = $part;
				if (!$regex_row && !$boxed_row && !$owned_record && !$writable_collection) {
					throw new diagnostic($part->source(), $part->byte_start(), 'Unsupported callback signature component: ' . $part->spelling());
				}
			}
			if ($part instanceof ast_callable_reference_component) {
				if ($part->mode === passing_mode::readonly_reference && ($types === [] || $type === type_void::instance())) {
					throw new diagnostic($part->source(), $part->byte_start(), 'Read-only callable references require a value input');
				}
				if ($types !== []) $modes[count($types) - 1] = $part->mode;
			}
			$types[] = $type;
		}
		$result = array_shift($types);
		$origin = null;
		if ($syntax->first_child instanceof ast_callable_reference_component) {
			$writable = array_keys($modes, passing_mode::reference, true);
			$origin = $writable[0] ?? null;
			if (count($writable) !== 1 || $types[$origin] !== $result) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Reference return requires exactly one writable parameter of the return type');
			}
		}
		$signature = new callback_type_definition($result, $types, $modes, $origin, $variadic);
		if ($boxed_part !== null && !self::boxed_transform_callback($signature)) {
			throw new diagnostic($boxed_part->source(), $boxed_part->byte_start(), 'Unsupported callback signature component: ' . $boxed_part->spelling());
		}
		if ($owner_part !== null && !self::managed_record_callback($signature)) {
			throw new diagnostic($owner_part->source(), $owner_part->byte_start(), 'Unsupported callback signature component: ' . $owner_part->spelling());
		}
		if ($collection_part !== null && !self::borrowed_collection_callback($signature)) {
			throw new diagnostic($collection_part->source(), $collection_part->byte_start(), 'Unsupported callback signature component: ' . $collection_part->spelling());
		}
		return $signature;
	}

	/** Packed transforms pass one independent boxed value and return a predicate or the same family. */
	public static function boxed_transform_callback(callback_type_definition $type): bool
	{
		$input = $type->inputs[0] ?? null;
		return inline_box_type_definition::has_private_packed_history() && $input instanceof inline_box_type_definition
			&& $type->inputs === [$input] && $type->input_mode(0) === passing_mode::value
			&& $type->variadic_slot === null && $type->reference_origin === null
			&& (($type->result->scalar_kind() === value_kind::boolean) || ($type->result === $input));
	}

	/** A result protocol belongs to the return slot, never to an input slot. */
	public static function require_parameter(type_definition $type, ast_node $site): void
	{
		if ($type->result_protocol() !== null) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Result parameters are unavailable; pass the extracted payload');
		}
	}

	/** Use the verified managed collection transport for ordinary by-value callbacks. */
	public static function authored_callback_collection(?type_definition $type): bool
	{
		if (!Generic_Policy::projected_locals() || !$type instanceof published_collection_application) return false;
		// The published vector call adapters also serve profiles without compact collection slots.
		if (self::callback_position($type, 'positions')
			|| self::authored_callback_hash($type)) return true;
		return self::authored_value_call_collection($type);
	}

	/** The qualified word hash keeps its compiler-selected source origin. */
	public static function authored_callback_hash(type_definition $type): bool
	{
		if (!Generic_Policy::projected_locals() || !$type instanceof published_collection_application) return false;
		$arguments = $type->source_arguments();
		return $arguments?->collection_key() !== null
			&& Collection_Transport::matches('callback', 'entries', $arguments->collection_element(), $arguments->collection_key());
	}

	private static function callback_position(type_definition $type, string $role): bool
	{
		$shape = library_collection::authored($type);
		return $shape && $shape->collection_key() === null && Collection_Transport::matches('callback', $role, $shape->collection_element());
	}

	/** The writable callback argument uses an existing verified collection slot. */
	public static function writable_callback_collection(?type_definition $type): bool
	{
		return $type !== null && Generic_Policy::projected_locals() && (self::authored_callback_hash($type)
			|| self::callback_position($type, 'writable_positions'));
	}

	/** One readonly view and one writable reference can alias the same ordinary slot. */
	public static function borrowed_collection_callback(callback_type_definition $type): bool
	{
		$input = $type->inputs[0] ?? null;
		return $input !== null && $type->inputs === [$input, $input] && $type->result === type_int64::instance()
			&& $type->input_mode(0) === passing_mode::readonly_reference && $type->input_mode(1) === passing_mode::reference
			&& $type->reference_origin === null && $type->variadic_slot === null && self::writable_callback_collection($input);
	}

	/** Ordinary readonly word callbacks borrow the caller's qualified collection slot. */
	public static function authored_readonly_callback_collection(type_definition $type): bool
	{
		if (!Generic_Policy::projected_locals()) return false;
		if (self::authored_callback_hash($type)
			|| self::callback_position($type, 'positions')) return true;
		if (!self::authored_value_call_collection($type)) return false;
		$arguments = $type->source_arguments();
		$key = $arguments->collection_key();
		return $key === null ? Collection_Transport::matches('callback', 'readonly_positions', $arguments->collection_element())
			: Collection_Transport::matches('callback', 'readonly_entries', $arguments->collection_element(), $key);
	}

	/** An owned callable can stage verified managed inputs and return one owned record slot. */
	public static function managed_record_callback(callback_type_definition $type): bool
	{
		if (self::process_output_callback($type)) return true;
		if ($type->reference_origin !== null || $type->variadic_slot !== null
			|| !Library_Opaque_Record::has_single_owner_layout($type->result)) return false;
		foreach ($type->inputs as $index => $input) {
			$mode = $type->input_mode($index);
			if ($mode === passing_mode::value && (Library_Opaque_Record::has_single_owner_layout($input)
				|| in_array($input, [type_int64::instance(), type_bool::instance()], true))) continue;
			if ($mode === passing_mode::readonly_reference && library_collection::authored_vector($input, type_int64::instance())) continue;
			return false;
		}
		return true;
	}

	/** Process snapshots use by-value record input and result delivery on the selected shapes. */
	public static function process_output_callback(callback_type_definition $type): bool
	{
		if ($type->reference_origin !== null || $type->variadic_slot !== null
			|| count($type->inputs) > 1 || ($type->inputs && $type->input_mode(0) !== passing_mode::value)) return false;
		$input = $type->inputs[0] ?? null;
		if (Library_Inline_Record::is_process_output($type->result)) {
			return $input === null || $input === type_bool::instance() || $input === $type->result;
		}
		return $type->result === type_int64::instance() && Library_Inline_Record::is_process_output($input);
	}

	/** The direct lexical word ABI carries scalars without an owning argument slot. */
	public static function lexical_word_transport(type_definition $type): bool
	{
		return $type->integer_value_bits() !== null
			|| in_array($type->scalar_kind(), [value_kind::boolean, value_kind::floating], true);
	}

	/** Words, text and retained handles have synchronous lexical value delivery. */
	public static function lexical_value_transport(type_definition $type): bool
	{
		if (self::lexical_word_transport($type) || $type->scalar_kind() === value_kind::string) return true;
		$owner = Resolved_Value::record_owner($type);
		return $owner !== null && Resolved_Value::storage_mode($owner) === value_storage_mode::shared
			&& !$owner->payload->exception_descendant();
	}

	/** A lexical entry receives a snapshot or a borrowed slot from its enclosing scope. */
	public static function lexical_capture_transport(ast_lambda_expression $lambda): bool
	{
		if ($lambda->type_def()->borrows_receiver) return false;
		foreach ($lambda->captures as $capture) {
			$type = $capture->type_def();
			if ($lambda->inferred_local() && $type instanceof record_type_definition && $type->declaration->is_data
				&& Element_Provider::writable_product($type) && ($capture->by_reference || $type->supports_value_copy())
				&& array_all($type->declaration->fields, static fn($field) => self::lexical_value_transport($field->type_def()))) continue;
			if ($capture->by_reference) {
				if ($lambda->inferred_local() && self::authored_value_call_collection($type)) continue;
				if (!self::lexical_value_transport($type)) return false;
			} elseif (!$type->supports_value_copy()
				|| (!self::lexical_value_transport($type) && !self::authored_value_call_collection($type))) return false;
		}
		return true;
	}

	/** Concrete inputs report invalid parameters at their spelling. A failed substitution declines its binding. */
	public static function callback_input(?type_definition $type, passing_mode $mode, ?ast_node $site = null): bool
	{
		if ($type === null) return false;
		if ($site !== null) self::require_parameter($type, $site);
		elseif ($type->result_protocol() !== null) return false;
		return self::callback_component($type, $mode);
	}

	/** Standard provider applications retain the published collection signature permissions. */
	public static function callback_component(?type_definition $type, passing_mode $mode = passing_mode::value): bool
	{
		if ($mode === passing_mode::value && self::authored_callback_collection($type)) return true;
		if ($type !== null) $type = self::published_collection($type) ?? $type;
		return $type?->supports_callback_component($mode) ?? false;
	}

	/** Select storage for a nominal record without changing its declaration or the default for other uses. */
	private static function record_storage(ast_type_reference $syntax, scope $symbols, ?string $namespace,
		dependency_watcher $watcher, ?Dependency_Watches $dependencies): record_handle_definition|record_type_definition
	{
		$child = $syntax->first_child;
		if ($syntax->name === 'value') {
			$target = $child->next_sibling === null && $child->first_child === null
				? self::named($child, $symbols, $namespace, $watcher, $dependencies) : null;
			if (Resolved_Value::required_shared_payload($target)?->declaration->kind !== record_kind::class_type) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'value requires one concrete class');
			}
			$target->payload->require_complete_value($syntax, true);
			$dependencies?->inline_class($watcher, $target->payload, $syntax);
			return $target->payload;
		}
		if ($child->next_sibling === null) {
			$payload = self::named($child, $symbols, $namespace, $watcher, $dependencies);
			$record = Resolved_Value::declared_record($payload);
			if ($record !== null && ($owner = $record->written_owner($syntax, $payload)) !== null) return $owner;
		}
		throw new diagnostic($syntax->source(), $syntax->byte_start(), ucfirst($syntax->name) . ' type requires one struct payload: ' . $syntax->spelling());
	}

	/** Share canonical lookup and missing-symbol watches between local and inline field declarations. */
	public static function named(ast_type_reference $syntax, scope $symbols, ?string $namespace, dependency_watcher $watcher,
		?Dependency_Watches $dependencies, bool $allow_void = false, bool $allow_owned_callable = false): ?type_definition
	{
		if ($allow_owned_callable && $syntax->name === 'function' && $syntax->first_child !== null) {
			return callable_signature_index::element(self::callback_signature($syntax, $symbols, $namespace, $watcher, $dependencies));
		}
		if (in_array($syntax->name, ['shared', 'weak', 'unique', 'value'], true) && $syntax->first_child !== null) {
			return self::record_storage($syntax, $symbols, $namespace, $watcher, $dependencies);
		}
		$optional = self::optional_type($syntax, $symbols, $namespace, $watcher, $dependencies);
		if ($optional !== null) return $optional;
		$type = self::resolve($syntax, $allow_void, $symbols, $namespace, $watcher, $dependencies);
		if ($type !== null) return $type;
		return self::application($syntax, $symbols, $watcher, $dependencies);
	}

	/** Resolve the nullable element once, then select its nominal owner or published runtime carrier. */
	private static function optional_type(ast_type_reference $syntax, scope $symbols, ?string $namespace,
		dependency_watcher $watcher, ?Dependency_Watches $dependencies): ?type_definition
	{
		if ($syntax->name !== 'nullable' || $syntax->first_child === null || $syntax->first_child->next_sibling !== null) return null;
		$child = $syntax->first_child;
		$target = self::named($child, $symbols, $namespace, $watcher, $dependencies)
			?? throw new diagnostic($child->source(), $child->byte_start(), 'Unknown or unsupported type: ' . $child->spelling());
		if ($target instanceof record_type_definition) {
			$target->require_complete_value($child);
			$target->require_carrier_storage($syntax);
			$reserved = nullable_record_type_definition::authored_reserved_owner($target);
			if ($reserved !== null) {
				$family = $reserved['payload'];
				if ($syntax->parent instanceof ast_global_declaration) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), "Nullable {$family}s require local or instance storage");
				}
				if (!nullable_record_type_definition::supports_reserved_owner($target)
					&& !(self::source_collection_result_site($syntax) && self::open_vector_carrier($target))) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), "Nullable $family element lifetime is outside the compact pilot");
				}
			}
			if ($reserved === null && !self::published_collection_carrier('nullable', $target)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unavailable runtime specialization: ' . $syntax->spelling());
			}
		} elseif (Resolved_Value::owner_mode($target) !== null && Resolved_Value::required_shared_payload($target) === null) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'An explicit record handle cannot be nullable');
		}
		if ($target instanceof generic_parameter_type) {
			return $target->nullable_type() ?? throw new diagnostic($child->source(), $child->byte_start(),
				'No nullable payload guarantee for type parameter ' . $target->name);
		}
		if ($target->result_protocol() || Resolved_Value::optional_payload($target)) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(),
				'Unavailable runtime specialization: ' . $syntax->spelling() . ' (nullable cannot wrap another nullable or a result)');
		}
		return self::nullable_value($target) ?? throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unavailable runtime specialization: ' . $syntax->spelling());
	}

	/** Inspect a published contract without leaking its native storage into a provider application. */
	public static function published_collection(type_definition $type): ?type_definition
	{
		if (!$type instanceof published_collection_application || !($arguments = $type->standard_arguments())) return null;
		$element = $arguments->collection_element();
		return self::collection($arguments->collection_family(), self::published_collection($element) ?? $element, $arguments->collection_key());
	}

	/** Qualified compact collections use ordinary managed record call slots. */
	public static function authored_value_call_collection(type_definition $type, bool $dispatch_result = false): bool
	{
		if (!Generic_Policy::projected_locals() || !Generic_Policy::compact_buffers() || !$type instanceof published_collection_application
			|| !$type->supports_value_copy() || ($type->storage_facts() & Value_Storage::MANAGED) === 0) return false;
		$arguments = $type->source_arguments();
		if (!$arguments) return false;
		$element = $arguments->collection_element();
		$key = $arguments->collection_key();
		if ($dispatch_result && ($key === null || Collection_Transport::matches('snapshot', 'shared_result_keys', $key))) {
			// Retained class results need a separate range lifetime proof.
			$owner = Resolved_Value::record_owner($element);
			if (Resolved_Value::required_shared_payload($owner)?->declaration->kind === record_kind::class_type && Element_Provider::range($element)) return true;
		}
		if ($key !== null) return Collection_Transport::matches('snapshot', 'entries', $element, $key);
		return Collection_Transport::matches('snapshot', 'positions', $element)
			|| self::authored_value_call_vector_record($element);
	}

	/** The qualified text row uses the provider's ordinary composed copy and drop. */
	private static function authored_value_call_vector_record(type_definition $element): bool
	{
		if (!$element instanceof record_type_definition || $element->declaration->kind !== record_kind::structure
			|| $element->declaration->method('__construct') || $element->declaration->method('__destruct')
			|| !Element_Provider::composed_record($element)) return false;
		$fields = array_values($element->declaration->fields);
		return count($fields) === 2 && Collection_Transport::matches('snapshot', 'record_fields', $fields[0]->storage_type(), $fields[1]->storage_type());
	}

	/** These synchronous writable parameters use ordinary caller-owned places. */
	public static function authored_dispatch_reference(ast_parameter_declaration $parameter, ?type_definition $resolved_type = null): bool
	{
		$method = $parameter->parent;
		if (!Generic_Policy::projected_locals() || !$method instanceof ast_function_declaration
			|| $method->is_async || $method->returns_reference || $parameter->mode !== passing_mode::reference) return false;
		$type = $resolved_type ?? $parameter->type_def();
		if (Collection_Transport::matches('dispatch', 'ref_scalars', $type)) return true;
		if (!$type instanceof record_type_definition || !$type->supports_inline_layout()) return false;
		$arguments = $type->source_arguments();
		return $arguments?->collection_key() !== null
			&& Collection_Transport::matches('dispatch', 'ref_entries', $arguments->collection_element(), $arguments->collection_key());
	}

	/** The erased input slot receives the caller's independent managed snapshot. */
	public static function authored_dispatch_snapshot(ast_parameter_declaration $parameter): bool
	{
		$method = $parameter->parent;
		return $method instanceof ast_function_declaration && !$method->is_async && !$method->returns_reference
			&& $parameter->mode === passing_mode::value && !$parameter->type_reference instanceof ast_variadic_type_reference
			&& self::authored_value_call_collection($parameter->type_def());
	}

	/** Read source admission from the active publication. Preserve the applied record identity for storage. */
	private static function published_collection_carrier(string $family, type_definition $payload): bool
	{
		$record = Resolved_Value::payload($payload);
		if (!$record instanceof record_type_definition || $record->application?->origin->standard_family === null) return true;
		$collection = self::published_collection($record);
		if ($collection === null) return false;
		if ($family === 'nullable') return self::nullable_value($collection) !== null;
		return $record === $payload && type_registry::specialize($family, $collection) !== null;
	}

	/** Select a resolved payload's published optional representation. */
	public static function nullable_value(type_definition $target): ?type_definition
	{
		if ($target instanceof nullable_provider) return $target->nullable_type();
		if ($target instanceof application_vector_type) return $target->optional_owner_collection($target->element_type);
		if ($target instanceof application_hash_type && $target->key_type === type_string::instance()) {
			return $target->optional_owner_collection($target->value_type);
		}
		return type_registry::specialize('nullable', $target);
	}

	/** Subscribe to the stable nominal key, including a missing declaration that may be added later. */
	private static function application(ast_type_reference $syntax, scope $symbols, dependency_watcher $watcher,
		?Dependency_Watches $dependencies): ?type_definition
	{
		$file = $syntax->lexical_root();
		$key = $file->type_key($syntax->name);
		if ($syntax->name === 'self' && $file->source()->flavor === flavor::php) {
			$node = $syntax->parent;
			while ($node instanceof ast_type_reference || $node instanceof ast_parameter_declaration) $node = $node->parent;
			if (($node instanceof ast_function_declaration && $node->parent instanceof ast_enum_declaration)
				|| ($node instanceof ast_global_declaration && $node->parent instanceof ast_record_declaration)) {
				$key = $node->parent->symbol_key();
			}
		}
		$entry = self::type_symbol($file, $key, $symbols, $watcher, $dependencies);
		$record = $entry->declaration();
		if ($record instanceof ast_generic_record_declaration) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(),
				self::arity_message($syntax->name, count($record->generic_parameters)));
		}
		if ($record instanceof ast_type_declaration) {
			if ($record->lexical_root() !== $file && $record->lexical_root()->type_availability->source_collection === 'weak_identity') {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Private collection storage');
			}
			return $record->type_definition();
		}
		$name = Stringable_Contract::NAME;
		if ($symbols->stringable !== null && ($key === 'class:' . $name
			|| ($syntax->name === $name && $file->imported_type_target($name) === null))) {
			return $symbols->stringable->type_definition();
		}
		// Omitted exports are hints only. A source declaration and its watch take precedence.
		$target = $file->imported_type_target($syntax->name) ?? ltrim($syntax->name, '\\');
		$module = type_registry::required_module($target);
		if ($module !== null) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(),
				$file->type_availability->unavailable_type($target, $module));
		}
		return self::core_class($syntax->root(), $syntax->name);
	}

	/** An application declaration wins. Keep watching its name while the opt-in alias is in use. */
	private static function type_symbol(ast_file_node $file, string $key, scope $symbols, dependency_watcher $watcher,
		?Dependency_Watches $dependencies): symbol_entry
	{
		$entry = $symbols->entry($key);
		$dependencies?->watch($entry, $watcher);
		if (!str_starts_with($key, 'class:')) return $entry;
		$types = $file->type_availability;
		$family = $types->source_collection_alias(substr($key, strlen('class:')));
		if ($family === null || $entry->declaration() !== null) return $entry;
		$provider = $symbols->entry($types->collection_symbol($family));
		$dependencies?->watch($provider, $watcher);
		return $provider;
	}

	/** Core-class fallback follows imports and honors a source declaration found by the caller. */
	public static function core_class(ast_file_node $file, string $name): ?type_exception
	{
		$type = type_registry::exception();
		if ($type === null) return null;
		$key = $file->type_key($name);
		if ($key === 'class:' . $type->name) return $type;
		return $name === $type->name && $file->imported_type_target($name) === null ? $type : null;
	}

	/** Translate an explicit PHP root or import to a registered name, preserving nominal lookup precedence. */
	private static function builtin_spelling(ast_type_reference $syntax, ?scope $symbols, ?dependency_watcher $watcher,
		?Dependency_Watches $dependencies): string
	{
		$name = $syntax->name;
		$file = $syntax->lexical_root();
		$target = str_starts_with($name, '\\') ? substr($name, 1) : $file->imported_type_target($name);
		if ($target === null || !self::registered_builtin($target, $file->type_availability)) return $name;
		if ($symbols !== null) {
			$entry = $symbols->entry('class:' . $target);
			if ($watcher instanceof ast_function_declaration) $watcher->watch_signature($dependencies);
			if ($watcher !== null) $dependencies?->watch($entry, $watcher);
			if ($entry->declaration() !== null) return $name;
		}
		return $target;
	}

	/** Recognize registered concrete names and generic families without forming a specialization. */
	public static function registered_builtin(string $name, ?type_availability $availability = null): bool
	{
		return isset($availability->standard_collections[$name])
			|| ($name === 'segment_range' && $availability?->runtime_worker_batch)
			|| type_registry::resolve($name) !== null || type_registry::generic_arity($name) !== null;
	}

	/** Preserve established one- and two-argument diagnostics for builtins and user declarations. */
	public static function arity_message(string $family, int $arity /** uint32 */): string
	{
		$count = match ($arity) {
			1 => 'one argument',
			2 => 'two arguments',
			default => "$arity arguments",
		};
		return "Type requires exactly $count: $family";
	}

	/** A completion observer receives one Boolean and has no result payload. */
	public static function boolean_observer(callback_type_definition $signature): bool
	{
		return $signature->result === type_void::instance() && $signature->inputs === [type_bool::instance()]
			&& $signature->input_mode(0) === passing_mode::value && $signature->reference_origin === null && $signature->variadic_slot === null;
	}

	/** Vector observers and word callables use their checked scalar entry. The collection declaration checks the key. */
	private static function source_collection_callable(callback_type_definition $signature, ?type_definition $key): bool
	{
		if ($key === null && self::boolean_observer($signature)) return true;
		return $signature->result === type_int64::instance()
			&& ($signature->inputs === [] || ($signature->inputs === [type_int64::instance()]
				&& $signature->input_mode(0) === passing_mode::value))
			&& $signature->reference_origin === null && $signature->variadic_slot === null;
	}

	/** Preserve simple-name lookup; validate arity and resolve each argument once before specialization lookup. */
	public static function resolve(ast_type_reference $syntax, bool $allow_void = false, ?scope $symbols = null,
		?string $namespace = null, ?dependency_watcher $watcher = null, ?Dependency_Watches $dependencies = null): ?type_definition
	{
		$family = $syntax->name;
		if ($syntax instanceof ast_variadic_type_reference) $family = self::VARIADIC_FAMILY;
		elseif ($syntax->source()->flavor === flavor::php) $family = self::builtin_spelling($syntax, $symbols, $watcher, $dependencies);
		$sparse = $family === 'sparse_buffer' && ($syntax->lexical_root()->type_availability->buffer_operations
			|| $syntax->lexical_root()->type_availability->layout_products !== null);
		$arity = $sparse ? 1 : type_registry::generic_arity($family);
		$child = $syntax->first_child;
		$record_family = null;
		$selection = $symbols !== null && $watcher !== null ? $syntax->root()->type_availability : null;
		$provider = $selection->standard_collections[$family] ?? null;
		if ($provider !== null) {
			$family_symbol = $symbols->entry($selection->collection_symbol($family));
			$dependencies?->watch($family_symbol, $watcher);
			$record_family = self::collection_origin($family_symbol, $family);
			$arity = count($record_family->generic_parameters);
		} elseif ($arity === null && $child !== null && !$child->next_sibling instanceof ast_extent_reference
			&& $symbols !== null && $watcher !== null && $syntax->source()->flavor === flavor::php) {
			$file = $syntax->lexical_root();
			$family_symbol = self::type_symbol($file, $file->type_key($family), $symbols, $watcher, $dependencies);
			$origin = $family_symbol->declaration();
			if ($origin instanceof ast_generic_record_declaration) {
				$record_family = $origin;
				$arity = count($origin->generic_parameters);
			}
		}
		if ($arity === null) {
			if ($child?->next_sibling instanceof ast_extent_reference) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Fixed arrays require inline local or instance-field storage');
			}
			if ($child !== null) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Type does not accept arguments: ' . $family);
			}
			$type = ($allow_void && $family === 'void') ? type_void::instance() : type_registry::resolve($family);
			if ($type === null && $family === 'segment_range' && $selection?->runtime_worker_batch) {
				$type = type_segment_range::instance();
			}
			if ($type === null) {
				$function = $watcher instanceof ast_function_body ? $watcher->parent : $watcher;
				if ($function instanceof ast_function_declaration && isset($function->generic_arguments[$syntax->name])) {
					return $function->generic_arguments[$syntax->name];
				}
				$record = match (true) {
					$watcher instanceof record_type_definition => $watcher->declaration,
					$function instanceof ast_function_declaration && $function->parent instanceof ast_record_declaration => $function->parent,
					default => null,
				};
				return $record?->generic_arguments[$syntax->name] ?? null;
			}
			if ($selection !== null && !$selection->supplies_storage($type)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), "Type $family is not published by installed SDK");
			}
			$module = type_registry::required_module($family);
			if ($module !== null && !$syntax->root()->type_availability->allows_type($module, $type->name)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(),
					$syntax->root()->type_availability->unavailable_type($family, $module));
			}
			return $type;
		}
		// Inline capacity and counter width are storage options rather than type arguments.
		$second = $child?->next_sibling;
		$wide = false;
		$inline = 0;
		if ($family === 'buffer' && $second instanceof ast_extent_literal) {
			$bits = $second->next_sibling?->extent ?? 32;
			if (!in_array($bits, [32, 64], true)) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Buffer counter width must be 32 or 64');
			$inline = $second->extent;
			if ($inline < 0 || $inline > Generic_Capabilities::INLINE_OWNER_BYTES)
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Inline buffer exceeds local storage budget');
			$wide = $bits === 64;
			if (($inline || $wide) && !Generic_Policy::compact_buffers()) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Inline and wide buffers require descriptor-free storage');
			$second = null;
		}
		$count = $child === null ? 0 : 1;
		for ($site = $second; $site !== null; $site = $site->next_sibling) ++$count;
		if ($count !== $arity) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), self::arity_message($family, $arity));
		}
		$source_callable = $child->name === 'function' && $child->first_child !== null && $symbols !== null && $watcher !== null;
		$regex_table = $source_callable && $provider !== null && $family === 'hash'
			&& $selection->publishes_regex_callback_table();
		$native_callable_element = isset(type_registry::OWNED_CALLABLE_ELEMENTS[$family]) && !$selection?->uses_source_collection($family);
		$source_callable_element = $source_callable && $selection->allows_source_owned_callable_element($family);
		$signature = $source_callable && ($native_callable_element || $regex_table || $source_callable_element)
			? self::callback_signature($child, $symbols, $namespace, $watcher, $dependencies) : null;
		$element = $signature === null ? self::argument($child, $symbols, $namespace, $watcher, $dependencies)
			: callable_signature_index::element($signature);
		if ($record_family !== null) {
			$arguments = [$element];
			for ($site = $second; $site !== null; $site = $site->next_sibling) {
				$arguments[] = self::argument($site, $symbols, $namespace, $watcher, $dependencies);
			}
			if ($signature !== null && !$native_callable_element
				&& !($source_callable_element && self::source_collection_callable($signature, $arguments[1] ?? null))) {
				if (!$regex_table) {
					throw new diagnostic($child->source(), $child->byte_start(), 'Type does not accept arguments: function');
				}
				$identity = Library_Regex_Callback::signature_identity($signature);
				if ($arguments[1] !== type_string::instance() || $identity === null
					|| ($identity === Library_Regex_Callback::BOXED && !$selection->publishes_regex_callback_table($identity))) {
					throw new diagnostic($child->source(), $child->byte_start(), 'Unsupported typed regex callback table');
				}
			}
			$next = $child;
			$flavor = $record_family->source()->flavor;
			foreach (array_values($record_family->generic_parameters) as $position => $flags) {
				$argument = $arguments[$position];
				$site = $next;
				$next = $site->next_sibling;
				if ($watcher instanceof record_type_definition && Resolved_Value::storage_mode($argument) === value_storage_mode::inline) {
					$layout = Resolved_Value::payload($argument);
					if ($layout instanceof record_type_definition && !$layout->layout_ready()) {
						$watcher->defer_argument(new pending_generic_argument($layout, $argument, $site, $flags, $flavor));
						continue;
					}
				}
				Generic_Capabilities::require_argument($argument, $site, $flags, 'Generic record argument', $flavor);
			}
			return self::apply_record($record_family, $arguments, $family_symbol, $symbols, $watcher, $dependencies);
		}
		$key = $second === null ? null : self::argument($second, $symbols, $namespace, $watcher, $dependencies);
		if ($sparse) {
			$field = $syntax->parent;
			if (!$watcher instanceof record_type_definition || !$field instanceof ast_instance_field || !$field->is_private
				|| $field->is_readonly || $field->initializer || !Generic_Policy::compact_buffers())
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Sparse storage requires a private runtime field');
		}
		if ($sparse || $family === 'buffer') {
			if ($watcher instanceof record_type_definition && $element instanceof record_type_definition && !$element->layout_ready()) {
				$watcher->defer_argument(new pending_generic_argument($element, $element, $child, Generic_Capabilities::ELEMENT, $syntax->source()->flavor, true, $sparse));
			} elseif (!$sparse || !Element_Provider::open_product($element)) {
				Generic_Capabilities::require_argument($element, $child, Generic_Capabilities::ELEMENT, 'Buffer element', $syntax->source()->flavor);
				Element_Provider::require_range($element, $child);
			}
			return $sparse ? new sparse_buffer_type_definition($element) : $element->buffer_type($wide, $inline);
		}
		$result_family = in_array($family, ['result', 'result_or_bool', 'result_or_false'], true);
		if ($result_family && $element->result_protocol() !== null) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(),
				'Unavailable runtime specialization: ' . $syntax->spelling() . ' (a result cannot wrap another result)');
		}
		if (in_array($family, ['result_or_false', 'result_or_bool'], true) && Resolved_Value::payload($element)?->scalar_kind() === value_kind::boolean) {
			throw new diagnostic($child->source(), $child->byte_start(), 'Boolean payload overlaps the result sentinel. Use result<bool>');
		}
		if ($family === 'result') {
			if ($element instanceof generic_parameter_type) {
				return $element->checked_type() ?? throw new diagnostic($child->source(), $child->byte_start(),
					'No result payload guarantee for type parameter ' . $element->name);
			}
			$record = Resolved_Value::declared_record($element);
			$availability = $syntax->root()->type_availability;
			if ($record !== null && $record->default_type() === $element && $record->declaration->is_data
				&& $availability->allows('runtime-json')
				&& (runtime_functions::resolve('php:func:json_decode_as') !== null || $availability->json_owner_result($element))) {
				$record->require_destruction($syntax, true);
				if ($watcher !== null) $dependencies?->watch($symbols->entry($record->declaration->symbol_key()), $watcher, dependency_use::record_result->value);
				return $record->record_result();
			}
		}
		$collection = type_registry::STORAGE_FAMILIES[$family] ?? $family;
		if (($collection === 'vector' || $collection === 'hash')
			&& (Generic_Capabilities::symbolic($element) || ($key !== null && Generic_Capabilities::symbolic($key)))) {
			Generic_Capabilities::require_argument($element, $child, Generic_Capabilities::ELEMENT, 'Collection element', $syntax->source()->flavor);
			if ($key !== null) Generic_Capabilities::require_argument($key, $second, Generic_Capabilities::HASH_KEY, 'Hash key', $syntax->source()->flavor);
		}
		if ($family === 'weak_hash' && Generic_Policy::projected_locals() && isset($selection->standard_collections['hash'])) {
			$record = Resolved_Value::declared_record($element);
			$scalar_key = in_array($key, [type_string::instance(), type_int64::instance(), type_uint32::instance()], true);
			$interface_key = Resolved_Value::required_shared_payload($key)?->declaration->kind === record_kind::interface_type && Element_Provider::range($key);
			if ($record === null || $element !== $record->default_type() || (!$scalar_key && !$interface_key)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unavailable runtime specialization: ' . $syntax->spelling());
			}
			return self::standard_collection('hash', $record->weak, $key, $syntax, $symbols, $watcher, $dependencies, weak_cache: true);
		}
		if ($collection === 'weak_key_map') weak_value_binding::prepare($element, $key, $child, $second, $watcher);
		$published = self::collection($family, $element, $key);
		if ($published === null && $collection === 'weak_key_map') {
			throw new diagnostic($child->source(), $child->byte_start(), 'Weak-key value lacks a supported snapshot and default-on-miss binding: ' . $element->name);
		}
		if ($published instanceof application_collection_type && $selection !== null && !$selection->supplies_storage($published)) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), "Type $family is not published by installed SDK");
		}
		if ($published !== null) return $published;
		$record_payload = $element instanceof nullable_record_type_definition ? $element->payload_type : $element;
		$authored_record = $family === 'result' && $record_payload instanceof record_type_definition
			&& $record_payload->application?->origin->standard_family === null
			&& defined(type_registry::class . '::AUTHORED_RECORD_RESULTS') && type_registry::AUTHORED_RECORD_RESULTS;
		$authored_owner = ($family === 'result' || ($family === 'result_or_false' && Resolved_Value::shared_payload($element) !== null))
			&& aggregate_result_type_definition::authored_owner($element);
		$authored_checked_class = $family === 'result' && aggregate_result_type_definition::authored_checked_class($element);
		$authored_unique = $syntax->source()->flavor === flavor::php && aggregate_result_type_definition::authored_unique($family, $element);
		if ($authored_unique && !($syntax->parent instanceof ast_local_declaration || $syntax->parent instanceof ast_function_declaration)) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unique result protocols require a direct local or return type');
		}
		$authored_collection = self::collection_result($family, $element, $syntax);
		$authored_boxed_sentinel = aggregate_result_type_definition::authored_boxed_sentinel($family, $element);
		if ($result_family
			&& (type_registry::HAS_AGGREGATE_RESULTS || $authored_record || $authored_owner || $authored_checked_class || $authored_unique || $authored_collection || $authored_boxed_sentinel
				|| aggregate_result_type_definition::authored_inline_record_sentinel($family, $element) !== null
				|| aggregate_result_type_definition::supports_word_enum($family, $element)
				|| (defined(type_registry::class . '::AUTHORED_AGGREGATE_RESULTS')
					&& isset(type_registry::AUTHORED_AGGREGATE_RESULTS[$family . '<' . $element->name . '>'])))
			&& ($authored_boxed_sentinel || aggregate_result_type_definition::eligible($element))
			&& ($authored_collection || self::published_collection_carrier($family, $element))) {
			$record = Resolved_Value::payload($element);
			if ($record instanceof record_type_definition) {
				if (Resolved_Value::owner_mode($element) === null) $record->require_destruction($syntax, true);
				if ($watcher !== null) $dependencies?->watch($symbols->entry($record->declaration->symbol_key()), $watcher, dependency_use::record_result->value);
			}
			return aggregate_result_type_definition::of($family, $element);
		}
		$source = $syntax->spelling();
		if ($collection === 'vector' || $collection === 'hash') {
			$arguments = $element->diagnostic_name() . ($key === null ? '' : ',' . $key->diagnostic_name());
			$resolved = $collection . '<' . $arguments . '>';
			if ($source !== $resolved) $source .= ' (resolved as ' . $resolved . ')';
		}
		throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unavailable runtime specialization: ' . $source);
	}

	/** Reapply the same publication and source-site checks when binding a symbolic result. */
	public static function collection_result(string $family, type_definition $payload, ast_type_reference $syntax): bool
	{
		if (aggregate_result_type_definition::authored_collection_service($family, $payload) !== null) return true;
		return $payload instanceof record_type_definition && self::source_collection_result_site($syntax)
			&& ($payload->source_result_transport($family) === source_result_transport::compact_record
				|| ($family === 'result' && self::open_vector_carrier($payload)));
	}

	/** The source vector header is fixed. Recheck element lifetime and transport after substitution. */
	public static function open_vector_carrier(record_type_definition $payload): bool
	{
		$shape = $payload->source_arguments();
		if (!$shape || $shape->collection_key() !== null || !Generic_Policy::projected_locals()) return false;
		$element = $shape->collection_element();
		$fields = $payload->declaration->fields;
		return Generic_Capabilities::symbolic($element) && count($fields) === 1
			&& Physical_Storage::compact_header(current($fields)->storage_type(), $element)
			&& Physical_Storage::owner_offsets($payload) !== null;
	}

	/** A source-only collection result can name a local or a private synchronous producer's return. */
	private static function source_collection_result_site(ast_type_reference $syntax): bool
	{
		$owner = $syntax->parent;
		if ($owner instanceof ast_local_declaration) return true;
		if (!$owner instanceof ast_function_declaration || $syntax !== $owner->return_type_reference) return false;
		// A generic instance has only a signature here. Its declaration owns the executable body.
		$producer = $owner->generic_origin ?? $owner;
		return !$producer->exported && !$producer->is_async && !$producer->returns_reference
			&& !$producer->parent instanceof ast_method_owner && $producer->optional_body() !== null;
	}

	private static function collection_origin(symbol_entry $entry, string $family): ast_generic_record_declaration
	{
		$origin = $entry->declaration();
		if (!$origin instanceof ast_generic_record_declaration || $origin->standard_family !== $family) {
			throw new \RuntimeException('Missing standard collection declaration');
		}
		return $origin;
	}

	/** A native binding can request the same application as an explicit source type. */
	public static function standard_collection(string $family, type_definition $element, ?type_definition $key, ast_node $site,
		scope $symbols, dependency_watcher $watcher, ?Dependency_Watches $dependencies, bool $weak_cache = false): ?record_type_definition
	{
		$selection = $site->root()->type_availability;
		if (!isset($selection->standard_collections[$family])) return null;
		$entry = $symbols->entry($selection->collection_symbol($family));
		$dependencies?->watch($entry, $watcher);
		$origin = self::collection_origin($entry, $family);
		$arguments = $key === null ? [$element] : [$element, $key];
		foreach (array_values($origin->generic_parameters) as $position => $flags) {
			Generic_Capabilities::require_argument($arguments[$position], $site, $flags, 'Generic record argument', $origin->source()->flavor);
		}
		return self::apply_record($origin, $arguments, $entry, $symbols, $watcher, $dependencies, $weak_cache);
	}

	/** @param list<type_definition> $arguments */
	private static function apply_record(ast_generic_record_declaration $record_family, array $arguments, symbol_entry $family_symbol,
		scope $symbols, dependency_watcher $watcher, ?Dependency_Watches $dependencies, bool $weak_cache = false): record_type_definition
	{
		$type = $record_family->specialize($arguments, $family_symbol, $dependencies ?? new Dependency_Watches(), $weak_cache);
		if (!$watcher instanceof record_type_definition && !$type->layout_ready()) {
			$active = $failed = [];
			$type->prepare_layout($symbols, $active, null, $failed);
		}
		return $type;
	}

	/** Resolve a canonical vector or keyed collection from already prepared element types. */
	public static function collection(string $family, type_definition $element, ?type_definition $key): ?type_definition
	{
		if ($element instanceof nullable_record_type_definition && !$element->supports_collection_copy()) return null;
		// Collection publication must not turn an explicit inline class back into its default shared type.
		if ($element->default_type() !== $element) return null;
		$family = type_registry::STORAGE_FAMILIES[$family] ?? $family;
		$published = type_registry::specialize($family, $element, $key);
		if ($published !== null) return $published;
		if ($key !== null) return $key->keyed_collection_type($family, $element);
		return $element->default_type()->collection_type($family, null);
	}

	/** Resolve each written argument once and retain its own diagnostic location. */
	private static function argument(ast_type_reference $syntax, ?scope $symbols, ?string $namespace,
		?dependency_watcher $watcher, ?Dependency_Watches $dependencies): type_definition
	{
		$type = ($symbols !== null && $watcher !== null
			? self::named($syntax, $symbols, $namespace, $watcher, $dependencies) : self::resolve($syntax)) ?? throw new diagnostic($syntax->source(), $syntax->byte_start(),
			'Unknown or unsupported type: ' . $syntax->spelling());
		if ($type instanceof record_type_definition) $type->require_complete_value($syntax, true);
		return $type;
	}

}
