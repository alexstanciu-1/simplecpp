<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The use of a settled occurrence or the boundary of its lexical lifetime. */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::EVALUATION)]
#[MigrationPending('M04')]
enum demand_kind
{
	case input;
	case output;
	case delivery;
	case mutation;
	case probe;
	case key_hash;
	case binary;
	case cast;
	case owner_result;
	case initializer;
	case literal;
	case callable_use;
	case lambda_entry;
	case lambda_exit;
	case block_begin;
	case block_end;
	case statement_begin;
	case statement_end;
	case branch_test;
	case return_conversion;
	case yield_value;
	case base_call;
	case iteration;
	case handler;
	case alias;
	case local;
	case weak_release;
	case field_replace;
	case field_assign;
	case index_replace;
	case index_assign;
	case append;
	case write;
	case suspend;
	case discard_call;
	case return_value;

	/** These effects exclude worker execution under every binding, even inside a concrete closure. */
	public function excludes_worker(): bool
	{
		return match ($this) {
			self::output, self::handler, self::lambda_exit => true,
			default => false,
		};
	}
}

/**
 * Ordered uses in one symbolic body. Parallel lists keep one borrowed site per kind
 * without allocating an object per use. Nested lambdas share the enclosing generation.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::EVALUATION)]
#[MigrationPending('M04')]
final class body_demands
{
	/** @var demand_kind[] */
	public private(set) array $kinds /** list<demand_kind> */ = [];
	/** @var ast_node[] Native non-owning references to this body's occurrences. */
	public private(set) array $sites /** list<ast_node> */ = [];
	public private(set) ?ast_call_expression $terminal_write = null;
	public private(set) bool $excludes_worker = false;
	private bool $published = false;

	public function record(demand_kind $kind, ast_node $site): void
	{
		if ($this->published) throw new \LogicException('Cannot extend published body demands');
		$this->kinds[] = $kind;
		$this->sites[] = $site;
		if ($kind->excludes_worker() || ($kind === demand_kind::local && !Mt_Rules::shared_local($site))) $this->excludes_worker = true;
	}

	public function publish(?ast_call_expression $terminal_write): void
	{
		if ($this->published) throw new \LogicException('Body demands already published');
		$this->terminal_write = $terminal_write;
		$this->published = true;
	}
}

/**
 * Publish requirements while visiting the selected operation, preserving its exact source occurrence.
 * Lowering binds providers after successful publication of the complete sequence.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
trait Semantic_Requirements
{
	/** Preserve the use even when a previous occurrence has no implementation. */
	#[Migrated('M04')]
	#[Action('publish_input')]
	#[Consumes(Contract::SEMANTIC_FACTS)]
	#[Produces(Contract::SEMANTIC_OPERATION)]
	private function publish_input(ast_expression $value, bool $output = false, bool $delivery = false): void
	{
		$this->demands?->record($output ? demand_kind::output : ($delivery ? demand_kind::delivery : demand_kind::input), $value);
	}
}
