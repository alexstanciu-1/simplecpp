<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Incremental frontend only: read/tokenize/parse changed sources, then publish the current symbol index.
 * Example: collect($candidate, $previous) shares unchanged AST roots and never runs preparation or backend work.
 */
final class Incremental_Frontend
{
	/** A null previous generation is the normal first/full frontend build: every source is added. */
	public function collect(compilation_session $candidate, ?compilation_session $previous = null, bool $rescan = false, bool $confirm_recent = false, ?\Closure $collect_source = null): compilation_session
	{
		if (($candidate === $previous) || ($candidate->scope !== null) || ($candidate->previous !== null)) {
			throw new \LogicException('Incremental frontend requires a fresh candidate session');
		}
		if ($previous !== null && !$candidate->type_availability->same_as($previous->type_availability)) {
			throw new \LogicException('Module availability changed; a full frontend rebuild is required');
		}
		$old = [];
		foreach ($previous?->entry->sources ?? [] as $unit) {
			$old[$unit->module->root . '/' . $unit->path] = $unit;
		}
		$units = $candidate->entry->sources;
		foreach ($units as $unit) {
			if (($unit->ast !== null) || (($old[$unit->module->root . '/' . $unit->path] ?? null) === $unit)) {
				throw new \LogicException('Candidate source units must be fresh; reuse occurs at the AST root');
			}
		}
		if (($previous !== null) && (($previous->scope === null) || (!$previous->is_current))) {
			throw new \LogicException('Previous frontend generation must be complete and current');
		}
		$candidate->previous = $previous;
		$candidate->companions = $previous?->companions ?? [];
		$candidate->removed_sources = [];
		clearstatcache();
		$frontend = new Source_Frontend();
		/** @var ast_file_node[] $retired */
		$retired = [];
		/** @var ast_file_node[] $changed */
		$changed = [];
		$has_traits = false;
		try
		{
			foreach ($units as $unit)
			{
				$path = $unit->module->root . '/' . $unit->path;
				$stat = self::stat($path);
				$unit->mtime = $stat['mtime'];
				$unit->size = $stat['size'];
				$unit->inode = $stat['ino'];
				$unit->ctime = $stat['ctime'];
				$unit->confirm_content = $confirm_recent && Project_Changes::needs_confirmation($unit->ctime, time());
				$prior = $old[$path] ?? null;
				unset($old[$path]);
				$unit->status = $prior === null ? change_status::added : change_status::changed;
				if (($prior !== null) && ($prior->ast !== null) && ($prior->mtime === $unit->mtime)
					&& $prior->inode === $unit->inode && $prior->ctime === $unit->ctime
					&& ($prior->size === $unit->size) && ($prior->flavor === $unit->flavor)
					&& ($prior->module->name === $unit->module->name) && ($prior->module->type === $unit->module->type)
					&& ((!$rescan && !$prior->confirm_content) || file_get_contents($path) === $prior->ast->source()->content)) {
					$unit->status = change_status::none;
					$unit->ast = $prior->ast;
				}
				else {
					$source = Program_Loader::load($unit);
					$unit->ast = $collect_source === null ? $frontend->collect($source, availability: $candidate->type_availability)
						: $collect_source($candidate->source_key($unit), $source, $frontend);
					$changed[$candidate->source_key($unit)] = $unit->ast;
					if ($prior?->ast !== null) {
						$retired[] = $prior->ast;
					}
				}
				$has_traits = $has_traits || $unit->ast->trait_context !== null;
			}
			foreach ($old as $prior)
			{
				$removed = new source_unit($prior->module, $prior->path, $prior->flavor);
				$removed->status = change_status::removed;
				$removed->mtime = $prior->mtime;
				$removed->size = $prior->size;
				$removed->ast = $prior->ast;
				$candidate->removed_sources[] = $removed;
				if ($prior->ast !== null) {
					$retired[] = $prior->ast;
				}
			}
			clearstatcache();
			foreach ($units as $unit) {
				$stat = self::stat($unit->module->root . '/' . $unit->path);
				if ($stat['mtime'] !== $unit->mtime || $stat['size'] !== $unit->size || $stat['ino'] !== $unit->inode || $stat['ctime'] !== $unit->ctime) {
					throw new \RuntimeException('Source changed during frontend collection: ' . $unit->path);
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

	/** @return mixed[] */
	private static function stat(string $path): array /** array<string|int,int> */
	{
		$stat = @stat($path);
		if ($stat === false) {
			throw new \RuntimeException('Cannot stat frontend source: ' . $path);
		}
		return $stat;
	}
}
