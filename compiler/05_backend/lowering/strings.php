<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Output one prepared byte string with its explicit length. */
final readonly class lowered_output implements lowered_operation
{
	public function __construct(public string $bytes)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Repeat a byte literal and output its owned temporary within this full expression. */
final readonly class lowered_repeat_output implements lowered_operation
{
	public string $bytes;
	public int|string $count;

	public function __construct(string $bytes, int|string $count)
	{
		$this->bytes = $bytes;
		$this->count = $count;
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Construct string storage from a byte literal, optionally repeating it before publication. */
final readonly class lowered_string_init implements lowered_operation
{
	public function __construct(public scalar_place $place, public string $bytes, public int|string|null $count)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** String-to-string operations on resolved places. Only construction starts a new lifetime. */
enum string_transfer: string
{
	case copy = 'copy';
	case replace = 'replace';
	case move = 'move';
	case append = 'append';
}

/** Transfer binary string contents between two resolved storage locations. */
final readonly class lowered_string_transfer implements lowered_operation
{
	public function __construct(public string_transfer $op, public scalar_place $destination, public scalar_place $source)
	{
	}

	public function may_throw(): bool
	{
		return $this->op !== string_transfer::move;
	}
}

/** Construct an owned string using the formatter selected during preparation. */
final readonly class lowered_string_format implements lowered_operation
{
	public function __construct(public scalar_place $place, public string $formatter, public int|string $value)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Reserve the result across its argument evaluation scope. Its lifetime starts on successful return. */
final readonly class lowered_string_result implements lowered_operation
{
	public function __construct(public scalar_place $place)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** Read one initialized binary string for output. */
final readonly class lowered_string_echo implements lowered_operation
{
	public function __construct(public scalar_place $place)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Lower output operands in written order. A repeated literal owns its result through the echo call. */
trait Lowered_String_Output
{
	private function literal_repeat(ast_expression $v): bool
	{
		return $v::class === ast_call_expression::class && $v->type_def() === type_string::instance() && $v->callable_binding() === null && $v->qualifier !== call_qualifier::stored_value && $v->implementation() instanceof runtime_function
				&& $v->implementation()->name() === 'str_repeat' && $v->receiver === null
				&& count($v->arguments) === 2 && $v->arguments[0] instanceof ast_string_expression
				&& $v->conversion(0) === value_conversion::identity && $v->conversion(1) === value_conversion::identity
				&& ($v->arguments[1] instanceof ast_integer_expression || $v->arguments[1] instanceof ast_name_expression);
	}

	/** Publish a new lifetime immediately after successful construction, before later operands. */
	private function initialize_string(scalar_place $place, ast_expression $expr): void
	{
		if ($expr instanceof ast_call_expression && $expr->receiver !== null && self::error_type($expr->receiver->type_def()) === 'exception' && $expr->implementation() instanceof runtime_function && in_array($expr->name, ['get_message', 'get_file'], true) && !$expr->arguments) {
			$this->function->define($expr->name === 'get_file' ? scalar_opcode::error_file : scalar_opcode::error_message, [$this->error_value($expr->receiver, 'exception'), $place]);
			$init = null;
		} elseif ($expr instanceof ast_cast_expression && self::box_kind($expr->operand->type_def()) !== null && $expr->conversion() === value_conversion::unbox_explicit) {
			$this->function->define(scalar_opcode::box_to_string, [$this->reference($expr->operand), $place]);
			$init = null;
		} elseif ($expr instanceof ast_string_expression) $init = new lowered_string_init($place, $expr->bytes(), null);
		elseif ($this->literal_repeat($expr)) $init = new lowered_string_init($place, $expr->arguments[0]->bytes(), $this->value($expr->arguments[1]));
		elseif ($expr instanceof ast_interpolated_string) {
			foreach ($expr->parts as $i => $part) {
				if ($i === 0) $this->initialize_string($place, $part);
				else $this->scoped(fn() => $this->function->instructions[] = new lowered_string_transfer(string_transfer::append, $place, $this->string_operand($part)));
			}
			return;
		} elseif (($expr instanceof ast_interpolation_name || $expr instanceof ast_interpolation_field) && $expr->type_def() !== type_string::instance()) {
			$formatter = match ($expr->conversion()) {
				value_conversion::format_uint8 => 'uint8',
				value_conversion::format_int64 => 'int64',
				value_conversion::format_bool_t => 'bool',
				default => Scalar_Lowering::unsupported($expr),
			};
			$init = new lowered_string_format($place, $formatter, $this->value($expr));
		} elseif ($this->borrowed_string($expr)) $init = new lowered_string_transfer(string_transfer::copy, $place, $this->reference($expr));
		elseif ($expr instanceof ast_binary_expression && $expr->operator === binary_operator::concatenate
			&& ($expr->left_conversion | $expr->right_conversion) === value_conversion::identity) {
			$this->initialize_string($place, $expr->left);
			$this->scoped(fn() => $this->function->instructions[] = new lowered_string_transfer(string_transfer::append, $place, $this->string_operand($expr->right)));
			return;
		} elseif ($expr instanceof ast_call_expression && $expr->implementation() instanceof ast_function_declaration && $expr->reference_origin() === null) {
			$this->function->instructions[] = new lowered_string_result($place);
			$this->scoped(fn() => $this->call($expr, $place));
			$init = null;
		} else Scalar_Lowering::unsupported($expr);
		if ($init !== null) $this->function->instructions[] = $init;
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::string, $place);
		++$this->next_guard;
	}

	/** Names and calls returning a reference designate live source storage. */
	private function borrowed_string(ast_expression $expr): bool
	{
		return $expr->type_def() === type_string::instance() && ($expr instanceof ast_name_expression
			|| ($expr instanceof ast_call_expression && $expr->reference_origin() !== null));
	}

	/** Reuse borrowed storage or materialize an owned expression in the active scope. */
	private function string_operand(ast_expression $expr): scalar_place
	{
		if ($this->borrowed_string($expr)) return $this->reference($expr);
		$place = $this->function->place('string');
		$this->initialize_string($place, $expr);
		return $place;
	}

	/** Stabilize a temporary receiver until its checked read completes. */
	private function string_byte(ast_index_expression $expr): int|string
	{
		$read = fn() => $this->function->define(scalar_opcode::string_at, [$this->string_operand($expr->receiver), $this->value($expr->index)]);
		if ($expr->receiver instanceof ast_name_expression) return $read();
		$result = $this->function->place();
		$this->scoped(fn() => $this->function->store($result, $read()));
		return $this->function->load($result);
	}

	/** Convert the assigned scalar before checking the destination byte index. */
	private function byte_operand(ast_expression $expr, int $conversion): int|string
	{
		$value = $this->value($expr);
		return match ($conversion) {
			value_conversion::integer_checked => $this->function->define(scalar_opcode::checked_byte, [$value]),
			value_conversion::boolean_integer, value_conversion::identity, value_conversion::integer_proven, value_conversion::integer_widen => $value,
			default => Scalar_Lowering::unsupported($expr),
		};
	}

	/** Keep RHS temporaries live through mutation and release them at the statement boundary. */
	private function string_assignment(ast_assignment_statement $s): void
	{
		$place = $this->aliases[$s->name] ?? $this->locals[spl_object_id($s->local_def())];
		$op = match ($s->operator) {
			null => $this->borrowed_string($s->value) ? string_transfer::replace : string_transfer::move,
			binary_operator::concatenate => string_transfer::append,
			default => Scalar_Lowering::unsupported($s),
		};
		$this->scoped(fn() => $this->function->instructions[] = new lowered_string_transfer($op, $place, $this->string_operand($s->value)));
	}

	/** Accept a literal or a positional repeat with an already resolved scalar count. */
	private function output(ast_echo_statement $statement): void
	{
		foreach ($statement->values as $v) {
			if ($v instanceof ast_string_expression) $this->function->instructions[] = new lowered_output($v->bytes());
			elseif ($v instanceof ast_name_expression && $v->type_def() === type_string::instance()) {
				$this->function->instructions[] = new lowered_string_echo($this->reference($v));
			} elseif ($this->literal_repeat($v)) {
				$this->function->instructions[] = new lowered_repeat_output($v->arguments[0]->bytes(), $this->value($v->arguments[1]));
			} elseif ($v->type_def() === type_string::instance()) {
				$this->scoped(fn() => $this->function->instructions[] = new lowered_string_echo($this->string_operand($v)));
			} elseif (in_array($v->type_def(), [type_int64::instance(), type_bool::instance(), type_uint8::instance()], true)) {
				$op = $v->type_def() === type_bool::instance() ? scalar_opcode::echo_php_bool : scalar_opcode::echo_int;
				$this->function->define($op, [$this->value($v)]);
			} else Scalar_Lowering::unsupported($v);
		}
	}
}
