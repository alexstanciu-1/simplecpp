<?php

declare(strict_types=1);
namespace scpp\compiler;

/** An embedded integer can be referenced by identity without emitting storage. */
final readonly class lowered_constant
{
	public function __construct(public int $value)
	{
	}

	public function dump(): string
	{
		return "constant.i64 $this->value\n";
	}
}

/** Prepared-generation owner of pending bodies. The units handed to emitters contain only lowered contracts and bodies. */
final class Lowering_Publication
{
	/** PROPERTIES */
	/** @var array<string,structured_unit> */
	public array $units = [];
	/** @var array<string,array<string,ast_function_declaration>> */
	private array $pending = [];
	/** @var array<int,scalar_signature> */
	private array $signatures = [];
	/** @var array<string,ast_function_declaration> */
	private array $destructors = [];
	private Lowered_Declarations $layouts;

	/** CONSTRUCTOR */
	/** Publish every contract before a caller can request a body. */
	public function __construct(private readonly prepared_entry|prepared_program $prepared)
	{
		$prepared->require_prepared();
		$entry = $prepared instanceof prepared_entry ? $prepared : $prepared->entry;
		if ($entry->target->digits !== 31 || !$entry->file->main()?->is_implicit_entry) throw new \RuntimeException('Expected 32-bit entry');
		$this->layouts = new Lowered_Declarations();
		foreach ($prepared instanceof prepared_entry ? ['' => $entry->file] : $prepared->files as $path => $file) {
			$unit = $this->units[$path] = new structured_unit();
			foreach ($file->declaration_nodes as $decl) {
				if ($decl instanceof ast_function_declaration) {
					if ($decl->is_destructor()) continue;
					if ($decl->parent instanceof ast_method_owner && !$decl->is_static) Scalar_Lowering::unsupported($decl);
					foreach ($decl->is_static ? $file->static_implementations($decl) : [$decl] as $fn) {
						$signature = $this->signatures[spl_object_id($fn)] = Scalar_Lowering::signature($fn);
						$key = $fn->symbol_key();
						$unit->symbols[$key] = new structured_function_symbol($signature);
						$this->pending[$path][$key] = $fn;
					}
				} elseif ($decl instanceof ast_record_declaration) {
					$required = [];
					$method = $decl->method('__destruct');
					if ($method !== null) {
						$symbol = $this->layouts->destructors[$decl->name()] = new lowered_destructor($decl);
						$this->destructors[$decl->name()] = $method;
					} else {
						$layout = $this->layouts->collect_layout($decl->definition, $required);
						$this->layouts->required_layouts[$layout->name] = $required;
						$symbol = new structured_record_symbol($layout, $required);
					}
					$unit->symbols[$decl->symbol_key()] = $symbol;
				} elseif ($decl instanceof ast_global_declaration) $unit->symbols[$decl->symbol_key()] = Lowered_Declarations::storage($decl);
				elseif ($decl instanceof ast_constant_declaration && is_int($value = $decl->constant())) {
					$key = $decl->symbol_key();
					$unit->symbols[$key] = $this->layouts->constants[$key] = new lowered_constant($value);
				}
				elseif ($decl instanceof ast_enum_declaration) {
					foreach ($decl->cases as $case) {
						if (!$case->initializer instanceof ast_integer_expression) Scalar_Lowering::unsupported($case);
						$key = 'case:' . $decl->name() . '::' . $case->short_name;
						$unit->symbols[$key] = $this->layouts->constants[$key] = new lowered_constant($case->initializer->integer());
					}
				} else Scalar_Lowering::unsupported($decl);
			}
		}
	}

	/** METHODS */
	/** Request one body from this exact prepared generation. */
	public function body(string $path, string $key): scalar_function
	{
		$this->prepared->require_prepared();
		return $this->lower($path, $key);
	}

	private function lower(string $path, string $key): scalar_function
	{
		$symbol = $this->units[$path]->symbols[$key];
		if (!isset($symbol->body)) {
			$symbol->body = (new Scalar_Function_Lowering($this->signatures, $this->layouts))->body($this->pending[$path][$key]);
		}
		return $symbol->body;
	}

	/** @return array<string,structured_unit> Complete a synchronous lowering batch against one verified generation. */
	public function finish(): array
	{
		$this->prepared->require_prepared();
		foreach ($this->destructors as $name => $method) {
			$drop = $this->layouts->destructors[$name];
			if (!isset($drop->outputs)) $drop->lower($method);
		}
		foreach ($this->pending as $path => $functions) {
			foreach ($functions as $key => $_) $this->lower($path, $key);
		}
		return $this->units;
	}
}
