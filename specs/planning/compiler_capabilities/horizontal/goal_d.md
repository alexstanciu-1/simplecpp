# Goal D — numeric power and remainder

Doc Status: planning

Compared with [Goal C](goal_c.md) at `441dd47d8` on dev002.
[Case ledger](goal_d_writes.tsv) · [Sweep source](writes.py)

## Decisions and evidence

[Integer power](../../../integer_power.md) widens both operands to int64,
including two operands of the same narrow width. The ordinary checked store
owns narrowing. The [floating rules](../../../compiler_scalars_v0_2.md#numeric-power-and-remainder)
preserve the integral exponent of a floating base. The runtime splits large
exponents into exactly representable high and low parts of the same sign.
This preserves odd exponents beyond 2^53 without negating INT64_MIN. Two
rounded powers and a multiply do not promise a correctly rounded result.
Python binary remainder takes the divisor sign including zero. Its tokenizer
still rejects augmented remainder. Boxed operator permissions are unchanged.
Full-range uint64 remains deferred.

The [grouped fixture](../../../../compiler/tests/compiler_capabilities/numeric_payloads.phs)
and [Python peer](../../../../compiler/tests/compiler_capabilities/numeric_payloads_python.py)
exercise ordinary, nullable and result operands, floating special values,
failed extraction before RHS effects, RHS mutation, checked narrowing and
failed stores. The [driver](../../../../compiler/tests/compiler_capabilities/run.py)
checks both native executions and rejects floating write-back into integers.
The resident power tests now cover compatible byte and nullable float edits,
invalid boolean edits, recovery and deletion. Python division edits were
also exercised with PHP, C++ and JS providers.

## Measurements

| Sweep | Goal C | Goal D |
| --- | ---: | ---: |
| Prepared and emitted | 584 | 624 |
| Expected native output on both backends | 584 | 624 |
| Preparation rejection | 40 | 0 |
| Late failures | 0 | 0 |

All 584 previous exit codes and output streams matched. The five changes per
destination are nullable byte power, float and nullable float remainder,
and float and nullable float power. Each of local, reference, inline,
value-class, shared class, explicit shared, unique and static passed 78/78.
The sweep uses an integer literal RHS. An additional temporary native probe
used all ordered pairs of the seven admitted integer widths and float with
values 2 and 3. Both backends passed 64 powers, 57 writable powers, 15
floating remainders and 8 floating remainder writes.

Default CTest passed 948/973 in 92.59 seconds with the same 25 failing names
as Goal C. All 22 capability groups passed separately. Numeric payloads took
1.77 seconds in isolation. All 39 compiler artifacts verified. The style
check retained the same 303 diagnostics. Local full build lacked fcgiapp.h.
The focused runtime target and both local native executions passed.

| Lines | Added | Changed | Removed |
| --- | ---: | ---: | ---: |
| Handwritten compiler | 0 | 1 | 0 |
| Generator and declaration template | 60 | 11 | 1 |
| Generated compiler PHP | 15 | 31 | 1 |
| Metadata | 36 | 6 | 0 |
| Runtime implementation | 30 | 0 | 0 |
| Tests | 84 | 34 | 0 |
| Existing documentation and progress | 20 | 35 | 0 |

Counts pair replaced lines within zero-context hunks and exclude this report,
the ledger and unrelated work. Token counts across changed PHP implementations
show no handwritten compiler dispatch change. Generator code gained nine
`if` statements. Generated compiler PHP gained two `if` statements and one
`match` expression. These counts exclude individual arms and ternaries.
The generated boxed PHP remained byte-identical. No destination-specific
branches or new backend instructions were needed. The shared compound
lowering now supplies the original RHS payload type to the generated binding.

```php
return $this->lower_cpp_binary($site->operator, $left, $right, $site->value->value_type());
```
