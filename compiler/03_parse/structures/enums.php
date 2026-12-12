<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Compile-time type operand, e.g. Kind::class; never a runtime string or value. */
final class ast_type_marker extends ast_expression
{
	public private(set) string $name;

	public function __construct(string $name, int $start /** uint32 */, int $end /** uint32 */)
	{
		parent::__construct($start, $end);
		$this->name = $name;
	}
}

/** One owned named case; its literal AST owns the checked backing value, e.g. case Number = 300. */
final class ast_enum_case extends ast_node implements ast_declaration_interface, name_binding
{
	use direct_name_target;

	use ast_declaration;

	public private(set) ast_expression $initializer;

	public function __construct(string $name, ast_expression $initializer, int $start /** uint32 */, int $end /** uint32 */)
	{
		parent::__construct($start, $end);
		$this->short_name = $name;
		$this->namespace = null;
		$this->initializer = $initializer;
		$initializer->attach($this, observe: true);
	}

	public function duplicate_category(): declaration_duplicate_category
	{
		return declaration_duplicate_category::enum_case;
	}

	public function symbol_key(): string
	{
		return $this->short_name;
	}
}

/** One positional payload declaration, e.g. string $label. */
final class ast_enum_payload extends ast_node
{
	/** Prepared binding and construction type. Null until the declaring layout resolves it. */
	public private(set) ?type_definition $type = null;

	public function __construct(public private(set) ast_type_reference $written, public private(set) ?string $name,
		int $end /** uint32 */)
	{
		parent::__construct($written->start, $end);
		$written->attach($this);
	}

	public function settle_type(type_definition $type): void
	{
		$this->type = $type;
	}
}

/** An unbacked enum case with zero or more positional payloads, e.g. Formula(int, string). */
final class ast_payload_enum_case extends ast_node
{
	/** @param list<ast_enum_payload> $payloads */
	public function __construct(public private(set) string $name, public private(set) int $tag /** uint32 */,
		public private(set) array $payloads /** list<ast_enum_payload> */, int $start /** uint32 */, int $end /** uint32 */)
	{
		parent::__construct($start, $end);
		$this->attach_children($payloads);
	}
}

/** An unbacked enum uses inline value storage and owns a closed set of cases. */
final class ast_payload_enum_declaration extends ast_record_declaration
{
	/** @var array<string,ast_payload_enum_case> */
	public private(set) array $variants;

	/** @param array<string,ast_payload_enum_case> $variants */
	public function __construct(string $name, ?string $namespace, array $variants,
		int $start /** uint32 */, int $end /** uint32 */)
	{
		parent::__construct($name, $namespace, [], $start, $end);
		$this->variants = $variants;
		foreach ($variants as $variant) $variant->attach($this);
	}
}

/** Nominal backed enum; cases are owned here, never published as namespace constants. */
class ast_enum_declaration extends ast_node implements ast_method_owner
{
	use ast_declaration;
	use ast_methods;

	/** PROPERTIES */
	public private(set) ?ast_type_reference $backing;
	/** @var ast_enum_case[] Owning name index in source order; duplicate chains belong to this declaration. */
	public private(set) array $cases /** array<string,ast_enum_case> */;
	public private(set) enum_type_definition $definition;

	/** CONSTRUCTOR */
	/** @param ast_enum_case[] $cases @param ast_record_member[] $members */
	public function __construct(string $name, ?string $namespace, ?ast_type_reference $backing,
		array $cases /** array<string,ast_enum_case> */, int $start /** uint32 */, int $end /** uint32 */, array $members /** list<ast_record_member> */ = [])
	{
		parent::__construct($start, $end);
		$this->short_name = $name;
		$this->namespace = $namespace;
		$methods = [];
		foreach ($members as $member) {
			$member->attach($this);
			if ($member instanceof ast_function_declaration) $methods[$member->short_name] ??= $member;
		}
		$this->methods = $methods;
		$this->backing = $backing;
		$backing?->attach($this);
		$this->cases = $cases;
		foreach ($cases as $head) {
			for ($case = $head; $case !== null; $case = $case->duplicate_element()) $case->attach($this);
		}
		$this->definition = new enum_type_definition($this);
	}

	/** METHODS */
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
		return $this->start + 1;
	}

	public function type_definition(): type_definition
	{
		return $this->definition;
	}
}

/** Only enums whose values depend on another declaration subscribe to its edits. */
final class ast_dependent_enum extends ast_enum_declaration implements dependency_watcher
{
	private ?Dependency_Watches $watches = null;
	private ?symbol_entry $entry = null;

	public function begin_evaluation(scope $symbols, Dependency_Watches $dependencies): void
	{
		$this->watches?->forget($this);
		$this->watches = $dependencies;
		$this->entry = $symbols->entry($this->symbol_key());
	}

	public function dependency_source_key(): string
	{
		return $this->source()->path;
	}

	public function invalidate_dependencies(): void
	{
		$this->definition->invalidate_storage();
		$this->watches->changed($this->entry);
	}
}
