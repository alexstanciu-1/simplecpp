<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Concrete field types in storage order. Names are retained for symbolic projections. */
final readonly class lowered_layout
{
	/** Outside the source identifier alphabet; keeps a field named base independent. */
	public const string BASE = '@base';

	/** @var array<string,int> */
	public array $indices;

	/** @param array<string,string> $fields @param array<string,scalar_signature> $slots */
	public function __construct(public string $name, public array $fields, public array $slots = [])
	{
		$this->indices = array_flip(array_keys($fields));
	}
}

/** Install the selected implementation in the concrete subobject's method slot. */
final readonly class lowered_method_binding implements lowered_operation
{
	public function __construct(public scalar_place $slot, public scalar_signature $target)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** An initialized definition in exactly one unit. Other units can import its address. */
final readonly class lowered_global
{
	public function __construct(public string $name, public int $initial)
	{
	}

	public function dump(): string
	{
		return "global.i64 $this->name = $this->initial\n";
	}
}

/** Compute the address of a concrete field without reading its contents. */
final readonly class lowered_projection implements lowered_operation
{
	public function __construct(public scalar_place $base, public lowered_layout $layout, public int $index, public string $field, public scalar_place $result)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** Initialize a raw owner field before its enclosing allocation takes responsibility. */
final readonly class lowered_empty_field implements lowered_operation
{
	public function __construct(public scalar_place $field)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** Translate prepared declaration identities and memoize concrete layouts for this lowering pass. */
final class Lowered_Declarations
{
	/** PROPERTIES */
	/** @var array<string,lowered_layout> */
	private array $layouts = [];
	/** @var array<string,lowered_cursor_contract> */
	public array $cursors = [];
	/** @var array<string,array<string,lowered_layout>> Embedded layouts in declaration order. */
	public array $required_layouts = [];
	/** @var array<string,lowered_destructor> */
	public array $destructors = [];
	/** @var array<string,lowered_constant> */
	public array $constants = [];

	/** METHODS */
	/** Collect embedded layouts before their parent, recording only this body's actual dependencies. */
	public function layout(record_type_definition $type, scalar_function $fn, bool $payload = false): lowered_layout
	{
		$name = 'r_' . self::symbol($type->declaration->name());
		if (!$payload && ($type->declaration->method('__destruct') !== null || in_array('shared', $this->layouts[$name]->fields ?? [], true))) Scalar_Lowering::unsupported($type->declaration);
		if (!isset($this->required_layouts[$name])) Scalar_Lowering::unsupported($type->declaration);
		$fn->layouts += $this->required_layouts[$name];
		return $this->layouts[$name];
	}

	/** @param array<string,lowered_layout> $layouts Collect the transitive layouts needed by a consumer in definition order. */
	public function collect_layout(record_type_definition $type, array &$layouts): lowered_layout
	{
		$record = $type->declaration;
		$name = 'r_' . self::symbol($record->name());
		if (isset($layouts[$name])) return $layouts[$name];
		if (!in_array($record->kind, [record_kind::structure, record_kind::class_type], true)) Scalar_Lowering::unsupported($record);
		$fields = [];
		if (($parent = $type->base()) !== null) {
			$base = $this->collect_layout($parent, $layouts);
			if ($parent->declaration->method('__destruct') !== null
				|| in_array('shared', $base->fields, true)) Scalar_Lowering::unsupported($record);
			$fields[lowered_layout::BASE] = $base->name;
		}
		$slots = [];
		foreach ($record->methods as $method) {
			if (!$method->has_virtual_dispatch()) continue;
			if ($method->is_async || $method->returns_reference
				|| !in_array($method->return_type_def(), [type_void::instance(), type_int64::instance()], true)) Scalar_Lowering::unsupported($method);
			foreach ($method->parameters as $p) if ($p->type_def() !== type_int64::instance() || $p->mode !== passing_mode::value) Scalar_Lowering::unsupported($p);
			$key = '@method_' . $method->short_name;
			if ($method->is_override) {
				$ancestor = $type->base();
				while ($ancestor !== null && !isset($layouts['r_' . self::symbol($ancestor->name)]->slots[$key])) $ancestor = $ancestor->base();
				if ($ancestor !== null) continue;
			}
			$fields[$key] = 'method';
			$slots[$key] = Scalar_Lowering::signature($method);
		}
		foreach ($record->fields as $field) {
			$t = $field->type_def();
			if ($t instanceof record_type_definition) {
				$nested = $this->collect_layout($t, $layouts);
				if ($t->constructor() !== null || $t->declaration->method('__destruct') !== null || in_array('shared', $nested->fields, true)) Scalar_Lowering::unsupported($field);
				$fields[$field->short_name] = $nested->name;
				continue;
			}
			$fields[$field->short_name] = $t instanceof shared_record_type_definition ? 'shared' : (self::integer($t) ? 'i64' : Scalar_Lowering::unsupported($field));
		}
		return $layouts[$name] = $this->layouts[$name] ??= new lowered_layout($name, $fields, $slots);
	}

	/** STATIC METHODS */
	/** Keep simple identifiers readable and encode all qualified names without collisions. */
	public static function symbol(string $name): string
	{
		if (!str_contains($name, '\\') && !str_contains($name, '::') && !str_starts_with($name, 'Q_')) return $name;
		$parts = preg_split('/(\\\\|::)/', $name, flags: PREG_SPLIT_DELIM_CAPTURE);
		return 'Q_' . implode('_', array_map(static fn($part) => match ($part) {
			'\\' => 'ns',
			'::' => 'member',
			default => strlen($part) . '_' . $part,
		}, $parts));
	}

	/** All prepared union and intersection views keep one strong owner of the selected allocation. */
	public static function owner(type_definition $type): ?record_handle_definition
	{
		if ($type instanceof class_union_type_definition || $type instanceof intersection_type_definition) return $type->base;
		return $type instanceof record_handle_definition ? $type : null;
	}

	public static function handle(type_definition $type): bool
	{
		return $type instanceof owned_callable_type || self::owner($type) !== null;
	}

	public static function integer(type_definition $type): bool
	{
		return $type === type_int64::instance() || ($type instanceof enum_type_definition && $type->backing() === type_int64::instance());
	}

	/** Emit a definition only for a storage shape we implement. */
	public static function storage(ast_global_declaration $global): lowered_global
	{
		$value = $global->type_def()->evaluate_constant($global->initialization(), $global->initializer);
		if ($global->type_def() !== type_int64::instance() || !is_int($value)) Scalar_Lowering::unsupported($global);
		return new lowered_global('g_' . self::symbol($global->name()), $value);
	}
}
