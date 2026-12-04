<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Publish one LLVM module per active source key and retain preparation across build requests. */
final class Llvm_Project
{
	private ?compilation_session $session = null;
	private readonly Project_Compiler $compiler;
	private ?string $published = null;
	private bool $partial = false;
	private ?string $context = null;
	private ?string $facts_hash = null;
	private readonly \WeakMap $inventories;
	/** @var array<string,array{array,string}> Stable identities of modules verified in this resident process. */
	private array $verified_ir = [];

	public function __construct(private readonly string $application, private entry_target $target,
		private readonly string $directory, private readonly ?string $facts = null)
	{
		$this->compiler = new Project_Compiler();
		$this->inventories = new \WeakMap();
	}

	/** Serialize publishers of the same output directory, including independent one-shot builds. */
	public function run(?\Closure $on_body = null, bool $rescan = false): array
	{
		if (!is_dir($this->directory) && !@mkdir($this->directory, 0777, true) && !is_dir($this->directory)) {
			throw new \RuntimeException('Cannot create LLVM output directory');
		}
		$lock = fopen($this->directory . '/.llvm-state.lock', 'c');
		if (!$lock || !flock($lock, LOCK_EX)) throw new \RuntimeException('Cannot lock LLVM output');
		try {
			return $this->build($on_body, $rescan);
		} finally {
			fclose($lock);
		}
	}

	/** Recheck bytes if the inode changed or the PHP stat clock could conceal a same-second edit. */
	private function verified(string $path, string $expected): bool
	{
		$before = time();
		$stat = @stat($path);
		if ($stat === false) return false;
		$identity = [$stat['dev'], $stat['ino'], $stat['size'], $stat['ctime'], $stat['mtime']];
		if (($this->verified_ir[$path] ?? null) === [$identity, $expected]) return true;
		unset($this->verified_ir[$path]);
		if (hash_file('sha256', $path) !== $expected) return false;
		if (!Project_Changes::needs_confirmation($stat['ctime'], $before)) $this->verified_ir[$path] = [$identity, $expected];
		return true;
	}

	/** Publish one revision, retrying with complete source trees when preparation needs a projected body.
	 * @return array<string,mixed>
	 */
	private function build(?\Closure $on_body, bool $rescan, bool $allow_projection = true): array
	{
		$start = hrtime(true);
		clearstatcache();
		if ($rescan) $this->verified_ir = [];
		if ($this->facts !== null) {
			$hash = Project_Changes::digest($this->facts);
			if ($this->facts_hash !== $hash) {
				$this->target = Native_Target::load($this->facts);
				$this->facts_hash = $hash;
			}
		}
		$old = Llvm_State::load($this->directory);
		if ($this->published !== ($old['id'] ?? null)) $this->session = null;
		$cold = $this->session === null;
		$projected = [];
		$session = null;
		if ($cold && $old !== null) {
			$candidate = (new Module_Loader())->load($this->application, $this->directory);
			if ($candidate->entry->expressions === null && Llvm_State::context($candidate, $this->target, $this->facts_hash) === $old['context']) {
				$hit = Llvm_State::unchanged($candidate, $old, $this->directory);
				if ($hit !== null) {
					$this->published = $old['id'];
					return $hit + ['frontend_ms' => (hrtime(true) - $start) / 1e6, 'prepare_ms' => 0, 'emit_ms' => 0];
				}
				if ($allow_projection) {
					$read = function(string $key, source_file $source, Source_Frontend $frontend) use ($old, $candidate, &$projected): ast_file_node {
						$prior = $old['files'][$key] ?? null;
						if (($prior['declarations'] ?? null) !== null && $source->flavor->value === $prior['flavor']
							&& hash('sha256', $source->content) === $prior['bytes']) {
							$source = new source_file($source->path, $prior['declarations'], $source->flavor, $source->logical_path);
							$projected[$key] = true;
						}
						$file = $frontend->collect($source, availability: $candidate->type_availability);
						if (isset($projected[$key])) $this->inventories[$file] = $prior;
						return $file;
					};
					$session = (new Incremental_Frontend())->collect($candidate, confirm_recent: true, collect_source: $read);
				}
			}
		}
		$session ??= $this->compiler->frontend($this->application, $this->session, $this->directory, rescan: $rescan, confirm_recent: true);
		// Projected trees live only for this check. They must never become the previous full frontend generation.
		$this->session = $projected ? null : $session;
		$context = Llvm_State::context($session, $this->target, $this->facts_hash);
		if (!$cold && $this->context !== $context) {
			$this->session = $session = $this->compiler->frontend($this->application, null, $this->directory);
			$cold = true;
		}
		$this->context = $context;
		$compatible = $old !== null && $old['context'] === $context;
		$files = $modules = $repair = [];
		foreach ($session->files() as $key => $file) {
			$files[$key] = $this->inventories[$file] ??= Llvm_State::inventory($file);
			$modules[$key] = $this->directory . '/' . hash('sha256', $key) . '.ll';
			if (!$compatible || !isset($old['ir'][$key]) || !$this->verified($modules[$key], $old['ir'][$key])) $repair[$key] = true;
		}
		$changes = Llvm_State::changes($old['files'] ?? [], $files);
		$required = ($cold || $this->partial) && $compatible && $session->entry->expressions === null
			? Llvm_State::required($old, $files, $changes, $repair) : null;
		if ($projected && ($required === null || array_intersect_key($required, $projected)
			|| $changes['symbols']['changed'] || $changes['symbols']['added'] || $changes['symbols']['removed'])) {
			return $this->build($on_body, $rescan, false);
		}
		foreach ($required ?? [] as $key => $_) $session->preparation_work->change_source($key);
		$partial = $required !== null;
		try {
			$prepare_start = hrtime(true);
			if ($partial && !$required) {
				$report = ['prepared' => 0, 'reused' => $session->preparation_work->body_count()];
			} else {
				$report = Incremental_Preparation::prepare($session, $this->target, $on_body, $required);
			}
			$prepare_ms = (hrtime(true) - $prepare_start) / 1e6;
			$changed = $required ?? ($session->preparation_work->emission_sources() + $repair);
			if (!$partial && ($cold || $this->partial || !$compatible)) $changed = array_fill_keys(array_keys($session->files()), true);
			$emit_start = hrtime(true);
			$embedded = array_intersect_key($old['embedded_enum_cases'] ?? [], $modules);
			$rendered = [];
			foreach ($session->files() as $key => $file) {
				if (!isset($files[$key])) {
					$files[$key] = Llvm_State::inventory($file);
					$modules[$key] = $this->directory . '/' . hash('sha256', $key) . '.ll';
				}
				if (!isset($changed[$key])) continue;
				$enums = new Llvm_Embedded_Enums();
				$rendered[$key] = $key === $session->entry_key() ? Llvm_Entry::emit(new prepared_entry($file, $this->target), $enums)
					: Llvm_Unit::definitions($file, enums: $enums);
				$embedded[$key] = $enums->cases;
			}
			$emit_ms = (hrtime(true) - $emit_start) / 1e6;
			$ir = array_intersect_key($old['ir'] ?? [], $modules);
			foreach ($rendered as $key => $text) {
				Cpp_Publication::write($modules[$key], $text);
				$ir[$key] = hash('sha256', $text);
			}
			$id = Llvm_State::digest([$context, $files, $ir]);
			if ($id !== ($old['id'] ?? null)) {
				$dependencies = $session->dependency_watches->source_dependencies($session->scope);
				if ($partial) $dependencies = array_intersect_key($dependencies, $required) + array_diff_key($old['dependencies'], $required);
				Llvm_State::save($this->directory, ['id' => $id, 'context' => $context, 'files' => $files, 'ir' => $ir, 'dependencies' => $dependencies, 'embedded_enum_cases' => $embedded]);
			}
			foreach (array_diff_key($old['ir'] ?? [], $modules) as $key => $_) {
				$obsolete = $this->directory . '/' . hash('sha256', $key) . '.ll';
				unset($this->verified_ir[$obsolete]);
				if (is_file($obsolete)) unlink($obsolete);
			}
			$this->published = $id;
			$this->partial = $partial;
			$session->preparation_work->complete_emission();
		} catch (\Throwable $error) {
			Generation_Cleanup::failed($session);
			// A partial graph cannot prove the validity of retained facts after a failed revision.
			if ($partial || $this->partial) $this->session = null;
			if ($projected && $error instanceof \RuntimeException) return $this->build($on_body, $rescan, false);
			throw $error;
		}
		if ($partial) Generation_Cleanup::cached($session);
		else Generation_Cleanup::close($session);
		return $report + ['declaration_only_units' => count($projected), 'frontend_ms' => ($prepare_start - $start) / 1e6, 'prepare_ms' => $prepare_ms, 'emit_ms' => $emit_ms, 'rendered' => array_keys($rendered), 'modules' => $modules,
			'changes' => $changes, 'state_id' => $id, 'resumed' => $partial];
	}
}

/** Cross-unit functions pass source int by value as i64 and return strings through the caller frame. */
final class Llvm_Unit
{
	/** Record arguments travel through the general argument frame. */
	public static function uses_record_frame(ast_function_declaration $function): bool
	{
		if ($function->has_receiver()) return true;
		foreach ($function->parameters as $parameter) {
			if (Llvm_Records::payload($parameter->type_def()) !== null || Llvm_Records::collection($parameter->type_def()) !== null) return true;
		}
		return false;
	}

	/** Both caller and provider derive this symbol solely from the prepared declaration contract. */
	public static function symbol(ast_function_declaration $function): string
	{
		if ($function->parent instanceof ast_method_owner && (!$function->parent instanceof ast_record_declaration
			|| !$function->has_receiver() || ($function->has_virtual_dispatch() && $function->parent->kind !== record_kind::interface_type
				&& !$function->parent->definition->interface_requirements($function->short_name)) || $function->is_constructor() || $function->is_destructor())) {
			throw new \RuntimeException('LLVM requires a direct instance method');
		}
		if ($function->is_implicit_entry
			|| $function->is_async || $function->returns_reference) {
			throw new \RuntimeException('LLVM requires a synchronous function returning by value');
		}
		$result = $function->return_type_def();
		if ($result instanceof type_void && !self::uses_record_frame($function)) {
			$parameter = $function->parameters[0] ?? null;
			if (count($function->parameters) !== 1 || $parameter->type_def() !== type_string::instance()
				|| $parameter->mode !== passing_mode::reference || $parameter->default_value !== null
				|| $parameter->type_reference instanceof ast_variadic_type_reference) {
				throw new \RuntimeException('LLVM void functions require one mutable string reference');
			}
			return 'scpp_void_str_ref_fn_' . bin2hex($function->symbol_key());
		}
		if ($result instanceof integer_owner_type || Llvm_Records::collection($result) !== null || Llvm_Records::payload($result) !== null || (($result instanceof type_void || $result === type_string::instance()) && self::uses_record_frame($function))) {
			$kinds = [];
			foreach ($function->parameters as $parameter) {
				$type = $parameter->type_def();
				if (($type !== type_int64::instance() && $type !== type_string::instance() && !$type instanceof integer_owner_type && Llvm_Records::collection($type) === null && Llvm_Records::payload($type) === null)
					|| ($type === type_int64::instance() && $parameter->mode !== passing_mode::value)
					|| $parameter->default_value !== null || $parameter->type_reference instanceof ast_variadic_type_reference) {
					throw new \RuntimeException('Unsupported parameter in LLVM caller-frame result');
				}
				$kinds[] = Llvm_String_Abi::type_id($type) . '_' . $parameter->mode->name;
			}
			return 'scpp_ret_' . Llvm_String_Abi::type_id($result) . '_' . implode('_', $kinds) . '_' . bin2hex($function->symbol_key());
		}
		if ($result !== type_int64::instance() && $result !== type_string::instance()) throw new \RuntimeException('Unsupported LLVM result');
		if ($function->parameters !== []) {
			if ($result === type_string::instance() && count($function->parameters) !== 1) {
				throw new \RuntimeException('LLVM string functions accept one string parameter');
			}
			$kinds = [];
			foreach ($function->parameters as $parameter) {
				$type = $parameter->type_def();
				if ($result === type_int64::instance() && ($type instanceof hash_type_definition || $type instanceof vector_type_definition || $type instanceof integer_owner_type || Llvm_Records::payload($type) !== null || $type === type_string::instance())
					&& in_array($parameter->mode, [passing_mode::value, passing_mode::reference], true)
					&& $parameter->default_value === null && !$parameter->type_reference instanceof ast_variadic_type_reference) {
					$kinds[] = Llvm_String_Abi::type_id($type) . '_' . $parameter->mode->name;
					continue;
				}
				$kinds[] = 'int';
				$string_reference = $result === type_string::instance() && $parameter->mode === passing_mode::reference;
				if ($parameter->type_def() !== $result || (!$string_reference && $parameter->mode !== passing_mode::value)
					|| $parameter->default_value !== null || $parameter->type_reference instanceof ast_variadic_type_reference) {
					throw new \RuntimeException('Unsupported LLVM parameter type, mode or default');
				}
			}
			// Both string modes pass a pointer. The callee implements the copy for value mode.
			if ($result === type_string::instance()) return 'scpp_str_arg_fn_' . bin2hex($function->symbol_key());
			if (array_diff($kinds, ['int']) !== []) return 'scpp_fn_' . implode('_', $kinds) . '_' . bin2hex($function->symbol_key());
			// Preserve the one-parameter ABI and distinguish wider signatures at link time.
			$arity = count($function->parameters);
			$prefix = $arity === 1 ? 'scpp_i64_fn_' : "scpp_i64_{$arity}_fn_";
			return $prefix . bin2hex($function->symbol_key());
		}
		$prefix = $function->return_type_def() === type_string::instance() ? 'scpp_str_fn_' : 'scpp_fn_';
		return $prefix . bin2hex($function->symbol_key());
	}

	/** Emit external definitions from bodies belonging to this source only. */
	public static function definitions(ast_file_node $file, ?array $entry_statements = null, Llvm_Embedded_Enums $enums = new Llvm_Embedded_Enums()): string
	{
		$text = '';
		$defined = $declarations = [];
		$emitter = new Llvm_String_Body($enums);
		foreach ($file->declaration_nodes as $function) {
			if ($function instanceof ast_global_declaration && $function->parent instanceof ast_record_declaration) continue;
			if ($function instanceof ast_enum_declaration || $function instanceof ast_constant_declaration || ($entry_statements !== null && $function === $file->main())) continue;
			if ($function instanceof ast_record_declaration) {
				$text .= Llvm_Records::emit($function, $defined, $declarations, $enums);
				continue;
			}
			if (!$function instanceof ast_function_declaration) throw new \RuntimeException('Expected an LLVM free function');
			$symbol = self::symbol($function);
			if ($function->parent instanceof ast_record_declaration && $function->parent->kind === record_kind::interface_type) {
				$defined[$symbol] = $defined[$symbol . '_slot'] = true;
				$declarations['scpp_llvm_record_method'] = "declare ptr @scpp_llvm_record_method(ptr, ptr)\n";
				$text .= Llvm_Records::interface_method($function);
				continue;
			}
			$body = $function->body();
			$body->require_prepared();
			$defined[$symbol] = true;
			if (($function->return_type_def() === type_string::instance() || $function->return_type_def() instanceof type_void) && !self::uses_record_frame($function)) {
				$text .= $emitter->string_function($function, $symbol);
				continue;
			}
			$return = $body->statements[0] ?? null;
			$value = $return instanceof ast_return_statement ? $return->value : null;
			$operand = $value instanceof ast_integer_expression ? (string)$value->integer() : null;
			$inputs = [];
			$scalar_inputs = true;
			foreach ($function->parameters as $index => $parameter) {
				$name = "%arg$index";
				$scalar = $parameter->type_def() === type_int64::instance();
				$scalar_inputs = $scalar_inputs && $scalar;
				$inputs[] = ($scalar ? 'i64 ' : 'ptr ') . $name;
				if ($value instanceof ast_name_expression && $value->refers_to($parameter)) $operand = $name;
			}
			if ($function->has_receiver()) $inputs[] = 'ptr %receiver';
			if (!$function->has_receiver() && $scalar_inputs && $operand !== null && $function->return_type_def() === type_int64::instance()
				&& count($body->statements) === 1 && $return->conversion() === value_conversion::identity) {
				$signature = implode(', ', $inputs);
				$text .= "define i64 @$symbol($signature) {\n  ret i64 $operand\n}\n";
			} else {
				$text .= $emitter->framed_function($function, $symbol, $inputs);
			}
		}
		$header = $entry_statements === null ? $emitter->provider_header($defined + $declarations)
			: $emitter->emit($entry_statements, $defined + $declarations);
		return implode('', array_diff_key($declarations, $defined)) . $header . $text;
	}
}
