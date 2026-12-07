<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The caller owns the resume position, initialized locals and one shared capture. */
final readonly class lowered_cursor_contract
{
	public function __construct(public string $name)
	{
	}
}

/** Straight-line value producer. Each yield ends a state; completion closes the frame. */
final class lowered_generator
{
	/** @var list<list<lowered_output|lowered_destructor|int>> */
	public array $states = [];
	/** @var list<lowered_destructor> Activation order of the fieldless frame locals. */
	public array $locals = [];

	public function __construct(public readonly lowered_cursor_contract $contract)
	{
	}

	/** Split the prepared producer at value publications and record each activated local. */
	public function lower(ast_function_declaration $fn, Lowered_Declarations $declarations): void
	{
		$fn->body()->require_prepared();
		$state = [];
		foreach ($fn->body()->statements as $s) {
			if ($s instanceof ast_echo_statement) {
				foreach ($s->values as $v) {
					if (!$v instanceof ast_string_expression) Scalar_Lowering::unsupported($v);
					$state[] = new lowered_output($v->bytes());
				}
			} elseif ($s instanceof ast_local_declaration && $s->type_def() instanceof record_type_definition && $s->initializer instanceof ast_struct_default) {
				$drop = $declarations->destructors[$s->type_def()->name] ?? Scalar_Lowering::unsupported($s);
				if ($drop->has_fields) Scalar_Lowering::unsupported($s);
				$this->locals[] = $state[] = $drop;
			} elseif ($s instanceof ast_yield_statement && $s->key === null && $s->value instanceof ast_integer_expression && $s->conversion === value_conversion::identity) {
				$state[] = $s->value->integer();
				$this->states[] = $state;
				$state = [];
			} elseif ($s instanceof ast_return_statement && $s->value === null) break;
			else Scalar_Lowering::unsupported($s);
		}
		$this->states[] = $state;
	}

	/** Show continuation destinations and the cleanup required at each suspension. */
	public function dump(): string
	{
		$text = "generator {$this->contract->name} frame { resume, live, capture.shared }\n";
		$live = ['capture.shared'];
		foreach ($this->states as $i => $state) {
			$text .= "  resume $i\n";
			foreach ($state as $step) {
				if ($step instanceof lowered_output) $text .= '    echo.bytes ' . bin2hex($step->bytes) . "\n";
				elseif ($step instanceof lowered_destructor) {
					array_unshift($live, $step->record);
					$text .= "    activate $step->record\n";
				} else $text .= "    yield.i64 $step resume " . ($i + 1) . ' close [' . implode(', ', $live) . "]\n";
			}
		}
		return $text . '    complete; close [' . implode(', ', $live) . "]\n";
	}
}

/** Initialize at producer call, without entering its first resume state. */
final readonly class lowered_cursor_open implements lowered_operation
{
	public function __construct(public scalar_place $frame, public scalar_place $capture, public lowered_cursor_contract $contract)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** A named cursor remains live after an iteration breaks. */
trait Lowered_Cursors
{
	/** Bind the capture now and register the cursor for cleanup in its containing scope. */
	private function cursor_local(ast_local_declaration $s): void
	{
		$call = $s->initializer;
		if (!$call instanceof ast_call_expression || count($call->arguments) !== 1) Scalar_Lowering::unsupported($s);
		$contract = $this->declarations->cursors[$call->implementation()->symbol_key()] ?? Scalar_Lowering::unsupported($s);
		$frame = $this->locals[spl_object_id($s)] = $this->function->place('cursor_frame');
		$this->scoped(function () use ($call, $frame, $contract) {
			$capture = $this->owner_snapshot(builtin_drop::shared, $call->arguments[0]);
			$this->function->instructions[] = new lowered_cursor_open($frame, $capture, $contract);
		});
		$this->function->instructions[] = new lowered_cleanup_local($contract, $frame->name);
		++$this->next_guard;
	}

	/** Advance before each iteration and keep the selected frame alive across break. */
	private function cursor_loop(ast_foreach_statement $s): void
	{
		$type = $s->source_value->type_def();
		if ($s->key !== null || !$s->source_value instanceof ast_name_expression || $s->destination !== $s->value) Scalar_Lowering::unsupported($s);
		$contract = $this->declarations->cursors[$type->function->symbol_key()];
		$frame = $this->reference($s->source_value);
		$out = $this->locals[spl_object_id($s->value)] = $this->function->place();
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$body = $this->label('item');
		$this->function->instructions[] = $test;
		$signature = new scalar_signature('Q_cursor_next_' . $contract->name, ['place', 'place'], null, false, [0 => 'cursor_frame']);
		$ready = $this->function->define(scalar_opcode::call, [$frame, $out], $signature);
		$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $end);
		$this->function->instructions[] = $body;
		$this->scoped(fn() => $this->statements($s->body->statements));
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}
}
