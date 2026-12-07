<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Concrete field types in storage order. Names are retained for symbolic projections. */
final readonly class lowered_layout
{
	/** @var array<string,int> */
	public array $indices;

	/** @param array<string,string> $fields */
	public function __construct(public string $name, public array $fields)
	{
		$this->indices = array_flip(array_keys($fields));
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

/** Translate prepared declaration identities and memoize concrete layouts for this lowering pass. */
final class Lowered_Declarations
{
	/** PROPERTIES */
	/** @var array<string,lowered_layout> */
	private array $layouts = [];
	/** @var array<string,array<string,lowered_layout>> Embedded layouts in declaration order. */
	public array $required_layouts = [];
	/** @var array<string,lowered_destructor> */
	public array $destructors = [];
	/** @var array<string,lowered_constant> */
	public array $constants = [];

	/** METHODS */
	/** Collect embedded layouts before their parent, recording only this body's actual dependencies. */
	public function layout(record_type_definition $type, scalar_function $fn): lowered_layout
	{
		$name = 'r_' . self::symbol($type->declaration->name());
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
		if ($record->method('__destruct') !== null || $record->base_reference !== null || $record->kind !== record_kind::structure || $type->constructor() !== null) Scalar_Lowering::unsupported($record);
		$fields = [];
		foreach ($record->fields as $field) {
			$t = $field->type_def();
			$fields[$field->short_name] = $t instanceof record_type_definition ? $this->collect_layout($t, $layouts)->name
				: (self::integer($t) ? 'i64' : Scalar_Lowering::unsupported($field));
		}
		return $layouts[$name] = $this->layouts[$name] ??= new lowered_layout($name, $fields);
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
