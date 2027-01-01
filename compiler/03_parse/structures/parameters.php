<?php

declare(strict_types=1);
namespace scpp\compiler;

/** A function-owned typed parameter, indexed as body storage: function f(int &$value): void. */
class ast_parameter_declaration extends ast_node implements ast_local_binding
{
	use direct_name_target;
	use indirect_call_target;

	use ast_declaration;

	/** PROPERTIES */
	/** Native owning written type syntax; absent for a context-typed lambda input. */
	public private(set) ?ast_type_reference $type_reference;
	public private(set) passing_mode $mode;
	public private(set) int $id /** uint32 */;
	/** Owned literal or enum-case syntax; null means a required parameter. */
	public private(set) ?ast_expression $default_value;

	/** PREP FACTS */
	/** Prepared fact: canonical signature type; null until declaration preparation or after signature reset. */
	private ?type_definition $type_def = null;
	/** Prepared fact: checked default conversion; null for required or unprepared parameters. */
	private ?int $default_conversion = null;

	/** CONSTRUCTOR */
	/** $start/$end: token positions; $id: body storage ordinal. */
	public function __construct(string $name, ?ast_type_reference $type_reference, int $id /** uint32 */,
		int $start /** uint32 */, int $end /** uint32 */, ?ast_expression $default_value = null,
		passing_mode $mode = passing_mode::value)
	{
		$this->short_name = $name;
		$this->namespace = null;
		$this->type_reference = $type_reference;
		$this->mode = $mode;
		$this->id = $id;
		parent::__construct($start, $end);
		$this->default_value = $default_value;
		$this->attach_children([$type_reference, $default_value]);
	}

	/** METHODS */
	public function effective_default(): ?ast_expression
	{
		return $this->default_value;
	}

	public function is_readonly_pack(): bool
	{
		return $this->type_reference instanceof ast_variadic_type_reference && $this->type_reference->read_only;
	}

	public function duplicate_category(): declaration_duplicate_category
	{
		return declaration_duplicate_category::local_binding;
	}

	public function symbol_key(): string
	{
		return 'var:' . $this->declaration_key();
	}

	public function ordinary_storage(): bool
	{
		return in_array(record_projection::fixed_reference($this), ['closed', 'ordinary'], true);
	}

	public function storage_id(): int /** uint32 */
	{
		return $this->id;
	}

	public function type_def(): type_definition
	{
		return $this->type_def ?? throw new \LogicException('Parameter type is not settled');
	}

	public function settle_type(type_definition $type): void
	{
		if ($this->type_def !== null) {
			throw new \LogicException('Parameter type already settled');
		}
		$this->type_def = $type;
	}

	public function default_conversion(): int /** uint16 */
	{
		return $this->default_conversion ?? throw new \LogicException('Parameter default is not prepared');
	}

	public function settle_default(int $conversion /** uint16 */): void
	{
		if (($this->effective_default() === null) || ($this->default_conversion !== null)) {
			throw new \LogicException('Invalid parameter default settlement');
		}
		$this->default_conversion = $conversion;
	}

	public function reset_preparation(): void
	{
		$this->type_def = null;
		$this->default_conversion = null;
		$this->default_value?->reset_preparation();
	}

	/** Caller values are unknown while preparing a function body. */
	public function constant(): int|float|bool|null /** int64|float64|bool|null */
	{
		$this->type_def();
		return null;
	}

	public function constant_known(): bool
	{
		$this->type_def();
		return false;
	}

	/** Return: token position of the parameter name. */
	public function name_position(): int /** uint32 */
	{
		$position = $this->source()->flavor === flavor::js ? $this->start : ($this->type_reference?->end ?? $this->start);
		return $position + ($this->mode !== passing_mode::value ? 1 : 0);
	}
}

/** Constructor input set:$name. The declaring record owns the field and its default syntax. */
final class ast_field_parameter extends ast_parameter_declaration
{
	public function field(): ?ast_instance_field
	{
		return $this->parent->parent->fields[$this->short_name] ?? null;
	}

	public function effective_default(): ?ast_expression
	{
		return $this->default_value ?? $this->field()?->initializer;
	}

	public function name_position(): int /** uint32 */
	{
		return $this->start + 2;
	}
}
