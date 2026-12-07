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
	public function __construct(public Plain_Layout|Owner_Layout|Native_Layout|null $layout, public bool $reference = false, public bool $snapshot = false,
		public Plan_Kind $scalar = Plan_Kind::integer)
	{
		$this->indirect = !$reference && $layout !== null && ($layout instanceof Native_Layout || ($layout instanceof Plain_Layout && $layout->address_only) || $layout->bytes > 16);
		$this->kind = $reference || $this->indirect ? Plan_Kind::address : ($layout ? Plan_Kind::record : $scalar);
		$this->type = $this->indirect ? "ptr byval($layout->type) align 8" : ($reference ? 'ptr' : ($layout?->type ?? $this->kind->ir()));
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

	/** Validate the value or caller-owned address on each return edge. */
	public function check_return(Plan_Value $value): void
	{
		if ($this->result->reference) {
			$this->check_result($value);
			if ($this->result->scalar !== $value->pointee) throw new \LogicException('LLVM reference return mismatch');
			return;
		}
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
	/** @var array<int|string,Plain_Layout|Native_Layout> Canonical record and native value layouts. */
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
	/** @var array<string,array{ast_lambda_expression,Function_Abi}> Local lambda bodies awaiting emission. */
	public array $closures = [];

	/** CONSTRUCTOR */
	public function __construct(private Llvm_Module_Inputs $inputs)
	{
		$this->integer = new Abi_Slot(null);
	}

	/** METHODS */
	/** Record that the link needs the executable displacement to this source root. */
	public function source_path(php_source_path $location, ast_name_expression $site): string
	{
		$this->inputs->uses_source_path = true;
		return $location->relative_path($site->source()->path, $this->inputs->source_root);
	}

	public function case_value(ast_expression $expression): int
	{
		return $this->inputs->value($expression);
	}

	/** Keep opaque owner identity independent of embedded payload layouts. */
	public function layout(type_definition $type): Plain_Layout|Owner_Layout|Native_Layout|null
	{
		if ($type instanceof class_union_type_definition || $type instanceof intersection_type_definition) return $this->layout($type->base);
		if ($type instanceof owned_callable_type) return $this->layouts[$type->name] ??= new Native_Layout('callable', 8);
		if ($type instanceof boxed_type_definition) return $this->layouts[spl_object_id($type)] ??= new Native_Layout($type->name, 24);
		if ($type instanceof type_exception) return $this->layouts[spl_object_id($type)] ??= new Native_Layout('exception', 16);
		if ($type === type_string::instance()) return $this->layouts[spl_object_id($type)] ??= new String_Layout();
		if (($prefix = Native_Layout::carrier($type)) !== null) return $this->layouts[spl_object_id($type)] ??= new Native_Layout($prefix, 8);
		if (Native_Layout::record_map($type) || ($type instanceof application_collection_type && Native_Layout::vector($type) === 'vector_record')) {
			$record = $type->write_type();
			return $this->layouts[spl_object_id($type)] ??= new Record_Collection($this->layout($record), $record instanceof shared_record_type_definition ? $record->payload->declaration : $record->declaration, $type instanceof hash_type_definition, $type instanceof hash_type_definition && $type->key_type === type_int64::instance());
		}
		if (($prefix = Native_Layout::collection($type)) !== null) return $this->layouts[spl_object_id($type)] ??= new Native_Layout($prefix, $type instanceof hash_type_definition ? 8 : 24);
		if ($type instanceof integer_owner_type && $type->payload === type_int64::instance()) {
			return $this->owners[$type->name] ??= new Owner_Layout($type->family);
		}
		if ($type instanceof weak_record_type_definition && $type->payload->declaration->kind === record_kind::interface_type) {
			return $this->layouts[spl_object_id($type)] ??= new Native_Layout('weak_interface', 16);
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
		return $type === type_int64::instance() && !$reference ? $this->integer : new Abi_Slot($this->layout($type), $reference, scalar: Plan_Kind::scalar($type));
	}

	/** Classify a formal identically for named targets and indirect calls. */
	private function formal(type_definition $type, passing_mode $mode): Abi_Slot
	{
		$layout = $this->layout($type);
		return ($layout instanceof Owner_Layout || $layout instanceof Native_Layout || $layout?->members) && $mode === passing_mode::value
			? new Abi_Slot($layout, true, true) : $this->slot($type, $mode !== passing_mode::value);
	}

	/** The source callable signature supplies every indirect operand and the result transport. */
	public function callback(callback_type_definition $type, ast_call_expression $site): Function_Abi
	{
		$parameters = [];
		foreach ($type->inputs as $i => $input) {
			if (!self::word($input) && Plan_Kind::scalar($input) === Plan_Kind::integer && !$this->layout($input)) Function_Plan::unsupported($site);
			$parameters[] = $this->formal($input, $type->input_mode($i));
		}
		if (!self::word($type->result) && Plan_Kind::scalar($type->result) === Plan_Kind::integer && !$type->result instanceof type_void && !$this->layout($type->result)) Function_Plan::unsupported($site);
		return new Function_Abi('', $this->slot($type->result, $type->reference_origin !== null), $parameters);
	}

	/** Resolve the prepared declaration once per module. */
	public function signature(ast_function_declaration|ast_lambda_expression|null $function, ?string $local_name = null, ?Plain_Layout $receiver = null): Function_Abi
	{
		if ($function === null) return new Function_Abi('scalar_entry', $this->integer, []);
		$id = spl_object_id($function);
		if (isset($this->functions[$id])) return $this->functions[$id];
		if ($function->is_async
			|| (!self::word($function->return_type_def()) && Plan_Kind::scalar($function->return_type_def()) === Plan_Kind::integer && !$function->return_type_def() instanceof type_void && !$this->layout($function->return_type_def()))) Function_Plan::unsupported($function);
		$modes = '';
		$parameters = [];
		foreach ($function->parameters as $parameter) {
			if (!self::word($parameter->type_def()) && Plan_Kind::scalar($parameter->type_def()) === Plan_Kind::integer && !$this->layout($parameter->type_def())) Function_Plan::unsupported($parameter);
			$parameters[] = $this->formal($parameter->type_def(), $parameter->mode);
			$modes .= $parameter->mode === passing_mode::value ? 'v' : 'r';
			if ($parameter->type_def() instanceof intersection_type_definition) $modes .= '_' . bin2hex($parameter->type_def()->name) . '_';
		}
		if ($function instanceof ast_lambda_expression) {
			if ($local_name === null || ($function->type_def()->borrows_receiver && $receiver === null)) Function_Plan::unsupported($function);
			foreach ($function->captures as $capture) $parameters[] = $this->slot($capture->type_def(), true);
			if ($function->type_def()->borrows_receiver) $parameters[] = new Abi_Slot($receiver, true);
			$abi = new Function_Abi($local_name, $this->slot($function->return_type_def(), $function->returns_reference), $parameters);
			$this->closures[$local_name] = [$function, $abi];
			return $abi;
		}
		if ($function->has_receiver()) $parameters[] = new Abi_Slot($this->layout($function->parent->definition), true);
		$identity = $function->symbol_key();
		if ($function->instance !== null) $identity .= "\0" . $function->instance->called->declaration()->symbol_key();
		$name = 'scalar_' . bin2hex($identity) . '_' . $modes . ($function->returns_reference ? '_ref' : '');
		return $this->functions[$id] = new Function_Abi($name, $this->slot($function->return_type_def(), $function->returns_reference), $parameters);
	}

	/** STATIC METHODS */
	/** Word transport shared by machine integers, booleans and integer-backed enum values. */
	public static function word(type_definition $type): bool
	{
		return $type === type_int64::instance() || $type === type_bool::instance()
			|| ($type instanceof enum_type_definition && $type->backing() === type_int64::instance());
	}
}
