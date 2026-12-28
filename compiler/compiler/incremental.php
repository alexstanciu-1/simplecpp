<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Source metadata observed together in one filesystem stat call. */
final class file_stat
{
	public private(set) int $mtime /** int64 */;
	public private(set) int $size /** uint64 */;

	public function __construct(int $mtime /** int64 */, int $size /** uint64 */)
	{
		$this->mtime = $mtime;
		$this->size = $size;
	}

	/** @return int[] */
	public function fields(): array /** array<string,int> */
	{
		return ['mtime' => $this->mtime, 'size' => $this->size];
	}

	/** Capture both fields from the same observation. */
	public static function read(string $path): ?self
	{
		$stat = @stat($path);
		return $stat === false ? null : new self($stat['mtime'], $stat['size']);
	}
}

/**
 * Incremental frontend only: read/tokenize/parse changed sources, then publish the current symbol index.
 * Example: collect($candidate, $previous) shares unchanged AST roots and never runs preparation or backend work.
 */
final class Incremental_Frontend
{
	/** A null previous generation is the normal first/full frontend build: every source is added. */
	public function collect(compilation_session $candidate, ?compilation_session $previous = null,
		?int $previous_read /** int64 */ = null): compilation_session
	{
		if (($candidate === $previous) || ($candidate->scope !== null) || ($candidate->previous !== null)) {
			throw new \LogicException('Incremental frontend requires a fresh candidate session');
		}
		if ($previous !== null && !$candidate->type_availability->same_as($previous->type_availability)) {
			throw new \LogicException('Module availability changed; a full frontend rebuild is required');
		}
		/** @var array<string,source_unit> $old Prior units by filesystem path; unmatched units retire in traversal order. */
		$old = [];
		foreach ($previous?->entry->sources ?? [] as $unit) {
			$old[$unit->disk_path] = $unit;
		}
		$units = $candidate->entry->sources;
		foreach ($units as $unit) {
			if (($unit->ast !== null) || (($old[$unit->disk_path] ?? null) === $unit)) {
				throw new \LogicException('Candidate source units must be fresh; reuse occurs at the AST root');
			}
		}
		if (($previous !== null) && (($previous->scope === null) || (!$previous->is_current))) {
			throw new \LogicException('Previous frontend generation must be complete and current');
		}
		if ($previous !== null) $candidate->reuse_nominal_interfaces($previous);
		$candidate->previous = $previous;
		$candidate->companions = $previous?->companions ?? [];
		$candidate->removed_sources = [];
		clearstatcache();
		$frontend = new Source_Frontend();
		/** @var list<ast_file_node> $retired */
		$retired = [];
		/** @var array<string,ast_file_node> $changed */
		$changed = [];
		$has_traits = false;
		try
		{
			foreach ($units as $unit)
			{
				$path = $unit->disk_path;
				$stat = self::stat($path);
				$unit->mtime = $stat->mtime;
				$unit->size = $stat->size;
				$prior = $old[$path] ?? null;
				unset($old[$path]);
				$unit->status = $prior === null ? change_status::added : change_status::changed;
				if (($prior !== null) && ($prior->ast !== null) && $prior->ast->type_availability->same_as($candidate->availability_for($unit)) && ($prior->mtime === $unit->mtime)
					&& ($prior->size === $unit->size) && ($prior->flavor === $unit->flavor)
					&& ($prior->module->name === $unit->module->name) && ($prior->module->type === $unit->module->type)
					&& ($previous_read === null || !Project_Changes::needs_confirmation($unit->mtime, $previous_read)
						|| @file_get_contents($path) === $prior->ast->source()->content)) {
					$unit->status = change_status::none;
					$unit->ast = $prior->ast;
				}
				else {
					$unit->ast = $frontend->collect(Program_Loader::load($unit), availability: $candidate->availability_for($unit));
					$changed[$candidate->source_key($unit)] = $unit->ast;
					if ($prior?->ast !== null) {
						$retired[] = $prior->ast;
					}
				}
				$has_traits = $has_traits || $unit->ast->trait_context !== null;
			}
			foreach ($old as $prior)
			{
				$removed = clone $prior;
				$removed->status = change_status::removed;
				$candidate->removed_sources[] = $removed;
				if ($prior->ast !== null) {
					$retired[] = $prior->ast;
				}
			}
			clearstatcache();
			foreach ($units as $unit) {
				$stat = self::stat($unit->disk_path);
				if (($stat->mtime !== $unit->mtime) || ($stat->size !== $unit->size)) {
					throw new \RuntimeException('Source changed during frontend collection: ' . $unit->path);
				}
			}
			if ($changed !== [] || $retired !== []) {
				$by_key = $candidate->units();
				foreach (Source_Frontend::file_body_replacements($candidate->files(), $candidate) as $key => $file) {
					$unit = $by_key[$key];
					if ($unit->status === change_status::none) {
						$retired[] = $unit->ast;
						$unit->status = change_status::changed;
					}
					$changed[$key] = $unit->ast = $file;
				}
			}
			if ($has_traits && ($changed !== [] || $retired !== [])) {
				$by_key = $candidate->units();
				foreach (Trait_Composition::replacements($candidate->files()) as $key => $composed) {
					$unit = $by_key[$key];
					if ($unit->status === change_status::none) {
						$retired[] = $unit->ast;
						$unit->status = change_status::changed;
					}
					$changed[$key] = $unit->ast = $composed;
				}
			}
			if ($previous !== null) {
				$candidate->dependency_watches = $previous->dependency_watches;
			}
			if ($candidate->type_availability->records) {
				$candidate->library_headers = $previous?->library_headers ?? Library_Record::collect($candidate);
				if (!$previous) $changed += $candidate->library_headers;
			}
			$candidate->scope = Symbol_Publication::changes($changed, $retired, $previous?->scope ?? new scope(), $candidate->dependency_watches);
			Source_Frontend::prepare_core_interfaces($candidate->scope, $changed);
			// Publication has succeeded; only now adopt the live queue and replace source-owned membership.
			if ($previous !== null) {
				$candidate->preparation_work = $previous->preparation_work;
			}
			foreach ($changed as $key => $file) {
				$candidate->preparation_work->change_source($key);
			}
			foreach ($retired as $file) {
				foreach ($file->declaration_nodes as $node) {
					if ($node instanceof ast_function_declaration) {
						$node->attach_preparation_work(null);
					}
				}
			}
			foreach ($units as $unit) {
				if ($unit->status === change_status::none) {
					continue;
				}
				foreach ($unit->ast->declaration_nodes as $node) {
					if ($node instanceof ast_function_declaration) {
						$node->attach_preparation_work($candidate->preparation_work, $candidate->source_key($unit));
					}
				}
			}
			if ($previous !== null) {
				$previous->is_current = false;
			}
			return $candidate;
		}
		catch (\Throwable $error)
		{
			foreach ($units as $unit) {
				$unit->ast = null;
			}
			$candidate->scope = null;
			$candidate->removed_sources = [];
			throw $error;
		}
	}

	private static function stat(string $path): file_stat
	{
		$stat = file_stat::read($path);
		if ($stat === null) {
			throw new \RuntimeException('Cannot stat frontend source: ' . $path);
		}
		return $stat;
	}
}
