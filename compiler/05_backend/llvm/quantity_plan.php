<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Opt-in experiment. The plan is local to one prepared body and owns no compiler state. */
final readonly class Llvm_Quantity_Guard
{
	public function __construct(public ast_expression $left, public string $predicate, public ast_expression $right, public int $failure)
	{
	}
}

/** Checked snapshot, scalar guards and explicit writeback. */
final readonly class Llvm_Quantity_Plan
{
	/** @param list<Llvm_Quantity_Guard> $before @param list<Llvm_Quantity_Guard> $after */
	private function __construct(public array $before, public ast_local_declaration $snapshot, public array $after,
		public ast_field_assignment $update, public ast_index_assignment $write, public int $success)
	{
	}

	/** Pin the experiment for the publication session. */
	public static function mode(): string
	{
		static $mode = null;
		return $mode ??= match ($value = getenv('SCPP_LLVM_QUANTITY_PLAN')) {
			false, '', 'baseline' => 'baseline',
			'typed', 'private' => $value,
			default => throw new \RuntimeException('Unknown LLVM quantity plan'),
		};
	}

	/** Keep the compact representation private to a three-integer structure. */
	public static function packed(ast_record_declaration $record): bool
	{
		if (self::mode() !== 'private' || $record->short_name !== 'InvoiceQuantityChange'
			|| $record->kind !== record_kind::structure || $record->trait_hooks !== []
			|| Llvm_Records::storage($record->definition) !== 'inline_record' || count($record->fields) !== 3
			|| $record->definition->base() !== null || $record->definition->constructor() !== null) return false;
		foreach ($record->fields as $field) if ($field->type_def() !== type_int64::instance()) return false;
		return true;
	}

	private static function member(ast_expression $value, ast_local_binding $root): bool
	{
		return $value instanceof ast_field_expression && $value->receiver instanceof ast_name_expression
			&& $value->receiver->refers_to($root) && !$value->is_dynamic_key();
	}

	/** Flatten only short-circuit OR. @return list<Llvm_Quantity_Guard>|null */
	private static function guards(ast_if_statement $statement, ast_local_binding $change, ast_local_binding $invoice,
		?ast_local_declaration $item, string $collection): ?array
	{
		if (count($statement->arms) !== 1) return null;
		$arm = $statement->arms[0];
		$return = $arm->body->statements[0] ?? null;
		if (count($arm->body->statements) !== 1 || !$return instanceof ast_return_statement
			|| !$return->value instanceof ast_integer_expression) return null;
		$pending = [$arm->condition];
		$result = [];
		while ($pending !== []) {
			$test = array_pop($pending);
			if (!$test instanceof ast_binary_expression) return null;
			if ($test->operator === binary_operator::logical_or) {
				array_push($pending, $test->right, $test->left);
				continue;
			}
			$predicate = match ($test->operator) {
				binary_operator::less => 'slt', binary_operator::greater_equal => 'sge',
				binary_operator::not_identical => 'ne', default => null,
			};
			if ($predicate === null || $test->execution_type() !== type_int64::instance()
				|| ($test instanceof ast_key_comparison && $test->tests_key())) return null;
			foreach ([$test->left, $test->right] as $operand) {
				if ($operand->type_def() !== type_int64::instance()) return null;
				if ($operand instanceof ast_integer_expression || self::member($operand, $change)
					|| ($item !== null && self::member($operand, $item))) continue;
				if (!$operand instanceof ast_call_expression || $operand->cardinality !== collection_cardinality::count
					|| !self::member($operand->arguments[0], $invoice) || $operand->arguments[0]->field !== $collection) return null;
			}
			$result[] = new Llvm_Quantity_Guard($test->left, $predicate, $test->right, $return->value->integer());
		}
		return $result;
	}

	/** Match only the prepared invoice pattern. @param list<ast_statement> $statements */
	public static function prepare(ast_function_declaration $function, array $statements): ?self
	{
		if ($function->short_name !== 'apply_quantity_change' || self::mode() === 'baseline' || $function->has_receiver()
			|| count($statements) !== 6 || count($function->parameters) !== 2) return null;
		[$invoice, $change] = $function->parameters;
		if ($invoice->mode !== passing_mode::value || $change->mode !== passing_mode::value
			|| !$change->type_def() instanceof record_type_definition || Llvm_Records::storage($change->type_def()) !== 'inline_record'
			|| $change->type_def()->declaration->short_name !== 'InvoiceQuantityChange'
			|| $change->type_def()->declaration->source() !== $function->source()) return null;
		[$first, $item, $second, $update, $write, $return] = $statements;
		if (!$first instanceof ast_if_statement || !$second instanceof ast_if_statement
			|| $item::class !== ast_local_declaration::class || !($read = $item->initializer) instanceof ast_index_expression
			|| !$update instanceof ast_field_assignment || !$write instanceof ast_index_assignment
			|| !$return instanceof ast_return_statement || !$return->value instanceof ast_integer_expression) return null;
		if (!self::member($read->receiver, $invoice) || !$read->receiver->type_def() instanceof vector_type_definition
			|| Llvm_Records::storage($read->receiver->type_def()) !== 'vector_inline_record'
			|| $read->type_def() !== $item->type_def() || !self::member($read->index, $change)
			|| $read->index->type_def() !== type_int64::instance()
			|| !self::member($update->target, $item) || !self::member($update->value, $change)
			|| $update->target->type_def() !== type_int64::instance() || $update->value->type_def() !== type_int64::instance()
			|| !self::member($write->receiver, $invoice) || $write->receiver->field !== $read->receiver->field
			|| !self::member($write->index, $change) || $write->index->field !== $read->index->field
			|| !$write->value instanceof ast_name_expression || !$write->value->refers_to($item)) return null;
		$before = self::guards($first, $change, $invoice, null, $read->receiver->field);
		$after = self::guards($second, $change, $invoice, $item, $read->receiver->field);
		if ($before === null || $after === null) return null;
		return new self($before, $item, $after, $update, $write, $return->value->integer());
	}
}

/** Render an admitted plan inside the existing owning frame. */
trait Llvm_Quantity_Emission
{
	/** All rejection edges terminate, so cached projections dominate their uses. */
	private function quantity_body(ast_function_declaration $function, Llvm_Quantity_Plan $plan): void
	{
		$change = $function->parameters[1];
		$record = $change->type_def()->declaration;
		$packed = Llvm_Quantity_Plan::packed($record);
		$slots = [];
		$words = null;
		// Only the independent by-value input is immutable throughout this plan.
		$slot = function (ast_field_expression $field) use ($change, $record, $packed, &$slots, &$words): string {
			if (!$field->receiver->refers_to($change)) return $this->value($field, true);
			$key = $field->field;
			if (isset($slots[$key])) return $slots[$key];
			if (!$packed) return $slots[$key] = $this->value($field, true);
			$words ??= $this->call('scpp_llvm_record_words', 'ptr', ['ptr ' . $this->locals[spl_object_id($change)]]);
			$index = array_search($key, array_keys($record->fields), true);
			if ($index === false) throw new \LogicException('Missing private integer member');
			$this->body .= "  %word$index = getelementptr { i64, i64, i64 }, ptr $words, i32 0, i32 $index\n";
			return $slots[$key] = "%word$index";
		};
		$operand = function (ast_expression $value) use ($slot): string {
			if ($value instanceof ast_integer_expression) return (string)$value->integer();
			return $this->scalar_load('i64', $value instanceof ast_field_expression ? $slot($value) : $this->value($value));
		};
		$number = 0;
		foreach ([$plan->before, $plan->after] as $phase => $guards) {
			if ($phase === 1) {
				$read = $plan->snapshot->initializer;
				$items = $this->value($read->receiver, true);
				$index = $slot($read->index);
				// The checked read already owns an independent copy in the function frame.
				$item = $this->call('scpp_llvm_get_vector_inline_record', 'ptr', ['ptr %frame', "ptr $items", "ptr $index"]);
				$this->locals[spl_object_id($plan->snapshot)] = $item;
			}
			foreach ($guards as $guard) {
				$left = $operand($guard->left);
				$right = $operand($guard->right);
				$n = $number++;
				$this->body .= "  %reject$n = icmp $guard->predicate i64 $left, $right\n"
					. "  br i1 %reject$n, label %reject.$n, label %accept.$n\nreject.$n:\n  ret i64 $guard->failure\naccept.$n:\n";
			}
		}
		$value = $operand($plan->update->value);
		$target = $slot($plan->update->target);
		$this->body .= "  store i64 $value, ptr $target\n";
		$this->call('scpp_llvm_set_copy_arg_vector_inline_record', 'void', ["ptr $items", "ptr $index", "ptr $item"]);
		$this->body .= "  ret i64 $plan->success\n";
	}
}
