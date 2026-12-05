<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Scalar values and integer addresses are distinct even when they occupy the same machine word. */
enum Plan_Kind: string
{
	case integer = 'i64';
	case predicate = 'i1';
	case floating = 'double';
	case address = 'ptr';
	case record = 'record';
}

/** Typed operand in one function's plan. */
final readonly class Plan_Value
{
	public function __construct(public Plan_Kind $kind, public string $name, public Plain_Layout|Owner_Layout|Native_Layout|null $layout = null,
		public Plan_Kind $pointee = Plan_Kind::integer)
	{
	}
}

/** Preserve named instruction kinds when dumping a plan. */
abstract readonly class Plan_Step implements \JsonSerializable
{
	/** @return array<string,mixed> */
	public function jsonSerialize(): array
	{
		return ['instruction' => static::class] + get_object_vars($this);
	}
}

/** Preserve the exact binary64 bit pattern, including signed zero and subnormals. */
final class Float_Constant
{
	public static function operand(float $value): Plan_Value
	{
		return new Plan_Value(Plan_Kind::floating, '0x' . bin2hex(pack('E', $value)));
	}
}

/** A scalar operation with one operand and a typed result. */
final readonly class Plan_Unary extends Plan_Step
{
	public function __construct(public Plan_Value $result, public string $opcode, public Plan_Value $operand)
	{
	}
}

/** Load operation in the function plan. */
final readonly class Plan_Load extends Plan_Step
{
	public function __construct(public Plan_Value $result, public Plan_Value $address)
	{
	}
}

/** Store operation in the function plan. */
final readonly class Plan_Store extends Plan_Step
{
	public function __construct(public Plan_Value $value, public Plan_Value $address)
	{
	}
}

/** Field operation in the function plan. */
final readonly class Plan_Field extends Plan_Step
{
	public function __construct(public Plan_Value $result, public Plan_Value $record, public int $index)
	{
	}
}

/** Binary operation in the function plan. */
final readonly class Plan_Binary extends Plan_Step
{
	public function __construct(public Plan_Value $result, public string $opcode, public Plan_Value $left, public Plan_Value $right)
	{
	}
}

/** Call operation in the function plan. */
final readonly class Plan_Call extends Plan_Step
{
	/** @param list<Plan_Value> $arguments */
	public function __construct(public Plan_Value $result, public Function_Abi $abi, public array $arguments, public ?Plan_Value $target = null)
	{
	}
}

/** Return operation in the function plan. */
final readonly class Plan_Return extends Plan_Step
{
	public function __construct(public Plan_Value $value)
	{
	}
}

/** Normal successor of a call that always raises a language exception. */
final readonly class Plan_Unreachable extends Plan_Step
{
}

/** Jump operation in the function plan. */
final readonly class Plan_Jump extends Plan_Step
{
	public function __construct(public string $target)
	{
	}
}

/** Label operation in the function plan. */
final readonly class Plan_Label extends Plan_Step
{
	public function __construct(public string $name)
	{
	}
}

/** Branch operation in the function plan. */
final readonly class Plan_Branch extends Plan_Step
{
	public function __construct(public Plan_Value $condition, public string $yes, public string $no)
	{
	}
}

/** Integer switch terminator with prepared constant labels. */
final readonly class Plan_Switch extends Plan_Step
{
	/** @param array<int,string> $cases */
	public function __construct(public Plan_Value $value, public string $default, public array $cases)
	{
	}
}
