<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Rebuild dirty body caches after frontend publication; settles file completion for the existing emitter without lowering code. */
final class Incremental_Preparation
{
	/**
	 * Validate the published generation, then rebuild dirty body caches and report reuse.
	 *
	 * @param array<string,bool>|null $required_units
	 * @return mixed[]
	 */
	public static function prepare(compilation_session $session, entry_target $target, ?\Closure $on_body = null, ?array $required_units = null): array /** array{prepared:uint32,reused:uint32} */
	{
		$symbols = $session->scope ?? throw new \LogicException('Frontend publication is required');
		if (!$session->is_current) {
			throw new \LogicException('Only the current frontend session can be prepared');
		}
		if ($session->entry->expressions !== null && $session->companions === []) {
			$generated = Pipe_Provider::companions($session,$target);
			if ($generated !== []) {
				Symbol_Publication::changes($generated,[],$symbols,$session->dependency_watches);
				foreach ($generated as $key => $file) {
					$session->preparation_work->change_source($key);
					foreach ($file->functions() as $function) $function->attach_preparation_work($session->preparation_work,$key);
				}
				$session->companions = $generated;
			}
		}
		$files = $session->files();
		$errors = Declaration_Diagnostics::program($files, $symbols);
		if ($errors !== []) {
			throw new diagnostic_group($errors);
		}
		foreach ($files as $path => $file) {
			Program_Preparation::admit($file, $path === $session->entry_key());
		}
		Literal_Declaration_Preparation::declarations($symbols, $session->dependency_watches);
		Program_Preparation::layouts($files, $symbols, $session->dependency_watches, $session->preparation_work, $session->reflection);
		Function_Preparation::declarations($symbols, $session->dependency_watches);
		Import_Preparation::files($files, $symbols);
		$work = $session->preparation_work;
		$entry = $files[$session->entry_key()];
		$main = $entry->main();
		$report = ['prepared' => 0, 'reused' => 0];
		$errors = [];
		if ($main !== null) {
			if (!$main->return_type_ready()) {
				$main->settle_return_type(type_registry::integer());
			}
			// The entry target is an external cache input, not a watched source symbol.
			if (!$main->body()->is_prepared($target)) {
				$work->enqueue($session->entry_key(), $main->body());
			}
		}
		foreach ($work->pending() as $source => $bodies)
		{
			if ($required_units !== null && !isset($required_units[$source])) continue;
			foreach ($bodies as $body)
			{
				/** @var ast_function_body $body */
				/** @var ast_function_declaration $function */
				$function = $body->parent;
				$exit = $function->is_implicit_entry ? $target : null;
				try {
					(new Preparation())->function_body($body, $symbols, $exit, $session->dependency_watches);
					$report['prepared']++;
					if ($on_body !== null) $on_body($source, $function);
				}
				catch (diagnostic $error) {
					$errors[] = $error;
				}
			}
		}
		$report['reused'] = $work->body_count() - $report['prepared'];
		if ($errors !== []) {
			throw new diagnostic_group(Declaration_Diagnostics::ordered($errors));
		}
		$instances = $session->dependency_watches->called_methods();
		if ($instances !== null) {
			$prepared = $instances->prepare($symbols, $session->dependency_watches, $work);
			$report['prepared'] += $prepared;
			$report['reused'] += $instances->count() - $prepared;
		}
		$session->dependency_watches->validate_reference_calls();
		foreach ($work->emission_sources() as $key => $_) {
			if (isset($files[$key]) && ($required_units === null || isset($required_units[$key]))) {
				$files[$key]->settle_preparation();
			}
		}
		return $report;
	}
}
