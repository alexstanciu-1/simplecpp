<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Checked numeric services on normalized scalar words.
 * Stage 3 M06 share width restoration and checked arithmetic across ordinary and generic operands.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::CONVERSIONS)]
#[Responsibilities(Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_INTRINSICS, Responsibility::LLVM_CONTROL)]
#[MigrationPending('M06')]
trait Llvm2_Numeric
{
	/** Apply the prepared integer width before narrowing. */
	private function bounds(string $word, int $bits /** uint8 */ = 32, bool $signed = true, bool $entry = true): string
	{
		[$lo, $hi] = Lowered_Declarations::integer_bounds(($signed ? 'i' : 'u') . $bits);
		$id = '%bounds.' . $this->next++;
		$this->requirements->need($entry ? 'entry' : 'checked-word');
		return "  $id.lo = icmp sge i64 $word, $lo\n  $id.hi = icmp sle i64 $word, $hi\n"
			. "  $id = and i1 $id.lo, $id.hi\n"
			. $this->guard($id, $entry ? 'Entry return is outside native int range' : 'integer_cast_out_of_range');
	}

	/** Convert binary64 bits only after proving the requested integer range. */
	private function float_to_integer(string $id, string $a, int $bits /** uint8 */, bool $signed, ?\Closure $guard = null): string
	{
		// Exclude NaN and out-of-word values before fptosi. Narrow only after truncation toward zero.
		$this->requirements->need('checked-word');
		$text = "  $id.fp = bitcast i64 $a to double\n"
			. "  $id.lo = fcmp oge double $id.fp, 0xC3E0000000000000\n"
			. "  $id.hi = fcmp olt double $id.fp, 0x43E0000000000000\n"
			. "  $id.ok = and i1 $id.lo, $id.hi\n"
			. ($guard === null ? $this->guard("$id.ok", 'integer_cast_out_of_range') : $guard("$id.ok", 'integer_cast_out_of_range'))
			. "  $id = fptosi double $id.fp to i64\n";
		return $text . ($bits === 64 ? '' : $this->bounds($id, $bits, $signed, false));
	}

	/** Only shifts can carry a projected width. Casts use the fixed domain bound by lowering. */
	private function integer_width_operation(scalar_instruction $step, string $id, string $a): string
	{
		$width = $step->width;
		$bits = $width->bits;
		if ($step->op === scalar_opcode::checked_integer) {
			if ($bits === 8 && !$width->signed) $this->requirements->need('checked-byte');
			return $this->bounds($a, $bits, $width->signed, false) . "  $id = add i64 $a, 0\n";
		}
		if ($step->op === scalar_opcode::float_to_integer) return $this->float_to_integer($id, $a, $bits, $width->signed);
		if ($step->op === scalar_opcode::truncate_integer) {
			$extend = $width->signed ? 'sext' : 'zext';
			return "  $id.raw = trunc i64 $a to i$bits\n  $id = $extend i$bits $id.raw to i64\n";
		}
		return $this->integer_shift($step->op, $id, $a, self::operand($step->arguments[1]), $width);
	}

	/** Check the count against the declared width before narrowing either operand or shifting. */
	private function integer_shift(scalar_opcode $op, string $id, string $a, string $count, lowered_integer_width $width): string
	{
		$this->requirements->need('checked-shifts');
		$instruction = match ($op) {
			scalar_opcode::shift_left => 'shl',
			scalar_opcode::shift_right => $width->signed ? 'ashr' : 'lshr',
		};
		$bits = $width->bits;
		$text = '';
		if ($width->descriptor) {
			$descriptor = $width->descriptor->name;
			$text = "  $id.bytes = load i64, ptr %$descriptor\n  $id.bits = shl i64 $id.bytes, 3\n";
			$bits = "$id.bits";
		}
		$text .= "  $id.ok = icmp ult i64 $count, $bits\n" . $this->guard("$id.ok", 'shift_count_out_of_range');
		if ($width->descriptor || $bits === 64) return $text . "  $id = $instruction i64 $a, $count\n";
		$extend = $width->signed ? 'sext' : 'zext';
		return $text . "  $id.input = trunc i64 $a to i$bits\n  $id.count = trunc i64 $count to i$bits\n"
			. "  $id.raw = $instruction i$bits $id.input, $id.count\n"
			. "  $id = $extend i$bits $id.raw to i64\n";
	}

	/** Use the existing quotient check for both truncation and floor. Only the
	 * floor quotient rejects MIN / -1. No path evaluates an invalid sdiv or srem.
	 */
	private function quotient(string $id, string $a, string $b, bool $remainder, bool $floor): string
	{
		$this->requirements->need('checked-word');
		$text = "  $id.valid = icmp ne i64 $b, 0\n"
			. $this->guard("$id.valid", $remainder ? 'modulo_by_zero' : 'division_by_zero')
			. "  $id.min = icmp eq i64 $a, -9223372036854775808\n  $id.neg = icmp eq i64 $b, -1\n"
			. "  $id.wrap = and i1 $id.min, $id.neg\n  $id.divisor = select i1 $id.wrap, i64 1, i64 $b\n";
		if (!$floor) {
			$op = $remainder ? 'srem' : 'sdiv';
			return $text . "  $id = $op i64 $a, $id.divisor\n";
		}
		if (!$remainder) $text .= "  $id.fits = xor i1 $id.wrap, true\n" . $this->guard("$id.fits", 'division_overflow');
		$text .= "  $id.rem = srem i64 $a, $id.divisor\n  $id.nonzero = icmp ne i64 $id.rem, 0\n"
			. "  $id.signs = xor i64 $a, $b\n  $id.flip = icmp slt i64 $id.signs, 0\n"
			. "  $id.adjust = and i1 $id.nonzero, $id.flip\n";
		return $text . ($remainder
			? "  $id.delta = select i1 $id.adjust, i64 $b, i64 0\n  $id = add i64 $id.rem, $id.delta\n"
			: "  $id.delta = zext i1 $id.adjust to i64\n  $id.q = sdiv i64 $a, $id.divisor\n  $id = sub i64 $id.q, $id.delta\n");
	}

	/** Round the exact signed-word ratio once. Normalizing the operands leaves
	 * a 65-bit remainder and exactly 52 fractional steps. Avoid an i128 divide
	 * and its external support routine. The result is always normal or signed zero.
	 */
	private function real_quotient(string $id, string $a, string $b): string
	{
		$this->requirements->need('binary64-arithmetic');
		$this->globals['binary64.ratio'] ??= <<<'IR'
declare i64 @llvm.ctlz.i64(i64, i1 immarg)
define internal i64 @binary64.ratio(i64 %left, i64 %right) {
entry:
  %ln = icmp slt i64 %left, 0
  %rn = icmp slt i64 %right, 0
  %negated.x = sub i64 0, %left
  %negated.y = sub i64 0, %right
  %x = select i1 %ln, i64 %negated.x, i64 %left
  %y = select i1 %rn, i64 %negated.y, i64 %right
  %xs = icmp ule i64 %x, 9007199254740992
  %ys = icmp ule i64 %y, 9007199254740992
  %small = and i1 %xs, %ys
  %zero = icmp eq i64 %x, 0
  %direct = or i1 %small, %zero
  br i1 %direct, label %divide, label %normalize
divide:
  %a = sitofp i64 %left to double
  %b = sitofp i64 %right to double
  %q = fdiv double %a, %b
  %word = bitcast double %q to i64
  ret i64 %word
normalize:
  %lx = call i64 @llvm.ctlz.i64(i64 %x, i1 true)
  %ly = call i64 @llvm.ctlz.i64(i64 %y, i1 true)
  %nx = shl i64 %x, %lx
  %ny = shl i64 %y, %ly
  %smaller = icmp ult i64 %nx, %ny
  %extra = zext i1 %smaller to i64
  %difference = sub i64 %ly, %lx
  %exponent = sub i64 %difference, %extra
  %scaled = add i64 %exponent, 1023
  %high = shl i64 %scaled, 52
  %num = zext i64 %nx to i128
  %den = zext i64 %ny to i128
  %double = shl i128 %num, 1
  %top = select i1 %smaller, i128 %double, i128 %num
  %initial = sub i128 %top, %den
  br label %digit
digit:
  %index = phi i64 [0, %normalize], [%next, %digit]
  %fraction = phi i64 [0, %normalize], [%bits, %digit]
  %rem = phi i128 [%initial, %normalize], [%rest, %digit]
  %twice = shl i128 %rem, 1
  %take = icmp uge i128 %twice, %den
  %reduced = sub i128 %twice, %den
  %rest = select i1 %take, i128 %reduced, i128 %twice
  %low = zext i1 %take to i64
  %prefix = shl i64 %fraction, 1
  %bits = or i64 %prefix, %low
  %next = add i64 %index, 1
  %done = icmp eq i64 %next, 52
  br i1 %done, label %round, label %digit
round:
  %tail = shl i128 %rest, 1
  %above = icmp ugt i128 %tail, %den
  %tie = icmp eq i128 %tail, %den
  %odd = and i1 %tie, %take
  %up = or i1 %above, %odd
  %carry = zext i1 %up to i64
  %rounded = add i64 %bits, %carry
  %absolute = add i64 %high, %rounded
  %signs = xor i64 %left, %right
  %sign = and i64 %signs, -9223372036854775808
  %answer = or i64 %absolute, %sign
  ret i64 %answer
}

IR;
		return "  $id.valid = icmp ne i64 $b, 0\n" . $this->guard("$id.valid", 'division_by_zero')
			. "  $id = call i64 @binary64.ratio(i64 $a, i64 $b)\n";
	}


	/** Reject a negative exponent on either signed zero, then use binary64 pow. */
	private function float_power(string $id, string $a, string $b, bool $integer): string
	{
		$pow = $this->external('float_power', Llvm2_Target::NUMERIC_POWER_EXTERNAL);
		$text = "  $id.base = bitcast i64 $a to double\n";
		if ($integer) {
			$this->integer_exponent_power($pow);
			$text .= "  $id.negative = icmp slt i64 $b, 0\n";
		} else {
			$text .= "  $id.exponent = bitcast i64 $b to double\n  $id.negative = fcmp olt double $id.exponent, 0.0\n";
		}
		$text .= "  $id.nonzero = fcmp une double $id.base, 0.0\n"
			. "  $id.nonnegative = xor i1 $id.negative, true\n  $id.valid = or i1 $id.nonzero, $id.nonnegative\n"
			. $this->guard("$id.valid", 'division_by_zero');
		$text .= $integer
			? "  $id.power = call double @binary64.integer_power(double $id.base, i64 $b)\n"
			: "  $id.power = call $pow(double $id.base, double $id.exponent)\n";
		return $text . "  $id = bitcast double $id.power to i64\n";
	}

	/** Match the native split for large integral exponents. Both parts convert
	 * exactly and have the same sign, so parity is retained without undoing underflow.
	 */
	private function integer_exponent_power(string $pow): void
	{
		$this->globals['binary64.integer_power'] ??= <<<IR
define internal double @binary64.integer_power(double %base, i64 %exponent) {
entry:
  %high = icmp sgt i64 %exponent, 9007199254740992
  %low = icmp slt i64 %exponent, -9007199254740992
  %split = or i1 %high, %low
  br i1 %split, label %large, label %ordinary
ordinary:
  %exact = sitofp i64 %exponent to double
  %power = call $pow(double %base, double %exact)
  ret double %power
large:
  %tail = srem i64 %exponent, 1024
  %head = sub i64 %exponent, %tail
  %first = sitofp i64 %head to double
  %last = sitofp i64 %tail to double
  %main = call $pow(double %base, double %first)
  %rest = call $pow(double %base, double %last)
  %result = fmul double %main, %rest
  ret double %result
}

IR;
	}

	/** Scale by exact powers of two. At each subtraction the operands are within
	 * a factor of two, so no rounding error enters the remainder. LLVM frem can
	 * lower to an external fmod, which the standalone target does not import.
	 */
	private function float_remainder(string $id, string $a, string $b, bool $floor): string
	{
		$this->globals['binary64.remainder'] ??= <<<'IR'
define internal i64 @binary64.remainder(i64 %left, i64 %right, i1 %floor) {
entry:
  %ax = and i64 %left, 9223372036854775807
  %ay = and i64 %right, 9223372036854775807
  %x = bitcast i64 %ax to double
  %y = bitcast i64 %ay to double
  %finite = icmp ult i64 %ax, 9218868437227405312
  %number = icmp ule i64 %ay, 9218868437227405312
  %valid = and i1 %finite, %number
  br i1 %valid, label %compare, label %invalid
invalid:
  ret i64 9221120237041090560
compare:
  %small = icmp ult i64 %ax, %ay
  br i1 %small, label %sign, label %scale
scale:
  %divisor = phi double [%y, %compare], [%twice, %scale]
  %twice = fadd double %divisor, %divisor
  %fits = fcmp ole double %twice, %x
  br i1 %fits, label %scale, label %reduce
reduce:
  %rest = phi double [%x, %scale], [%after, %reduce]
  %unit = phi double [%divisor, %scale], [%half, %reduce]
  %take = fcmp oge double %rest, %unit
  %diff = fsub double %rest, %unit
  %after = select i1 %take, double %diff, double %rest
  %last = fcmp oeq double %unit, %y
  %half = fmul double %unit, 5.000000e-01
  br i1 %last, label %sign, label %reduce
sign:
  %magnitude = phi double [%x, %compare], [%after, %reduce]
  %bits = bitcast double %magnitude to i64
  %original = and i64 %left, -9223372036854775808
  %signed = or i64 %bits, %original
  %flip = xor i64 %left, %right
  %different = icmp slt i64 %flip, 0
  %adjust = and i1 %floor, %different
  br i1 %adjust, label %correct, label %done
correct:
  %zero = icmp eq i64 %bits, 0
  %signbit = and i64 %right, -9223372036854775808
  %remainder = bitcast i64 %signed to double
  %denominator = bitcast i64 %right to double
  %sum = fadd double %remainder, %denominator
  %word = bitcast double %sum to i64
  %result = select i1 %zero, i64 %signbit, i64 %word
  ret i64 %result
done:
  ret i64 %signed
}

IR;
		$mode = $floor ? 'true' : 'false';
		return "  $id.abs = and i64 $b, 9223372036854775807\n  $id.valid = icmp ne i64 $id.abs, 0\n"
			. $this->guard("$id.valid", 'division_by_zero')
			. "  $id = call i64 @binary64.remainder(i64 $a, i64 $b, i1 $mode)\n";
	}

	/** Square only while another bit remains. An unused final square can overflow a valid power. */
	private function integer_power(string $id, string $a, string $b): string
	{
		$this->globals['integer.power'] ??= <<<'IR'
declare {i64,i1} @llvm.smul.with.overflow.i64(i64,i64)
define internal {i64,i1} @integer.power(i64 %base, i64 %exponent) {
entry:
  br label %step
step:
  %n = phi i64 [%exponent, %entry], [%rest, %next]
  %x = phi i64 [%base, %entry], [%squared, %next]
  %acc = phi i64 [1, %entry], [%product, %next]
  %odd = trunc i64 %n to i1
  %factor = select i1 %odd, i64 %x, i64 1
  %pair = call {i64,i1} @llvm.smul.with.overflow.i64(i64 %acc, i64 %factor)
  %product = extractvalue {i64,i1} %pair, 0
  %overflow = extractvalue {i64,i1} %pair, 1
  %rest = lshr i64 %n, 1
  %last = icmp eq i64 %rest, 0
  %stop = or i1 %last, %overflow
  br i1 %stop, label %done, label %next
done:
  ret {i64,i1} %pair
next:
  %square = call {i64,i1} @llvm.smul.with.overflow.i64(i64 %x, i64 %x)
  %squared = extractvalue {i64,i1} %square, 0
  %failed = extractvalue {i64,i1} %square, 1
  br i1 %failed, label %fail, label %step
fail:
  ret {i64,i1} %square
}

IR;
		return "  $id.nonnegative = icmp sge i64 $b, 0\n"
			. $this->guard("$id.nonnegative", 'power_negative_exponent')
			. "  $id.pair = call {i64,i1} @integer.power(i64 $a, i64 $b)\n"
			. "  $id.failed = extractvalue {i64,i1} $id.pair, 1\n  $id.ok = xor i1 $id.failed, true\n"
			. $this->guard("$id.ok", 'power_overflow')
			. "  $id = extractvalue {i64,i1} $id.pair, 0\n";
	}
}
