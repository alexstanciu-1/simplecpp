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
			$layouts = array_intersect_key($old['embedded_layouts'] ?? [], $modules);
			$contracts = array_flip(array_merge(...array_values($changes['symbols'])));
			foreach ($layouts as $unit => $uses) {
				if (array_intersect_key($uses, $contracts)) $changed[$unit] = true;
			}
			$rendered = [];
			foreach ($session->files() as $key => $file) {
				if (!isset($files[$key])) {
					$files[$key] = Llvm_State::inventory($file);
					$modules[$key] = $this->directory . '/' . hash('sha256', $key) . '.ll';
				}
				if (!isset($changed[$key])) continue;
				$module_inputs = new Llvm_Module_Inputs($session->entry->root);
				$rendered[$key] = $key === $session->entry_key() ? Llvm_Entry::emit(new prepared_entry($file, $this->target), $module_inputs)
					: Llvm_Backend::unit($file, $module_inputs);
				if ($module_inputs->uses_source_path) $locations[$key] = true;
				else unset($locations[$key]);
				$embedded[$key] = $module_inputs->cases;
				if ($module_inputs->layouts) $layouts[$key] = $module_inputs->layouts;
				else unset($layouts[$key]);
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
				Llvm_State::save($this->directory, ['id' => $id, 'context' => $context, 'files' => $files, 'ir' => $ir, 'source_path_units' => $locations, 'source_root' => $locations ? $session->entry->root : null, 'dependencies' => $dependencies, 'companions' => array_keys($session->companions), 'embedded_enum_cases' => $embedded, 'embedded_layouts' => $layouts, 'joined_workers' => $roots->workers !== []]);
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
