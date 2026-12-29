# Numeric power

Doc Status: supporting

Preparation selects checked integer power after widening both integer inputs,
or floating power retaining an integral exponent when supplied. Compound
operations reuse checked destination conversion. The canonical
int64 runtime helper uses checked unsigned magnitudes and exponentiation by squaring.
It represents abs(INT64_MIN) without signed negation and avoids squaring an unused
factor. This mines the donor algorithm, not its compiler structures or wrapper ABI.

Power adds one binary enum identity and uses existing AST nodes/facts. Its precedence
is above prefix operators and it associates rightward. Prefix operands parse through
the power level; parentheses still require no retained grouping node. Preparation
visits operands once and does not constant-fold power.

Nullable integer operands reuse the shared checked payload conversion
and the generated int64 power binding. Compound power checks the
current payload and uses the existing carrier write-back policy.
The `nullable_power` fixture exercises execution through both
IR backends, including unchanged destinations from `finally`
after absent, negative-exponent, and overflow failures.

Compound admission now receives the operator. Generated per-operator permissions
allow power and ordinary arithmetic to be enabled independently. Existing compound
snapshots and write-back perform calculation before storage; reference RHS effects
survive failures. No new writable locations or value-producing assignments exist.

## Installed Runtime 2

Binary64 power uses the qualified Linux x86-64 system math library. The
compiler preserves integer exponents as words. For values outside the exact
consecutive binary64 integer range, the native split into two exact parts
preserves parity. Both signed zero bases use the existing
`division_by_zero` failure when the exponent is negative.

The [focused installed qualifier](../../runtime_2/qualification/numeric_transport/power_check.py)
checks Debug and Release, an ordinary detached archive, and a numeric client
that only uses integer power. It exercises parity beyond 2^53, signed zeros,
NaN, overflow to infinity, and preservation of the assignment destination
after a failed calculation.

## Structured runtime-error debt

The user approved the current runtime convention for this slice: std::runtime_error
messages power_negative_exponent and power_overflow. The normative donor contract's
structured code, component = scpp::pow, and operator = ** fields require a
separately designed runtime error API. Do not imply those fields currently exist.
Keep exact code strings and calculation behavior when that API is introduced.

## Verification

tests/power.php and tests/power_native.py cover all flavors, precedence/grouping,
mixed-width and mixed-domain admission, compound/self/reference writes and for headers. The native
observer independently computes bounded results with wider arithmetic, checks both
signed boundaries, huge exponents for -1/0/1, exact error messages, unchanged failed
destinations and preserved RHS writes.

Retained sessions test provider body edits, signature errors, repeated failure,
restoration, deletion/re-addition and no-op reuse; emitted artifacts are compared
against fresh compilation. Lowering purity and one-pass preparation are checked.

Raw proof: build/power-proof-2026-11-06/results.json; 12 native fixtures pass.
PHP fixture generation and incremental verification: 120.11 ms.
O2/g0, libc++, Ninja8, mold, no PCH/LTO, prebuilt runtime, fresh instrumented app
objects. Single main-fixture observations:

| Flavor | Native wall ms | Frontend ms | LLVM ms | Link ms |
| --- | ---: | ---: | ---: | ---: |
| cpp | 150.59 | 14.37 | 14.10 | 70 |
| php | 124.99 | 10.07 | 10.26 | 59 |
| js | 137.70 | 12.79 | 10.69 | 62 |
