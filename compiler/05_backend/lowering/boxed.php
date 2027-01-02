<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * One normalized input to a keyed factory. A missing kind identifies a saved argument by index.
 * Stage 3: retain checked payload access when sharing boxed operations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::CONSTRUCTION)]
#[MigrationPending('M06')]
final class lowered_box_entry
{
	public function __construct(public private(set) int|string|lowered_runtime_argument $key /** int64|string|lowered_runtime_argument */, public private(set) ?value_kind $kind,
		public private(set) int|string $payload /** int64|string */)
	{
	}
}

/** Bound tag pairs and scalar predicates. Inequality inverts the complete equality result. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::PHYSICAL_RESOLUTION)]
#[MigrationPending('M06')]
final class lowered_box_comparison
{
	/** @var array<int,string> */
	public private(set) array $cases /** array<uint16,string> */;
	public private(set) string $word;
	public private(set) string $floating;
	public private(set) bool $negate;

	public function __construct(binary_operator $operator)
	{
		$this->negate = $operator === binary_operator::not_equal;
		$test = $this->negate ? binary_operator::equal : $operator;
		$this->cases = type_registry::INLINE_BOXED_SCALARS['comparisons'][$test->name]['cases'];
		$this->word = Scalar_Function_Lowering::predicate_for_kind($test, value_kind::integer);
		$this->floating = Scalar_Function_Lowering::predicate_for_kind($test, value_kind::floating);
	}
}

/**
 * Retain decisions that cannot be recovered from a runtime operation's operand types alone.
 * Stage 3: retain checked payload access when sharing boxed operations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::CONSTRUCTION)]
#[MigrationPending('M06')]
final class lowered_box_plan
{
	/** @param list<lowered_box_entry> $entries */
	public function __construct(public private(set) array $entries = [], public private(set) bool $append = false,
		public private(set) bool $require_leaf = false, public private(set) ?value_kind $kind = null,
		public private(set) bool $negate = false, public private(set) ?conversion_context $extraction = null,
		public private(set) ?lowered_box_comparison $comparison = null)
	{
	}
}

/**
 * Private table construction from completed key and value snapshots.
 * Stage 3: construct the private table after evaluating all key and value snapshots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::CONSTRUCTION)]
#[MigrationPending('M12')]
final class lowered_inline_keyed_box implements lowered_operation
{
	/** @param list<array{scalar_place|int|string,scalar_place}> $entries */
	public function __construct(public private(set) scalar_place $out, public private(set) array $entries)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * One prepared boxed path, with stable key snapshots and private child storage.
 * Stage 3: retain each captured key and child slot through the selected boxed path.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::DESTINATIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::LIFETIME)]
#[MigrationPending('M07')]
final class lowered_inline_box_path
{
	/**
	 * @param list<scalar_place|int|string> $keys Ordered parent keys, followed by a leaf key for indexed access.
	 * @param list<scalar_place> $children One cleanup-armed snapshot for each parent key.
	 */
	public function __construct(public private(set) scalar_place $root, public private(set) array $keys,
		public private(set) array $children)
	{
	}
}

/**
 * Read a required leaf for a calculation or test null and missing for a fallback.
 * Stage 3: distinguish a required leaf read from the missing or null fallback branch.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::STORAGE)]
#[MigrationPending('M06')]
final class lowered_inline_box_path_read implements lowered_operation
{
	public function __construct(public private(set) lowered_inline_box_path $path, public private(set) scalar_place $result,
		public private(set) bool $presence_only = false)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Commit an assignment, checked compound, or append through the current path.
 * Stage 3: commit through the selected path without repeating key evaluation.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::ASSIGNMENTS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::CONSTRUCTION)]
#[MigrationPending('M07')]
final class lowered_inline_box_path_store implements lowered_operation
{
	public function __construct(public private(set) lowered_inline_box_path $path, public private(set) scalar_place $value,
		public private(set) bool $require_leaf = false, public private(set) bool $append = false)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Calculate into private storage with a same-kind write-back.
 * Stage 3: complete the checked calculation in private storage before same-kind write-back.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::ASSIGNMENTS)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::STORAGE)]
#[MigrationPending('M07')]
final class lowered_inline_box_calculation implements lowered_operation
{
	/** PROPERTIES */
	public private(set) ?scalar_opcode $integer = null;
	/** Null for non-quotient operations. False selects division and true selects remainder. */
	public private(set) ?bool $remainder = null;
	public private(set) ?lowered_integer_width $shift_width = null;
	public private(set) ?scalar_opcode $floating = null;
	public private(set) ?string $floating_origin = null;

	/** CONSTRUCTOR */

	/** Select only the arms admitted by preparation. Each arm keeps its original tag guard. */
	public function __construct(inline_box_calculation_plan $plan, public private(set) scalar_place $left,
		public private(set) scalar_place $right, public private(set) scalar_place $result, public private(set) ?scalar_place $text,
		public private(set) bool $preserve_kind = true)
	{
		if ($plan->text !== ($text !== null)) throw new \LogicException('Mismatched boxed text storage');
		if ($plan->floating) {
			$this->floating = Scalar_Function_Lowering::floating_primitive($plan->operator);
			$this->floating_origin = $plan->operator->name;
		}
		if (!$plan->integer) return;
		if ($plan->operator === binary_operator::power) {
			$this->integer = scalar_opcode::integer_power;
			return;
		}
		$binding = Physical_Resolver::integer($plan->operator, type_registry::integer())
			?? throw new \LogicException('Unqualified boxed integer calculation');
		if ($binding->primitive instanceof binary_operator) {
			$this->remainder = $binding->primitive === binary_operator::remainder;
		} else {
			$this->integer = $binding->primitive;
			if ($this->integer === scalar_opcode::shift_left || $this->integer === scalar_opcode::shift_right) {
				$this->shift_width = lowered_integer_width::from_binding($binding);
			}
		}
	}

	/** METHODS */
	public function has_integer(): bool
	{
		return $this->integer !== null || $this->remainder !== null;
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Boxed locals use the prepared value family for copy, mutation and checked reads.
 * Stage 3: retain checked payload access when sharing boxed operations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::CONSTRUCTION)]
#[MigrationPending('M06')]
trait Lowered_Boxes
{
	public static function box_kind(type_definition $type): ?builtin_drop
	{
		return $type instanceof boxed_type_definition ? builtin_drop::from($type->name) : null;
	}

	/** Preparation resolves the kind for concrete types; effectful operands still run once. */
	private function kind_test(prepared_kind_predicate $predicate, ast_expression $source): int|string
	{
		$type = $predicate->parameters[0];
		if ($predicate->answer !== null) {
			if ($source instanceof ast_name_expression && $source->local_binding() !== null) return (int)$predicate->answer;
			$this->scoped(function () use ($type, $source) {
				if ($type instanceof boxed_type_definition) $this->box_operand($source);
				elseif ($type->scalar_kind() === value_kind::string) $this->string_operand($source);
				elseif ($type->scalar_kind() === value_kind::floating) $this->float_operand($source);
				elseif ($type instanceof record_type_definition) $this->record_source($source);
				elseif ($type instanceof type_vector_string) $this->string_vector_operand($source, false);
				elseif ($type instanceof type_vector_int64) $this->initialize_vector($this->function->place('vector'), $source);
				elseif (self::extracted_cast($source)) $this->converted_carrier_word($source);
				else $this->value($source);
			});
			return (int)$predicate->answer;
		}
		$out = $this->function->place();
		$this->scoped(function () use ($predicate, $type, $source, $out) {
			$kind = self::box_kind($type) ?? Scalar_Lowering::unsupported($source);
			$box = $this->box_operand($source);
			if ($type instanceof inline_box_type_definition && inline_box_type_definition::has_private_owned_text()) {
				$this->function->instructions[] = new lowered_runtime_call('box_kind', '',
					[new lowered_runtime_argument($kind->value, $box)], $out, box_plan: new lowered_box_plan(kind: $predicate->kind));
				return;
			}
			$recipe = new cpp_inline_adapter('kind_' . $predicate->name(),
				[new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)], type_bool::instance(),
				"return input.kind() == scpp::boxed_kind::{$predicate->kind->name};", true, headers: $type->cpp_headers());
			$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
				[new lowered_runtime_argument($kind->value, $box)], $out, adapter: new lowered_native_adapter($recipe),
				box_plan: new lowered_box_plan(kind: $predicate->kind));
		});
		return $this->function->load($out);
	}

	/** Retain a temporary receiver or observe the live slot, with one initial physical bound. */
	private function box_loop(ast_foreach_statement $s): void
	{
		$type = $s->source_value->type_def();
		if ($s->keys_only || $s->source()->flavor === flavor::python || $s->value instanceof ast_writable_element
			|| ($s->conversion !== value_conversion::identity && !(in_array($s->conversion, [value_conversion::unbox_typed, value_conversion::unbox_assignment], true) && $s->destination->type_def()->signed_word_scalar()))) Scalar_Lowering::unsupported($s);
		$source = $s->source_value instanceof ast_field_expression ? $this->collection_place($s->source_value) : $this->box_operand($s->source_value);
		$kind = builtin_drop::from($source->type);
		$word = type_int64::instance();
		$position = $this->function->place();
		$this->function->store($position, 0);
		$limit = $this->function->place();
		$params = [new cpp_adapter_parameter($type, 'source', cpp_adapter_mode::const_reference)];
		$args = [new lowered_runtime_argument($kind->value, $source)];
		$private_table = $type instanceof inline_box_type_definition && inline_box_type_definition::has_private_tables();
		$iteration = $type->iteration();
		if ($private_table) $this->function->instructions[] = new lowered_runtime_call('iteration_limit', '', $args, $limit);
		else {
			$init = $iteration->lower_cpp_iteration_storage(false) . $iteration->lower_cpp_iteration_initialize('source') . ' (void)iteration_position; return iteration_limit;';
			$recipe = new cpp_inline_adapter('iteration_limit', $params, $word, $init, false, headers: $type->cpp_headers());
			$this->numeric_recipe($recipe, $args, $limit);
		}
		$limit_value = $this->function->load($limit);
		$params[] = new cpp_adapter_parameter($word, 'iteration_position', cpp_adapter_mode::reference);
		$args[] = new lowered_runtime_argument('int_ref', $position);
		$params[] = new cpp_adapter_parameter($word, 'iteration_limit', cpp_adapter_mode::value);
		$args[] = new lowered_runtime_argument('int', $limit_value);
		foreach (['value' => $s->value, 'key' => $s->key] as $name => $binding) {
			if ($binding === null) continue;
			$output_type = $binding->type_def();
			$output_kind = self::box_kind($output_type) ?? Scalar_Lowering::unsupported($s);
			$slot = $this->locals[spl_object_id($binding)] = $this->empty_box($output_kind);
			$params[] = new cpp_adapter_parameter($output_type, $name, cpp_adapter_mode::reference);
			$args[] = new lowered_runtime_argument($output_kind->value . '_ref', $slot);
		}
		$key = $s->key === null ? null : 'key';

		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$item = $this->label('item');
		$this->function->instructions[] = $test;
		$ready = $this->function->place();
		if ($private_table) $this->function->instructions[] = new lowered_runtime_call('iteration_next', '', $args, $ready);
		else {
			$body = ($key === null ? '' : 'scpp::int64 iteration_key_index{}; scpp::string iteration_key_text{}; ')
				. 'return ' . $iteration->lower_cpp_iteration_next('source', 'value', $key) . ';';
			$recipe = new cpp_inline_adapter('iteration_next', $params, type_bool::instance(), $body, false, headers: array_merge($type->cpp_headers(), $s->key?->type_def()->cpp_headers() ?? []));
			$this->numeric_recipe($recipe, $args, $ready);
		}
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($ready), 0, $item, $end);
		$this->function->instructions[] = $item;
		if ($s->destination !== $s->value) {
			$dest = $this->locals[spl_object_id($s->destination)] ?? Scalar_Lowering::unsupported($s);
			if (!$dest instanceof scalar_place) Scalar_Lowering::unsupported($s);
			$out = $this->locals[spl_object_id($s->value)];
			if ($s->conversion === value_conversion::identity && $dest->type === $out->type) $this->function->define(scalar_opcode::box_assign, [$dest, $out]);
			elseif ($dest->type === 'i64' && $s->conversion !== value_conversion::identity) $this->unbox_word($dest, $s->destination->type_def(), $type, $out, $s->conversion);
			else Scalar_Lowering::unsupported($s);
		}
		$this->scoped(fn() => $this->block_statements($s->body));
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}

	/** Build the result privately while visiting the selected receiver's initial range. */
	private function boxed_transform(prepared_boxed_collection_transform $plan, ast_call_expression $site): scalar_place
	{
		$this->begin_flow();
		$kind = self::box_kind($site->type_def()) ?? Scalar_Lowering::unsupported($site);
		$out = $this->empty_box($kind);
		$this->scoped(function () use ($plan, $site, $kind, $out) {
			$callback_first = $plan->source_index === 1;
			$operand = $site->arguments[$callback_first ? 0 : 1];
			if ($callback_first) $this->bind_transform_callback($plan->callback, $operand);
			$source = $plan->source instanceof ast_field_expression ? $this->collection_place($plan->source) : $this->box_operand($plan->source);
			if (!$callback_first) $this->bind_transform_callback($plan->callback, $operand);
			$this->function->define(scalar_opcode::box_container, [$out]);
			$position = $this->function->place();
			$this->function->store($position, 0);
			$limit = $this->function->place();
			$args = [new lowered_runtime_argument($kind->value, $source)];
			$this->function->instructions[] = new lowered_runtime_call('iteration_limit', '', $args, $limit);
			$item = $this->locals[spl_object_id($plan->item)] = $this->empty_box($kind);
			$key = $this->empty_box(builtin_drop::mixed);
			$args[] = new lowered_runtime_argument('int_ref', $position);
			$args[] = new lowered_runtime_argument('int', $this->function->load($limit));
			$args[] = new lowered_runtime_argument($kind->value . '_ref', $item);
			$args[] = new lowered_runtime_argument('mixed_ref', $key);
			$next = $this->label('next');
			$visit = $this->label('visit');
			$done = $this->label('exhausted');
			$this->function->instructions[] = $next;
			$ready = $this->function->place();
			$this->function->instructions[] = new lowered_runtime_call('iteration_next', '', $args, $ready);
			$this->function->instructions[] = new lowered_branch('ne', $this->function->load($ready), 0, $visit, $done);
			$this->function->instructions[] = $visit;
			$this->scoped(function () use ($plan, $kind, $item, $out, $key) {
				$skip = null;
				$value = $item;
				if ($plan->filter) {
					$keep = $this->label('matched');
					$skip = $this->label('rejected');
					$this->condition($plan->invoke, $keep, $skip);
					$this->function->instructions[] = $keep;
				} else {
					$value = $this->empty_box($kind);
					$this->call($plan->invoke, $value);
				}
				$this->function->instructions[] = new lowered_runtime_call('boxed.insert_cursor_entry', '', [
					new lowered_runtime_argument($out->type, $out),
					new lowered_runtime_argument($key->type, $key),
					new lowered_runtime_argument($value->type, $value),
				], null);
				if ($skip) $this->function->instructions[] = $skip;
			});
			$this->jump($next);
			$this->function->instructions[] = $done;
			unset($this->locals[spl_object_id($plan->callback)], $this->locals[spl_object_id($plan->item)]);
		});
		return $out;
	}

	/** Capture each computed key before its value. Validate duplicates after all entries have been evaluated. */
	private function keyed_box_literal(builtin_drop $kind, ast_keyed_collection_expression $source): scalar_place
	{
		$type = $source->type_def();
		$out = $this->empty_box($kind);
		$this->scoped(function () use ($kind, $source, $type, $out) {
			$params = $args = $entries = $inputs = [];
			$headers = $type->cpp_headers();
			foreach ($source->entries as $entry) {
				$key = $entry->key;
				$value = $entry->value;
				if ($key instanceof ast_string_expression || $key instanceof ast_integer_expression) {
					$input_key = $key instanceof ast_string_expression ? $key->bytes() : $key->integer();
					$key_operand = $key->type_def()->lower_cpp_literal($key);
				} else {
					$selected = $this->hash_key($key);
					$text = $selected instanceof scalar_place;
					$key_operand = 'key' . count($args);
					$params[] = new cpp_adapter_parameter($key->operand_type(), $key_operand,
						$text ? cpp_adapter_mode::const_reference : cpp_adapter_mode::value);
					$args[] = $input_key = new lowered_runtime_argument($text ? 'string' : 'int', $selected);
				}
				$literal = match (true) {
					$value instanceof ast_collection_expression && !$value->elements && $value->type_def() === $type => $type->lower_cpp_empty(),
					$value instanceof ast_string_expression, $value instanceof ast_integer_expression,
					$value instanceof ast_float_expression, $value instanceof ast_keyword_expression => $value->type_def()->lower_cpp_literal($value),
					default => null,
				};
				if ($literal !== null) {
					$tag = $value instanceof ast_collection_expression ? value_kind::container : $value->type_def()->scalar_kind();
					$payload = match ($tag) {
						value_kind::string => $value->bytes(),
						value_kind::floating => self::float_bits($value->floating()),
						value_kind::integer => $value->integer(),
						value_kind::boolean => (int)$value->constant(),
						default => 0,
					};
					$inputs[] = new lowered_box_entry($input_key, $tag, $payload);
					$operand = $type->lower_cpp_exact_argument($value, $entry->conversion, $literal);
					array_push($headers, ...$type->conversion_headers($entry->conversion));
				} else {
					$inputs[] = new lowered_box_entry($input_key, null, count($args));
					$operand = 'item' . count($args);
					$params[] = new cpp_adapter_parameter($type, $operand, cpp_adapter_mode::const_reference);
					$item = $value->type_def() instanceof type_nullable_string
						&& $entry->conversion === (value_conversion::EXTRACT | value_conversion::box_scalar)
						? $this->box_nullable_text_field($type, $value)
						: $this->boxed_input($type, $value, $entry->conversion);
					$args[] = new lowered_runtime_argument($kind->value, $item);
				}
				$entries[] = '{' . $type->lower_cpp_key($key, $key_operand) . ', ' . $operand . '}';
			}
			$expression = Cpp_List_Initialization::expression($type->keyed_initialization(), $entries);
			$recipe = new cpp_inline_adapter('initialize_box', $params, $type, 'return ' . $expression . ';',
				false, headers: array_values(array_unique($headers)));
			$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0], $args, $out,
				adapter: new lowered_native_adapter($recipe), box_plan: new lowered_box_plan($inputs));
		});
		return $out;
	}

	/** Preserve an absent string as a null entry when building a boxed record. */
	private function box_nullable_text_field(boxed_type_definition $target, ast_expression $source): scalar_place
	{
		$type = $source->type_def();
		$snapshot = $this->nullable_string_operand($source);
		$out = $this->empty_box(self::box_kind($target));
		$value = $target->box_cpp($source, $type->lower_cpp_extract('input'));
		$present = $type->lower_cpp_presence('input');
		$recipe = new cpp_inline_adapter('box_nullable_text_field',
			[new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)], $target,
			"return $present ? $value : {$target->cpp_type()}{};", false, headers: [...$type->cpp_headers(), ...$target->cpp_headers()]);
		$this->numeric_recipe($recipe, [new lowered_runtime_argument($snapshot->type, $snapshot)], $out);
		return $out;
	}

	/** Initialize the local box and register its cleanup in the current scope. */
	private function box_local(ast_local_declaration $local, builtin_drop $kind): void
	{
		$moved = self::moved_source($local->initializer);
		if ($moved !== null && $local->type_def() instanceof inline_box_type_definition) {
			$this->locals[spl_object_id($local)] = $this->box_operand($local->initializer);
			return;
		}
		$source = $moved ?? $local->initializer;
		if ($local->initialization() === value_conversion::box_nullable) {
			$this->locals[spl_object_id($local)] = $this->box_nullable($local->type_def(), $source);
			return;
		}
		$source_type = $source->type_def();
		if ($source_type instanceof carrier_type_definition && ($source_type->result_protocol()?->has_error_alternative() || $source_type instanceof aggregate_result_type_definition)
			&& self::native_extract($local->type_def(), $source, $local->initialization())) {
			$this->locals[spl_object_id($local)] = $this->converted_carrier_box($local->type_def(), $source, $local->initialization());
			return;
		}
		if ((self::explicit_selection($source) || $source instanceof ast_cast_expression || ($source instanceof ast_collection_expression && ($source->elements || $source->source()->flavor === flavor::python)) || $source instanceof ast_await_expression
			|| $source instanceof ast_call_expression && ($source->has_direct_signature() || self::buffer_read($source))
			|| $source instanceof ast_index_expression && $source->collection_call || $source instanceof ast_binary_expression
			|| $source instanceof ast_keyed_collection_expression && $source->entries) && $source->type_def() === $local->type_def()) {
			$this->locals[spl_object_id($local)] = $this->box_operand($source);
			return;
		}
		if ($source instanceof ast_field_expression && $source->type_def() === $local->type_def()) {
			$this->locals[spl_object_id($local)] = $this->boxed_input($local->type_def(), $source);
			return;
		}
		if ($source instanceof ast_index_expression && $source->type_def() === $local->type_def()
			&& self::box_kind($source->receiver->type_def()) === $kind) {
			$this->locals[spl_object_id($local)] = $this->box_operand($source);
			return;
		}
		$slot = $this->function->place($kind->value);
		$binding = $source instanceof ast_call_expression ? $this->runtime_binding($source, $local->type_def()) : null;
		$extract = self::opaque_falseable($source->type_def()) && self::native_extract($local->type_def(), $source, $local->initialization());
		if (($local->initialization() & value_conversion::EXTRACT)
			&& in_array($read = carrier_storage::of($source->type_def()), [carrier_storage::split, carrier_storage::result_word], true)) {
			$op = match ($source->value_type()->scalar_kind()) {
				value_kind::integer => scalar_opcode::box_integer, value_kind::boolean => scalar_opcode::box_boolean,
				value_kind::floating => scalar_opcode::box_floating, default => Scalar_Lowering::unsupported($source)
			};
			$this->function->define($op, [$slot, $this->payload_word($source, $read)]);
		} elseif ($binding !== null || $extract) $this->function->define(scalar_opcode::box_null, [$slot]);
		elseif (($source instanceof ast_collection_expression && !$source->elements)
			|| ($source instanceof ast_keyed_collection_expression && !$source->entries)) $this->function->define(scalar_opcode::box_container, [$slot]);
		elseif ($source instanceof ast_name_expression && $source->type_def() === $local->type_def()) $this->function->define(scalar_opcode::box_copy, [$slot, $this->reference($source)]);
		else $this->box_scalar($slot, $source);
		$this->locals[spl_object_id($local)] = $slot;
		$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
		++$this->next_guard;
		if ($extract) $this->scoped(fn() => $this->write_native_value($slot, $local->type_def(), $source, $local->initialization()));
		elseif ($binding !== null) $this->scoped(function () use ($binding, $source, $slot) {
			$this->function->instructions[] = $this->runtime_call($binding, $source, $slot);
		});
	}

	/**
	 * Store the converted scalar payload in the selected box.
	 * Stage 3: use prepared payload kinds for concrete and projected boxing.
	 */
	#[Migrated('M06')]
	#[Action('box_scalar')]
	#[Consumes(Contract::SEMANTIC_VALUE)]
	#[Produces(Contract::PHYSICAL_VALUE)]
	private function box_scalar(scalar_place $slot, ast_expression $source): void
	{
		if ($source->type_def()->scalar_kind() === value_kind::null) {
			$this->value($source);
			$this->function->define(scalar_opcode::box_null, [$slot]);
		}
		elseif ($source->type_def()->scalar_kind() === value_kind::floating) $this->function->define(scalar_opcode::box_floating, [$slot, $this->float_operand($source)]);
		elseif ($source->type_def()->scalar_kind() === value_kind::boolean) $this->function->define(scalar_opcode::box_boolean, [$slot, $this->value($source)]);
		elseif ($source->type_def()->scalar_kind() === value_kind::string) $this->function->define(scalar_opcode::box_string, [$slot, $this->string_operand($source)]);
		elseif (boxed_type_definition::integer_input($source->type_def())) $this->function->define(scalar_opcode::box_integer, [$slot, $this->value($source)]);
		else Scalar_Lowering::unsupported($source);
	}

	/** Select a Python container before key effects; writes evaluate the RHS before that selection. */
	private function python_box_access(ast_index_expression|ast_index_assignment $site, ?scalar_place $value): ?scalar_place
	{
		$type = $site->receiver->type_def();
		$kind = self::box_kind($type);
		$key_type = $site->index->type_def();
		if (!$key_type->signed_word_scalar() && $key_type->scalar_kind() !== value_kind::string) Scalar_Lowering::unsupported($site);
		$receiver = $value === null || $type->mutates_referenced_value()
			? $this->boxed_input($type, $site->receiver) : $this->reference($site->receiver);
		$key = $this->hash_key($site->index);
		$params = [new cpp_adapter_parameter($type, 'target', cpp_adapter_mode::reference),
			new cpp_adapter_parameter($key_type, 'key', $key instanceof scalar_place ? cpp_adapter_mode::const_reference : cpp_adapter_mode::value)];
		$args = [new lowered_runtime_argument($kind->value . '_ref', $receiver), new lowered_runtime_argument($key instanceof scalar_place ? 'string' : 'int', $key)];
		if ($value !== null) {
			$params[] = new cpp_adapter_parameter($type, 'value', cpp_adapter_mode::const_reference);
			$args[] = new lowered_runtime_argument($kind->value, $value);
		}
		$out = $value === null ? $this->empty_box($kind) : null;
		$body = $value === null ? 'return target.python_read(key);' : 'target.python_set(key, value);';
		$recipe = new cpp_inline_adapter($value === null ? 'python_box_read' : 'python_box_set', $params,
			$value === null ? $type : type_void::instance(), $body, false, headers: $type->cpp_headers());
		$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0], $args, $out, adapter: new lowered_native_adapter($recipe));
		return $out;
	}

	private function empty_box(builtin_drop $kind): scalar_place
	{
		$slot = $this->function->place($kind->value);
		$this->function->define(scalar_opcode::box_null, [$slot]);
		$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
		++$this->next_guard;
		return $slot;
	}

	/** Construct the boxed list in source element order. */
	private function python_list(ast_collection_expression $source, builtin_drop $kind): scalar_place
	{
		$type = $source->type_def();
		$list = $this->empty_box($kind);
		$factory = new cpp_inline_adapter('python_list', [], $type, 'return ' . $type->cpp_type() . '::python_list();', false, headers: $type->cpp_headers());
		$this->numeric_recipe($factory, [], $list);
		foreach ($source->elements as $i => $element) $this->scoped(fn() => $this->append_boxed_item($list, $kind, $source, $i));
		return $list;
	}

	/** A Python dictionary selects each key before evaluating its value, including across suspension. */
	private function python_dictionary(ast_keyed_collection_expression $source, builtin_drop $kind): scalar_place
	{
		$type = $source->type_def();
		$table = $this->function->place($kind->value);
		$this->function->define(scalar_opcode::box_container, [$table]);
		$this->function->instructions[] = new lowered_cleanup_local($kind, $table);
		++$this->next_guard;
		foreach ($source->entries as $entry) $this->scoped(function () use ($entry, $kind, $type, $table) {
			$key = $this->hash_key($entry->key);
			$text = $key instanceof scalar_place;
			$value = $this->boxed_input($type, $entry->value, $entry->conversion);
			$params = [new cpp_adapter_parameter($type, 'target', cpp_adapter_mode::reference),
				new cpp_adapter_parameter($entry->key->type_def(), 'key', $text ? cpp_adapter_mode::const_reference : cpp_adapter_mode::value),
				new cpp_adapter_parameter($type, 'value', cpp_adapter_mode::const_reference)];
			$args = [new lowered_runtime_argument($kind->value . '_ref', $table), new lowered_runtime_argument($text ? 'string' : 'int', $key),
				new lowered_runtime_argument($kind->value, $value)];
			$recipe = new cpp_inline_adapter('python_dict_set', $params, type_void::instance(), 'target.set(key, value);', false, headers: $type->cpp_headers());
			$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0], $args, null, adapter: new lowered_native_adapter($recipe));
		});
		return $table;
	}

	/** Snapshot tuple operands left to right before invoking the immutable tuple factory. */
	private function python_tuple(ast_tuple_expression $source, builtin_drop $kind): scalar_place
	{
		$type = $source->type_def();
		$out = $this->empty_box($kind);
		$this->scoped(function () use ($source, $kind, $type, $out) {
			$params = $args = $names = [];
			foreach ($source->elements as $i => $element) {
				$names[] = $name = 'item' . $i;
				$params[] = new cpp_adapter_parameter($type, $name, cpp_adapter_mode::const_reference);
				$args[] = new lowered_runtime_argument($kind->value, $this->boxed_input($type, $element, $source->element_conversion($i)));
			}
			$binding = $type->tuple_initialization();
			$expression = $names ? Cpp_List_Initialization::expression($binding, $names) : "$binding->factory(nullptr, 0)";
			$this->numeric_recipe(new cpp_inline_adapter('python_tuple', $params, $type, 'return ' . $expression . ';', false,
				headers: $type->cpp_headers()), $args, $out);
		});
		return $out;
	}

	/** Evaluate one collection initializer and append its boxed result. */
	private function append_boxed_item(scalar_place $list, builtin_drop $kind, ast_collection_expression $source, int $i): void
	{
		$type = $source->type_def();
		$item = $this->boxed_input($type, $source->elements[$i], $source->element_conversion($i));
		$append = new cpp_inline_adapter('box_append_value', [new cpp_adapter_parameter($type, 'target', cpp_adapter_mode::reference),
			new cpp_adapter_parameter($type, 'item', cpp_adapter_mode::const_reference)], type_void::instance(), 'target.append(item);', false, headers: $type->cpp_headers());
		$this->function->instructions[] = new lowered_runtime_call($append->pattern, $append->headers[0],
			[new lowered_runtime_argument($kind->value . '_ref', $list), new lowered_runtime_argument($kind->value, $item)], null, adapter: new lowered_native_adapter($append));
	}

	/** Save each key once. A compound reloads the same path after the RHS, before publishing. */
	private function box_path_write(ast_index_assignment|ast_field_assignment|ast_index_compound|ast_index_update|ast_property_compound|ast_property_update|ast_append_statement $site, ast_expression $root,
		ast_expression $receiver, ast_expression|string|null $leaf): void
	{
		$type = $root->type_def();
		$kind = self::box_kind($type);
		$place = $this->collection_place($root);
		$keys = $leaf === null ? [] : [$leaf];
		while ($receiver !== $root) {
			if ($receiver instanceof ast_index_expression) $keys[] = $receiver->index;
			elseif ($receiver instanceof ast_field_expression && $receiver->is_dynamic_key()) $keys[] = $receiver->field;
			else Scalar_Lowering::unsupported($receiver);
			$receiver = $receiver->receiver;
		}
		$append = $site instanceof ast_append_statement;
		if ($type instanceof inline_box_type_definition && ($site instanceof ast_index_assignment || $site instanceof ast_field_assignment || $append
			|| $site instanceof ast_update_statement
			|| ($site instanceof ast_index_compound && ($site->box_calculation !== null || $site->operator === binary_operator::coalesce)))) {
			$saved = [];
			foreach (array_reverse($keys) as $key) {
				$saved[] = is_string($key) ? $this->string_literal_slot($key) : $this->hash_key($key);
			}
			if ($site instanceof ast_index_compound && $site->operator === binary_operator::coalesce) {
				$this->inline_box_conditional_store($site, $type, $kind, $place, $saved);
				return;
			}
			$requires_leaf = $site instanceof ast_index_compound || $site instanceof ast_update_statement;
			if ($requires_leaf) {
				$previous = $this->empty_box($kind);
				$this->scoped(function () use ($place, $saved, $kind, $previous) {
					$path = $this->inline_box_path($place, $saved, $kind);
					$this->function->instructions[] = new lowered_inline_box_path_read($path, $previous);
				});
				if ($site instanceof ast_update_statement) {
					$value = $this->inline_box_update($site, $kind, $previous);
				} else {
					$right = $this->boxed_input($type, $site->value, $site->conversion());
					$value = $this->empty_box($kind);
					$text = $site->box_calculation->text ? $this->string_literal_slot('') : null;
					$this->function->instructions[] = new lowered_inline_box_calculation($site->box_calculation, $previous, $right, $value, $text);
				}
			} else {
				$conversion = $site instanceof ast_field_assignment ? $site->conversion : $site->conversion();
				$value = $this->boxed_input($type, $site->value, $conversion);
			}
			$path = $this->inline_box_path($place, $saved, $kind, $append);
			$this->function->instructions[] = new lowered_inline_box_path_store($path, $value, $requires_leaf, append: $append);
			return;
		}
		$params = [new cpp_adapter_parameter($type, 'target', cpp_adapter_mode::reference)];
		$args = [new lowered_runtime_argument($kind->value . '_ref', $place)];
		$parents = [];
		foreach (array_reverse($keys) as $i => $key) {
			$key_type = is_string($key) ? type_string::instance() : $key->type_def();
			if (!$key_type->signed_word_scalar() && $key_type->scalar_kind() !== value_kind::string) Scalar_Lowering::unsupported($key);
			$operand = is_string($key) ? $this->string_literal_slot($key) : $this->hash_key($key);
			$name = 'key' . $i;
			$params[] = new cpp_adapter_parameter($key_type, $name, $operand instanceof scalar_place ? cpp_adapter_mode::const_reference : cpp_adapter_mode::value);
			$args[] = new lowered_runtime_argument($operand instanceof scalar_place ? 'string' : 'int', $operand);
			$parents[] = is_string($key) ? 'scpp::boxed_key(' . $name . ')' : $type->lower_cpp_key($key, $name);
		}
		$key = $leaf === null ? null : array_pop($parents);
		if ($site instanceof ast_index_update || $site instanceof ast_property_update) {
			$body = 'auto item = ' . $type->lower_cpp_path_read('target', $parents, $key) . '; '
				. $type->lower_cpp_update($site->operator, 'item', $site->postfix) . '; '
				. $type->lower_cpp_path_store('target', $parents, $key, 'item', true);
			$recipe = new cpp_inline_adapter('box_path_' . $site->operator->name, $params, type_void::instance(), $body, false, headers: $type->cpp_headers());
			$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0], $args, null, adapter: new lowered_native_adapter($recipe));
			return;
		}
		$compound = $site instanceof ast_index_compound || $site instanceof ast_property_compound;
		if ($compound && $site->operator === binary_operator::coalesce) {
			$present = $this->function->place();
			$probe = $parents ? $type->lower_cpp_path_presence('target', $parents, $key) : $type->lower_cpp_entry_presence('target', $key);
			$recipe = new cpp_inline_adapter('box_path_presence', $params, type_bool::instance(), 'return ' . $probe . ';', false, headers: $type->cpp_headers());
			$this->numeric_recipe($recipe, $args, $present);
			$write = $this->label('missing');
			$done = $this->label('present');
			$this->function->instructions[] = new lowered_branch('ne', $this->function->load($present), 0, $done, $write);
			$this->function->instructions[] = $write;
			$this->scoped(function () use ($site, $type, $params, $args, $parents, $key) {
				$value = $this->boxed_input($type, $site->value, $site->conversion());
				$this->store_box_path($type, $params, $args, $parents, $key, $value, false);
			});
			$this->jump($done);
			$this->function->instructions[] = $done;
			return;
		}
		if ($compound) {
			$previous = $this->empty_box($kind);
			$read = new cpp_inline_adapter('box_path_require', $params, $type, 'return ' . $type->lower_cpp_path_read('target', $parents, $key) . ';', false, headers: $type->cpp_headers());
			$this->numeric_recipe($read, $args, $previous);
		}
		$value = $compound ? $this->box_compound_result($site, $kind, $previous)
			: $this->boxed_input($type, $site->value, $site instanceof ast_field_assignment ? $site->conversion : $site->conversion());
		$this->store_box_path($type, $params, $args, $parents, $key, $value, $compound);
	}

	/** Probe before the fallback and resolve the path again only if it runs. @param list<scalar_place|int|string> $keys */
	private function inline_box_conditional_store(ast_index_compound $site, inline_box_type_definition $type,
		builtin_drop $kind, scalar_place $place, array $keys): void
	{
		$this->begin_flow();
		$present = $this->function->place();
		$this->scoped(function () use ($place, $keys, $kind, $present) {
			$path = $this->inline_box_path($place, $keys, $kind);
			$this->function->instructions[] = new lowered_inline_box_path_read($path, $present, presence_only: true);
		});
		$write = $this->label('missing');
		$done = $this->label('present');
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($present), 0, $done, $write);
		$this->function->instructions[] = $write;
		$this->scoped(function () use ($site, $type, $kind, $place, $keys) {
			$value = $this->boxed_input($type, $site->value, $site->conversion());
			$path = $this->inline_box_path($place, $keys, $kind);
			$this->function->instructions[] = new lowered_inline_box_path_store($path, $value);
		});
		$this->jump($done);
		$this->function->instructions[] = $done;
	}

	/** Reserve only private snapshots needed by the reached read or write. @param list<scalar_place|int|string> $keys */
	private function inline_box_path(scalar_place $place, array $keys, builtin_drop $kind, bool $append = false): lowered_inline_box_path
	{
		$children = [];
		$parents = count($keys) - (int)!$append;
		for ($i = 0; $i < $parents; ++$i) $children[] = $this->empty_box($kind);
		return new lowered_inline_box_path($place, $keys, $children);
	}

	/** Select the original binding and copy its value before any RHS effects. */
	private function box_direct_update(ast_assignment_statement|ast_update_statement $site, boxed_type_definition $type): void
	{
		$slot = $site instanceof ast_property_compound || $site instanceof ast_property_update ? $this->field_write_destination($site->target)
			: ($this->aliases[$site->name] ?? $this->locals[spl_object_id($site->local_def())]);
		if ($site instanceof ast_update_statement) {
			$this->box_step($site, $type, $slot);
			return;
		}
		$kind = self::box_kind($type);
		$previous = $this->empty_box($kind);
		$this->function->define(scalar_opcode::box_assign, [$previous, $slot]);
		$result = $this->box_compound_result($site, $kind, $previous);
		$this->function->define(scalar_opcode::box_assign, [$slot, $result]);
	}

	/** An update is a same-kind scalar calculation with an exact increment operand. */
	private function inline_box_update(ast_update_statement $site, builtin_drop $kind, scalar_place $previous): scalar_place
	{
		$operator = $site->operator === update_operator::increment ? binary_operator::add : binary_operator::subtract;
		$one = $this->empty_box($kind);
		$this->function->define(scalar_opcode::box_integer, [$one, 1]);
		$result = $this->empty_box($kind);
		$this->function->instructions[] = new lowered_inline_box_calculation(
			new inline_box_calculation_plan($operator, true, true, false), $previous, $one, $result, null);
		return $result;
	}

	/** Compute before replacing one selected binding or an owned collection snapshot. */
	private function box_step(ast_update_statement $site, boxed_type_definition $type, scalar_place $slot): void
	{
		if ($type instanceof inline_box_type_definition) {
			$result = $this->inline_box_update($site, self::box_kind($type), $slot);
			$this->function->define(scalar_opcode::box_assign, [$slot, $result]);
			return;
		}
		$body = $type->lower_cpp_update($site->operator, 'target', $site->postfix) . ';';
		$recipe = new cpp_inline_adapter('box_step_' . $site->operator->name,
			[new cpp_adapter_parameter($type, 'target', cpp_adapter_mode::reference)], type_void::instance(),
			$body, false, headers: $type->cpp_headers());
		$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
			[new lowered_runtime_argument($slot->type . '_ref', $slot)], null, adapter: new lowered_native_adapter($recipe));
	}

	/** Direct and keyed writes share the prepared operation and checked stored-kind rule. */
	private function box_compound_result(ast_assignment_statement $site, builtin_drop $kind, scalar_place $previous): scalar_place
	{
		$type = $site->execution_type();
		$right = $this->boxed_input($type, $site->value, $site->conversion());
		$result = $this->empty_box($kind);
		$this->numeric_recipe($type->compound_adapter($site->operator), [new lowered_runtime_argument($kind->value, $previous),
			new lowered_runtime_argument($kind->value, $right), $type->compound_flags($site)], $result);
		return $result;
	}

	/** Publish through the saved root and keys after the RHS succeeds.
	 * @param cpp_adapter_parameter[] $params
	 * @param lowered_runtime_argument[] $args
	 * @param string[] $parents
	 */
	private function store_box_path(boxed_type_definition $type, array $params, array $args, array $parents, ?string $key, scalar_place $value, bool $compound): void
	{
		$params[] = new cpp_adapter_parameter($type, 'value', cpp_adapter_mode::const_reference);
		$args[] = new lowered_runtime_argument($value->type, $value);
		$store = new cpp_inline_adapter('box_path_store', $params, type_void::instance(),
			$type->lower_cpp_path_store('target', $parents, $key, 'value', $compound), false, headers: $type->cpp_headers());
		$this->function->instructions[] = new lowered_runtime_call($store->pattern, $store->headers[0], $args, null, adapter: new lowered_native_adapter($store),
			box_plan: new lowered_box_plan(append: $key === null, require_leaf: $compound));
	}

	/** A reached bracket operation consumes a text key before any later source effect. */
	private function boxed_index_key(ast_expression $key): scalar_place|int|string
	{
		if (inline_box_type_definition::has_private_string_keys() && $key->operand_type()->scalar_kind() === value_kind::string) {
			return $this->string_operand($key, $key->operand_conversion());
		}
		return $this->hash_key($key);
	}

	/** Lower an indexed write through the receiver's boxed storage. */
	private function box_set(ast_index_assignment $statement): void
	{
		if ($statement instanceof ast_computed_member_assignment || $statement->prepared_root?->type_def() instanceof boxed_type_definition) {
			$this->scoped(fn() => $this->box_path_write($statement, $statement->prepared_root ?? $statement->receiver, $statement->receiver, $statement->index));
			return;
		}
		if ($statement->source()->flavor === flavor::python) {
			$this->scoped(function () use ($statement) {
				$value = $this->boxed_input($statement->receiver->type_def(), $statement->value, $statement->conversion());
				$this->python_box_access($statement, $value);
			});
			return;
		}
		$key_type = $statement->index->type_def();
		if (!$key_type->signed_word_scalar() && $key_type->scalar_kind() !== value_kind::string) Scalar_Lowering::unsupported($statement);
		$this->scoped(function () use ($statement, $key_type) {
			$target = $statement->receiver->type_def();
			$slot = $target instanceof inline_box_type_definition && $statement->receiver instanceof ast_field_expression
				? $this->collection_place($statement->receiver) : $this->reference($statement->receiver);
			$input = $statement->value->type_def();
			if (boxed_type_definition::integer_input($input)) {
				// Complete the RHS before evaluating and validating the key as one argument.
				$value = $this->value($statement->value);
				$key = $this->boxed_index_key($statement->index);
				$this->function->define($key instanceof scalar_place ? scalar_opcode::box_set : scalar_opcode::box_set_index, [$slot, $key, $value]);
				return;
			}
			if ($statement->conversion() === value_conversion::box_nullable || $input === $target
				|| in_array($input->scalar_kind(), [value_kind::boolean, value_kind::floating, value_kind::string], true)
				|| $statement->value instanceof ast_keyword_expression && $input->scalar_kind() === value_kind::null) {
				$value = $this->boxed_input($target, $statement->value, $statement->conversion());
				$key = $this->boxed_index_key($statement->index);
				if ($target instanceof inline_box_type_definition && inline_box_type_definition::has_private_tables()) {
					$op = $key instanceof scalar_place ? scalar_opcode::box_set : scalar_opcode::box_set_index;
					$this->function->define($op, [$slot, $key, $value]);
					return;
				}
				$body = $target->lower_cpp_write('target', $target->lower_cpp_key($statement->index, 'key'), 'value');
				$recipe = new cpp_inline_adapter($target->name . '_set_' . $input->name, [
					new cpp_adapter_parameter($target, 'target', cpp_adapter_mode::reference),
					new cpp_adapter_parameter($key_type, 'key', $key instanceof scalar_place ? cpp_adapter_mode::const_reference : cpp_adapter_mode::value),
					new cpp_adapter_parameter($target, 'value', cpp_adapter_mode::const_reference),
				], type_void::instance(), $body . ';', false, headers: $target->cpp_headers());
				$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0], [
					new lowered_runtime_argument($target->name . '_ref', $slot),
					new lowered_runtime_argument($key instanceof scalar_place ? 'string' : 'int', $key),
					new lowered_runtime_argument($target->name, $value),
				], null, adapter: new lowered_native_adapter($recipe));
				return;
			}
			Scalar_Lowering::unsupported($statement);
		});
	}

	/** A checked indexed read produces an owning value for its consumer. */
	private function converted_carrier_box(boxed_type_definition $target, ast_expression $source, int $conversion): scalar_place
	{
		$slot = $this->empty_box(self::box_kind($target));
		$this->write_carrier_conversion($slot, $target, $source, $conversion);
		return $slot;
	}

	/** Box a nullable snapshot, consulting the payload only on the present edge. */
	private function box_nullable(boxed_type_definition $target, ast_expression $source): scalar_place
	{
		$type = $source->type_def();
		$out = $this->empty_box(self::box_kind($target));
		if ($target instanceof inline_box_type_definition) {
			$this->lower_nullable_into_box($source, $out);
			return $out;
		}
		if ($this->carrier_name($type) === null) {
			$input = $this->native_payload_operand($source);
			$body = $target->lower_cpp_conversion(value_conversion::box_nullable, 'input', $source);
			$recipe = new cpp_inline_adapter('box_nullable', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)],
				$target, "return $body;", false, headers: $target->cpp_headers());
			$this->numeric_recipe($recipe, [new lowered_runtime_argument($input->type, $input)], $out);
			return $out;
		}
		$carrier = $this->carrier_operand($source);
		$payload = $type->payload_type;
		$this->begin_flow();
		$present = $this->label('box_present');
		$done = $this->label('box_done');
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($this->function->field($carrier, 'present')), 0, $present, $done);
		$this->function->instructions[] = $present;
		$this->scoped(function () use ($carrier, $payload, $target, $source, $out) {
			$word = $this->function->load($this->function->field($carrier, 'payload'));
			$mode = self::payload_argument($payload);
			$body = $target->box_cpp($source, 'input');
			$recipe = new cpp_inline_adapter('box_nullable_payload', [new cpp_adapter_parameter($payload, 'input', cpp_adapter_mode::value)],
				$target, "return $body;", false, headers: $target->cpp_headers());
			$this->numeric_recipe($recipe, [new lowered_runtime_argument($mode, $word)], $out);
		});
		$this->jump($done);
		$this->function->instructions[] = $done;
		return $out;
	}

	/** Use the existing carrier presence check and box only a live scalar payload. */
	private function lower_nullable_into_box(ast_expression $source, scalar_place $out): void
	{
		$this->begin_flow();
		$this->scoped(function () use ($source, $out) {
			$carrier = $this->evaluate_carrier($source);
			$payload = $source->type_def()->payload_type;
			$this->on_success($this->carrier_success($carrier), function () use ($carrier, $payload, $out) {
				if ($carrier->storage === carrier_storage::nullable_text) {
					// A present canonical nullable string has the ordinary text layout.
					$this->function->define(scalar_opcode::box_string, [$out, new scalar_place($carrier->place()->name, 'string')]);
					return;
				}
				$op = match ($payload->scalar_kind()) {
					value_kind::integer => scalar_opcode::box_integer,
					value_kind::boolean => scalar_opcode::box_boolean,
					value_kind::floating => scalar_opcode::box_floating,
					default => throw new \LogicException('Unqualified nullable box payload'),
				};
				$this->function->define($op, [$out, $this->carrier_word($carrier, true)]);
			});
		});
	}

	/** Create a scoped boxed argument, applying the prepared extraction or scalar conversion. */
	private function boxed_input(boxed_type_definition $target, ast_expression $source, int $conversion = value_conversion::identity): scalar_place
	{
		if ($conversion === value_conversion::box_nullable) return $this->box_nullable($target, $source);
		if ($conversion & value_conversion::EXTRACT) return $this->converted_carrier_box($target, $source, $conversion);
		$slot = $this->function->place($target->name);
		if ($source->type_def() === $target) $this->function->define(scalar_opcode::box_copy, [$slot, $this->box_operand($source)]);
		else $this->box_scalar($slot, $source);
		$this->guard_native_slot($slot);
		return $slot;
	}

	/** Observe the selected value using the same read as keyed coalescing. */
	private function boxed_entry_isset(ast_index_expression $entry, boxed_type_definition $type): string
	{
		$this->begin_flow();
		$out = $this->function->place();
		$this->scoped(function () use ($entry, $type, $out) {
			$value = $this->empty_box(self::box_kind($type));
			$this->read_boxed_entry($entry, $type, $value);
			$this->function->store($out, $this->boxed_present($type, $value));
		});
		return $this->function->load($out);
	}

	/** Snapshot the receiver and read the reached key once into an initially null box. */
	private function read_boxed_entry(ast_index_expression $entry, boxed_type_definition $type, scalar_place $out): void
	{
		$this->scoped(function () use ($entry, $type, $out) {
			$table = $this->boxed_input($type, $entry->receiver);
			$probe = $this->label('probe');
			$done = $this->label('probe_done');
			$this->function->instructions[] = new lowered_branch('ne', $this->boxed_present($type, $table), 0, $probe, $done);
			$this->function->instructions[] = $probe;
			$this->scoped(function () use ($entry, $type, $out, $table) {
				$materialized = $type instanceof inline_box_type_definition && inline_box_type_definition::has_private_materialized();
				$key = $this->hash_key($entry->index, borrow_text: $materialized);
				$string_key = $key instanceof scalar_place;
				if ($materialized) {
					// The reached key is evaluated before the receiver guard and normalized after it.
					$this->function->define(scalar_opcode::box_size, [$table]);
					$this->function->define($string_key ? scalar_opcode::box_lookup : scalar_opcode::box_lookup_index,
						[$table, $key, $out]);
					return;
				}
				$key_parameter = new cpp_adapter_parameter($entry->index->type_def(), 'key',
					$string_key ? cpp_adapter_mode::const_reference : cpp_adapter_mode::value);
				$read = $type->lower_cpp_index($entry->index, 'table', 'key');
				$recipe = new cpp_inline_adapter('box_probe_read', [new cpp_adapter_parameter($type, 'table', cpp_adapter_mode::const_reference), $key_parameter],
					$type, "table.source_check_container(); return $read;", false, headers: $type->cpp_headers());
				$this->numeric_recipe($recipe, [new lowered_runtime_argument($table->type, $table),
					new lowered_runtime_argument($string_key ? 'string' : 'int', $key)], $out);
			});
			$this->jump($done);
			$this->function->instructions[] = $done;
		});
	}

	/** Presence depends on the stored kind independently of its truth value. */
	private function boxed_present(boxed_type_definition $type, scalar_place $value): string
	{
		$out = $this->function->place();
		if ($type instanceof inline_box_type_definition && inline_box_type_definition::has_private_materialized()) {
			$this->function->instructions[] = new lowered_runtime_call('box_kind', '',
				[new lowered_runtime_argument($value->type, $value)], $out, box_plan: new lowered_box_plan(kind: value_kind::null));
			return $this->function->define(scalar_opcode::is_zero, [$this->function->load($out)]);
		}
		$recipe = new cpp_inline_adapter('box_present', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)],
			type_bool::instance(), 'return input.kind() != scpp::boxed_kind::null;', true, headers: $type->cpp_headers());
		$this->numeric_recipe($recipe, [new lowered_runtime_argument($value->type, $value)], $out);
		return $this->function->load($out);
	}

	/** Keep the selected entry as the result and replace it only on the fallback path. */
	private function coalesce_boxed_entry(ast_binary_expression $site, ast_index_expression $entry, boxed_type_definition $type, builtin_drop $kind): scalar_place
	{
		$this->begin_flow();
		$out = $this->empty_box($kind);
		$this->read_boxed_entry($entry, $type, $out);
		$fallback = $this->label('fallback');
		$done = $this->label('selected');
		$this->function->instructions[] = new lowered_branch('ne', $this->boxed_present($type, $out), 0, $done, $fallback);
		$this->function->instructions[] = $fallback;
		$this->scoped(function () use ($site, $type, $out) {
			if ($site->right->completion() === return_behavior::no_continuation) $this->write_selected_value($out, $site->right);
			else $this->function->define(scalar_opcode::box_assign, [$out, $this->boxed_input($type, $site->right, $site->right_conversion)]);
		});
		$this->jump($done);
		$this->function->instructions[] = $done;
		return $out;
	}

	/** Preserve the selected container across key evaluation, including writes through an alias. */
	private function boxed_key_comparison(ast_key_comparison $test): string
	{
		$index = $test->left;
		$type = $index->receiver->type_def();
		$materialized = $type instanceof inline_box_type_definition && inline_box_type_definition::has_private_materialized();
		$out = $this->function->place();
		$this->scoped(function () use ($test, $index, $type, $materialized, $out) {
			$table = $this->boxed_input($type, $index->receiver, value_conversion::identity);
			$key = $this->hash_key($index->index, borrow_text: $materialized);
			if ($materialized) {
				$this->function->instructions[] = new lowered_runtime_call('boxed.has', '', [
					new lowered_runtime_argument($table->type, $table),
					new lowered_runtime_argument($key instanceof scalar_place ? 'string' : 'int', $key),
				], $out);
				return;
			}
			$key_type = $index->index->type_def();
			$body = $type->lower_cpp_key_presence('table', 'key');
			if ($test->operator === binary_operator::identical) $body = '!(' . $body . ')';
			$recipe = new cpp_inline_adapter('box_key_presence', [new cpp_adapter_parameter($type, 'table', cpp_adapter_mode::const_reference),
				new cpp_adapter_parameter($key_type, 'key', $key instanceof scalar_place ? cpp_adapter_mode::const_reference : cpp_adapter_mode::value)],
				type_bool::instance(), "return $body;", false, headers: $type->cpp_headers());
			$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0], [
				new lowered_runtime_argument($table->type, $table), new lowered_runtime_argument($key instanceof scalar_place ? 'string' : 'int', $key),
			], $out, adapter: new lowered_native_adapter($recipe), box_plan: new lowered_box_plan(negate: $test->operator === binary_operator::identical));
		});
		$value = $this->function->load($out);
		return $materialized && $test->operator === binary_operator::identical ? $this->function->define(scalar_opcode::is_zero, [$value]) : $value;
	}

	/** Reuse the published structural shape and materialize an rvalue source only once. */
	private function box_export(ast_cast_expression $cast, builtin_drop $kind): scalar_place
	{
		if ($cast->type_def() instanceof inline_box_type_definition) {
			$this->begin_flow();
			$out = $this->empty_box($kind);
			$this->scoped(function () use ($cast, $out) {
				$source = $cast->operand;
				$type = $source->type_def();
				if ($type instanceof vector_type_definition) {
					$this->pack_inline_vector_box($out, $this->vector_address($source, vector_storage_kind::of($type)), $type, $cast->export_lists);
				} else {
					$this->pack_inline_box($out, $this->record_source($source), $type, $cast->export_lists);
				}
			});
			return $out;
		}
		$out = $this->empty_box($kind);
		$this->scoped(function () use ($cast, $out) {
			$this->function->instructions[] = $this->structural_export($cast->operand, $out, "scpp::{$out->type}::from_record", 'scpp/boxed.hpp', $cast->export_lists);
		});
		return $out;
	}

	/** Select or materialize storage for a boxed expression. */
	private function box_operand(ast_expression $operand): scalar_place
	{
		$operand = $this->awaited_operand($operand);
		$kind = self::box_kind($operand->type_def()) ?? Scalar_Lowering::unsupported($operand);
		if (self::explicit_selection($operand)) {
			$slot = $this->empty_box($kind);
			$this->write_conditional($operand, function (ast_expression $arm, int $conversion) use ($slot, $operand) {
				$value = $this->boxed_input($operand->type_def(), $arm, $conversion);
				$this->function->define(scalar_opcode::box_assign, [$slot, $value]);
			});
			return $slot;
		}
		if ($operand->checked_result instanceof aggregate_result_type_definition
			&& aggregate_result_type_definition::authored_boxed_sentinel($operand->checked_result->family, $operand->type_def())) {
			$slot = $this->empty_box($kind);
			$this->scoped(fn() => $this->function->define(scalar_opcode::box_assign, [$slot, $this->checked_record_payload($operand)]));
			return $slot;
		}
		if ($operand instanceof ast_call_expression && $operand->runtime_binding() instanceof prepared_boxed_collection_transform) {
			return $this->call($operand);
		}
		if ($operand instanceof ast_call_expression && ($entry = $operand->runtime_binding()) instanceof prepared_mixed_arguments) {
			return $this->mixed_entry_arguments($operand, $entry);
		}
		if ($operand->type_def() instanceof inline_box_type_definition && ($moved = self::moved_source($operand)) !== null) {
			$source = $this->reference($moved);
			$slot = $this->empty_box($kind);
			$this->function->define(scalar_opcode::box_copy, [$slot, $source]);
			if (inline_box_type_definition::has_private_tables()) {
				$null = $this->empty_box($kind);
				$this->function->define(scalar_opcode::box_assign, [$source, $null]);
			} else $this->function->define(scalar_opcode::box_null, [$source]);
			return $slot;
		}
		if ($operand instanceof ast_binary_expression && $operand->operator === binary_operator::coalesce
			&& $operand->left instanceof ast_index_expression && ($type = $operand->type_def()) instanceof boxed_type_definition) {
			return $this->coalesce_boxed_entry($operand, $operand->left, $type, $kind);
		}
		if ($operand instanceof ast_destructure_read && self::box_kind($operand->receiver->type_def()) === $kind) {
			$base = $this->reference($operand->receiver);
			$key = $this->hash_key($operand->index);
			$slot = $this->function->place($kind->value);
			$this->function->define($key instanceof scalar_place ? scalar_opcode::box_lookup : scalar_opcode::box_lookup_index, [$base, $key, $slot]);
			$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
			++$this->next_guard;
			return $slot;
		}
		if ($operand instanceof ast_field_expression && $operand->is_dynamic_key()) {
			$base = $this->box_operand($operand->receiver);
			$slot = $this->function->place($kind->value);
			$this->function->define(scalar_opcode::box_lookup, [$base, $this->string_literal_slot($operand->field), $slot]);
			$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
			++$this->next_guard;
			return $slot;
		}
		if ($operand->source()->flavor === flavor::python) {
			if ($operand instanceof ast_keyed_collection_expression) return $this->python_dictionary($operand, $kind);
			if ($operand instanceof ast_tuple_expression) return $this->python_tuple($operand, $kind);
			if ($operand::class === ast_collection_expression::class) return $this->python_list($operand, $kind);
			if ($operand instanceof ast_index_expression && self::box_kind($operand->receiver->type_def()) === $kind) return $this->python_box_access($operand, null);
		}
		if (self::extracted_cast($operand)) return $this->converted_carrier_box($operand->type_def(), $operand->operand, $operand->conversion());
		if ($operand instanceof ast_cast_expression) {
			$source = $operand->operand;
			$type = $source->type_def();
			if ($operand->conversion() === value_conversion::identity && self::box_kind($type) === $kind)
				return $this->box_operand($source);
			if ($operand->conversion() === value_conversion::box_scalar) return $this->boxed_input($operand->type_def(), $source);
			if ($operand->conversion() === value_conversion::box_nullable) return $this->box_nullable($operand->type_def(), $source);
			if ($operand->conversion() === value_conversion::box_family_scalar) {
				$out = $this->empty_box($kind);
				if ($type instanceof inline_box_type_definition) {
					$this->scoped(function () use ($source, $out) {
						$box = $this->box_operand($source);
						$this->function->instructions[] = new lowered_runtime_call('boxed.cross_family', '',
							[new lowered_runtime_argument($box->type, $box)], $out);
					});
					return $out;
				}
				$recipe = $operand->type_def()->cpp_conversion_adapter($operand->conversion(), $type);
				$this->scoped(function () use ($source, $recipe, $out) {
					$box = $this->box_operand($source);
					$this->numeric_recipe($recipe, [new lowered_runtime_argument($box->type, $box)], $out);
				});
				return $out;
			}
			if ($operand->conversion() === value_conversion::export_record) return $this->box_export($operand, $kind);
			if ($operand->conversion() === value_conversion::export_list && $operand->type_def() instanceof inline_box_type_definition) {
				return $this->inline_vector_box($kind, $source, $operand->export_lists[$type->name]);
			}
			if ($operand->conversion() === value_conversion::export_list && $type instanceof vector_type_definition) {
				$out = $this->empty_box($kind);
				$recipe = $operand->type_def()->cpp_conversion_adapter($operand->conversion(), $type);
				$this->scoped(function () use ($type, $source, $recipe, $out) {
					$place = $this->vector_address($source, vector_storage_kind::of($type));
					$name = self::native_value_name($type);
					$this->numeric_recipe($recipe, [new lowered_runtime_argument($name, $place)], $out);
				});
				return $out;
			}
		}
		if ($operand::class === ast_binary_expression::class && $operand->execution_type() === $operand->type_def()
			&& !$operand->operator->lazy() && $operand->left_conversion === value_conversion::identity && $operand->right_conversion === value_conversion::identity) {
			return $this->boxed_binary($operand, $kind);
		}
		if (self::buffer_read($operand) || ($operand instanceof ast_call_expression && $operand->has_direct_signature()
			&& ($operand->implementation() instanceof ast_function_declaration || $operand->implementation() instanceof generic_call_binding
				|| ($operand->type_def() instanceof inline_box_type_definition && $operand->implementation() instanceof library_function)))) {
			$slot = $this->function->place($kind->value);
			if ($this->construct_shared_result($operand, $slot, $kind)) return $slot;
			$this->function->define(scalar_opcode::box_null, [$slot]);
			$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
			++$this->next_guard;
			$this->call($operand, $slot);
			return $slot;
		}
		if ($operand::class === ast_collection_expression::class && $operand->elements
			&& $operand->type_def() instanceof inline_box_type_definition
			&& inline_box_type_definition::supports_positional_table($operand->source()->flavor)) {
			return $this->positional_box_literal($kind, $operand);
		}
		if ($operand instanceof ast_keyed_collection_expression && $operand->entries && $operand->source()->flavor !== flavor::python) {
			return $operand->type_def() instanceof inline_box_type_definition
				? $this->inline_keyed_box_literal($kind, $operand)
				: $this->keyed_box_literal($kind, $operand);
		}
		$container = $operand instanceof ast_collection_expression
			|| ($operand instanceof ast_keyed_collection_expression && !$operand->entries && $operand->type_def() instanceof inline_box_type_definition);
		$binding = $operand instanceof ast_call_expression ? $this->runtime_binding($operand, $operand->type_def()) : null;
		if ($container || $binding !== null) {
			$slot = $this->function->place($kind->value);
			$this->function->define($container ? scalar_opcode::box_container : scalar_opcode::box_null, [$slot]);
			$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
			++$this->next_guard;
			if ($container) {
				foreach ($operand->elements ?? [] as $i => $element) {
					if (boxed_type_definition::integer_input($element->type_def())) $this->function->define(scalar_opcode::box_append, [$slot, $this->value($element)]);
					else $this->scoped(fn() => $this->append_boxed_item($slot, $kind, $operand, $i));
				}
			} else $this->function->instructions[] = $this->runtime_call($binding, $operand, $slot);
			return $slot;
		}
		if (!$operand instanceof ast_index_expression) return $this->reference($operand);
		$source = $this->box_operand($operand->receiver);
		$value = $this->function->place($kind->value);
		$key = $this->boxed_index_key($operand->index);
		$this->function->define($key instanceof scalar_place ? scalar_opcode::box_lookup : scalar_opcode::box_lookup_index, [$source, $key, $value]);
		$this->function->instructions[] = new lowered_cleanup_local($kind, $value);
		++$this->next_guard;
		return $value;
	}

	/** Read the settled vector once and retain each reached element into a fresh table. */
	private function inline_vector_box(builtin_drop $kind, ast_expression $source, structural_collection $list): scalar_place
	{
		$this->begin_flow();
		$out = $this->empty_box($kind);
		$this->scoped(function () use ($out, $source, $list) {
			$type = $source->type_def()->declaration->fields[$list->values]->type_def();
			$input = $this->function->field($this->record_source($source), $list->values);
			$this->pack_inline_vector_box($out, $input, $type);
		});
		return $out;
	}

	/** Reuse the canonical argument snapshot and box it before the temporary vector retires. */
	private function mixed_entry_arguments(ast_call_expression $site, prepared_mixed_arguments $entry): scalar_place
	{
		$this->begin_flow();
		$out = $this->empty_box(builtin_drop::mixed);
		$this->scoped(function () use ($site, $entry, $out) {
			$vector = $this->record_slot($entry->vector);
			$input = $this->snapshot_entry_arguments($site, $vector);
			$this->complete_record($entry->vector, $vector);
			$this->pack_inline_vector_box($out, $input, $entry->values);
		});
		return $out;
	}

	/** Walk the prepared shape into an empty, cleanup-armed slot.
	 * @param array<string,structural_collection> $lists */
	private function pack_inline_box(scalar_place $out, scalar_place $input, type_definition $type, array $lists): void
	{
		if ($list = $lists[$type->name] ?? null) {
			$buffer = $type->declaration->fields[$list->values]->type_def();
			$this->pack_inline_vector_box($out, $this->function->field($input, $list->values), $buffer, $lists);
			return;
		}
		if ($type instanceof vector_type_definition) {
			$this->pack_inline_vector_box($out, $input, $type, $lists);
			return;
		}
		if ($type instanceof record_type_definition) {
			$fields = $type->declaration->data_constructor->parameters;
			$this->function->define(scalar_opcode::box_container, [$out, count($fields)]);
			foreach ($fields as $field) {
				$this->scoped(function () use ($out, $input, $field, $lists) {
					$name = $field->short_name;
					$item = $this->empty_box(builtin_drop::from($out->type));
					$this->pack_inline_box($item, $this->function->field($input, $name), $field->type_def(), $lists);
					$this->function->define(scalar_opcode::box_set, [$out, $this->string_literal_slot($name), $item]);
				});
			}
			return;
		}
		$op = match ($type->scalar_kind()) {
			value_kind::string => scalar_opcode::box_string,
			value_kind::boolean => scalar_opcode::box_boolean,
			value_kind::floating => scalar_opcode::box_floating,
			value_kind::integer => scalar_opcode::box_integer,
		};
		$this->function->define($op, [$out, $op === scalar_opcode::box_string ? $input : $this->function->load($input)]);
	}

	/** Fill a fresh boxed table from the live prefix of the prepared dense vector.
	 * @param array<string,structural_collection> $lists */
	private function pack_inline_vector_box(scalar_place $out, scalar_place $input, dense_storage_type $type, array $lists = []): void
	{
		$count = $this->function->place();
		$layout = $type instanceof buffer_type_definition ? $this->buffer_layout($type->element_type) : null;
		$this->function->instructions[] = new collection_leaf('count', $input, output: $count, buffer: $layout);
		$limit = $this->function->load($count);
		$this->function->define(scalar_opcode::box_container, [$out, $limit]);
		$position = $this->function->place();
		$this->function->store($position, 0);
		$test = $this->label('box_list_next');
		$body = $this->label('box_list_item');
		$done = $this->label('box_list_done');
		$this->function->instructions[] = $test;
		$index = $this->function->load($position);
		$this->function->instructions[] = new lowered_branch('slt', $index, $limit, $body, $done);
		$this->function->instructions[] = $body;
		$this->scoped(function () use ($out, $type, $input, $index, $lists) {
			$element = $this->function->temporary_place($this->sequence_type($type));
			$this->sequence_op(sequence_action::select, $type, $input, $element, $index);
			$item = $this->empty_box(builtin_drop::from($out->type));
			$this->pack_inline_box($item, $element, $type->element_type, $lists);
			// Consecutive indices on the private table prove that each insertion is fresh.
			$this->function->define(scalar_opcode::box_set_index, [$out, $index, $item, 1]);
		});
		$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
		$this->jump($test);
		$this->function->instructions[] = $done;
	}

	/** Finish the element snapshots before constructing the fresh positional table. */
	private function positional_box_literal(builtin_drop $kind, ast_collection_expression $literal): scalar_place
	{
		$target = $literal->type_def();
		$out = $this->empty_box($kind);
		$this->scoped(function () use ($target, $out, $literal) {
			$values = [];
			foreach ($literal->elements as $i => $element) {
				$values[] = $this->boxed_input($target, $element, $literal->element_conversion($i));
			}
			$this->function->define(scalar_opcode::box_container, [$out, count($values)]);
			foreach ($values as $i => $value) {
				$this->function->define(scalar_opcode::box_set_index, [$out, $i, $value]);
			}
		});
		return $out;
	}

	/** Finish every input before validating keys and publishing the private table. */
	private function inline_keyed_box_literal(builtin_drop $kind, ast_keyed_collection_expression $literal): scalar_place
	{
		$target = $literal->type_def();
		$out = $this->empty_box($kind);
		$this->scoped(function () use ($target, $out, $literal) {
			$entries = [];
			foreach ($literal->entries as $entry) {
				// A value or later key can replace the source of a borrowed string.
				$key = $this->hash_key($entry->key);
				$entries[] = [$key, $this->boxed_input($target, $entry->value, $entry->conversion)];
			}
			$this->function->instructions[] = new lowered_inline_keyed_box($out, $entries);
		});
		return $out;
	}

	/** Read the literal key before formatting, preserving missing and stored-null as distinct states. */
	private function boxed_interpolation_entry(ast_index_expression $operand, boxed_type_definition $type): scalar_place
	{
		$out = $this->empty_box(self::box_kind($type));
		$this->scoped(function () use ($operand, $type, $out) {
			$source = $this->box_operand($operand->receiver);
			$key = $this->hash_key($operand->index);
			if ($type instanceof inline_box_type_definition) {
				$path = $this->inline_box_path($source, [$key], self::box_kind($type));
				$this->function->instructions[] = new lowered_inline_box_path_read($path, $out);
				return;
			}
			$signature = [
				new cpp_adapter_parameter($type, 'row', cpp_adapter_mode::const_reference),
				new cpp_adapter_parameter(type_string::instance(), 'key', cpp_adapter_mode::const_reference),
			];
			$normalized = $type->lower_cpp_key($operand->index, 'key');
			$lookup = new cpp_inline_adapter('boxed_interpolation_entry', $signature, $type,
				"return row.source_require($normalized);", false, headers: $type->cpp_headers());
			$this->numeric_recipe($lookup, [new lowered_runtime_argument($type->name, $source),
				new lowered_runtime_argument('string', $key)], $out);
		});
		return $out;
	}

	/** Evaluate both operands before invoking the prepared boxed operation; the RHS may replace the LHS. */
	private function boxed_binary(ast_binary_expression $expr, builtin_drop $kind): scalar_place
	{
		$out = $this->empty_box($kind);
		$this->boxed_operation($expr, $out);
		return $out;
	}

	/** Apply the prepared binary operation into its scalar or boxed destination. */
	private function boxed_operation(ast_binary_expression $expr, scalar_place $out): void
	{
		$this->scoped(function () use ($expr, $out) {
			$type = $expr->execution_type();
			if ($type instanceof inline_box_type_definition && $expr->result_kinds
				&& ($expr->type_def() === $type || $expr->operator === binary_operator::concatenate)) {
				$this->lower_boxed_arithmetic($expr, $type, $out);
				return;
			}
			if ($type instanceof inline_box_type_definition && $expr->type_def() === type_registry::integer()) {
				$this->boxed_integer_operation($expr, $type, $out);
				return;
			}
			if ($type instanceof inline_box_type_definition && $expr->type_def()->scalar_kind() === value_kind::boolean
				&& ($expr->operator->ordering() || $expr->operator === binary_operator::equal || $expr->operator === binary_operator::not_equal)) {
				$this->boxed_scalar_comparison($expr, $type, $out);
				return;
			}
			$params = $args = $names = [];
			foreach (['left', 'right'] as $name) {
				$source = $expr->$name;
				$input = $source->type_def();
				$names[] = $name;
				$mode = cpp_adapter_mode::value;
				if ($expr->source()->flavor === flavor::python && in_array($expr->operator, [binary_operator::equal, binary_operator::not_equal], true)) {
					$place = $this->boxed_input($type, $source, $name === 'left' ? $expr->left_conversion : $expr->right_conversion);
					$args[] = new lowered_runtime_argument($type->name, $place);
					$input = $type;
					$mode = cpp_adapter_mode::const_reference;
				} elseif (($kind = self::box_kind($input)) !== null) {
					$place = $name === 'left' ? $this->boxed_input($input, $source) : $this->box_operand($source);
					$args[] = new lowered_runtime_argument($kind->value, $place);
					$mode = cpp_adapter_mode::const_reference;
				} elseif ($input->scalar_kind() === value_kind::string) {
					$place = $this->materialize_string($source);
					$args[] = new lowered_runtime_argument('string', $place);
					$mode = cpp_adapter_mode::const_reference;
				} elseif ($input->scalar_kind() === value_kind::floating) $args[] = new lowered_runtime_argument('float64_bits', $this->float_operand($source));
				elseif ($input->scalar_kind() === value_kind::null && $source instanceof ast_keyword_expression) {
					$names[array_key_last($names)] = 'nullptr';
					continue;
				} elseif (boxed_type_definition::integer_input($input)) {
					$input = type_registry::integer();
					$args[] = new lowered_runtime_argument('int', $this->value($source));
				} else Scalar_Lowering::unsupported($source);
				$params[] = new cpp_adapter_parameter($input, $name, $mode);
			}
			$symbol = $type->binary_symbol($expr);
			if ($symbol !== null) {
				$params[] = new cpp_adapter_parameter(type_registry::integer(), 'flags', cpp_adapter_mode::value);
				$body = $type->binary_call($expr, $symbol, $names[0], $names[1], 'flags');
			} else $body = $type->lower_prepared_binary($expr, ...$names);
			$recipe = new cpp_inline_adapter('boxed_' . $expr->operator->name, $params, $expr->type_def(), "return $body;", false,
				headers: [...$type->cpp_headers(), ...$type->binary_headers($expr->operator)]);
			$this->function->instructions[] = new lowered_runtime_call($symbol ? 'scpp_' . $symbol : $recipe->pattern,
				$recipe->headers[0], $args, $out, $symbol ? native_access::output_slot : native_access::function_call,
				new lowered_native_adapter($recipe), policy_argument: $symbol ? (string)$type->binary_flags($expr) : null);
		});
	}

	/** Stage each operand in lexical order. Plain text does not need a boxed allocation. */
	private function lower_boxed_arithmetic(ast_binary_expression $expr, inline_box_type_definition $type, scalar_place $out): void
	{
		$kinds = $expr->result_kinds;
		$plan = new inline_box_calculation_plan($expr->operator,
			(bool)($kinds & value_kind::integer->value), (bool)($kinds & value_kind::floating->value), (bool)($kinds & value_kind::string->value));
		$left = $expr->left->type_def()->scalar_kind() === value_kind::string
			? $this->materialize_string($expr->left, value_conversion::identity) : $this->boxed_input($type, $expr->left);
		$right = $expr->right->type_def()->scalar_kind() === value_kind::string ? $this->string_operand($expr->right)
			: ($expr->right->type_def() === $type ? $this->box_operand($expr->right) : $this->boxed_input($type, $expr->right));
		$text = $plan->text ? $this->string_literal_slot('') : null;
		$this->function->instructions[] = new lowered_inline_box_calculation($plan, $left, $right, $out, $text, preserve_kind: false);
		if ($expr->type_def()->scalar_kind() === value_kind::string) {
			$this->function->instructions[] = new lowered_string_init($out, '');
			$this->store_string($out, $text, owned: true);
		}
	}

	/** Keep both reached values until dispatch, using ordinary scalar storage for an unboxed peer. */
	private function boxed_scalar_comparison(ast_binary_expression $expr, inline_box_type_definition $type, scalar_place $out): void
	{
		$arguments = [];
		foreach ([$expr->left, $expr->right] as $i => $source) {
			$input = $source->type_def();
			$arguments[] = match (true) {
				$input === $type => new lowered_runtime_argument($type->name,
					$i === 0 ? $this->boxed_input($type, $source) : $this->box_operand($source)),
				$input->scalar_kind() === value_kind::string => new lowered_runtime_argument('string',
					$this->materialize_string($source, value_conversion::identity)),
				$input->scalar_kind() === value_kind::floating => new lowered_runtime_argument('float64', $this->float_operand($source)),
				boxed_type_definition::integer_input($input) => new lowered_runtime_argument('int64', $this->value($source)),
				default => Scalar_Lowering::unsupported($source),
			};
		}
		$this->function->instructions[] = new lowered_runtime_call('boxed.compare', '', $arguments, $out,
			box_plan: new lowered_box_plan(comparison: new lowered_box_comparison($expr->operator)));
	}

	/** Capture both operands before guarding their original tags. */
	private function boxed_integer_operation(ast_binary_expression $expr, inline_box_type_definition $type, scalar_place $out): void
	{
		$left = $expr->left->type_def() === $type ? $this->boxed_input($type, $expr->left) : $this->value($expr->left);
		$right = $expr->right->type_def() === $type ? $this->box_operand($expr->right) : $this->value($expr->right);
		$word = type_registry::integer();
		if ($left instanceof scalar_place) $left = $this->boxed_integer_payload($left, false);
		if ($right instanceof scalar_place) $right = $this->boxed_integer_payload($right, false);
		$this->function->store($out, $this->calculated_word($expr, $word, $word, $word, $left, $right));
	}

	/** Load an integer payload without coercing other stored kinds. */
	private function boxed_integer_payload(scalar_place $box, bool $complement): string
	{
		$out = $this->function->place();
		$step = $complement
			? new lowered_runtime_call('boxed.require-integer', '', [new lowered_runtime_argument($box->type, $box)], $out)
			: $this->checked_box_extraction($out, $box, value_kind::integer, value_conversion::unbox_assignment);
		$this->function->instructions[] = $step;
		return $this->function->load($out);
	}

	/** Check the boxed kind before computing the integer complement. */
	private function boxed_complement(ast_expression $operand): string
	{
		$type = $operand->type_def();
		$out = $this->function->place();
		$this->scoped(function () use ($operand, $type, $out) {
			$input = $this->box_operand($operand);
			if ($type instanceof inline_box_type_definition && inline_box_type_definition::has_private_packed_history()) {
				$this->function->store($out, $this->function->define(scalar_opcode::bit_xor, [$this->boxed_integer_payload($input, true), -1]));
				return;
			}
			$recipe = new cpp_inline_adapter('boxed_complement', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)],
				type_int64::instance(), 'return ~input.get_integer();', false, headers: $type->cpp_headers());
			$this->numeric_recipe($recipe, [new lowered_runtime_argument($input->type, $input)], $out);
		});
		return $this->function->load($out);
	}

	/** Use the exact destination and context selected by preparation, including range checks. */
	private function unbox_word(scalar_place $destination, type_definition $target, type_definition $type, scalar_place $box, int $conversion): void
	{
		if ($type instanceof inline_box_type_definition && inline_box_type_definition::has_private_packed_history()) {
			$narrow = Lowered_Declarations::subword_integer($target);
			$normalized = $narrow ? $this->function->place() : $destination;
			$this->function->instructions[] = $this->checked_box_extraction($normalized, $box, $target->scalar_kind(), $conversion);
			if ($narrow) {
				$word = $this->integer_instruction(scalar_opcode::checked_integer, $target, $this->function->load($normalized));
				$this->function->store($destination, $word);
			}
			return;
		}
		$expression = $target->lower_cpp_conversion($conversion, 'input', source_type: $type);
		$recipe = new cpp_inline_adapter('unbox_word', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)],
			$target, "return $expression;", false, variant: (string)$conversion);
		$this->numeric_recipe($recipe, [new lowered_runtime_argument($type->name, $box)], $destination, $target->scalar_kind() === value_kind::floating);
	}

	/** A boxed null gives an absent nullable argument without extracting a scalar. */
	private function boxed_nullable_word_argument(ast_expression $operand, inline_box_type_definition $type, type_definition $payload_type, string $layout): scalar_place
	{
		$box = $this->box_operand($operand);
		$this->carrier_layout($layout);
		$out = $this->function->place($layout);
		$present = $this->function->field($out, 'present');
		$payload = $this->function->field($out, 'payload');
		$this->function->store($present, 0);
		$this->function->store($payload, 0);
		$this->begin_flow();
		$value = $this->label('boxed_word_present');
		$done = $this->label('boxed_word_ready');
		$this->function->instructions[] = new lowered_branch('ne', $this->boxed_present($type, $box), 0, $value, $done);
		$this->function->instructions[] = $value;
		$this->unbox_word($payload, $payload_type, $type, $box, value_conversion::unbox_typed);
		$this->function->store($present, 1);
		$this->jump($done);
		$this->function->instructions[] = $done;
		return $out;
	}

	/** Preserve boxed null at a nullable text parameter and transfer an acquired string on success. */
	private function boxed_nullable_text_argument(ast_expression $operand, inline_box_type_definition $type): scalar_place
	{
		$box = $this->box_operand($operand);
		$out = $this->native_value_slot('nullable_string');
		$this->begin_flow();
		$value = $this->label('boxed_text_present');
		$done = $this->label('boxed_text_ready');
		$this->function->instructions[] = new lowered_branch('ne', $this->boxed_present($type, $box), 0, $value, $done);
		$this->function->instructions[] = $value;
		$this->scoped(function () use ($out, $box) {
			$text = $this->function->place('string');
			$this->function->instructions[] = $this->checked_box_extraction($text, $box, value_kind::string, value_conversion::unbox_typed);
			$this->guard_native_slot($text);
			$this->function->define(scalar_opcode::nullable_take, [$out, $text]);
		});
		$this->jump($done);
		$this->function->instructions[] = $done;
		return $out;
	}

	/** Lower a checked boxed extraction using its prepared conversion context. */
	private function checked_box_extraction(scalar_place $out, scalar_place $source, value_kind $target, int $conversion): lowered_runtime_call
	{
		$context = match ($conversion) {
			value_conversion::unbox_typed => conversion_context::typed_destination,
			value_conversion::unbox_assignment => conversion_context::assignment,
			value_conversion::unbox_explicit => conversion_context::explicit_cast,
		};
		return new lowered_runtime_call('boxed.extract', '', [new lowered_runtime_argument($source->type, $source)], $out,
			box_plan: new lowered_box_plan(kind: $target, extraction: $context));
	}

	/** Extract an integer from the selected boxed operand. */
	private function box_to_integer(ast_expression $operand): string
	{
		if (!$operand instanceof ast_index_expression || $operand->collection_call
			|| !$operand->receiver instanceof ast_name_expression || $operand->source()->flavor === flavor::python) {
			if ($operand instanceof ast_name_expression) return $this->function->define(scalar_opcode::box_extract, [$this->reference($operand)]);
			$result = $this->function->place();
			$this->scoped(fn() => $this->function->store($result, $this->function->define(scalar_opcode::box_extract, [$this->box_operand($operand)])));
			return $this->function->load($result);
		}
		if ($operand->index->type_def()->signed_word_scalar()) return $this->function->define(scalar_opcode::box_read_index, [$this->reference($operand->receiver), $this->value($operand->index)]);
		if ($operand->index->type_def()->scalar_kind() !== value_kind::string) Scalar_Lowering::unsupported($operand);
		$result = $this->function->place();
		$this->scoped(fn() => $this->function->store($result, $this->function->define(scalar_opcode::box_read, [$this->reference($operand->receiver), $this->boxed_index_key($operand->index)])));
		return $this->function->load($result);
	}
}
