<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Publish one LLVM module per active source key and retain preparation across build requests. */
final class Llvm_Project
{
	/** PROPERTIES */
	private ?compilation_session $session = null;
	private readonly Project_Compiler $compiler;
	private ?string $published = null;
	private bool $partial = false;
	private ?string $context = null;
	private ?string $facts_hash = null;
	private readonly \WeakMap $inventories;
	/** @var array<string,array{array,string}> Stable identities of modules verified in this resident process. */
	private array $verified_ir = [];

	/** CONSTRUCTOR */
	public function __construct(private readonly string $application, private entry_target $target,
		private readonly string $directory, private readonly ?string $facts = null)
	{
		$this->compiler = new Project_Compiler();
		$this->inventories = new \WeakMap();
	}

	/** METHODS */
	/** Serialize publishers of the same output directory, including independent one-shot builds. @return array<string,mixed> */
	public function run(?\Closure $on_body = null, bool $rescan = false): array
	{
		if (!is_dir($this->directory) && !@mkdir($this->directory, 0777, true) && !is_dir($this->directory)) {
			throw new \RuntimeException('Cannot create LLVM output directory');
		}
		// Resident provider subprocesses can outlive publication. Keep the output lock in this process.
		$lock = fopen($this->directory . '/.llvm-state.lock', 'ce');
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
			if (Llvm_State::context($candidate, $this->target, $this->facts_hash) === $old['context']) {
				$hit = Llvm_State::unchanged($candidate, $old, $this->directory);
				if ($hit !== null) {
					$this->published = $old['id'];
					return $hit + ['frontend_ms' => (hrtime(true) - $start) / 1e6, 'prepare_ms' => 0, 'emit_ms' => 0];
				}
				if ($allow_projection && $candidate->entry->expressions === null && !($old['joined_workers'] ?? false)) {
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
		$required = $allow_projection && !($old['joined_workers'] ?? false) && ($cold || $this->partial) && $compatible && $session->entry->expressions === null
			&& !in_array(true, array_column($files, 'static_methods'), true)
			? Llvm_State::required($old, $files, $changes, $repair) : null;
		if ($projected && ($required === null || array_intersect_key($required, $projected)
			|| $changes['symbols']['changed'] || $changes['symbols']['added'] || $changes['symbols']['removed'])) {
			return $this->build($on_body, $rescan, false);
		}
		foreach ($required ?? [] as $key => $_) $session->preparation_work->change_source($key);
		$partial = $required !== null;
		try {
			$prepare_start = hrtime(true);
			$roots = $session->dependency_watches->mt ??= new mt_worker_roots();
			if ($partial && !$required) {
				$report = ['prepared' => 0, 'reused' => $session->preparation_work->body_count()];
			} else {
				$report = Incremental_Preparation::prepare($session, $this->target, $on_body, $required);
			}
			if ($roots->workers !== []) {
				// A newly introduced launch can reach an unchanged helper omitted by projected preparation.
				if ($partial) {
					$this->session = null;
					return $this->build($on_body, $rescan, false);
				}
				Mt_Safety::check($roots);
			}
			$prepare_ms = (hrtime(true) - $prepare_start) / 1e6;
			$changed = $required ?? ($session->preparation_work->emission_sources() + $repair);
			if (!$partial && ($cold || $this->partial || !$compatible)) $changed = array_fill_keys(array_keys($session->files()), true);
			$emit_start = hrtime(true);
			$embedded = array_intersect_key($old['embedded_enum_cases'] ?? [], $modules);
			$locations = array_intersect_key($old['source_path_units'] ?? [], $modules);
			$rendered = [];
			foreach ($session->files() as $key => $file) {
				if (!isset($files[$key])) {
					$files[$key] = Llvm_State::inventory($file);
					$modules[$key] = $this->directory . '/' . hash('sha256', $key) . '.ll';
				}
				if (!isset($changed[$key])) continue;
				$module_inputs = new Llvm_Module_Inputs($session->entry->root);
				$rendered[$key] = $key === $session->entry_key() ? Llvm_Entry::emit(new prepared_entry($file, $this->target), $module_inputs)
					: Llvm_Unit::definitions($file, module_inputs: $module_inputs);
				if ($module_inputs->uses_source_path) $locations[$key] = true;
				else unset($locations[$key]);
				$embedded[$key] = $module_inputs->cases;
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
				Llvm_State::save($this->directory, ['id' => $id, 'context' => $context, 'files' => $files, 'ir' => $ir, 'source_path_units' => $locations, 'source_root' => $locations ? $session->entry->root : null, 'dependencies' => $dependencies, 'companions' => array_keys($session->companions), 'embedded_enum_cases' => $embedded, 'joined_workers' => $roots->workers !== []]);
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
	/** These established string-only entry points precede the general argument-frame ABI. */
	public static function string_abi(ast_function_declaration $function): bool
	{
		if ($function->returns_reference || $function->has_receiver()) return false;
		$parameters = $function->parameters;
		$result = $function->return_type_def();
		if ($parameters === []) return $result === type_string::instance();
		if (count($parameters) !== 1 || $parameters[0]->default_value !== null || $parameters[0]->type_def() !== type_string::instance()) return false;
		return $result === type_string::instance() || ($result instanceof type_void && $parameters[0]->mode === passing_mode::reference);
	}

	public static function register_int(ast_parameter_declaration $parameter): bool
	{
		return $parameter->type_def() === type_int64::instance() && $parameter->mode === passing_mode::value;
	}

	public static function frame_scalar(type_definition $type): bool
	{
		return Llvm_String_Abi::regex_capture($type) || $type instanceof type_exception || $type === type_null::instance() || $type instanceof carrier_type_definition || $type === type_float64::instance() || Llvm_String_Abi::small_scalar($type) || Llvm_Records::integer_enum($type) || Llvm_Records::string_enum($type);
	}

	/** Results whose runtime representation must be transferred before the callee frame expires. */
	public static function frame_result(type_definition $type): bool
	{
		return $type instanceof text_builder_type || $type instanceof type_segment_range || Llvm_String_Abi::provider($type) !== null || $type instanceof generator_type_definition || Llvm_Records::callable($type) || $type instanceof boxed_type_definition || self::frame_scalar($type) || $type === type_string::instance() || $type instanceof integer_owner_type
			|| Llvm_Records::representation($type) instanceof record_handle_definition || $type instanceof record_type_definition
			|| $type instanceof vector_type_definition || $type instanceof hash_type_definition;
	}

	/** Both caller and provider derive this symbol solely from the prepared declaration contract. */
	public static function symbol(ast_function_declaration $function): string
	{
		if ($function->parent instanceof ast_method_owner && !$function->parent instanceof ast_enum_declaration && !$function->parent instanceof ast_record_declaration) {
			throw new \RuntimeException('LLVM requires a direct instance method');
		}
		if ($function->parent instanceof ast_record_declaration && $function->parent->definition->name === Stringable_Contract::NAME
			&& $function->short_name === Stringable_Contract::METHOD) return 'scpp_llvm_stringable_format';
		if ($function->is_implicit_entry) {
			throw new \RuntimeException('LLVM requires a synchronous function returning by value');
		}
		$result = $function->return_type_def();
		$kinds = [];
		foreach ($function->parameters as $parameter) {
			$type = $parameter->type_def();
			if ($type !== type_int64::instance() && !$type instanceof segment_type && !self::frame_result($type)) {
				throw new \RuntimeException('Unsupported LLVM parameter type or default');
			}
			$kinds[] = Llvm_String_Abi::type_id($type) . '_' . $parameter->mode->name;
		}
		$identity = $function->symbol_key();
		if ($function->instance !== null) $identity .= "\0" . $function->instance->called->declaration()->symbol_key();
		if ($result instanceof generator_type_definition) {
			$identity .= "\0" . $result->iteration_value_type()->name . "\0" . ($result->iteration_key_type()?->name ?? '');
		}
		$key = bin2hex($identity);
		if ($function->is_async) return 'scpp_task_' . bin2hex($result->name) . '_' . implode('_', $kinds) . '_' . $key;
		if ($function->returns_reference) return 'scpp_ref_' . implode('_', $kinds) . '_' . $key;
		if (self::string_abi($function)) {
			if ($result instanceof type_void) return 'scpp_void_str_ref_fn_' . $key;
			return ($kinds === [] ? 'scpp_str_fn_' : 'scpp_str_arg_fn_') . $key;
		}
		if ($result === type_int64::instance()) {
			foreach ($function->parameters as $i => $parameter) {
				if (self::register_int($parameter)) $kinds[$i] = 'int';
			}
			if ($kinds === []) return 'scpp_fn_' . $key;
			if (array_diff($kinds, ['int']) !== []) return 'scpp_fn_' . implode('_', $kinds) . '_' . $key;
			return (count($kinds) === 1 ? 'scpp_i64_fn_' : 'scpp_i64_' . count($kinds) . '_fn_') . $key;
		}
		if ($result instanceof type_void || self::frame_result($result)) {
			return 'scpp_ret_' . Llvm_String_Abi::type_id($result) . '_' . implode('_', $kinds) . '_' . $key;
		}
		throw new \RuntimeException('Unsupported LLVM result');

	}

	/** Emit external definitions from bodies belonging to this source only. @param ast_statement[]|null $entry_statements */
	public static function definitions(ast_file_node $file, ?array $entry_statements = null, Llvm_Module_Inputs $module_inputs = new Llvm_Module_Inputs()): string
	{
		if (Llvm_Backend::selected()) return Scalar_Module::emit($file, $entry_statements);
		$text = '';
		$defined = $declarations = [];
		$emitter = new Llvm_String_Body($module_inputs);
		$nodes = $file->declaration_nodes;
		foreach ($file->declaration_nodes as $node) {
			if (!$node instanceof ast_record_declaration || $node->trait_hooks === []) continue;
			foreach (array_diff_key($node->definition->effective_methods(), $node->methods) as $hook) $nodes[] = $hook;
		}
		foreach ($file->implementations() as $implementation) {
			if ($implementation->instance !== null) $nodes[] = $implementation;
		}
		foreach ($nodes as $function) {
			if ($function instanceof ast_function_declaration && $function->is_static && $function->instance === null) continue;
			if ($function instanceof ast_global_declaration) {
				if (!$function->parent instanceof ast_record_declaration) {
					$text .= $emitter->global_storage($function, $defined);
				}
				continue;
			}
			if ($function instanceof ast_enum_declaration || $function instanceof ast_constant_declaration || ($entry_statements !== null && $function === $file->main())) continue;
			if ($function instanceof ast_record_declaration) {
				$text .= Llvm_Records::emit($function, $defined, $declarations, $module_inputs, $emitter);
				foreach ($function->static_properties as $property) $text .= $emitter->global_storage($property, $defined);
				$constructor = $function->definition->constructor();
				if ($constructor !== null && $constructor->accepts_argument_count(0)) {
					$factory = Llvm_Records::symbol($function->definition) . '_default';
					$text .= $emitter->default_record($function->definition, $factory);
					$defined[$factory] = true;
				}
				continue;
			}
			if (!$function instanceof ast_function_declaration) throw new \RuntimeException('Expected an LLVM free function');
			$symbol = self::symbol($function);
			if ($function->has_receiver() && $function->parent instanceof ast_record_declaration && ($function->parent->kind === record_kind::interface_type || $function->has_virtual_dispatch())) {
				$interface = $function->parent->kind === record_kind::interface_type;
				$dispatch = $interface ? $symbol : $symbol . '_dispatch';
				$defined[$dispatch] = $defined[$symbol . '_slot'] = true;
				$declarations['scpp_llvm_record_method'] = "declare ptr @scpp_llvm_record_method(ptr, ptr)\n";
				$text .= Llvm_Records::dispatch_method($function, $dispatch);
				if ($interface || $function->is_abstract) continue;
			}
			$body = $function->body();
			$body->require_prepared();
			$defined[$symbol] = true;
			if (!$function->is_async && self::string_abi($function)) {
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
				$scalar = self::register_int($parameter);
				$scalar_inputs = $scalar_inputs && $scalar;
				$inputs[] = ($scalar ? 'i64 ' : 'ptr ') . $name;
				if ($value instanceof ast_name_expression && $value->refers_to($parameter)) $operand = $name;
			}
			if ($function->is_async || $function->return_type_def() instanceof generator_type_definition) {
				$text .= $emitter->coroutine_function($function, $symbol, $inputs);
				continue;
			}
			if ($function->has_receiver()) $inputs[] = 'ptr %receiver';
			if (!$function->returns_reference && !$function->has_receiver() && $scalar_inputs && $operand !== null && $function->return_type_def() === type_int64::instance()
				&& count($body->statements) === 1 && $return->conversion() === value_conversion::identity) {
				$signature = implode(', ', $inputs);
				$text .= "define i64 @$symbol($signature) {\n  ret i64 $operand\n}\n";
			} else {
				if (Llvm_String_Body::expression_input($function) !== null) $defined[$symbol . '_expression'] = true;
				$text .= $emitter->framed_function($function, $symbol, $inputs);
			}
		}
		$header = $entry_statements === null ? $emitter->provider_header($defined + $declarations)
			: $emitter->emit($entry_statements, $defined + $declarations, $file->main()?->body()->implicit_zero_exit ?? true);
		return implode('', array_diff_key($declarations, $defined)) . $header . $text;
	}
}
