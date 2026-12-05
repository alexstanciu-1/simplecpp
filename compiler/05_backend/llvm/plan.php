<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Plans one prepared function body. No foreign bodies or compiler facts are retained. */
final class Function_Plan
{
	/** PROPERTIES */
	/** @var list<Plan_Step> Ordered operations with explicit control-flow edges. */
	public array $steps = [];
	/** @var list<Plan_Value> Function-lifetime slots, initialized at the source declaration. */
	public array $slots = [];
	/** @var list<Plan_Value> Inputs in formal order. */
	public array $inputs = [];
	/** @var array<int,Plan_Value> Binding identity to storage. */
	private array $locals = [];
	private int $next = 0;
	public readonly string $name;
	public readonly Llvm_Lifetime $life;
	/** @var array<string,string> Binary output constants. */
	public array $literals = [];
	/** @var array<string,Record_Collection> Concrete descriptors instantiated by this body. */
	public array $vectors = [];
	/** @var array<string,true> Interface tables referenced by conversions in this body. */
	public array $tables = [];
	public ?Plan_Value $receiver = null;

	/** CONSTRUCTOR */
	/** Build a complete plan before emitting anything. @param list<ast_statement> $statements */
	public function __construct(public readonly Function_Abi $abi, ?ast_function_declaration $function, array $statements, Llvm_Contracts $contracts)
	{
		$this->life = new Llvm_Lifetime();
		$this->name = $abi->name;
		foreach ($function?->parameters ?? [] as $i => $parameter) {
			$formal = $abi->parameters[$i];
			$ref = $formal->kind === Plan_Kind::address;
			$input = $this->temporary($formal->kind, $formal->layout, $ref ? $formal->scalar : Plan_Kind::integer);
			$this->inputs[] = $input;
			if ($ref) $this->locals[spl_object_id($parameter)] = $input;
			else $this->initialize($parameter, $input);
		}
		if ($function?->has_receiver()) {
			$this->inputs[] = $this->receiver = $this->temporary(Plan_Kind::address, $abi->parameters[count($function->parameters)]->layout);
		}
		$expressions = new Llvm_Expressions($this, $contracts);
		if ($function !== null && Ownership_Walk::forwards($function)) {
			Ownership_Walk::forward($function, $expressions);
			return;
		}
		if (!(new Llvm_Control($this, $expressions))->block($statements)) {
			if ($function !== null && !$function->return_type_def() instanceof type_void) throw new \RuntimeException('Fresh LLVM requires an explicit return');
			$this->steps[] = new Plan_Return(new Plan_Value(Plan_Kind::integer, '0'));
		}
	}

	/** METHODS */
	public function label_id(): int
	{
		return $this->next++;
	}

	public function bind(ast_local_binding $local, Plan_Value $address): void
	{
		$this->locals[spl_object_id($local)] = $address;
		$this->life->own($address, $this);
	}

	/** Reuse bounded immutable scalar register spellings without holding layouts or AST nodes. */
	public function temporary(Plan_Kind $kind, Plain_Layout|Owner_Layout|Native_Layout|null $layout = null, Plan_Kind $pointee = Plan_Kind::integer): Plan_Value
	{
		static $scalars = [];
		$id = $this->next++;
		if ($layout === null && $pointee === Plan_Kind::integer && $id < 128) return $scalars[$kind->value][$id] ??= new Plan_Value($kind, '%v' . $id);
		return new Plan_Value($kind, '%v' . $id, $layout, $pointee);
	}

	public function initialize(ast_local_binding $binding, Plan_Value $input): void
	{
		$address = $this->temporary(Plan_Kind::address, $input->layout, $input->kind === Plan_Kind::floating ? $input->kind : Plan_Kind::integer);
		$this->slots[] = $address;
		$this->locals[spl_object_id($binding)] = $address;
		$this->steps[] = new Plan_Store($input, $address);
		$this->life->own($address, $this);
	}

	public function address(?ast_local_binding $binding): Plan_Value
	{
		return ($binding === null ? null : ($this->locals[spl_object_id($binding)] ?? null))
			?? throw new \RuntimeException('Fresh LLVM requires a local or parameter');
	}

	public function read(Plan_Value $address): Plan_Value
	{
		$value = $this->temporary($address->layout ? Plan_Kind::record : $address->pointee, $address->layout);
		$this->steps[] = new Plan_Load($value, $address);
		return $value;
	}

	/** STATIC METHODS */
	public static function unsupported(ast_node $node): never
	{
		throw new diagnostic($node->source(), $node->byte_start(), 'Fresh LLVM does not support ' . $node::class);
	}
}
