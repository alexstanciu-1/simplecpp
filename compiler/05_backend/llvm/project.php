<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Publish one LLVM module per active source key and retain preparation across build requests. */
final class Llvm_Project
{
	private ?compilation_session $session = null;
	private ?string $previous_entry = null;
	private readonly Project_Compiler $compiler;

	public function __construct(private readonly string $application, private readonly entry_target $target,
		private readonly string $directory)
	{
		$this->compiler = new Project_Compiler();
	}

	/** Lower dirty units before publishing any file. The returned module map is the complete current link input set.
	 * @return array<string,mixed> */
	public function run(): array /** array<string,mixed> */
	{
		$this->session = $this->compiler->frontend($this->application, $this->session, $this->directory);
		$session = $this->session;
		try {
			$report = Incremental_Preparation::prepare($session, $this->target);
			$entry = $session->entry_key();
			$changed = $session->preparation_work->emission_sources();
			$modules = $rendered = [];
			foreach ($session->files() as $key => $file) {
				$path = $this->directory . '/' . hash('sha256', $key) . '.ll';
				$modules[$key] = $path;
				$role_changed = ($key === $entry) !== ($key === $this->previous_entry);
				if (!isset($changed[$key]) && !$role_changed && is_file($path)) continue;
				$rendered[$key] = $key === $entry ? Llvm_Entry::emit(new prepared_entry($file, $this->target))
					: Llvm_Unit::definitions($file);
			}
			foreach ($rendered as $key => $text) Cpp_Publication::write($modules[$key], $text);
			$session->preparation_work->complete_emission();
			$this->previous_entry = $entry;
		}
		catch (\Throwable $error) {
			Generation_Cleanup::failed($session);
			throw $error;
		}
		Generation_Cleanup::close($session);
		return $report + ['rendered' => array_keys($rendered), 'modules' => $modules];
	}
}

/** Cross-unit functions pass source int by value as i64 and return strings through the caller frame. */
final class Llvm_Unit
{
	/** Both caller and provider derive this symbol solely from the prepared declaration contract. */
	public static function symbol(ast_function_declaration $function): string
	{
		if ($function->is_implicit_entry || $function->parent instanceof ast_method_owner
			|| $function->is_async || $function->returns_reference || !in_array($function->return_type_def(), [type_int64::instance(), type_string::instance()], true)) {
			throw new \RuntimeException('LLVM requires a free function returning int or string');
		}
		if ($function->parameters !== []) {
			if ($function->return_type_def() !== type_int64::instance()) throw new \RuntimeException('Expected an int result');
			foreach ($function->parameters as $parameter) {
				if ($parameter->type_def() !== type_int64::instance() || $parameter->mode !== passing_mode::value
					|| $parameter->default_value !== null || $parameter->type_reference instanceof ast_variadic_type_reference) {
					throw new \RuntimeException('LLVM parameters must be required int values');
				}
			}
			// Preserve the one-parameter ABI and distinguish wider signatures at link time.
			$arity = count($function->parameters);
			$prefix = $arity === 1 ? 'scpp_i64_fn_' : "scpp_i64_{$arity}_fn_";
			return $prefix . bin2hex($function->symbol_key());
		}
		$prefix = $function->return_type_def() === type_string::instance() ? 'scpp_str_fn_' : 'scpp_fn_';
		return $prefix . bin2hex($function->symbol_key());
	}

	/** Emit external definitions from bodies belonging to this source only. */
	public static function definitions(ast_file_node $file): string
	{
		$text = '';
		$defined = [];
		$emitter = new Llvm_String_Body();
		foreach ($file->declaration_nodes as $function) {
			if (!$function instanceof ast_function_declaration) throw new \RuntimeException('Expected an LLVM free function');
			$symbol = self::symbol($function);
			$body = $function->body();
			$body->require_prepared();
			$defined[$symbol] = true;
			if ($function->return_type_def() === type_string::instance()) {
				$text .= $emitter->string_function($body, $symbol);
				continue;
			}
			$return = $body->statements[0] ?? null;
			if (count($body->statements) !== 1 || !$return instanceof ast_return_statement
				|| $return->conversion() !== value_conversion::identity) {
				throw new \RuntimeException('LLVM int function requires a single int return');
			}
			$value = $return->value;
			$operand = $value instanceof ast_integer_expression ? (string)$value->integer() : null;
			$inputs = [];
			foreach ($function->parameters as $index => $parameter) {
				$name = "%arg$index";
				$inputs[] = "i64 $name";
				if ($value instanceof ast_name_expression && $value->refers_to($parameter)) $operand = $name;
			}
			if ($operand === null) throw new \RuntimeException('LLVM int function must return an integer literal or an int parameter');
			$signature = implode(', ', $inputs);
			$text .= "define i64 @$symbol($signature) {\n  ret i64 $operand\n}\n";
		}
		return $emitter->provider_header($defined) . $text;
	}
}
