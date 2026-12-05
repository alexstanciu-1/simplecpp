<?php

declare(strict_types=1);
namespace scpp\compiler;

/** One transport decision consumed by definitions, declarations and calls. */
final readonly class Abi_Slot
{
	public Plan_Kind $kind;
	public string $type;
	public bool $indirect;

	/** Classify the private plain-record ABI independently of memory layout. */
	public function __construct(public Plain_Layout|Owner_Layout|Native_Layout|null $layout, bool $reference = false, public bool $snapshot = false,
		public Plan_Kind $scalar = Plan_Kind::integer)
	{
		$this->indirect = !$reference && $layout !== null && ($layout instanceof Native_Layout || ($layout instanceof Plain_Layout && $layout->address_only) || $layout->bytes > 16);
		$this->kind = $reference || $this->indirect ? Plan_Kind::address : ($layout ? Plan_Kind::record : $scalar);
		$this->type = $this->indirect ? "ptr byval($layout->type) align 8" : ($reference ? 'ptr' : ($layout?->type ?? $this->kind->value));
	}
}

/** Immutable native signature. There is no reference to a foreign body. */
final readonly class Function_Abi
{
	/** PROPERTIES */
	public string $returns;
	public string $destination;
	public string $declaration;

	/** CONSTRUCTOR */
	/** @param list<Abi_Slot> $parameters */
	public function __construct(public string $name, public Abi_Slot $result, public array $parameters)
	{
		$this->returns = $result->indirect ? 'void' : $result->type;
		$this->destination = $result->indirect ? 'ptr sret(' . $result->layout->type . ') align 8' : '';
		$types = array_column($parameters, 'type');
		if ($this->destination !== '') array_unshift($types, $this->destination);
		$this->declaration = "declare $this->returns @$name(" . implode(', ', $types) . ")\n";
	}

	/** METHODS */
	public function check_result(Plan_Value $value): void
	{
		if ($value->kind !== $this->result->kind || $value->layout !== $this->result->layout) throw new \LogicException('LLVM ABI result mismatch');
	}

	public function check_return(Plan_Value $value): void
	{
		$layout = $this->result->layout;
		if ($value->layout !== $layout || $value->kind !== (($layout instanceof Native_Layout || ($layout instanceof Plain_Layout && $layout->address_only)) ? Plan_Kind::address : ($layout ? Plan_Kind::record : $this->result->scalar))) throw new \LogicException('LLVM ABI return mismatch');
	}

	/** Bind a definition or call to the same formal transport list. @param list<Plan_Value> $values */
	public function bind(array $values, string $destination): string
	{
		$args = $this->destination === '' ? [] : ["$this->destination $destination"];
		if (count($values) !== count($this->parameters)) throw new \LogicException('LLVM ABI arity mismatch');
		foreach ($values as $i => $value) {
			$formal = $this->parameters[$i];
			if ($formal->kind !== $value->kind || $formal->layout !== $value->layout || ($formal->kind === Plan_Kind::address && $formal->scalar !== $value->pointee)) throw new \LogicException('LLVM ABI argument mismatch');
			$args[] = $formal->type . ' ' . $value->name;
		}
		return implode(', ', $args);
	}
}

/** Intern layouts and declaration contracts for the current source unit only. */
final class Llvm_Contracts
{
	/** PROPERTIES */
	/** @var array<int,Plain_Layout> */
	private array $layouts = [];
	/** @var array<int,true> Record layouts currently being expanded. */
	private array $expanding = [];
	/** @var array<string,Owner_Layout> Canonical handle identities. */
	private array $owners = [];
	/** @var array<int,Interface_Layout> Canonical views shared by nullable and required owners. */
	private array $views = [];
	/** @var array<int,Function_Abi> */
	private array $functions = [];
	private readonly Abi_Slot $integer;

	/** CONSTRUCTOR */
	public function __construct(private Llvm_Module_Inputs $inputs)
	{
		$this->integer = new Abi_Slot(null);
	}

	/** METHODS */
	public function case_value(ast_expression $expression): int
	{
		return $this->inputs->value($expression);
	}

	/** Keep opaque owner identity independent of embedded payload layouts. */
	public function layout(type_definition $type): Plain_Layout|Owner_Layout|Native_Layout|null
	{
		if ($type instanceof type_exception) return $this->layouts[spl_object_id($type)] ??= new Native_Layout('exception', 16);
		if ($type === type_string::instance()) return $this->layouts[spl_object_id($type)] ??= new String_Layout();
		if (($prefix = Native_Layout::carrier($type)) !== null) return $this->layouts[spl_object_id($type)] ??= new Native_Layout($prefix, 8);
		if (Native_Layout::record_map($type) || ($type instanceof application_collection_type && Native_Layout::vector($type) === 'vector_record')) {
			$record = $type->write_type();
			return $this->layouts[spl_object_id($type)] ??= new Record_Collection($this->layout($record), $record instanceof shared_record_type_definition ? $record->payload->declaration : $record->declaration, $type instanceof hash_type_definition);
		}
		if (($prefix = Native_Layout::collection($type)) !== null) return $this->layouts[spl_object_id($type)] ??= new Native_Layout($prefix, $type instanceof hash_type_definition ? 8 : 24);
		if ($type instanceof integer_owner_type && $type->payload === type_int64::instance()) {
			return $this->owners[$type->name] ??= new Owner_Layout($type->family);
		}
		if ($type instanceof weak_record_type_definition) return $this->owners[$type->name] ??= new Owner_Layout('weak');
		if ($type instanceof shared_record_type_definition) {
			if ($type->payload->declaration->kind === record_kind::interface_type) {
				return $this->views[spl_object_id($type->payload)] ??= new Interface_Layout($type->payload->declaration);
			}
			return $this->owners['shared:' . $type->payload->declaration->symbol_key()] ??= new Owner_Layout('shared');
		}
		if (!$type instanceof record_type_definition) return null;
		$id = spl_object_id($type);
		if (isset($this->layouts[$id])) return $this->layouts[$id];
		if (isset($this->expanding[$id])) Function_Plan::unsupported($type->declaration);
		$this->expanding[$id] = true;
		try {
			return $this->layouts[$id] = new Plain_Layout($type->declaration, $this->inputs, $this);
		} finally {
			unset($this->expanding[$id]);
		}
	}

	private function slot(type_definition $type, bool $reference = false): Abi_Slot
	{
		return $type === type_int64::instance() && !$reference ? $this->integer : new Abi_Slot($this->layout($type), $reference, scalar: $type === type_float64::instance() ? Plan_Kind::floating : Plan_Kind::integer);
	}

	/** Resolve the prepared declaration once per module. */
	public function signature(?ast_function_declaration $function): Function_Abi
	{
		if ($function === null) return new Function_Abi('scalar_entry', $this->integer, []);
		$id = spl_object_id($function);
		if (isset($this->functions[$id])) return $this->functions[$id];
		if ($function->is_async || $function->returns_reference || $function->instance !== null
			|| (!self::word($function->return_type_def()) && $function->return_type_def() !== type_float64::instance() && !$function->return_type_def() instanceof type_void && !$this->layout($function->return_type_def())) || $function->variadic_slot() !== null) Function_Plan::unsupported($function);
		$modes = '';
		$parameters = [];
		foreach ($function->parameters as $parameter) {
			if ((!self::word($parameter->type_def()) && $parameter->type_def() !== type_float64::instance() && !$this->layout($parameter->type_def()))
				|| ($parameter->default_value !== null && !$parameter->default_value instanceof ast_integer_expression)) Function_Plan::unsupported($parameter);
			$layout = $this->layout($parameter->type_def());
			$parameters[] = ($layout instanceof Owner_Layout || $layout instanceof Native_Layout || $layout?->members) && $parameter->mode === passing_mode::value
				? new Abi_Slot($layout, true, true) : $this->slot($parameter->type_def(), $parameter->mode !== passing_mode::value);
			$modes .= $parameter->mode === passing_mode::value ? 'v' : 'r';
		}
		if ($function->has_receiver()) $parameters[] = new Abi_Slot($this->layout($function->parent->definition), true);
		$name = 'scalar_' . bin2hex($function->symbol_key()) . '_' . $modes;
		return $this->functions[$id] = new Function_Abi($name, $this->slot($function->return_type_def()), $parameters);
	}

	/** STATIC METHODS */
	/** Word transport shared by machine integers, booleans and integer-backed enum values. */
	public static function word(type_definition $type): bool
	{
		return $type === type_int64::instance() || $type === type_bool::instance()
			|| ($type instanceof enum_type_definition && $type->backing() === type_int64::instance());
	}
}
