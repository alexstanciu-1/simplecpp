<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Prepared and reused body counts for one successful preparation pass.
 * Stage 3. Report rebuilt and reused bodies only after a successful pass.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::INFRASTRUCTURE)]
#[Responsibilities(Responsibility::INVALIDATION)]
#[MigrationPending('M01')]
final class preparation_counts
{
	public private(set) int $prepared /** uint32 */;
	public private(set) int $reused /** uint32 */;

	public function __construct(int $prepared /** uint32 */, int $reused /** uint32 */)
	{
		$this->prepared = $prepared;
		$this->reused = $reused;
	}
}

/**
 * Rebuild dirty body caches after frontend publication; settles file completion for the existing emitter without lowering code.
 * Stage 3. Count only completed bodies and preserve pending invalidations through failures.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::INFRASTRUCTURE)]
#[Responsibilities(Responsibility::INVALIDATION)]
#[MigrationPending('M01')]
final class Incremental_Preparation
{
	/**
	 * Validate the published generation, then rebuild dirty body caches and report reuse.
	 * Stage 3. Reuse settled ordinary and generic facts only while their watches remain valid.
	 */
	#[Migrated('M01')]
	#[Action('prepare_incremental')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_FACTS)]
	public static function prepare(compilation_session $session, entry_target $target): preparation_counts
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
		$method_families = Program_Preparation::declaration_contracts($files, $symbols, $session->dependency_watches, $session->preparation_work, $session->reflection);
		Import_Preparation::files($files, $symbols);
		$work = $session->preparation_work;
		$entry = $files[$session->entry_key()];
		$main = $entry->main();
		$prepared = 0;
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
		$weak_provider = $session->runtime_weak_identity;
		foreach ($work->pending() as $path => $bodies)
		{
			if ($path === $weak_provider?->key) continue;
			foreach ($bodies as $body)
			{
				/** @var ast_function_body $body */
				/** @var ast_function_declaration $function */
				$function = $body->parent;
				$exit = $function->is_implicit_entry ? $target : null;
				try {
					(new Preparation())->function_body($body, $symbols, $exit, $session->dependency_watches);
					$prepared++;
				}
				catch (diagnostic|diagnostic_group $error) {
					diagnostic_group::collect($errors, $error);
				}
			}
		}
		if ($errors !== []) {
			throw new diagnostic_group(Declaration_Diagnostics::ordered(array_values($errors)));
		}
		$prepared += Program_Preparation::prepare_weak_identity($session, $symbols, $session->dependency_watches, $work);
		$prepared_requests = Program_Preparation::requested_implementations($method_families, $symbols, $session->dependency_watches, $work);
		// The fixed point can add the first concrete user or retire the last generic user.
		if ($weak_provider !== null && $session->dependency_watches->needs_weak_identity() !== $session->weak_identity_active) {
			$prepared += Program_Preparation::prepare_weak_identity($session, $symbols, $session->dependency_watches, $work);
			$prepared_requests += Program_Preparation::requested_implementations($method_families, $symbols, $session->dependency_watches, $work);
		}
		$reused = $work->body_count() - $prepared;
		if ($weak_provider !== null && !$session->weak_identity_active) {
			foreach ($weak_provider->ast->functions() as $function) {
				if (!$function->is_static && $function->optional_body() !== null) --$reused;
			}
		}
		$files = $session->prepared_files();
		$prepared += $prepared_requests;
		$reused += ($session->dependency_watches->generic_functions()?->count() ?? 0)
			+ ($session->dependency_watches->generic_record_methods()?->count() ?? 0)
			+ ($session->dependency_watches->called_methods()?->count() ?? 0) - $prepared_requests;
		$session->dependency_watches->validate_reference_calls();
		$session->dependency_watches->validate_projection_calls();
		$session->dependency_watches->validate_workers();
		if ($work->emission_sources() !== []) Receiver_Ownership::settle($files, $session->dependency_watches, $work);
		foreach ($work->emission_sources() as $key => $_) {
			if (isset($files[$key])) {
				$files[$key]->settle_preparation();
			}
		}
		return new preparation_counts($prepared, $reused);
	}
}
