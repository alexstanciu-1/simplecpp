<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Sequences body preparation after callable contracts settle.
 * Stage 3. Share body traversal and isolate generic requirement publication from admission.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::EVALUATION, Responsibility::INVALIDATION)]
#[MigrationPending('M05')]
trait Preparation_Body
{
	/**
	 * Prepare only the selected executable body, consuming already settled callable contracts.
	 * Stage 3. Retain entry target checks when dispatching into shared body preparation.
	 */
	#[Migrated('M05')]
	#[Action('prepare_entry')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_FACTS)]
	public function entry(ast_file_node $file, entry_target $target, scope $symbols, ?Dependency_Watches $dependencies = null): void
	{
		$main = $file->main();
		if ($main === null) {
			return;
		}
		$this->function_body($main->body(), $symbols, $target, $dependencies);
	}

	/**
	 * Reset one body, reject duplicate locals, and settle its facts and traversal statistics.
	 * Stage 3. Share body traversal and isolate generic requirement publication from admission.
	 */
	#[Action('prepare_body')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_FACTS)]
	public function function_body(ast_function_body $syntax, scope $symbols, ?entry_target $target = null, ?Dependency_Watches $dependencies = null): void
	{
		$this->symbols = $symbols;
		$this->owner = $syntax;
		$this->take_ready = $this->take_status = $this->take_borrowed = [];
		$this->consumed_on_exit = [];
		$this->unavailable = $this->storage_transfers = [];
		$this->dependencies = $dependencies;
		$dependencies?->forget($syntax);
		Function_Preparation::reset_body($syntax);
		// Declaration collection owns duplicate chains on the authored body, including shared parameters.
		$authored = $syntax->parent->instance?->method->declaration();
		$errors = Declaration_Diagnostics::locals($authored?->body() ?? $syntax);
		if ($errors !== []) {
			throw new diagnostic_group($errors);
		}
		$generic = $syntax->parent->is_symbolic_generic();
		if ($generic) {
			require_once __DIR__ . '/shared_generics.php';
			$this->demands = new body_demands();
			$this->requirements = Generic_Routes::attempt(static fn() => operation_requirements::begin($syntax->parent), $this->generic_failure);
		}
		try {
			if ($syntax->lexical_root()->type_availability->byte_operations) $this->observation_calls = [];
			$this->body($syntax->statements, $syntax->source(),
				($target === null ? $syntax->byte_end() : strlen($syntax->source()->content)), $target,
				$syntax);
			$methods = $syntax->lexical_root()->type_availability->native_handle_methods;
			if ($methods && $syntax->parent->parent instanceof ast_record_declaration) {
				$expected = $methods[$syntax->parent->parent->name()][$syntax->parent->short_name] ?? null;
				if ($expected !== $this->handle_operation) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Missing native SDK handle operation in owner method');
				}
			}
			if ($this->bound_slots !== null) $this->bound_slots->verify($syntax);
			if ($this->observation_calls) runtime_byte_operation::verify($syntax, $this->observation_calls);
			foreach ($this->position_indexes as $index) position_index_type::verify_scope($syntax, $index);
		} finally {
			$demands = $this->demands;
			$this->demands = null;
			$contract = $this->requirements;
			$this->requirements = null;
			$this->bound_slots = null;
			$this->position_indexes = [];
			$this->observation_calls = null;
			$this->handle_operation = null;
			$this->guards = [];
			$this->guard_reads = [];
			$this->constructor_initialization = null;
		}
		Scoped_Byte_View::prepare($syntax);
		Last_Use_Transfer::prepare($syntax);
		if ($generic) {
			$summary = $contract ? Generic_Routes::attempt(static fn() => $contract->summary($syntax->parent), $this->generic_failure) : null;
			$syntax->parent->summarize_generic($summary, $this->generic_failure);
		}
		// Complete pending work only after the last occurrence and its requirements have settled.
		$syntax->settle_preparation($this->statement_visits, $this->expression_visits, $this->name_lookups,
			$target, $demands);
	}

	/**
	 * Initialize one function traversal; a null exit target denotes an ordinary function with an explicit return type.
	 *
	 * Stage 3. Reset lexical state identically for ordinary and symbolic statement sequences.
	 * @param ast_statement[] $syntax
	 */
	#[Migrated('M05')]
	#[Action('body_sequence')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CONTROL)]
	private function body(array $syntax /** list<ast_statement> */,
		source_file $source, int $end /** uint32 */, ?entry_target $target, ast_function_body $owner): void
	{
		$this->local_frames = [[]];
		$this->array_bytes = 0;
		$this->has_lambda_local = false;
		$this->enclosing_lambda = null;
		$this->borrows_receiver = false;
		$this->guards = [];
		$this->unknown_initializers = false;
		$this->latest_writes = [];
		/** @var ast_function_declaration $function */
		$function = $owner->parent;
		$this->constructor_initialization = $function->is_constructor() && $function->parent instanceof ast_record_declaration
			? new Constructor_Initialization($function->parent) : null;
		$view = null;
		foreach ($function->parameters as $parameter) {
			if ($parameter instanceof ast_field_parameter && isset($this->constructor_initialization->states[$parameter->short_name])) {
				$this->constructor_initialization->states[$parameter->short_name] = 1;
			}
			if ($parameter->type_def() instanceof record_type_definition && $parameter->mode === passing_mode::value) {
				$this->dependencies?->watch($this->symbols->entry($parameter->type_def()->declaration->symbol_key()), $owner);
				$this->reserve_array_bytes($parameter->type_def()->array_bytes(), $parameter);
			}
			if ($parameter->type_def() instanceof callback_view_type) $view = $parameter;
			$this->local_frames[0][$parameter->declaration_key()] = $parameter;
		}
		$this->statement_visits = 0;
		$this->expression_visits = 0;
		$this->name_lookups = 0;
		$this->loop = null;
		$this->switch_break_states = [];
		$this->outward = [];
		$completion = $this->sequence($syntax, $source, $target, $function, $view);
		if (($completion & statement_completion::fallthrough) !== 0) $this->constructor_initialization?->complete($owner);
		if (($target === null) && ($completion & statement_completion::fallthrough) !== 0 && ($function->return_type_def()->return_behavior() !== return_behavior::no_value)
			&& !ast_function_declaration::produces_iterator($function)) {
			throw new diagnostic($source, $end, $function->return_type_def()->return_behavior() === return_behavior::no_continuation ? 'A never function cannot fall through' : 'Non-void function requires a value return');
		}
		$owner->implicit_zero_exit = $target !== null && ($completion & statement_completion::fallthrough) !== 0;
		if ($owner->implicit_zero_exit && $source->flavor !== flavor::php) {
			throw new diagnostic($source, $end, 'Entry slice requires an explicit value return');
		}
	}
}
