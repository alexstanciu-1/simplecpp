<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/signatures.php';

require_once __DIR__ . '/function.php';
require_once __DIR__ . '/publication.php';

/**
 * Consume exact prepared scalar facts. Unsupported source has no fallback to another emitter.
 * Stage 3: route projected and direct parameters through one signature builder.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M05')]
final class Scalar_Lowering
{
	use Lowering_Signatures;

	/** Identify a missing physical parameter binding separately from an unsupported operation. */
	public static function unsupported(ast_node $node): never
	{
		if ($node instanceof ast_parameter_declaration) {
			$type = $node->type_def();
			if ($type instanceof dense_storage_type || native_index_layout::of($type) === native_index_layout::table) {
				throw new diagnostic($node->source(), $node->byte_start(), 'Unavailable collection parameter storage: ' . $type->diagnostic_name());
			}
		}
		throw new diagnostic($node->source(), $node->byte_start(), 'Unsupported scalar lowering: ' . $node::class);
	}

	/** Store prepared defaults in call-word form, including the dependency for an embedded enum case.
	 * @param array<int,int|string|null> $defaults @param array<int,string> $symbols */
	public static function constant_default(ast_parameter_declaration $p, int $i /** uint32 */, array &$defaults, array &$symbols): void
	{
		$source = $p->effective_default();
		$conversion = $p->default_conversion();
		if ($source instanceof ast_string_expression && $conversion === value_conversion::identity) {
			$defaults[$i] = $source->bytes();
			return;
		}
		if ($source instanceof ast_name_expression && ($case = $source->declaration()) instanceof ast_enum_case
			&& ($conversion & ~value_conversion::WRAP) === value_conversion::identity) {
			$defaults[$i] = lowered_constant::enum_case($case)->value;
			$symbols[$i] = 'case:' . $case->parent->name() . '::' . $case->short_name;
			return;
		}
		$type = $p->type_def();
		if ($conversion & value_conversion::WRAP) $type = $type->payload_type;
		$value = $type->evaluate_constant($conversion & ~value_conversion::WRAP, $source);
		if ($value instanceof constant_evaluation) return;
		$defaults[$i] = is_float($value) ? Scalar_Function_Lowering::float_bits($value) : (is_string($value) ? $value : (int)$value);
	}

	/**
	 * Imported calls and their exported definitions share the fixed, prepared physical contract.
	 * Stage 3: retain the fixed import and export convention for applied signatures.
	 */
	#[Migrated('M05')]
	#[Action('library_signature')]
	#[Consumes(Contract::SEMANTIC_SIGNATURE)]
	#[Produces(Contract::PHYSICAL_SIGNATURE)]
	public static function library_signature(ast_function_declaration|library_function $fn): scalar_signature
	{
		$inputs = $types = $headers = $owners = $callbacks = [];
		foreach ($fn->parameters as $i => $parameter) {
			$type = $parameter instanceof ast_parameter_declaration ? $parameter->type_def() : $parameter;
			$view = $fn instanceof library_function ? $fn->is_const_reference($i) : $parameter->mode === passing_mode::readonly_reference;
			$write = $fn instanceof library_function ? $fn->is_reference($i) : $parameter->mode === passing_mode::reference;
			$inputs[] = $view ? 'view' : ($write ? 'place' : ($type instanceof inline_box_type_definition ? 'snapshot' : 'value'));
			if ($type instanceof inline_box_type_definition) $types[$i] = $type->name;
			if ($type instanceof owned_callable_type) $owners[$i] = $type->name;
			if ($type instanceof callback_type_definition) {
				$callbacks[$i] = new scalar_signature('callback', ['value'], null, false, synchronous_named_callback: true);
			}
			$storage = carrier_storage::of($type);
			if ($view || ($write && ($type instanceof record_type_definition || $type instanceof native_snapshot_value
				|| ($storage === carrier_storage::aggregate && $type->accepts_empty())))) $types[$i] = self::library_storage($type);
			if ($type instanceof text_builder_type || $storage === carrier_storage::nullable_text) array_push($headers, ...$type->cpp_headers());
		}
		$name = $fn instanceof library_function ? $fn->symbol
			: ($fn->projection_export?->symbol ?? library_function::identity($fn->root()->type_availability->library, $fn->name()));
		$result = $fn->return_type_def();
		$storage = carrier_storage::of($result);
		$native = $result instanceof text_builder_type || $storage === carrier_storage::native_scalar;
		$record = $storage === carrier_storage::aggregate || Lowered_Declarations::managed_record($result);
		if ($native) $headers = array_merge($result->cpp_headers(), $headers);
		return new scalar_signature($name, $inputs, null, $result->return_behavior() === return_behavior::no_value, $types, self::library_storage($result),
			owner_payloads: $owners, callbacks: $callbacks, native_headers: array_unique($headers), record_result: $record,
			native_result_storage: $native ? $result : null, c_linkage: true);
	}

	/** Admission has already checked the canonical provider for every managed type. */
	private static function library_storage(type_definition $type): string
	{
		$storage = carrier_storage::of($type);
		if ($storage === carrier_storage::aggregate) return Lowered_Declarations::optional_record_name($type);
		if ($type->return_behavior() === return_behavior::no_value) return 'i64';
		if ($type instanceof text_builder_type || $type instanceof inline_box_type_definition) return $type->name;
		if ($type instanceof owned_callable_type) return 'shared';
		if ($type instanceof record_type_definition) return 'r_' . Lowered_Declarations::symbol($type->name);
		if (($direct = carrier_storage::direct_name($type)) !== null) return $direct;
		if ($storage === carrier_storage::result_text) return 'result_string';
		if (($boxed = Scalar_Function_Lowering::boxed_result_slot($type)) !== null) return $boxed;
		if (($word = lowered_word_result::of($type)) !== null) return $word->value;
		if ($storage === carrier_storage::native_scalar) return Scalar_Function_Lowering::native_value_name($type);
		if (Scalar_Function_Lowering::word_scalar($type)) return 'i64';
		return Lowered_Declarations::owned_text_storage($type) ?? Lowered_Declarations::integer_word_storage($type)
			?? throw new \LogicException('Unqualified library storage');
	}

	/**
	 * Translate a prepared free-function signature, including the returned borrow origin.
	 * Stage 3: bind projected and concrete parameters before choosing result storage.
	 */
	#[Migrated('M05')]
	#[Action('function_signature')]
	#[Consumes(Contract::SEMANTIC_SIGNATURE)]
	#[Produces(Contract::PHYSICAL_SIGNATURE)]
	public static function signature(ast_function_declaration $fn, Lowered_Declarations $layouts = new Lowered_Declarations(),
		?generic_call_binding $binding = null, ?shared_generic_plan $projected_inputs = null): scalar_signature
	{
		// Closed results reuse the ordinary layout even when the inputs are projected places.
		$inputs = $projected_inputs ? self::input_views($projected_inputs) : [];
		$parameter_types = $owner_payloads = $callbacks = $native_headers = [];
		$derived_exception_inputs = $root_exception_inputs = [];
		$authored_int_pack = false;
		$defaults = $default_symbols = [];
		foreach ($projected_inputs ? [] : $fn->parameters as $i => $p) {
			$type = $binding?->parameter_type($i) ?? $p->type_def();
			$integer_input = Lowered_Declarations::integer_word_storage($type);
			if ($type instanceof generator_type_definition) {
				$parameter_types[$i] = 'cursor_frame';
				$inputs[] = 'place';
				continue;
			}
			$default = $p->effective_default();
			if ($default instanceof ast_collection_literal && $default->record_call !== null) $defaults[$i] = null;
			elseif ($default instanceof ast_collection_expression && (!$default->elements || vector_storage_kind::of($type) === vector_storage_kind::integers)
				&& ($type instanceof dense_storage_type || native_index_layout::of($type) === native_index_layout::table)) $defaults[$i] = null;
			if ($type instanceof callback_view_type) {
				$parameter_types[$i] = 'callback_view';
				$inputs[] = 'view';
				continue;
			}
			$input_plan = $layouts->carrier($type);
			$input_storage = $input_plan !== null ? $input_plan->storage : carrier_storage::of($type);
			if ($input_storage === carrier_storage::aggregate && $type->accepts_empty()) {
				if ($default !== null) {
					if ($p->default_conversion() !== value_conversion::empty_carrier) self::unsupported($p);
					$defaults[$i] = null;
				}
				$parameter_types[$i] = $input_plan->aggregate;
				$inputs[] = self::snapshot_input($p->mode);
				continue;
			}
			if ($p->type_reference instanceof ast_variadic_type_reference && vector_storage_kind::of($type) === vector_storage_kind::integers) {
				$inputs[] = 'pack';
				continue;
			}
			if ($type instanceof dense_storage_type
				&& ($vector = Scalar_Function_Lowering::vector_parameter($type, $p->mode, $fn->is_async)) !== null) {
				if ($type instanceof buffer_type_definition && Generic_Policy::compact_buffers()) $buffers[$i] = compact_buffer::owner($type);
				$parameter_types[$i] = $vector->value;
				$inputs[] = self::snapshot_input($p->mode);
				if ($vector->native_slot()) array_push($native_headers, ...$type->cpp_headers());
				continue;
			}
			if (native_index_layout::of($type) === native_index_layout::table && !$p->type_reference instanceof ast_variadic_type_reference
				&& ($borrow = Lowered_Declarations::collection_borrow($type, $p->mode)) !== null) {
				[$parameter_types[$i], $mode] = $borrow;
				$inputs[] = $mode;
				array_push($native_headers, ...$type->cpp_headers());
				continue;
			}
			if (($optional = Scalar_Function_Lowering::owner_optional($type)) !== null || Scalar_Function_Lowering::nullable_native_vector($type) || Scalar_Function_Lowering::native_nullable_handle_signature($type) || Scalar_Function_Lowering::nullable_hash($type) || $input_storage === carrier_storage::nullable_text || Scalar_Function_Lowering::string_hash($type)) {
				if ($default !== null && $p->default_conversion() === value_conversion::empty_carrier) $defaults[$i] = null;
				$parameter_types[$i] = $optional ?? $input_plan?->direct ?? Scalar_Function_Lowering::native_value_name($type);
				$inputs[] = self::snapshot_input($p->mode);
				if ($optional === null) $native_headers = array_merge($native_headers, Scalar_Function_Lowering::native_storage_type($type)->cpp_headers());
				continue;
			}
			if (($box = Scalar_Function_Lowering::box_kind($type) ?? Scalar_Function_Lowering::word_hash_storage($type)) !== null) {
				// The caller materializes the prepared default in boxed storage.
				if ($default !== null && $p->default_conversion() === value_conversion::box_scalar) $defaults[$i] = null;
				$parameter_types[$i] = $box->value;
				$inputs[] = self::snapshot_input($p->mode);
				$native_headers = array_merge($native_headers, $type->cpp_headers());
				continue;
			}
			if (Scalar_Function_Lowering::published_text_collection($type) || $type instanceof native_snapshot_value
				|| $input_storage === carrier_storage::native_scalar) {
				$parameter_types[$i] = Scalar_Function_Lowering::native_value_name($type);
				$inputs[] = self::snapshot_input($p->mode);
				array_push($native_headers, ...$type->cpp_headers());
				continue;
			}
			if (!$p->type_reference instanceof ast_variadic_type_reference) {
				$collection = $layouts->application_hash_storage($type, $p->mode)
					?? lowered_record_table::from($type)?->name ?? Scalar_Function_Lowering::record_hash($type)?->value;
				if ($collection !== null) {
					$inputs[] = self::snapshot_input($p->mode);
					$parameter_types[$i] = $collection;
					continue;
				}
			}
			$parameter_text = Lowered_Declarations::owned_text_storage($type);
			if ($default !== null && $p->default_conversion() === value_conversion::empty_owner) {
				$defaults[$i] = null;
			} elseif ($default !== null && $p->default_conversion() === value_conversion::empty_carrier && $input_storage === carrier_storage::split) {
				$defaults[$i] = null;
			} elseif ($default !== null && (($default instanceof ast_string_expression && $parameter_text !== null)
				|| ($input_storage === carrier_storage::split && ($p->default_conversion() & value_conversion::WRAP))
				|| Lowered_Declarations::word_value($type) || $type->scalar_kind() === value_kind::null)) {
				self::constant_default($p, $i, $defaults, $default_symbols);
			}
			if ($p->mode === passing_mode::value && Lowered_Declarations::managed_record($type)) {
				$inputs[] = 'snapshot';
				$parameter_types[$i] = 'r_' . Lowered_Declarations::symbol($type->name);
				if ($p->type_reference instanceof ast_variadic_type_reference) {
					$authored_int_pack = Type_Resolution::authored_int_pack($type);
				}
				continue;
			}
			if (!$p->type_reference instanceof ast_variadic_type_reference && !$fn->is_async && !$fn->has_receiver()
				&& Scalar_Function_Lowering::native_handle($type)
				&& $p->mode === passing_mode::value) {
				$inputs[] = 'snapshot';
				$parameter_types[$i] = substr(ltrim($type->cpp_type(), ':'), strlen('scpp::'));
				$native_headers = array_merge($native_headers, $type->cpp_headers());
				continue;
			}
			if ($type instanceof segment_type && Scalar_Function_Lowering::supports_segment($type, $fn->root()->type_availability->runtime_worker_batch)) {
				$parameter_types[$i] = 'segment';
			} elseif ($type instanceof fixed_array_type && $p->mode !== passing_mode::value) $parameter_types[$i] = 'bytes_' . $type->bytes;
			elseif ($integer_input === 'u64') $parameter_types[$i] = $integer_input;
			elseif ($p->mode !== passing_mode::value && ($word = Lowered_Declarations::reference_word($type)) !== null) $parameter_types[$i] = $word;
			elseif ($type === type_segment_range::instance()) $parameter_types[$i] = 'ir_segment_range';
			elseif (($error_type = $input_storage?->error_slot($type)) !== null) {
				$parameter_types[$i] = $error_type;
				$source_snapshot = $p->mode === passing_mode::value && Generic_Policy::projected_locals()
					&& !$fn->is_async && !$fn->exported && !($fn->parent instanceof ast_method_owner) && !$fn->generic_parameters;
				// Both derived forms pass the address of a retained slot. Only a required conversion checks its contents.
				if ($input_storage === carrier_storage::exception) {
					if (Resolved_Value::shared_payload($type) !== null) {
						if ($p->mode !== passing_mode::value || ($source_snapshot && $fn->reference_return_origin === null)) {
							$derived_exception_inputs[$i] = true;
						}
					} elseif ($source_snapshot) $root_exception_inputs[$i] = true;
				}
			}
			elseif ($type instanceof callback_type_definition) {
				if ($p->mode !== passing_mode::value) self::unsupported($p);
				$callbacks[$i] = Lowered_Callables::signature($type, $p);
			} elseif ($type instanceof owned_callable_type) {
				$parameter_types[$i] = 'shared';
				$owner_payloads[$i] = $type->name;
			} elseif ($type instanceof record_type_definition) $parameter_types[count($inputs)] = 'r_' . Lowered_Declarations::symbol($type->name);
			elseif (($owner = Resolved_Value::record_owner($type)) !== null) {
				$parameter_types[$i] = Lowered_Declarations::owner_kind($owner)->value;
				$owner_payloads[$i] = $owner->payload->declaration->name();
			}
			elseif ($parameter_text !== null) $parameter_types[$i] = $parameter_text;
			elseif ($input_storage === carrier_storage::split) $parameter_types[$i] = $input_plan->direct;
			elseif ($integer_input === null && !Scalar_Function_Lowering::word_scalar($type) && $type->scalar_kind() !== value_kind::null && !Lowered_Declarations::integer($type)) self::unsupported($p);
			$inputs[] = match ($p->mode) {
				passing_mode::value => 'value',
				passing_mode::reference => 'place',
				passing_mode::readonly_reference => 'view',
			};
		}
		if (!$projected_inputs && $fn->has_receiver() && $fn->parent instanceof ast_enum_declaration) $inputs[] = 'view';
		elseif (!$projected_inputs && $fn->has_receiver()) {
			if ($fn->takes_receiver_control()) {
				$owner_payloads[count($inputs)] = ($binding?->receiver?->name ?? $fn->parent->name());
				$parameter_types[count($inputs)] = 'shared';
				$inputs[] = 'view';
			}
			if (($binding?->receiver ?? $fn->parent->definition)->exception_descendant()) {
				$derived_exception_inputs[count($inputs)] = true;
				$parameter_types[count($inputs)] = 'exception';
			} else {
				$parameter_types[count($inputs)] = 'r_' . Lowered_Declarations::symbol($binding?->receiver?->name ?? $fn->parent->name());
			}
			$inputs[] = 'place';
		}
		$name = $fn->name();
		$called = $fn->instance?->called->declaration();
		if ($called !== null && $called !== $fn->parent) $name = $called->name() . '::' . $name;
		$library = $fn->root()->type_availability->library;
		$link_name = $library === null ? Lowered_Declarations::symbol($name)
			: ($fn->projection_export?->symbol ?? library_function::identity($library, $name, $fn->exported));
		// A reference result reuses its prepared parameter slot, including its native headers.
		$origin = $fn->reference_return_origin;
		if ($origin !== null) {
			$signature = new scalar_signature($link_name, $inputs, $origin, false, $parameter_types,
				$parameter_types[$origin] ?? 'i64', $defaults, $fn->variadic_slot(), $owner_payloads, $owner_payloads[$origin] ?? null,
				callbacks: $callbacks, native_headers: array_unique($native_headers), default_symbols: $default_symbols, static_method: $fn->is_static);
			if (!$projected_inputs) $signature->map_formals(count($fn->parameters));
			return $signature;
		}
		$return = $binding?->return_type_def() ?? $fn->return_type_def();
		$result_owner = Resolved_Value::record_owner($return);
		$result = $result_owner ?? $return;
		$integer_result = Lowered_Declarations::integer_word_storage($result);
		$text_storage = Lowered_Declarations::owned_text_storage($result);
		$string_result = $text_storage !== null;
		$behavior = $result->return_behavior();
		$void = !$fn->is_implicit_entry && $behavior !== return_behavior::value;
		$output_plan = $layouts->carrier($result);
		$storage = $output_plan !== null ? $output_plan->storage : carrier_storage::of($result);
		$optional_record = $storage === carrier_storage::aggregate;
		$boxed_result = Scalar_Function_Lowering::boxed_result_slot($result);
		$error = $boxed_result ?? $storage?->error_slot($result);
		$owner_hash = Scalar_Function_Lowering::application_hash_result($result)
			?? (!$fn->is_async ? lowered_weak_hash::from_type($result)?->drop() : null);
		$record_hash = Scalar_Function_Lowering::record_hash($result);
		$record_table = $record_hash === null ? null : lowered_record_table::from($result);
		$task_carrier = $fn->is_async && $output_plan !== null && $output_plan->aggregate !== 'ir_bool_text'
			&& ($storage === carrier_storage::nullable_text || Scalar_Function_Lowering::native_payload_carrier($result) || $storage === carrier_storage::result_word || $storage === carrier_storage::result_text);
		$native_value_result = ($storage === carrier_storage::native_scalar || ($fn->is_async && Scalar_Function_Lowering::string_hash($result))
			|| (!$fn->is_async && (Scalar_Function_Lowering::checked_text_vector($result) || vector_storage_kind::of($result)?->scalar_wrapper()))
			|| (Scalar_Function_Lowering::boxed_carrier($result) && $boxed_result === null) || ($task_carrier && Scalar_Function_Lowering::native_payload_carrier($result)
				&& !(async_task_binding::cooperative_words() && in_array($storage, [carrier_storage::nullable_text, carrier_storage::result_text], true)))
			|| $result instanceof native_module_value
			|| (!$fn->is_async && ($result instanceof text_builder_type || Scalar_Function_Lowering::published_text_collection($result)
				|| Scalar_Function_Lowering::native_module_carrier($result)
				|| Scalar_Function_Lowering::nullable_native_vector($result) || Scalar_Function_Lowering::nullable_hash($result))));
		$native_result = $native_value_result || $task_carrier || $storage === carrier_storage::result_text;
		$vector_result = Lowered_Declarations::native_vector_storage($result);
		$sequence_result = $result instanceof dense_storage_type
			&& !Scalar_Function_Lowering::published_text_collection($result)
			&& Scalar_Function_Lowering::sequence_result_element($result, !$fn->is_async);
		$scalar_result = Scalar_Function_Lowering::word_scalar($result) || $result->scalar_kind() === value_kind::null;
		$cursor_result = $result instanceof generator_type_definition;
		// Preparation publishes eligible task results. Use the same physical storage as a synchronous return.
		if ($fn->is_async && $fn->has_receiver()) self::unsupported($fn);
		$owner_optional = Scalar_Function_Lowering::owner_optional($result);
		$owner_output = Lowered_Declarations::retained_owner($result);
		$string_hash = Scalar_Function_Lowering::string_hash($result);
		$word_hash = Scalar_Function_Lowering::word_hash_storage($result);
		$box = Scalar_Function_Lowering::box_kind($result);
		$segment_range = $result === type_segment_range::instance();
		if (!$optional_record && !$cursor_result && !$void && !$fn->is_implicit_entry && ($fn->is_async || $owner_optional === null)
			&& !$string_hash && $word_hash === null && $box === null && $storage !== carrier_storage::nullable_text
			&& !$native_result && !$scalar_result && $record_hash === null && $owner_hash === null && $vector_result === null
			&& !$sequence_result && !Lowered_Declarations::integer($return) && !$string_result && $integer_result === null
			&& !$segment_range && !$result instanceof record_type_definition && $owner_output === null
			&& $error === null && $storage !== carrier_storage::split) self::unsupported($fn);
		if ($native_result || $storage === carrier_storage::nullable_text || $string_hash || $box !== null || $word_hash !== null) {
			$native_headers = array_merge(Scalar_Function_Lowering::native_storage_type($result)->cpp_headers(), $native_headers);
		}
		$output = match (true) {
			$cursor_result => 'cursor_frame',
			$optional_record => $output_plan->aggregate,
			$owner_optional !== null => $owner_optional,
			$error !== null => $error,
			$integer_result !== null => $integer_result,
			$segment_range => 'ir_segment_range',
			$result instanceof record_type_definition => 'r_' . Lowered_Declarations::symbol($result->name),
			$owner_output !== null => $owner_output->value,
			$string_hash => Scalar_Function_Lowering::native_value_name($result),
			$owner_hash !== null => $owner_hash->value,
			$record_hash !== null => $record_table?->name ?? $record_hash->value,
			$sequence_result => 'sequence',
			$vector_result !== null => $vector_result,
			!$fn->is_async && Scalar_Function_Lowering::reserved_text_sentinel($result) => Scalar_Function_Lowering::native_value_name($result),
			$native_result => substr(ltrim($result->cpp_type(), ':'), strlen('scpp::')),
			$output_plan?->direct !== null => $output_plan->direct,
			$text_storage !== null => $text_storage,
			default => $word_hash?->value ?? $box?->value ?? 'i64',
		};
		$task_slot = $fn->is_async && ($string_result || $optional_record || $task_carrier || $result instanceof native_module_value || $storage === carrier_storage::split
			|| $vector_result !== null || $word_hash !== null || $string_hash
			|| $result instanceof record_type_definition || Lowered_Declarations::signature_owner($result) !== null);
		$task = $fn->is_async ? $return->async_task() : null;
		$inline_task_record = $task?->cooperative_inline_record ?? false;
		$record_result = $optional_record || $cursor_result || $inline_task_record || Lowered_Declarations::managed_record($result);
		if ($result instanceof buffer_type_definition && Generic_Policy::compact_buffers()) $buffers['result'] = compact_buffer::owner($result);
		$worker_pool = $fn->root()->type_availability->runtime_worker_batch;
		$segments = array_filter(array_map(static fn($param) => $param->type_def(), $fn->parameters),
			static fn($type): bool => $type instanceof segment_type);
		$caller_segment = $fn->root()->type_availability->caller_vector_segment && $segments !== []
			&& ($worker_pool || $parameter_types === ['segment'])
			&& array_all($segments, static fn(segment_type $segment): bool => $segment->is_caller_grant($worker_pool));
		$root_exception_result = Generic_Policy::projected_locals() && $storage === carrier_storage::exception && $result_owner === null && !$fn->is_async
			&& !$fn->exported && !($fn->parent instanceof ast_method_owner) && !$fn->generic_parameters;
		$staged_task_scalar = $task?->cooperative_split_scalar ?? false;
		if ($staged_task_scalar && !lowered_layout::carrier_layout_name($output)) {
			throw new \LogicException('Expected a split scalar layout for a staged task result');
		}
		$staged_task_record = $inline_task_record || ($task?->cooperative_checked_nullable_int ?? false)
			|| ($task?->cooperative_checked_unique ?? false);
		if ($staged_task_record && (!$task_slot || !$record_result || (!$optional_record && !$result instanceof record_type_definition))) {
			throw new \LogicException('Expected a typed aggregate layout for a staged task result');
		}
		$staged_task_owner = $task?->cooperative_shared_or_weak ?? false;
		if ($staged_task_owner && (!$task_slot || !in_array($output, ['shared', 'weak'], true))) {
			throw new \LogicException('Expected an owned handle layout for a staged task result');
		}
		$staged_task_collection = $task?->cooperative_collection ?? false;
		if ($staged_task_collection && (!$task_slot || !$record_result)) {
			throw new \LogicException('Expected a managed compact record for a staged collection task result');
		}
		$signature = new scalar_signature($fn->is_implicit_entry ? '@entry' : ($projected_inputs?->name ?? $link_name), $inputs, null, $void, $parameter_types,
			$output, $defaults, $fn->variadic_slot(), $owner_payloads, $owner_output === null ? null : ($result_owner?->payload->name ?? $result->name), $fn->is_async, $callbacks, array_unique($native_headers), $record_result, $default_symbols, $sequence_result ? Scalar_Function_Lowering::dense_slot($result) : null, $record_table, $task_carrier,
			noreturn: $behavior === return_behavior::no_continuation, static_method: $fn->is_static, native_result_storage: $native_value_result ? $result : null, task_slot: $task_slot, buffers: $buffers ?? [], c_linkage: $fn->exported,
			caller_vector_segment: $caller_segment, root_exception_result: $root_exception_result,
			derived_exception_inputs: $derived_exception_inputs, root_exception_inputs: $root_exception_inputs,
			staged_task_scalar: $staged_task_scalar, staged_task_record: $staged_task_record, staged_task_owner: $staged_task_owner, staged_task_collection: $staged_task_collection,
			authored_int_pack: $authored_int_pack);
		foreach ($fn->parameters as $i => $p) if ($p->type_def() instanceof generator_type_definition) {
			$signature->bind_cursor_input($i, Lowered_Declarations::symbol($p->type_def()->producer()->name()));
		}
		if (!$projected_inputs) $signature->map_formals(count($fn->parameters));
		if ($cursor_result) $signature->bind_cursor_output(Lowered_Declarations::symbol($result->producer()->name()));
		if ($fn->exported && !$fn->generic_parameters && $library !== null && $signature != self::library_signature($fn)) {
			throw new \LogicException("Physical signature does not match the library interface for $name");
		}
		return $signature;
	}

}
