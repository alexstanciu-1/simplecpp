<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/generator_words.php';
require_once __DIR__ . '/generator_control.php';

/** The caller owns the resume position, initialized locals and the by-value capture. */
final readonly class lowered_cursor_contract
{
	public ?generator_record_collection $record_collection;

	/** @param string[] $capture_types */
	public function __construct(public string $name, public ?string $capture_type, public ?string $key_type, public string $value_type = 'i64', public array $capture_types = [], ?generator_record_collection $record_collection = null)
	{
		$this->record_collection = $record_collection;
	}

	public function owns_capture_and_words(): bool
	{
		return $this->capture_type === 'shared' && count($this->capture_types) > 1;
	}
}

/** A shared result gives the consumer a strong reference to the suspended capture. */
final readonly class generator_owner_value
{
	public function __construct(public ?generator_owner_slot $slot, public bool $require)
	{
	}

	public function name(): string
	{
		return $this->slot === null ? 'capture' : 'owner.' . $this->slot->index;
	}
}

/** A factory result is consumed after acquiring the weak reference. */
final readonly class generator_weak_value
{
	public function __construct(public generator_owner_value|scalar_signature $source)
	{
	}
}

/** Address an owning handle retained across suspension. */
final readonly class generator_owner_slot
{
	public function __construct(public int $index)
	{
	}
}

/** Replace an owning frame slot from the resolved source. */
final readonly class generator_owner_write
{
	public function __construct(public generator_owner_slot $target, public generator_owner_value|scalar_signature $source, public int $live)
	{
	}
}

/** Publish the resolved key before the corresponding value. */
final readonly class generator_key
{
	public int|string|generator_vector_step|generator_word|generator_box_key $value;

	public function __construct(int|string|generator_vector_step|generator_word|generator_box_key $value, public readonly bool $format_integer = false)
	{
		$this->value = $value;
	}
}

/** A collection loop ends its advance state at a resolved exhausted destination. */
final class generator_advance
{
	public int $exhausted;

	public function __construct(public readonly ?generator_iteration_pin $field_loop = null, public readonly ?scalar_signature $method = null, public readonly bool $keyed = false)
	{
	}
}

/** Load this field from the retained capture when the cursor resumes. */
final readonly class generator_capture_field
{
	public function __construct(public lowered_layout $layout, public string $field)
	{
	}
}

/** An iteration retains its selected source through suspension and releases it on scope exit. */
abstract readonly class generator_iteration_pin
{
	public function __construct(public int $live, public int $parent)
	{
	}
}

require_once __DIR__ . '/generator_records.php';

/** A loop owns its current copied record until the loop exits. */
final readonly class generator_record_range extends generator_iteration_pin
{
	public generator_record_collection $collection;
	public ?lowered_layout $receiver;
	public ?string $field;
	public ?generator_record_local $destination;

	/** Use a captured collection or a field of the owner selected when iteration begins. */
	public function __construct(generator_record_collection $collection, int $live, int $parent, ?lowered_layout $receiver, ?string $field, ?generator_record_local $destination)
	{
		parent::__construct($live, $parent);
		$this->collection = $collection;
		$this->receiver = $receiver;
		$this->field = $field;
		$this->destination = $destination;
	}
}

/** Re-address the vector through the owner selected on entry to this traversal. */
final readonly class generator_vector_field
{
	public function __construct(public lowered_layout $layout, public string $field, public generator_owner_slot $owner)
	{
	}
}

/** Keep a temporary collection alive through generator traversal. */
final readonly class generator_collection_temporary extends generator_iteration_pin
{
	public function __construct(public scalar_signature $factory, public ?generator_word_slot $item, int $live, int $parent)
	{
		parent::__construct($live, $parent);
	}
}

/** Select the boxed key for the current yield. */
final readonly class generator_box_key
{
	public function __construct(public string $kind, public bool $temporary)
	{
	}
}

/** Replace the captured handle with the factory result. */
final readonly class generator_capture_replace
{
	public function __construct(public scalar_signature $factory)
	{
	}
}

/** Hold a record during traversal across yield points. */
final readonly class generator_record_temporary extends generator_iteration_pin
{
	public function __construct(public scalar_signature $factory, int $live, int $parent)
	{
		parent::__construct($live, $parent);
	}
}

/** End the pinned field traversal at its cleanup boundary. */
final readonly class generator_field_end
{
	public function __construct(public generator_iteration_pin $loop)
	{
	}
}

/** Absent literal bytes select the captured string. */
final readonly class generator_string_value
{
	public function __construct(public ?string $bytes, public ?generator_text_slot $slot = null)
	{
	}
}

/** Publish the successful advance into the loop's existing scalar destination. */
final readonly class generator_iteration_write
{
	public function __construct(public generator_word_slot $slot)
	{
	}
}

/** A string object in the producer's private local storage. */
final readonly class generator_text_slot
{
	public function __construct(public int $index)
	{
	}
}

/** Assign a string value to its suspended local slot. */
final readonly class generator_text_write
{
	public function __construct(public generator_text_slot $target, public generator_string_value $value, public ?int $activate)
	{
	}
}

/** Operations on the generator's scalar or owner capture. */
enum generator_scalar_step {
	case capture;
	case clear_owner;
}

/** Operations on the pinned collection and its traversal position. */
enum generator_vector_step
{
	case start;
	case yield_current;
	case current_key;
	case temporary_hash_key;
	case clear_capture;
}

/** Release the iteration scope before jumping back to its advance state. */
final readonly class generator_backedge
{
	/** @param lowered_destructor[] $drops */
	public function __construct(public int $target, public array $drops, public int $live)
	{
	}
}

/** Each yield ends a state. Completion closes the frame. */
final class lowered_generator
{
	use Generator_Records;
	use Generator_Words, Generator_Control;

	/** PROPERTIES */
	/** @var list<list<lowered_output|lowered_destructor|generator_advance|generator_backedge|generator_vector_step|generator_key|int>> */
	public array $states = [];
	/** @var array<string,lowered_layout> Concrete layouts read while resuming. */
	public array $layouts = [];
	/** @var list<lowered_destructor|generator_iteration_pin|generator_text_slot|generator_owner_slot> Frame cleanup actions in activation order. */
	public array $locals = [];
	/** @var int[] Parent cleanup chain for each activated local, zero means only the capture is live. */
	public array $parents = [];
	/** @var array<int,generator_text_slot> Local declaration identity is resolved only during lowering. */
	private array $text_slots = [];
	/** @var array<int,generator_owner_slot> */
	private array $owner_slots = [];
	/** Available only while lowering a body. Emitted cursor states retain only the callable signature. */
	private \Closure $factory;
	/** Bound only while resolving a suspended keyed iterator body. */
	private bool $temporary_box = false;
	private ?ast_local_binding $boxed_element = null;
	private ?ast_local_binding $iteration_key = null;
	private ?ast_local_binding $temporary_hash_key = null;
	private ?ast_local_binding $record_element = null;
	private ?lowered_layout $record_element_layout = null;

	/** CONSTRUCTOR */
	public function __construct(public readonly lowered_cursor_contract $contract)
	{
	}

	/** METHODS */
	/** Split the prepared producer at value publications and record each activated local. */
	public function lower(ast_function_declaration $fn, Lowered_Declarations $declarations, \Closure $factory): void
	{
		$fn->body()->require_prepared();
		$state = [];
		$owned = $this->contract->owns_capture_and_words();
		if (count($this->contract->capture_types) > 1) foreach ($fn->parameters as $i => $parameter) {
			if (!$owned || $i !== 0) $this->parameter_words[spl_object_id($parameter)] = new generator_word_slot($owned ? $i - 1 : $i, true, $owned);
		}
		$this->factory = $factory;
		try {
			$this->steps($fn->body()->statements, $fn->parameters[0] ?? null, null, $declarations, $state, 0);
		} finally {
			unset($this->factory);
		}
		$this->states[] = $state;
	}

	public function owner_count(): int
	{
		return count($this->owner_slots);
	}

	private function owner_value(ast_expression $e, int $conversion, ?ast_parameter_declaration $capture): generator_owner_value
	{
		if (!$e instanceof ast_name_expression || !$e->type_def() instanceof shared_record_type_definition
			|| ($binding = $e->local_binding()) === null
			|| !in_array($conversion, [value_conversion::identity, value_conversion::owner_view, value_conversion::require_owner_view, value_conversion::require_owner], true)) Scalar_Lowering::unsupported($e);
		$slot = $binding === $capture ? null : ($this->owner_slots[spl_object_id($binding)] ?? Scalar_Lowering::unsupported($e));
		return new generator_owner_value($slot, in_array($conversion, [value_conversion::require_owner_view, value_conversion::require_owner], true));
	}

	public function text_count(): int
	{
		return count($this->text_slots);
	}

	/** Resolve a string yield or assignment from a literal, capture or frame slot. */
	private function text_value(ast_expression $e, ?ast_parameter_declaration $capture): generator_string_value
	{
		if ($e instanceof ast_string_expression) return new generator_string_value($e->bytes());
		if ($e instanceof ast_name_expression && ($local = $e->local_binding()) !== null) {
			if ($this->contract->capture_type === 'string' && $local === $capture) return new generator_string_value(null);
			if (isset($this->text_slots[spl_object_id($local)])) return new generator_string_value(null, $this->text_slots[spl_object_id($local)]);
		}
		Scalar_Lowering::unsupported($e);
	}

	/**
	 * Give each traversal its own position, limit, key and current item.
	 * @param array<int,object|int> $state
	 */
	private function word_vector_loop(ast_foreach_statement $s, ast_parameter_declaration $capture, Lowered_Declarations $declarations,
		array &$state, int $live, ?generator_vector_field $field = null): void
	{
		$position = $this->temporary_word();
		$limit = $this->temporary_word();
		$item = $this->word_slots[spl_object_id($s->value)] = new generator_word_slot($this->word_count());
		$state[] = new generator_word_write($position, 0);
		$size = new generator_vector_read(field: $field);
		$state[] = new generator_word_write($limit, $size);
		$test = new generator_target($live);
		$test->state = count($this->states) + 1;
		$this->goto_state($state, $test, $live);
		$check = new generator_target($live);
		$check->state = $test->state + 1;
		$body = new generator_target($live);
		$body->state = $check->state + 1;
		$end = new generator_target($live);
		$this->end_state($state, new generator_test($position, 'slt', $limit, $check, $end));
		$this->end_state($state, new generator_test($position, 'slt', $size, $body, $end));
		$state[] = new generator_word_write($item, new generator_vector_read($position, $field));
		if ($s->destination !== $s->value) {
			$state[] = new generator_word_write($this->word_binding($s->destination, $capture, $s), $item);
		}
		if ($s->key !== null) {
			$key = $this->word_slots[spl_object_id($s->key)] = new generator_word_slot($this->word_count());
			$state[] = new generator_word_write($key, $position);
		}
		$state[] = new generator_word_write($position, new generator_word_binary(scalar_opcode::add, $position, 1));
		$id = spl_object_id($s);
		$this->loop_targets[$id] = [$end, $test];
		$inner = $this->steps($s->body->statements, $capture, $s->value, $declarations, $state, $live);
		$this->goto_state($state, $test, $inner);
		$end->state = count($this->states);
		unset($this->loop_targets[$id]);
	}

	/** Pin this receiver until its traversal exits, including transfers to an enclosing loop. */
	private function field_vector_loop(ast_foreach_statement $s, ast_field_expression $source, ast_parameter_declaration $capture,
		Lowered_Declarations $declarations, array &$state, int $parent): void
	{
		$layout = $declarations->collect_layout($capture->type_def()->payload, $this->layouts);
		if (($layout->fields[$source->field] ?? null) !== 'vector') Scalar_Lowering::unsupported($source);
		$owner = $this->owner_slots[spl_object_id($s)] = new generator_owner_slot($this->owner_count());
		$this->parents[] = $parent;
		$this->locals[] = $owner;
		$live = count($this->locals);
		$state[] = new generator_owner_write($owner, new generator_owner_value(null, true), $live);
		$this->word_vector_loop($s, $capture, $declarations, $state, $live, new generator_vector_field($layout, $source->field, $owner));
		$after = new generator_target($parent);
		$this->goto_state($state, $after, $live);
		$after->state = count($this->states);
	}

	/**
	 * Partition the prepared statements at transfers and suspension points.
	 * @param ast_statement[] $statements
	 * @param array<int,object|int> $state
	 */
	private function steps(array $statements, ?ast_parameter_declaration $capture, ?ast_local_binding $element,
		Lowered_Declarations $declarations, array &$state, int $live): int
	{
		foreach ($statements as $s) {
			if ($s instanceof ast_destructure_source && $s->borrow && $this->contract->capture_type === 'vector'
				&& $s->initializer instanceof ast_name_expression && $s->initializer->local_binding() === $capture) {
				$this->destructure_vectors[spl_object_id($s)] = true;
			} elseif (($write = $this->word_statement($s, $capture)) !== null) {
				$state[] = $write;
			} elseif ($s instanceof ast_block_statement) {
				$inner = $this->steps($s->body->statements, $capture, $element, $declarations, $state, $live);
				if ($live !== $inner) {
					$after = new generator_target($live);
					$this->goto_state($state, $after, $inner);
					$after->state = count($this->states);
				}
			} elseif ($s::class === ast_local_declaration::class && $s->type_def() instanceof shared_record_type_definition && ($s->initializer instanceof ast_name_expression || $s->initializer instanceof ast_new_expression)) {
				$init = $s->initializer;
				if ($init instanceof ast_new_expression && ($init->arguments || !$init->type_def() instanceof shared_record_type_definition
					|| !in_array($s->initialization(), [value_conversion::identity, value_conversion::owner_view, value_conversion::require_owner_view, value_conversion::require_owner], true))) Scalar_Lowering::unsupported($s);
				$value = $init instanceof ast_new_expression ? ($this->factory)($init) : $this->owner_value($init, $s->initialization(), $capture);
				$slot = $this->owner_slots[spl_object_id($s)] = new generator_owner_slot($this->owner_count());
				$this->parents[] = $live;
				$this->locals[] = $slot;
				$live = count($this->locals);
				$state[] = new generator_owner_write($slot, $value, $live);
			} elseif ($s::class === ast_local_declaration::class && $s->type_def() === type_string::instance() && $s->initialization() === value_conversion::identity) {
				$value = $this->text_value($s->initializer, $capture);
				$slot = $this->text_slots[spl_object_id($s)] = new generator_text_slot($this->text_count());
				$this->parents[] = $live;
				$this->locals[] = $slot;
				$live = count($this->locals);
				$state[] = new generator_text_write($slot, $value, $live);
			} elseif ($s::class === ast_assignment_statement::class && isset($this->text_slots[spl_object_id($s->local_def())])
				&& $s->operator === null && $s->conversion() === value_conversion::identity) {
				$state[] = new generator_text_write($this->text_slots[spl_object_id($s->local_def())], $this->text_value($s->value, $capture), null);
			} elseif ($s::class === ast_assignment_statement::class && $capture !== null && $s->local_def() === $capture
				&& in_array($this->contract->capture_type, ['mixed', 'dynamic'], true) && $s->operator === null
				&& $s->conversion() === value_conversion::identity && $s->value instanceof ast_call_expression
				&& $s->value->has_direct_signature() && ($factory = $s->value->implementation()) instanceof ast_function_declaration
				&& !$factory->parameters && !$factory->has_receiver() && !$factory->returns_reference && !$factory->is_async) {
				$state[] = new generator_capture_replace(Scalar_Lowering::signature($factory));
			} elseif ($s instanceof ast_if_statement) {
				$this->branch_states($s, $capture, $element, $declarations, $state, $live);
			} elseif ($s instanceof ast_for_statement || $s instanceof ast_while_statement || $s instanceof ast_do_while_statement) {
				$this->loop_states($s, $capture, $element, $declarations, $state, $live);
			} elseif ($s instanceof ast_loop_transfer) {
				$targets = $this->loop_targets[spl_object_id($s->target)] ?? Scalar_Lowering::unsupported($s);
				$this->goto_state($state, $targets[(int)($s instanceof ast_continue_statement)], $live);
				break;
			} elseif ($s instanceof ast_call_statement && in_array($this->contract->capture_type, ['vector', 'hash'], true)
				&& $s->value->receiver instanceof ast_name_expression && $s->value->receiver->local_binding() === $capture
				&& $s->value->name === 'clear' && !$s->value->arguments && $s->value->member_separator !== token_kind::scope) {
				$state[] = generator_vector_step::clear_capture;
			} elseif ($s instanceof ast_call_statement && in_array($s->value->type_def(), [type_void::instance(), type_int64::instance(), type_bool::instance()], true)) {
				$state[] = new generator_call_statement($this->word_call($s->value, $capture));
			} elseif ($s instanceof ast_echo_statement) {
				foreach ($s->values as $v) {
					if (!$v instanceof ast_string_expression) Scalar_Lowering::unsupported($v);
					$state[] = new lowered_output($v->bytes());
				}
			} elseif ($s instanceof ast_local_declaration && $s->type_def() instanceof record_type_definition && $s->initializer instanceof ast_struct_default) {
				if (($local = $this->record_local($s, $capture, $declarations, $live)) !== null) {
					$this->parents[] = $live;
					$this->locals[] = $state[] = $local;
					$live = $local->live;
					continue;
				}
				$drop = $declarations->destructors[$s->type_def()->name] ?? Scalar_Lowering::unsupported($s);
				if ($drop->has_fields) Scalar_Lowering::unsupported($s);
				$this->parents[] = $live;
				$this->locals[] = $state[] = $drop;
				$live = count($this->locals);
			} elseif ($s instanceof ast_foreach_statement && $s->source_value instanceof ast_name_expression && $capture !== null
				&& $s->source_value->local_binding() === $capture && $this->contract->capture_type === 'vector'
				&& $s->value::class === ast_produced_binding::class && $s->destination === $s->value
				&& !$s->keys_only && $s->conversion === value_conversion::identity) {
				$this->word_vector_loop($s, $capture, $declarations, $state, $live);
			} elseif ($s instanceof ast_foreach_statement && $this->contract->capture_type === 'shared' && $capture !== null
				&& ($src = $s->source_value) instanceof ast_field_expression && $src->type_def() === type_vector_int64::instance()
				&& $src->receiver instanceof ast_name_expression && $src->receiver->local_binding() === $capture
				&& $s->value::class === ast_produced_binding::class && !$s->keys_only && $s->conversion === value_conversion::identity) {
				$this->field_vector_loop($s, $src, $capture, $declarations, $state, $live);
			} elseif ($s instanceof ast_foreach_statement && $element === null
				&& $s->value::class === ast_produced_binding::class
				&& ($s->conversion === value_conversion::identity || ($s->conversion === value_conversion::unbox_assignment
					&& $s->destination->type_def() === type_int64::instance() && Scalar_Function_Lowering::box_kind($s->source_value->type_def()) !== null))) {
				$src = $s->source_value;
				$field = null;
				$method = null;
				$record = $src->type_def();
				if (($field = $this->record_range($s, $capture, $declarations, $live)) !== null) {
					$this->parents[] = $live;
					$this->locals[] = $state[] = $field;
				} elseif ($this->contract->capture_type === 'record' && $record instanceof record_type_definition
					&& ($next = $record->iteration()?->iteration_method()) !== null && !$next->has_virtual_dispatch()
					&& $record->iteration()->iteration_value_type() === type_int64::instance()
					&& in_array($record->iteration()->iteration_key_type(), [null, type_int64::instance()], true)) {
					$this->layouts += $declarations->required_layouts['r_' . Lowered_Declarations::symbol($record->name)];
					$method = Scalar_Lowering::signature($next);
					if ($src instanceof ast_call_expression && $src->has_direct_signature() && ($factory = $src->implementation()) instanceof ast_function_declaration
						&& !$factory->parameters && !$factory->has_receiver() && !$factory->returns_reference && !$factory->is_async) {
						$layout = $declarations->collect_layout($record, $this->layouts);
						if (!$layout->scalar_fields_only($this->layouts) || $record->declaration->method('__destruct') !== null) Scalar_Lowering::unsupported($src);
						$field = new generator_record_temporary(Scalar_Lowering::signature($factory), count($this->locals) + 1, $live);
						$this->parents[] = $live;
						$this->locals[] = $state[] = $field;
					} elseif (!$src instanceof ast_name_expression || $src->local_binding() !== $capture) Scalar_Lowering::unsupported($src);
				} elseif (in_array($this->contract->capture_type, ['mixed', 'dynamic', 'hash'], true) && !$s->keys_only && $src instanceof ast_name_expression && $src->local_binding() === $capture) {
					$state[] = generator_vector_step::start;
				} elseif ((($record === type_vector_int64::instance() && $s->key === null && !$s->keys_only) || (Scalar_Function_Lowering::box_kind($record) !== null && !$s->keys_only) || Scalar_Function_Lowering::native_integer_hash($record) === builtin_drop::hash_string) && $src instanceof ast_call_expression && $src->has_direct_signature()
					&& ($factory = $src->implementation()) instanceof ast_function_declaration && !$factory->parameters
					&& !$factory->has_receiver() && !$factory->returns_reference && !$factory->is_async) {
					$item = Scalar_Function_Lowering::box_kind($record) !== null ? null : $this->word_slots[spl_object_id($s->value)] = new generator_word_slot($this->word_count());
					$field = new generator_collection_temporary(Scalar_Lowering::signature($factory), $item, count($this->locals) + 1, $live);
					$this->parents[] = $live;
					$this->locals[] = $state[] = $field;
				} elseif ($s->key !== null || $s->keys_only) Scalar_Lowering::unsupported($s);
				elseif ($this->contract->capture_type === 'vector' && $src instanceof ast_name_expression && $src->local_binding() === $capture) {
					$state[] = generator_vector_step::start;
				} else Scalar_Lowering::unsupported($s);
				if ($method !== null && $field === null) {
					$enter = new generator_target($live);
					$enter->state = count($this->states) + 1;
					$state[] = new generator_jump($enter, []);
				}
				$this->states[] = $state;
				$advance = new generator_advance($field, $method, $s->key !== null || $s->keys_only);
				$target = count($this->states);
				$this->states[] = [$advance];
				$state = [];
				$loop_live = $field?->live ?? $live;
				$again = new generator_target($loop_live);
				$again->state = $target;
				$end = new generator_target($loop_live);
				$this->loop_targets[spl_object_id($s)] = [$end, $again];
				if ($s->destination !== $s->value && !$field instanceof generator_record_range) {
					$slot = $this->word_binding($s->destination, $capture, $s);
					if ($s->conversion === value_conversion::unbox_assignment) $state[] = new generator_word_write($slot, new generator_box_integer($record->name, true, $field !== null));
					else $state[] = $field instanceof generator_collection_temporary ? new generator_word_write($slot, $field->item) : new generator_iteration_write($slot);
				}
				$this->temporary_box = $field instanceof generator_collection_temporary;
				$this->boxed_element = Scalar_Function_Lowering::box_kind($record) !== null ? $s->value : null;
				$this->iteration_key = $s->key;
				if ($field instanceof generator_collection_temporary && $field->factory->output === 'hash_string') $this->temporary_hash_key = $s->keys_only ? $s->value : $s->key;
				$inner = $this->steps($s->body->statements, $capture, $s->value, $declarations, $state, $loop_live);
				$this->temporary_box = false;
				$this->boxed_element = $this->iteration_key = $this->temporary_hash_key = null;
				if ($field instanceof generator_record_range) $this->record_element = $this->record_element_layout = null;
				$state[] = new generator_backedge($target, $this->drops_to($loop_live, $inner), $loop_live);
				$this->states[] = $state;
				$end->state = $advance->exhausted = count($this->states);
				unset($this->loop_targets[spl_object_id($s)]);
				$state = $field === null ? [] : [new generator_field_end($field)];
			} elseif ($s::class === ast_assignment_statement::class && $this->contract->capture_type === 'shared'
				&& $s->local_def() === $capture && $s->operator === null && $s->value instanceof ast_keyword_expression && $s->value->word === 'null') {
				$state[] = generator_scalar_step::clear_owner;
			} elseif ($s instanceof ast_yield_statement) {
				if ($s->conversion !== value_conversion::identity
					&& !($this->contract->value_type === 'u8' && in_array($s->conversion, [value_conversion::integer_checked, value_conversion::integer_proven], true))
					&& ($this->contract->value_type !== 'shared'
					|| !in_array($s->conversion, [value_conversion::owner_view, value_conversion::require_owner_view, value_conversion::require_owner], true))) Scalar_Lowering::unsupported($s);
				if ($s->key !== null && $s->key_conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
				$key_operand = $s->key;
				if ($key_operand instanceof ast_cast_expression && $key_operand->conversion() === value_conversion::identity && $key_operand->type_def() === $key_operand->operand->type_def()) $key_operand = $key_operand->operand;
				if ($s->key instanceof ast_string_expression) $state[] = new generator_key($s->key->bytes());
				elseif ($s->key instanceof ast_integer_expression) $state[] = new generator_key($s->key->integer());
				elseif ($key_operand instanceof ast_cast_expression && $key_operand->conversion() === value_conversion::format_int64
					&& $this->contract->key_type === 'string') $state[] = new generator_key($this->word_expression($key_operand->operand, $capture), true);
				elseif ($this->boxed_element !== null && $key_operand instanceof ast_cast_expression && $key_operand->conversion() === value_conversion::unbox_explicit
					&& $key_operand->type_def() === type_string::instance() && $key_operand->operand instanceof ast_name_expression
					&& $this->iteration_key !== null && $key_operand->operand->local_binding() === $this->iteration_key) $state[] = new generator_key(new generator_box_key($this->boxed_element->type_def()->name, $this->temporary_box));
				elseif ($this->temporary_hash_key !== null && $key_operand instanceof ast_name_expression && $key_operand->local_binding() === $this->temporary_hash_key) $state[] = new generator_key(generator_vector_step::temporary_hash_key);
				elseif ($this->iteration_key !== null && $key_operand instanceof ast_name_expression && $key_operand->local_binding() === $this->iteration_key) $state[] = new generator_key(generator_vector_step::current_key);
				elseif ($element !== null && $s->key instanceof ast_name_expression && $s->key->local_binding() === $element) $state[] = new generator_key($this->word_slots[spl_object_id($element)] ?? generator_vector_step::yield_current);
				elseif ($s->key !== null && $this->contract->key_type === 'i64') $state[] = new generator_key($this->word_expression($s->key, $capture));
				elseif ($s->key !== null || $this->contract->key_type !== null) Scalar_Lowering::unsupported($s);
				$value = $s->value;
				while ($value instanceof ast_cast_expression && $value->conversion() === value_conversion::identity
					&& $value->type_def() === $value->operand->type_def()) $value = $value->operand;
				if ($this->contract->value_type === 'shared') {
					$state[] = $this->owner_value($value, $s->conversion, $capture);
				} elseif ($this->contract->value_type === 'weak') {
					if (!$value instanceof ast_ownership_expression || $value->operation !== 'weak') Scalar_Lowering::unsupported($value);
					$operand = $value->operand;
					if ($operand instanceof ast_new_expression && ($operand->arguments || !$operand->type_def() instanceof shared_record_type_definition)) Scalar_Lowering::unsupported($operand);
					$state[] = new generator_weak_value($operand instanceof ast_new_expression ? ($this->factory)($operand) : $this->owner_value($operand, value_conversion::identity, $capture));
				} elseif ($this->contract->value_type === 'string') {
					$state[] = $this->temporary_hash_key !== null && $value instanceof ast_name_expression && $value->local_binding() === $this->temporary_hash_key
						? generator_vector_step::temporary_hash_key : $this->text_value($value, $capture);
				} elseif ($value instanceof ast_integer_expression) $state[] = $value->integer();
				elseif (count($this->contract->capture_types) === 1 && $this->contract->capture_type === 'i64' && $value instanceof ast_name_expression && $value->local_binding() === $capture) $state[] = generator_scalar_step::capture;
				elseif (in_array($this->contract->capture_type, ['shared', 'record'], true) && $value instanceof ast_field_expression
					&& $value->type_def() === type_int64::instance() && $value->receiver instanceof ast_name_expression
					&& $value->receiver->local_binding() === $capture) {
					$type = $capture->type_def();
					$layout = $declarations->collect_layout($type instanceof record_type_definition ? $type : $type->payload, $this->layouts);
					if (($layout->fields[$value->field] ?? null) !== 'i64') Scalar_Lowering::unsupported($s);
					$state[] = new generator_capture_field($layout, $value->field);
				}
				elseif ($element !== null && $value instanceof ast_name_expression && $value->local_binding() === $element) $state[] = $this->word_slots[spl_object_id($element)] ?? generator_vector_step::yield_current;
				else $state[] = $this->word_expression($value, $capture);
				$this->states[] = $state;
				$state = [];
			} elseif ($s instanceof ast_return_statement && $s->value === null) {
				$this->end_state($state, generator_exit::complete);
				break;
			}
			else Scalar_Lowering::unsupported($s);
		}
		return $live;
	}

	/** Show continuation destinations and the cleanup required at each suspension. */
	public function dump(): string
	{
		$capture = $this->contract->capture_type === null ? '' : 'capture.' . $this->contract->capture_type;
		if ($this->contract->owns_capture_and_words()) $capture .= ', capture.words[' . (count($this->contract->capture_types) - 1) . ']';
		elseif (count($this->contract->capture_types) > 1) $capture = 'capture.words[' . count($this->contract->capture_types) . ']';
		$text = "generator {$this->contract->name} frame { resume, live, $capture }\n";
		$live = $capture === '' ? [] : [$capture];
		foreach ($this->states as $i => $state) {
			$text .= "  resume $i\n";
			foreach ($state as $step) {
				if ($step instanceof generator_jump) $text .= "    jump {$step->target->state} cleanup " . count($step->drops) . "\n";
				elseif ($step instanceof generator_test) $text .= '    branch ' . self::dump_word($step->left) . " $step->predicate " . self::dump_word($step->right) . " ? {$step->yes->state} : {$step->no->state}\n";
				elseif ($step === generator_exit::complete) $text .= "    close; return\n";
				elseif ($step instanceof generator_text_write) {
					if ($step->activate !== null) array_unshift($live, 'text.' . $step->target->index);
					$text .= "    store.string text.{$step->target->index}\n";
				}
				elseif ($step instanceof generator_capture_replace) $text .= "    replace capture from {$step->factory->name}\n";
				elseif ($step instanceof generator_word_write) $text .= '    store ' . $step->slot->name() . ' = ' . self::dump_word($step->value) . "\n";
				elseif ($step instanceof generator_owner_write) {
					array_unshift($live, 'owner.' . $step->target->index);
					$text .= ($step->source instanceof scalar_signature ? '    construct ' . $step->source->name : '    retain.shared ' . $step->source->name()) . " into owner.{$step->target->index}\n";
				}
				elseif ($step instanceof generator_weak_value) $text .= '    yield.weak ' . ($step->source instanceof scalar_signature ? 'temporary ' . $step->source->name : $step->source->name()) . ' resume ' . ($i + 1) . "\n";
				elseif ($step instanceof generator_owner_value) $text .= '    yield.shared ' . ($step->require ? 'require ' : '') . $step->name() . " resume " . ($i + 1) . "\n";
				elseif ($step instanceof generator_word) $text .= '    yield.' . $this->contract->value_type . ' ' . self::dump_word($step) . ' resume ' . ($i + 1) . ' close [' . implode(', ', $live) . "]\n";
				elseif ($step instanceof lowered_output) $text .= '    echo.bytes ' . bin2hex($step->bytes) . "\n";
				elseif ($step instanceof lowered_destructor) {
					array_unshift($live, $step->record);
					$text .= "    activate $step->record\n";
				} elseif ($step instanceof generator_key) $text .= '    publish.key.' . (is_string($step->value) ? 'bytes ' . bin2hex($step->value) : ($step->value instanceof generator_box_key ? 'string ' . $step->value->kind . '.key' : 'i64 ' . ($step->value instanceof generator_vector_step ? $step->value->name : self::dump_word($step->value)))) . "\n";
				elseif ($step instanceof generator_record_temporary || $step instanceof generator_collection_temporary) {
					array_unshift($live, 'iteration.owner');
					$text .= "    pin result of {$step->factory->name}\n";
				} elseif ($step instanceof generator_record_range) {
					array_unshift($live, 'iteration.record');
					$text .= "    start.record.range {$step->collection->element}" . ($step->field === null ? '' : " pin {$step->receiver->name}.$step->field") . "\n";
				} elseif ($step instanceof generator_record_local) {
					array_unshift($live, 'record.' . $step->slot);
					$text .= "    construct {$step->layout->name} into record.$step->slot\n";
				} elseif ($step instanceof generator_field_end) {
					array_shift($live);
					if ($step->loop instanceof generator_record_range)
						$text .= '    release iteration.record' . ($step->loop->receiver === null ? '' : ', iteration.owner') . "\n";
					else $text .= "    release iteration.owner\n";
				} elseif ($step === generator_scalar_step::clear_owner) $text .= "    clear capture.owner\n";
				elseif ($step instanceof generator_call_statement) $text .= '    discard ' . self::dump_word($step->call) . "\n";
				elseif ($step === generator_vector_step::clear_capture) $text .= "    clear capture.vector\n";
				elseif ($step === generator_vector_step::temporary_hash_key) $text .= "    yield.string iteration.key resume " . ($i+1) . "\n";
				elseif ($step === generator_vector_step::start) $text .= "    start.vector\n";
				elseif ($step instanceof generator_advance) $text .= '    ' . ($step->method === null ? 'next.vector' : 'call ' . $step->method->name) . " body " . ($i + 1) . " exhausted $step->exhausted\n";
				elseif ($step instanceof generator_backedge) {
					$text .= "    drop [" . implode(', ', array_splice($live, 0, count($step->drops))) . "] resume $step->target\n";
				} elseif ($step instanceof generator_iteration_write) $text .= '    store.current ' . $step->slot->name() . "\n";
				elseif ($step instanceof generator_string_value) $text .= '    yield.string ' . ($step->slot !== null ? 'text.' . $step->slot->index : ($step->bytes === null ? 'capture' : bin2hex($step->bytes))) . ' resume ' . ($i + 1) . ' close [' . implode(', ', $live) . "]\n";
				else $text .= "    yield.{$this->contract->value_type} " . (match ($step) {
					generator_vector_step::yield_current => "current", generator_scalar_step::capture => "capture.i64", default => $step instanceof generator_capture_field ? "require(capture).$step->field" : $step
				}) . " resume " . ($i + 1) . ' close [' . implode(', ', $live) . "]\n";
			}
		}
		return $text . '    complete; close [' . implode(', ', $live) . "]\n";
	}
}

/** Initialize at producer call, without entering its first resume state. */
final readonly class lowered_cursor_open implements lowered_operation
{
	/** @param array<int,int|string> $words */
	public function __construct(public scalar_place $frame, public scalar_place|string|int|null $capture, public lowered_cursor_contract $contract, public array $words = [])
	{
	}

	public function may_throw(): bool
	{
		return $this->words !== [] || in_array($this->contract->capture_type, ['vector', 'hash', 'mixed', 'dynamic', 'string'], true);
	}
}

/** Transfer the suspended state into initialized-for-use, otherwise empty storage. */
final class lowered_cursor_move implements lowered_operation
{
	public function __construct(public private(set) scalar_place $destination, public private(set) scalar_place $source)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** A named cursor remains live after an iteration breaks. */
trait Lowered_Cursors
{
	private function cursor_contract(generator_type_definition $type): lowered_cursor_contract
	{
		return $this->declarations->cursors[$type->producer()->symbol_key()];
	}

	/** Hold a moved argument until invocation, including unwinding a later argument. */
	private function cursor_argument(ast_parameter_declaration $parameter, ast_expression $operand): scalar_place
	{
		if ($parameter->mode === passing_mode::reference) return $this->reference($operand);
		if (!$operand instanceof ast_ownership_expression || $operand->operation !== 'move') Scalar_Lowering::unsupported($operand);
		$source = $this->reference($operand->operand);
		$frame = $this->function->place('cursor_frame');
		$this->function->instructions[] = new lowered_cursor_move($frame, $source);
		$this->function->instructions[] = new lowered_cleanup_local($this->cursor_contract($parameter->type_def()), $frame);
		++$this->next_guard;
		return $frame;
	}

	/** Copy a plain record into private frame storage while its source is still alive. */
	private function cursor_record_snapshot(ast_expression $argument): scalar_place
	{
		$type = $argument->type_def();
		$layout = $this->declarations->layout($type, $this->function);
		if (!$layout->scalar_fields_only($this->function->layouts)) Scalar_Lowering::unsupported($argument);
		$initial = $this->function->place($layout->name);
		$this->initialize_record($initial, $argument);
		$held = $this->function->place('shared');
		$this->function->instructions[] = new lowered_owner_write($held, owner_opcode::allocate, null, null, true, $initial);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $held);
		++$this->next_guard;
		return $held;
	}

	/** Open a producer or receive a transferred frame, then own it in the current scope. */
	private function open_cursor(ast_expression $call): scalar_place
	{
		if (!$call instanceof ast_call_expression || !$call->implementation() instanceof ast_function_declaration) Scalar_Lowering::unsupported($call);
		$contract = $this->cursor_contract($call->type_def());
		$frame = $this->function->place('cursor_frame');
		if (!generator_type_definition::produces($call->implementation())) {
			$this->scoped(fn() => $this->call($call, $frame));
			$this->function->instructions[] = new lowered_cleanup_local($contract, $frame);
			++$this->next_guard;
			return $frame;
		}
		if (count($call->arguments) !== count($contract->capture_types)) Scalar_Lowering::unsupported($call);
		if ($contract->owns_capture_and_words()) {
			$this->scoped(function () use ($call, $frame, $contract) {
				$words = [];
				foreach ($call->arguments as $i => $operand) {
					$slot = $call->named->slots[$i] ?? $i;
					if ($slot === 0) $capture = $this->shared_argument($operand, $call->conversion($i));
					else $words[$slot - 1] = $this->word_operand(type_int64::instance(), $operand, $call->conversion($i));
				}
				ksort($words);
				$this->function->instructions[] = new lowered_cursor_open($frame, $capture, $contract, $words);
			});
		} elseif (count($contract->capture_types) > 1) {
			$words = [];
			foreach ($call->arguments as $i => $operand) {
				$words[$call->named->slots[$i] ?? $i] = $this->word_operand(type_int64::instance(), $operand, $call->conversion($i));
			}
			ksort($words);
			$this->function->instructions[] = new lowered_cursor_open($frame, null, $contract, $words);
		} elseif ($contract->capture_type === null) $this->function->instructions[] = new lowered_cursor_open($frame, null, $contract);
		elseif ($contract->capture_type === 'i64') $this->function->instructions[] = new lowered_cursor_open($frame, $this->value($call->arguments[0]), $contract);
		else $this->scoped(function () use ($call, $frame, $contract) {
			$argument = $call->arguments[0];
			$capture = match ($contract->capture_type) {
				'record_collection' => $contract->record_collection->hash === null
					? $this->sequence_snapshot($argument->type_def(), $argument)
					: $this->hash_snapshot($argument->type_def(), $contract->record_collection->hash, $argument),
				'vector' => $call->arguments[0] instanceof ast_name_expression ? $this->pack($call->arguments[0]) : $this->scalar_collection_operand($call->arguments[0]),
				'string' => $this->string_operand($call->arguments[0]),
				'mixed', 'dynamic' => $this->box_operand($call->arguments[0]),
				'hash' => $this->scalar_collection_operand($call->arguments[0]),
				'record' => $this->cursor_record_snapshot($call->arguments[0]),
				default => $this->owner_snapshot(builtin_drop::shared, $call->arguments[0]),
			};
			if (!$capture instanceof scalar_place) Scalar_Lowering::unsupported($call);
			$this->function->instructions[] = new lowered_cursor_open($frame, $capture, $contract);
		});
		$this->function->instructions[] = new lowered_cleanup_local($contract, $frame);
		++$this->next_guard;
		return $frame;
	}

	/** Retain the producer for the loop. A failed next call never publishes its output to an existing binding. */
	private function iterator_method_loop(ast_foreach_statement $s, ast_function_declaration $next): void
	{
		$source = $s->source_value;
		$type = $source->type_def();
		$value_type = $s->value->type_def();
		if ($s->keys_only || $s->conversion !== value_conversion::identity || !in_array($value_type, [type_int64::instance(), type_string::instance()], true)) Scalar_Lowering::unsupported($s);
		if ($type instanceof shared_record_type_definition) {
			$held = $this->owner_snapshot(builtin_drop::shared, $source);
			$receiver = $this->function->require_owner($held, $this->declarations->layout($type->payload, $this->function, true));
		} elseif ($type instanceof record_type_definition && $source instanceof ast_call_expression && $source->reference_origin() === null) {
			if (Lowered_Declarations::managed_record($type)) $receiver = $this->record_source($source);
			else {
				$receiver = $this->function->place($this->declarations->layout($type, $this->function, true)->name);
				$this->initialize_record($receiver, $source);
			}
			if (($drop = $this->declarations->destructors[$type->declaration->name()] ?? null) !== null) {
				$this->function->destructors[$drop->record] = $drop;
				$this->function->instructions[] = new lowered_cleanup_local($drop, $receiver);
				++$this->next_guard;
			}
		} elseif ($type instanceof record_type_definition) $receiver = $this->reference($source);
		else Scalar_Lowering::unsupported($s);
		$slot = function (type_definition $type) use ($s): scalar_place {
			if ($type === type_string::instance()) return $this->string_literal_slot('');
			if ($type !== type_int64::instance()) Scalar_Lowering::unsupported($s);
			$slot = $this->function->place();
			$this->function->store($slot, 0);
			return $slot;
		};
		$out = $slot($value_type);
		$args = [$out];
		if (($key_type = $type->iteration()->iteration_key_type()) !== null) {
			$key = $slot($key_type);
			if ($s->key !== null) $this->locals[spl_object_id($s->key)] = $key;
			$args[] = $key;
		}
		$args[] = $receiver;
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$body = $this->label('item');
		$this->function->instructions[] = $test;
		$ready = $this->function->define(scalar_opcode::call, $args, $this->signatures[spl_object_id($next)]);
		$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $end);
		$this->function->instructions[] = $body;
		if ($s->destination === $s->value) $this->locals[spl_object_id($s->value)] = $out;
		else {
			$dest = $this->locals[spl_object_id($s->destination)] ?? null;
			if (!$dest instanceof scalar_place || $value_type !== type_int64::instance()) Scalar_Lowering::unsupported($s);
			$this->function->store($dest, $this->function->load($out));
		}
		$this->scoped(fn() => $this->block_statements($s->body));
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}

	/** Advance before each iteration and keep the selected frame alive across break. */
	private function cursor_loop(ast_foreach_statement $s): void
	{
		$type = $s->source_value->type_def();
		$contract = $this->cursor_contract($type);
		if ($s->keys_only || ($s->conversion !== value_conversion::identity && ($contract->value_type !== 'shared'
			|| !in_array($s->conversion, [value_conversion::owner_view, value_conversion::require_owner_view, value_conversion::require_owner], true)))) Scalar_Lowering::unsupported($s);
		$frame = $s->source_value instanceof ast_name_expression ? $this->reference($s->source_value) : $this->open_cursor($s->source_value);
		$out = $this->locals[spl_object_id($s->value)] = match ($contract->value_type) {
			'string' => $this->string_literal_slot(''), 'shared', 'weak', 'u8' => $this->function->place($contract->value_type), default => $this->function->place(),
		};
		if (in_array($out->type, ['shared', 'weak'], true)) {
			$this->function->instructions[] = new lowered_owner_write($out, owner_opcode::empty, null, null, true);
			$this->function->instructions[] = new lowered_cleanup_local($out->type === 'weak' ? builtin_drop::weak : builtin_drop::shared, $out);
			++$this->next_guard;
		}
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$body = $this->label('item');
		$arguments = [$frame, $out];
		$modes = ['place', 'place'];
		$types = [0 => 'cursor_frame'];
		if ($contract->value_type !== 'i64') $types[1] = $contract->value_type;
		if ($contract->key_type !== null) {
			$key = $contract->key_type === 'string' ? $this->string_literal_slot('') : $this->function->place();
			if ($s->key !== null) $this->locals[spl_object_id($s->key)] = $key;
			$modes[] = 'place';
			if ($contract->key_type === 'string') $types[2] = 'string';
			$arguments[] = $key;
		}
		$this->function->instructions[] = $test;
		$signature = new scalar_signature('Q_cursor_next_' . $contract->name, $modes, null, false, $types);
		$ready = $this->function->define(scalar_opcode::call, $arguments, $signature);
		$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $end);
		$this->function->instructions[] = $body;
		if (in_array($s->conversion, [value_conversion::require_owner_view, value_conversion::require_owner], true)) $this->function->instructions[] = new lowered_owner_require($out);
		$this->publish_iteration_value($s, $out);
		$this->scoped(fn() => $this->block_statements($s->body));
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}
}
