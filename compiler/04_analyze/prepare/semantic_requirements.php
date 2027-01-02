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
	case capture;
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
	private bool $published = false;

	public function record(demand_kind $kind, ast_node $site): void
	{
		if ($this->published) throw new \LogicException('Cannot extend published body demands');
		$this->kinds[] = $kind;
		$this->sites[] = $site;
	}

	public function publish(): void
	{
		if ($this->published) throw new \LogicException('Body demands already published');
		$this->published = true;
	}
}

/**
 * Publish requirements while visiting the selected operation, preserving its exact source occurrence.
 * Stage 3. Keep ordinary facts on the prepared node. Lowering should bind unresolved providers from the
 * same occurrence, keeping the order of effects and the distinction between a borrow and a snapshot.
 * The current optional collector still chooses shared conventions. Move that decision in M04.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
trait Semantic_Requirements
{
	/** Publish a settled input once. A missing provider retires only the shared
	 * candidate. Source checking and the independent lifetime proofs continue. */
	#[Action('publish_input')]
	#[Consumes(Contract::SEMANTIC_FACTS)]
	#[Produces(Contract::SEMANTIC_OPERATION)]
	private function publish_input(ast_expression $value, bool $output = false, bool $delivery = false): void
	{
		$this->demands?->record($output ? demand_kind::output : ($delivery ? demand_kind::delivery : demand_kind::input), $value);
		$this->legacy_input($value, $output, $delivery);
	}

	private function legacy_input(ast_expression $value, bool $output = false, bool $delivery = false): void
	{
		if (!$this->requirements) return;
		if ($output) $this->requirements->exclude_worker();
		if (!Generic_Routes::attempt(fn() => $delivery ? $this->requirements->delivery($value)
			: $this->requirements->input($value), $this->generic_failure))
			$this->requirements = null;
	}
}
