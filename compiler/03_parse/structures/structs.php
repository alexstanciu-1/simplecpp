<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Written record storage default; native uint8. */
enum record_kind: int
{
	case structure = 0;
	case class_type = 1;
	case interface_type = 2;
}

/** One instance field in the record layout, e.g. private int $x; */
final class ast_instance_field extends ast_node implements ast_declaration_interface
{
	use ast_declaration;

	/** PROPERTIES */
	/** Native non-owning authored trait; null for an ordinary member. */
	public ?ast_trait_declaration $trait_origin = null;
	/** Native owning written field type. */
	public readonly ast_type_reference $type_reference;
	/** Native owning optional literal or enum-case default written on the field. */
	public readonly ?ast_expression $initializer;
	public readonly bool $is_private;
	public readonly bool $is_protected;
	public readonly bool $is_readonly;

	/** PREP FACTS */
	/** Prepared fact: typed destination conversion for the written literal or enum case. */
	public int $conversion /** uint16 */ = value_conversion::identity;
	/** Prepared fact: canonical type once the immutable declaration layout has been validated. */
	private ?type_definition $type_def = null;

	/** CONSTRUCTOR */
	/** Retain the written visibility and attach the field type to its declaration. */
	public function __construct(string $name, ast_type_reference $type, int $start /** uint32 */, int $end /** uint32 */, bool $private,
		?ast_expression $initializer = null, bool $protected = false, bool $readonly = false)
	{
		parent::__construct($start, $end);
		$this->is_private = $private;
		$this->is_protected = $protected;
		$this->is_readonly = $readonly;
		$this->short_name = $name;
		$this->namespace = null;
		$this->type_reference = $type;
		$type->attach($this);
		$this->initializer = $initializer;
		$initializer?->attach($this);
	}

	/** METHODS */
	/** Publish the resolved field type, or release the previous generation’s type on invalidation. */
	public function settle_type(?type_definition $type): void
	{
		$this->type_def = $type;
	}

	public function type_def(): type_definition
	{
		return $this->type_def ?? throw new \LogicException('Struct field type is not prepared');
	}

	/** Data construction must supply fields whose storage has no ordinary source default. */
	public function required_data_input(): bool
	{
		return $this->initializer === null && ($this->is_readonly || $this->type_def() instanceof enum_type_definition
			|| ($this->type_def() instanceof shared_record_type_definition && $this->type_def()->required)
			|| ($this->type_def() instanceof record_type_definition && $this->type_def()->requires_constructor_inputs()));
	}

	/** Native field representation for record layout and header dependencies. */
	public function storage_type(): type_definition
	{
		$type = $this->type_def();
		return $type instanceof class_union_type_definition ? $type->base : $type;
	}

	public function duplicate_category(): declaration_duplicate_category
	{
		return declaration_duplicate_category::instance_field;
	}

	public function symbol_key(): string
	{
		return $this->short_name;
	}

	/** STATIC METHODS */
	/** Attach each declared field, including erroneous duplicates retained for diagnostics. @param ast_instance_field[] $fields */
	public static function attach_all(array $fields /** array<string,ast_instance_field> */, ast_record_declaration|ast_trait_declaration $owner): void
	{
		foreach ($fields as $field) {
			for ($node = $field; $node !== null; $node = $node->duplicate_element()) {
				$node->attach($owner);
			}
		}
	}
}

/** Source-owned class or struct, with one nominal payload and original member owners. */
final class ast_record_declaration extends ast_node implements ast_method_owner
{
	use ast_declaration;
	use ast_methods;

	/** PROPERTIES */
	/** @var array<string,list<ast_function_declaration>> Bodyless trait requirements grouped by effective method name. */
	public readonly array $trait_hooks /** array<string,list<ast_function_declaration>> */;
	/** @var ast_instance_field[] Fields in layout order, indexed by spelling. */
	public readonly array $fields /** array<string,ast_instance_field> */;
	/** @var ast_constant_declaration[] Public constants indexed independently of fields and methods. */
	public readonly array $constants /** array<string,ast_constant_declaration> */;
	/** @var ast_global_declaration[] Static properties share one storage location per declaring type. */
	public readonly array $static_properties /** array<string,ast_global_declaration> */;
	/** Native owning canonical type for this declaration generation. */
	public readonly record_type_definition $definition;
	public readonly record_kind $kind;
	public readonly bool $is_abstract;
	public readonly bool $is_final;
	public readonly bool $is_data;
	private readonly int $name_at /** uint32 */;
	/** Public typed inputs for synthesized keyed construction, in declaration order. */
	public readonly ?data_constructor_signature $data_constructor;
	/** Native owning optional written base, independent of resolution success. */
	public readonly ?ast_type_reference $base_reference;
	/** Native owning written interface edges; valid multiplicity, independent of the single record base. @var ast_type_reference[] */
	public readonly array $interface_references /** list<ast_type_reference> */;

	/** CONSTRUCTOR */
	/**
	 * @param array<string,list<ast_function_declaration>> $hooks
	 * @param ast_type_reference[] $interface_references
	 * @param ast_instance_field[] $fields
	 * @param (ast_function_declaration|ast_constant_declaration|ast_global_declaration)[] $members All occurrences in source order before duplicate publication.
	 */
	public function __construct(string $name, ?string $namespace, array $fields /** array<string,ast_instance_field> */,
		int $start /** uint32 */, int $end /** uint32 */, array $members /** list<ast_function_declaration|ast_constant_declaration|ast_global_declaration> */ = [],
		?ast_type_reference $base_reference = null, record_kind $kind = record_kind::structure, bool $abstract = false, array $interface_references /** list<ast_type_reference> */ = [], bool $final = false, array $hooks /** array<string,list<ast_function_declaration>> */ = [], bool $data = false, ?int $name_at = null)
	{
		parent::__construct($start, $end);
		$this->short_name = $name;
		$this->namespace = $namespace;
		$this->trait_hooks = $hooks;
		foreach ($hooks as $requirements) {
			foreach ($requirements as $requirement) $requirement->attach($this);
		}
		$methods = [];
		$constants = [];
		$properties = [];
		foreach ($members as $member) {
			$member->attach($this);
			if ($member instanceof ast_constant_declaration) $constants[$member->short_name] ??= $member;
			elseif ($member instanceof ast_global_declaration) $properties[$member->short_name] ??= $member;
			else $methods[$member->short_name] ??= $member;
		}
		$this->methods = $methods;
		$this->constants = $constants;
		$this->static_properties = $properties;
		$this->fields = $fields;
		ast_instance_field::attach_all($fields, $this);
		$this->base_reference = $base_reference;
		$base_reference?->attach($this);
		$this->interface_references = $interface_references;
		foreach ($interface_references as $reference) $reference->attach($this);
		$this->kind = $kind;
		$this->is_abstract = $abstract;
		$this->is_final = $final;
		$this->is_data = $data;
		$this->name_at = $name_at ?? $start + 1;
		$this->data_constructor = $data && !isset($methods['__construct']) ? new data_constructor_signature($this) : null;
		$this->definition = new record_type_definition($this);
	}

	/** METHODS */
	public function type_definition(): type_definition
	{
		return $this->definition->default_type();
	}

	public function duplicate_category(): declaration_duplicate_category
	{
		return declaration_duplicate_category::type_declaration;
	}

	public function symbol_key(): string
	{
		return 'class:' . $this->name();
	}

	public function name_position(): int /** uint32 */
	{
		return $this->name_at;
	}
}

/** Ordered initialization operands and their prepared conversions; the payload owns the constructor declaration. */
abstract class ast_construction_expression extends ast_expression
{
	/** PROPERTIES */
	/** @var ast_expression[] Written arguments in evaluation order. */
	public readonly array $arguments /** list<ast_expression> */;

	/** PREP FACTS */
	/** Prepared fact: positional conversions. @var int[]. */
	private array $conversions /** list<uint16> */ = [];

	/** CONSTRUCTOR */
	/** @param ast_expression[] $arguments */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, array $arguments /** list<ast_expression> */ = [],
		public readonly ?Named_Arguments $named = null, public readonly bool $unpacked = false)
	{
		parent::__construct($start, $end);
		$this->arguments = $arguments;
		if (!($this instanceof ast_data_construction)) foreach ($arguments as $argument) $argument->attach($this);
	}

	/** METHODS */
	/** @param int[] $conversions */
	public function settle_construction(type_definition $type, array $conversions /** list<uint16> */): void
	{
		$this->conversions = $conversions;
		$this->settle_value($type, null);
	}

	public function conversion(int $index /** uint32 */): int /** uint16 */
	{
		return $this->conversions[$index];
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->conversions = [];
		$this->named?->reset_preparation();
	}
}

/** Prepared invocation view over the values owned by a contextual record literal. */
final class ast_data_construction extends ast_construction_expression
{
}

/** Internal named signature over public instance fields; ordinary positional construction stays independent. */
final class data_constructor_signature
{
	/** @var ast_instance_field[] */
	public private(set) array $parameters /** list<ast_instance_field> */ = [];

	private readonly ast_record_declaration $record;

	public function __construct(ast_record_declaration $record)
	{
		$this->record = $record;
	}

	public function prepare(?self $base): void
	{
		$this->parameters = $base?->parameters ?? [];
		foreach ($this->record->fields as $field) {
			if (!$field->is_private && !$field->is_protected) $this->parameters[] = $field;
		}
	}

	public function name(): string
	{
		return $this->record->name();
	}
}

/** Inline declaration initializer, e.g. $p Point; or $p Point(1, 2); */
final class ast_struct_default extends ast_construction_expression
{
}

/** Shared construction, e.g. new Point(1, 2). The inherited expression fact holds shared<Point>. */
final class ast_new_expression extends ast_construction_expression
{
	/** Native owning written payload type. */
	public readonly ast_type_reference $target;

	/** @param ast_expression[] $arguments */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ast_type_reference $target, array $arguments /** list<ast_expression> */ = [], ?Named_Arguments $named = null, bool $unpacked = false)
	{
		parent::__construct($start, $end, $arguments, $named, $unpacked);
		$this->target = $target;
		$target->attach($this);
	}

}

/** Whole-value field access, e.g. $p->x or p.x. */
class ast_field_expression extends ast_expression
{
	/** PROPERTIES */
	/** Native owning receiver. */
	public readonly ast_expression $receiver;
	public readonly string $field;

	/** PREP FACTS */
	/** Prepared fact: destination for a named dynamic store, cleared on incremental reset. */
	public ast_name_expression|ast_field_expression|null $key_write_root = null;

	/** CONSTRUCTOR */
	public function __construct(ast_expression $receiver, string $field, int $end /** uint32 */)
	{
		parent::__construct($receiver->start, $end);
		$this->receiver = $receiver;
		$this->field = $field;
		$receiver->attach($this);
	}

	/** METHODS */
	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->key_write_root = null;
	}

	/** Anchor an unknown member at its written identifier; synthetic projections retain their source point. */
	public function unknown_field(type_definition $type): diagnostic
	{
		$tokens = $this->lexical_root()->tokens;
		$index = $this->end - 1;
		$written = $tokens->text_at($index) === $this->field;
		return new diagnostic($this->source(), $this->byte_start(), 'Unknown field ' . $type->name . '.' . $this->field,
			$written ? $tokens->tokens[$index]->offset : null, $written ? $this->byte_end() : null);
	}

	public function is_dynamic_key(): bool
	{
		return $this->receiver->type_def() instanceof type_dynamic;
	}

	/** Inline fields share the lifetime of their receiver up to the nearest owner or runtime getter. */
	public function shares_receiver_storage(): bool
	{
		return !$this->is_dynamic_key() && $this->member_borrow === null && !($this->member_type() instanceof shared_record_type_definition)
			&& !($this->receiver->member_type() instanceof runtime_field_type);
	}

	public function settle_field(type_definition $type): void
	{
		$this->settle_value($type, null);
	}
}

/** A PHP ?-> guards member access and any consecutive checked indices. */
final class ast_nullsafe_member extends ast_expression
{
	/** PROPERTIES */
	public readonly ast_field_expression|ast_call_expression|ast_index_expression $operand;
	/** Prepared enum helper for a guarded case property; null for ordinary member access. */
	public ?dependency_use $enum_property = null;
	public int $conversion /** uint16 */ = value_conversion::identity;

	/** CONSTRUCTOR */
	public function __construct(ast_field_expression|ast_call_expression|ast_index_expression $operand,
		/** Non-owning first member of the run owned by $operand. */
		public readonly ast_field_expression|ast_call_expression $guarded_member)
	{
		parent::__construct($operand->start, $operand->end);
		$this->operand = $operand;
		$operand->attach($this);
	}

	/** METHODS */
	/** The guarded member has a further member or index access. */
	public function has_suffix(): bool
	{
		return $this->operand !== $this->guarded_member;
	}

	public function settle_result(type_definition $type): void
	{
		if ($type !== type_void::instance()) $this->conversion = $type->prepare_conversion($this->operand, conversion_context::typed_destination);
		$this->settle_value($type, null);
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->enum_property = null;
		$this->conversion = value_conversion::identity;
	}
}

/** Plain property write to an instance field or type-owned storage, e.g. Point::$count = 3; */
final class ast_field_assignment extends ast_statement
{
	/** PROPERTIES */
	/** Native owning instance selection or qualified static property name. */
	public readonly ast_field_expression|ast_name_expression $target;
	/** Native owning assigned expression. */
	public readonly ast_expression $value;

	/** PREP FACTS */
	/** Prepared fact: retain the computed shared receiver through scalar assignment. */
	public bool $retain_selected_owner = false;
	/** Prepared fact: true only for a proven terminal whole-value transfer. */
	public bool $transfer = false;
	/** Prepared fact: assignment conversion, cleared before each preparation. */
	public ?int $conversion /** uint16 */ = null;

	/** CONSTRUCTOR */
	public function __construct(ast_field_expression|ast_name_expression $target, ast_expression $value, int $end /** uint32 */)
	{
		parent::__construct($target->start, $end);
		$this->target = $target;
		$this->value = $value;
		$target->attach($this);
		$value->attach($this);
	}

	/** METHODS */
	/** A plain assignment to an immediate field of an inline writable-loop element. */
	public function selected_record_element(): ?ast_local_binding
	{
		$receiver = $this->target instanceof ast_field_expression ? $this->target->receiver : null;
		$binding = $receiver instanceof ast_name_expression ? $receiver->local_binding() : null;
		return ast_writable_element::origin($binding) !== null && $binding->type_def() instanceof record_type_definition ? $binding : null;
	}
}

/** Explicit one-operand ownership operation, e.g. lock(weak(makePoint())). */
final class ast_ownership_expression extends ast_expression
{
	public readonly ast_expression $operand;
	public readonly string $operation;

	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ast_expression $operand, string $operation)
	{
		parent::__construct($start, $end);
		$this->operand = $operand;
		$this->operation = $operation;
		$operand->attach($this);
	}

	/** Read only the operand's settled handle identity; both directions reuse its canonical payload. */
	public function prepare(): void
	{
		$type = $this->operand->type_def();
		if ($this->operation === 'move') {
			if (!$type instanceof unique_record_type_definition || !$this->operand instanceof ast_name_expression || $this->operand->local_binding() === null)
				throw new diagnostic($this->source(), $this->byte_start(), 'move() requires a writable named unique owner');
			Readonly_Access::write($this->operand);
			$this->settle_value($type, null);
			return;
		}
		$lock = $this->operation === 'lock';
		if ($lock ? !($type instanceof weak_record_type_definition) : !($type instanceof shared_record_type_definition)) {
			throw new diagnostic($this->source(), $this->byte_start(), $lock ? 'lock() requires weak<T>' : 'weak() requires shared<T>');
		}
		$this->settle_value($lock ? $type->payload->shared : $type->payload->weak, null);
	}
}

/** Instance receiver occurrence: a borrowed struct payload or a copied enum value, e.g. $this. */
final class ast_this_expression extends ast_expression
{
	public function settle_receiver(record_type_definition|enum_type_definition $record): void
	{
		$this->settle_value($record, null);
	}
}

/** Constructor-only base initialization; omitted syntax means default base initialization. */
final class ast_base_initialization extends ast_construction_expression
{
	public readonly bool $explicit;
	/** Native owning C++ initializer target; PHP/JS select parent implicitly. */
	public readonly ?ast_type_reference $target;

	/** @param ast_expression[] $arguments */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, array $arguments /** list<ast_expression> */,
		bool $explicit, ?ast_type_reference $target = null, ?Named_Arguments $named = null, bool $unpacked = false)
	{
		parent::__construct($start, $end, $arguments, $named, $unpacked);
		$this->explicit = $explicit;
		$this->target = $target;
		$target?->attach($this);
	}
}

/** First constructor statement retained for collection/preparation, emitted as a base initializer. */
final class ast_base_statement extends ast_statement
{
	public readonly ast_base_initialization $value;

	public function __construct(ast_base_initialization $value)
	{
		parent::__construct($value->start, $value->end);
		$this->value = $value;
		$value->attach($this);
	}
}
