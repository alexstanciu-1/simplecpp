<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Storage and element layout for an owned collection capture.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_record_collection
{
	public string $element;
	public ?builtin_drop $hash;
	public ?lowered_record_table $table;

	private function __construct(string $element, ?builtin_drop $hash, ?lowered_record_table $table)
	{
		$this->element = $element;
		$this->hash = $hash;
		$this->table = $table;
	}

	/** Use the native copy and destruction of a record with word and text fields. */
	public static function from(type_definition $type): ?self
	{
		$hash = Scalar_Function_Lowering::record_hash($type);
		if ($hash === null && native_index_layout::of($type) !== native_index_layout::dense) return null;
		$element = $type->collection_element();
		if (!$element instanceof record_type_definition || $element->declaration->kind !== record_kind::structure
			|| $element->base() !== null || $element->declaration->method('__destruct') !== null
			|| !Lowered_Declarations::word_and_string_fields($element)) return null;
		$table = $hash === null ? null : lowered_record_table::from($type);
		if ($hash !== null && Lowered_Declarations::managed_record($element) && $table === null) return null;
		return new self('r_' . Lowered_Declarations::symbol($element->name), $hash, $table);
	}
}

/**
 * Read a word field from the owned record published by the current advance.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_record_word implements generator_word
{
	public string $layout;
	public string $field;
	public ?int $slot;

	public function __construct(string $layout, string $field, ?int $slot = null)
	{
		$this->layout = $layout;
		$this->field = $field;
		$this->slot = $slot;
	}
}

/**
 * A native record local placed in the cursor only after its constructor succeeds.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_record_local extends generator_iteration_pin
{
	public int $slot;
	public lowered_layout $layout;
	public scalar_signature $constructor;
	/** @var array<int,int|generator_word> */
	public array $arguments;

	/** @param array<int,int|generator_word> $arguments */
	public function __construct(int $slot, lowered_layout $layout, scalar_signature $constructor, array $arguments, int $live, int $parent)
	{
		parent::__construct($live, $parent);
		$this->slot = $slot;
		$this->layout = $layout;
		$this->constructor = $constructor;
		$this->arguments = $arguments;
	}
}

/**
 * An inline signed-word record whose authored destructor borrows its frame address.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_record_guard
{
	public function __construct(public private(set) lowered_layout $layout, public private(set) lowered_destructor $drop)
	{
	}
}

/**
 * Construct in the inactive frame slot, then arm its cleanup on success.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_record_activation
{
	public function __construct(public private(set) generator_record_guard $slot, public private(set) generator_operation $operation,
		public private(set) int $live /** uint32 */)
	{
	}
}

/**
 * Lower the source and element binding before building the loop's resume edges.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
trait Generator_Records
{
	/** @var array<int,generator_record_local> */
	private array $record_slots = [];

	/** @var array<int,generator_record_guard> Signed-word record bindings local to an LLVM 2 scalar cursor. */
	private array $record_guards = [];

	public function record_count(): int
	{
		return count($this->record_slots);
	}

	/** Capture prepared constructor arguments before introducing the new binding. */
	private function record_local(ast_local_declaration $local, ?ast_parameter_declaration $capture, Lowered_Declarations $declarations, int $live): ?generator_record_local
	{
		$type = $local->type_def();
		$source = $local->initializer;
		if (!$type instanceof record_type_definition || !$source instanceof ast_struct_default
			|| $type->base() !== null || $type->declaration->method('__destruct') !== null
			|| !Lowered_Declarations::word_and_string_fields($type)
			|| ($constructor = $type->constructor()) === null) return null;
		if (count($constructor->parameters) !== count($source->arguments)) Scalar_Lowering::unsupported($source);
		$arguments = [];
		foreach ($source->arguments as $i => $argument) {
			$slot = $source->named->slots[$i] ?? $i;
			$p = $constructor->parameters[$slot];
			if (!$p->type_def()->signed_word_scalar() || $p->mode !== passing_mode::value
				|| $source->conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($argument);
			$arguments[$slot] = $this->word_expression($argument, $capture);
		}
		$layout = $declarations->collect_layout($type, $this->layouts);
		$slot = $this->record_count();
		return $this->record_slots[spl_object_id($local)] = new generator_record_local($slot, $layout, Scalar_Lowering::signature($constructor), $arguments, count($this->locals) + 1, $live);
	}

	/** Reserve canonical inline storage before lowering the existing prepared initializer. */
	private function record_guard(ast_local_declaration $local, lowered_destructor $drop, Lowered_Declarations $declarations): ?generator_record_guard
	{
		$type = $local->type_def();
		$source = $local->initializer;
		if (!$this->scalar_provider || !$type instanceof record_type_definition || !$source instanceof ast_struct_default
			|| $source->deferred || $type->has_deferred_fields() || $type->declaration->kind !== record_kind::structure
			|| $type->base() !== null || $type->polymorphic() || $this->contract->key_type !== null
			|| !in_array($this->contract->capture_types, [[], ['i64']], true)) return null;
		foreach ($type->declaration->fields as $field) {
			if (!$field->type_def()->signed_word_scalar()) return null;
		}
		foreach ($type->constructor()?->parameters ?? [] as $parameter) {
			if ($parameter->mode !== passing_mode::value || !$parameter->type_def()->signed_word_scalar()) return null;
		}
		$layout = $declarations->collect_layout($type, $this->layouts);
		if (!$layout->fields || array_any($layout->fields, static fn(string $kind): bool => $kind !== 'i64')
			|| $layout->managed_value || $layout->subobject_drops || $layout->union_words
			|| $layout->optional_payload !== null || $layout->has_optional_fields
			|| $layout->active_cases || $layout->root_exception_fields) return null;
		return new generator_record_guard($layout, $drop);
	}

	/** Resolve a captured record collection or a field of the captured owner. */
	private function record_range(ast_foreach_statement $loop, ?ast_parameter_declaration $capture, Lowered_Declarations $declarations, int $live): ?generator_record_range
	{
		if ($capture === null || $loop->key !== null || $loop->keys_only) return null;
		$source = $loop->source_value;
		$type = $source->type_def();
		$receiver = null;
		$field = null;
		if ($source instanceof ast_name_expression && $source->local_binding() === $capture) {
			$collection = $this->contract->record_collection;
		} elseif ($this->contract->capture_type === 'shared' && native_index_layout::of($type) === native_index_layout::dense
			&& $source instanceof ast_field_expression && $source->receiver instanceof ast_name_expression
			&& $source->receiver->local_binding() === $capture) {
			$collection = generator_record_collection::from($type);
			if ($collection !== null) {
				$receiver = $declarations->collect_layout($capture->type_def()->payload, $this->layouts);
				$field = $source->field;
				if (($receiver->fields[$field] ?? null) !== 'sequence') Scalar_Lowering::unsupported($source);
			}
		} else return null;
		if ($collection === null) return null;
		$destination = null;
		if ($loop->destination !== $loop->value) {
			$destination = $this->record_slots[spl_object_id($loop->destination)] ?? Scalar_Lowering::unsupported($loop);
			if ($destination->layout->name !== $collection->element) Scalar_Lowering::unsupported($loop);
		}
		$element = $type->collection_element();
		$this->record_element_layout = $declarations->collect_layout($element, $this->layouts);
		$this->record_element = $loop->value;
		return new generator_record_range($collection, count($this->locals) + 1, $live, $receiver, $field, $destination);
	}
}
