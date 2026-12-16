# Numeric operator audit and implementation plan

Doc Status: planning

Reviewed: 2026-12-14 · `v0.2/develop-php` at `f92b05f66`

[Program progress](progress.md) · [Integer family audit](integer_scalar_audit.md) · [Integer corrections](integer_scalar_progress.md)

## Scope and baseline

This pass covers the active integer scalars and float64 through arithmetic,
power, bitwise operations, shifts, comparisons, unary signs and complement,
increment/decrement, and numeric compound assignment. Prepared `+`, `-`, and
`*` are the baseline. Include each existing flavor and supported destination
form in the regression inventory. Trace carrier payloads and boxed numeric
operators wherever they share these paths. Operator overloading, new type
admissions, and new collection specializations are deferred.

`int`/int64 and `byte`/uint8 are canonical aliases. The numeric module gates
int8, int16, int32, uint16, and uint32. The published uint64 identity is
transport-only in this compiler slice. Bool, enums, strings, carrier states,
and boxed runtime tags keep their own contracts. Numeric truth conversion stays
with condition handling and the existing short-circuit rules.
[Scalar contract](../../compiler_scalars_v0_2.md#optional-integer-activation--2026-11-14)
· [Numeric module](../../numeric_module.md#integer-arithmetic-and-comparison)

## Audit by operator group

| Group | Preparation and generated rules today | Lowering to review and behavior to preserve |
|---|---|---|
| Plain `+ - *` | Validated complete family combinations use the shared promotion rule. The expression retains execution type, result type, conversions, and word or native execution strategy. | Use the current shared value path as the reference. Preserve exact same-width result identity, mixed promotion, float rounding, and narrow unsigned multiplication. [Generated family rule](../../../tools/api_generator/php/compiler_families.php#L230) · [Numeric lowering](../../../compiler/05_backend/lowering/numeric.php#L368) |
| Ordinary `/ %` | Integer and mixed numeric families still produce concrete promotion branches. The binary plan selects checked helper bindings. Mixed float remainder is rejected. | Nominal-type branches still route these operations to the numeric adapter. Preserve integer truncation, dividend-sign remainder, float conversion and zero checks. The ordinary signed minimum divided by −1 has its existing native limit. [Binary plan](../../../tools/api_generator/php/compiler_plans.php#L434) · [Arithmetic guide](../../../compiler/docs/arithmetic.md) |
| Python `/ // %` | Distinct AST operators select int64 true division, float64 division, and int64 floor division/remainder. Only active contracted pairs are admitted. | True division of two int64 operands rounds the exact quotient once. Floor division rounds toward negative infinity, modulo has the divisor's sign, and signed minimum with −1 has distinct behavior per operation. Preserve the observed rejection of int16/int16 true division. [Flavor contract](../python_flavor.md#python-division-floor-division-and-modulo) · [Division plan](../../../tools/api_generator/php/compiler_plans.php#L451) |
| `**`, `**=` | Metadata selects the checked binding for exact int64 payloads, with existing carrier extraction and destination rules. | Keep one explicit exact-domain rule. Preserve precedence, right association, negative-exponent and overflow failures, and successful-write-only behavior. [Power contract](../../integer_power.md) |
| `& \| ^`, `<< >>` | Binary bitwise operators use the integer promotion group. Shifts authorize an independent count domain and retain the left execution and result type. Each integer type gets repeated count admission checks. | Separate the binary calculation from count transport and validation. Preserve width, sign extension and zero fill, and the negative or out-of-width count error. Different unsigned widths can participate as left and count even when their ordinary bitwise promotion rejects. [Bitwise contract](../../compiler_scalars_v0_2.md#integer-bitwise-and-shift-group--2026-11-06) · [Family generation](../../../tools/api_generator/php/compiler_families.php#L76) |
| Ordinary comparison, `<=>`, strict identity | Ordinary comparisons return bool. Three-way comparison returns canonical int64 and has its own generated promotion rows. Strict identity has same-canonical-type value comparison and fixed unequal results across admitted distinct identities. | Route boolean results through value and branch users. Keep NaN handling for ordinary and three-way floating comparisons distinct. Strict identity performs both operand evaluations and uses no numeric promotion. Preserve Python chain short-circuiting and the original middle-operand snapshot across links with different conversions. [Comparison policies](../../compiler_scalars_v0_2.md#plain-scalar-strict-identity--2026-11-06) · [Chain lowering](../../../compiler/05_backend/lowering/selection.php#L76) |
| Unary `+ - ~`, `++ --` | Generated per-type methods own unary and update admission. Unary settlement records result type. Update preparation checks the type and place, with separate rules for a consumed result. | Replace type-specific opcode-versus-adapter selection where the generated operation can express it. Preserve unsigned wrap, signed overflow limits, prefix/postfix snapshots, and existing writable-place and value-use restrictions. [Unary and update generation](../../../tools/api_generator/php/compiler_plans.php#L532) · [Update lowering](../../../compiler/05_backend/lowering/control.php#L139) |
| Numeric compound assignment | `prepare_storage_compound()` projects supported payloads and records execution, both conversions, and write-back. Generated compound pairs are separate from binary pairs. | Reuse the calculation with a separate place transaction. Resolve the place and retain its owner once, snapshot the old value before the RHS, evaluate the RHS once, complete checked conversion, and store only on success. Preserve indexed-place validation, carrier rewrapping, and boxed kind checks. [Prepared facts](../../../compiler/03_parse/structures/common.php#L560) · [Compound lowering](../../../compiler/05_backend/lowering/numeric.php#L258) · [Write contract](../../expression_evaluation.md#compound-updates--2026-10-10) |

The current family compressor requires the result identity to equal the execution
identity. Extending its operator list alone would leave the boolean and three-way
comparison cases and int64 true division unresolved. The generated plan already
has both identities. Preserve them independently in the shared rule. Strict
identity, shift counts, and exact int64 power have distinct admission rules
even where they can reuse the same numeric operand transport.

Value expressions, conditions, and Python comparison chains currently have
separate numeric lowering entries. Generator bodies and structured fast paths
also have bounded routes. Inventory those callers before deleting any fallback.
Keep existing native fast paths where they consume the approved operation with
equivalent semantics. Treat C++ and LLVM as consumers of the shared IR; the PHS
mirror remains a separate porting boundary.
[Value lowering](../../../compiler/05_backend/lowering/expressions.php#L80)
· [Condition lowering](../../../compiler/05_backend/lowering/selection.php)
· [Generator words](../../../compiler/05_backend/lowering/generator_words.php#L149)
· [Generated lowering guide](../../../compiler/docs/generated_lowering.md)

## Confirmed admission and lowering gaps

The following sources were collected and prepared with the numeric module enabled,
then sent through standalone C++ emission. The probes did not run native binaries.

- **PHP field increment.** `struct Meter {public int16 $level = 7;} $meter Meter; $meter->level++; return 8;`
  passes preparation and fails with `Unsupported scalar lowering: scpp\compiler\ast_property_update`.
  The int64 version emits, and replacing `++` with `+=1` on the int16 field emits.
  The property update path checks the generated update capability before a field
  lowerer that only handles int64. [Preparation](../../../compiler/04_analyze/prepare/prepare.php#L1691)
  · [Field lowering](../../../compiler/05_backend/lowering/control.php#L135)
- **Python optional-width comparison chain.** The source below prepares and fails
  during C++ emission at its first comparison. A single int16 comparison emits,
  as does a chain of int64 literals. The variant with `middle` and `last` declared
  int64 also fails. The chain lowerer only accepts identity int64 conversions or
  its bounded float64 route, although ordinary comparison preparation accepts
  the tested links. [Preparation](../../../compiler/04_analyze/prepare/prepare.php#L2471)
  · [Chain lowering](../../../compiler/05_backend/lowering/selection.php#L76)

```python
first: int16 = 1
middle: int16 = 2
last: int16 = 3
if first < middle < last:
    return 8
return 1
```

For implementation review, treat both as candidates to complete already
admitted operations. Keep unsupported places and unadmitted widths outside
that repair.

## Dispatch baseline and acceptance

Counts are from `prepare_binary()`, `prepare_compound()` and `binary_result()`
in the eight generated numeric type definitions in the default publication.
A branch counts once when it checks a concrete right type and covers several
operators. Shift and identity admission lists are separate measures.

| Generated dispatch | Count at `f92b05f66` |
|---|---:|
| Ordinary comparison promotion branches | 50 |
| Three-way comparison promotion branches | 50 |
| Shared integer division, remainder and binary bitwise promotion branches | 36 |
| Ordinary integer/float division promotion branches | 14 |
| Python mixed true division promotion branches | 2 |
| **Total binary promotion pair branches** | **152** |
| Compound promotion pair branches | 43 |
| Shift count admission lists | 14 |
| Strict identity peer admission lists in numeric definitions | 16 |

For the before/after comparison, record these counts and the number of shared
operator guards and family outcomes introduced. Count handwritten operation
dispatch branches removed in value, condition, chain, unary, and write paths.
Report authored compiler and generator line deltas and generated lines and
bytes alongside the structural counts. Moving a pair list or shortening one
of its operator lists does not remove a branch. Identify the last caller
before deleting any old route. Keep any exception with its source contract
and test. The prior arithmetic slice removed 150 pair/operator entries while
the total binary pair branch count stayed at 152.

## Implementation and verification plan

1. **Freeze admission and execution facts.** Record representative accepted and
   rejected pairs per flavor. Generate family rules from the validated operator
   contracts and keep result, execution, conversions, and the selected recipe
   independent. Preserve partial family coverage and exact runtime binding names.
   Check metadata changes that remove an operator or one direction of promotion.
2. **Use those facts through the existing lowering entry points.** Reuse the
   value operation in conditions and chain links, with already evaluated operands
   for the latter. Keep checked helper, direct word, exact identity and shift
   handling bounded by their contracts. Keep source-order assertions scoped
   to existing backend behavior for ordinary eager operations. Preserve the
   required sequencing for lazy constructs and compound stores.
   [Evaluation contract](../../expression_evaluation.md#current-eager-operand-order-2026-11-08)
3. **Reuse calculation in updates and compounds.** Keep selection of the place,
   snapshotting, checked conversion, and final store in the existing write owners.
   Cover locals, value and reference parameters, globals, static and instance
   fields, and supported indexed or wrapped places. Test prefix/postfix results
   only where admitted. Resolve and regress the two confirmed gaps.
4. **Verify and count.** Check all four flavors where the operator is admitted.
   Include integer extrema in the defined domain, unsigned wrap, mixed float
   rounding in both operand orders, NaN and signed zero, shift bounds, zero
   divisors, and power failures. Assert single evaluation, chain short circuit,
   and absence of write-back after failure. Compare affected edits, callee
   deletion/error, recovery, and fresh-equivalent output. Use focused Clang and
   LLVM checks for the shared backend routing, then run long matrices on dev002.
   Compare the same dispatch counts and sample preparation cost before and after.

## Baseline verification

Twelve focused CTest checks passed locally, including Python frontend, mixed
equality and numeric families, arithmetic, power, bitwise, integer unary/updates,
optional widths, constant evaluation, generator validation, and the native
instance-compound lifetime case. The two gaps above were isolated by direct
preparation and C++ emission probes. Full matrices and performance comparisons
remain separate from the focused implementation checks.

## Implementation evidence

The generated numeric strategy now handles arithmetic, checked helpers, bitwise
operations, shifts, and plain comparisons. Comparison chains and standalone
conditions share the comparison lowerer. Unary operations and numeric
increment/decrement share their width-specific paths. Compound promotion reuses
the family rules with directional write-back. The optional-width field update
and Python chain regressions both pass native execution.

| Generated measure | Baseline | Implemented |
|---|---:|---:|
| Explicit binary promotion pair branches | 152 | 2 |
| Explicit compound promotion pair branches | 43 | 0 |
| Per-operator shift-count lists | 14 | 0 |
| Per-operator strict-identity peer lists in numeric definitions | 16 | 0 |
| Lines in the eight generated numeric types and registry | 5,723 | 4,403 |
| Bytes in those generated files | 478,539 | 394,949 |

Both artifacts were generated using the same metadata, publication, and target
facts. The baseline uses the renderer from `f92b05f66`. The two explicit rows
retain Python's bounded int64/float64 true division in both operand orders.
The 14 shift lists now use arithmetic-integer membership. The 16 identity
lists now use one generated registry membership check. The shared rules still
validate concrete rows during generation.

Handwritten value lowering dropped five pure binary type/shape dispatches and
the three width-specific unary dispatch routes. The word and native update
routes now meet in one numeric update routine. Value and chain comparison
lowering reuse the same predicate or adapter selection. The narrow-compound
forwarder was removed and callers use the shared calculation directly. Boxed operations,
carrier-state comparisons, and exact representation obligations retain their
own paths.

Verification covered 32 focused CTest cases, including native Python
cross-flavor comparison chains and provider edits, Clang and LLVM scalar
and structured emission, checked writes, and the generator's asymmetric
family fixture. The three standalone instance-field fixtures executed under
Clang for C++, PHP, and JS. Full dev002 matrices and performance comparisons
were not run.

## Direct numeric predicates

Compared with `b45917697` using the same expanded
[numeric payload fixture](../../../compiler/tests/compiler_capabilities/numeric_payloads.phs)
on both revisions. This continues the [carrier equality review](generalized_results.md#carrier-equality-control-flow).
The source contracts, carrier layouts and native ABI are unchanged.

The generator selects one predicate strategy for the six ordinary numeric
comparisons. Preparation supplies the execution type and conversions. Plain
operands and comparison chains finish left extraction and promotion before
the right operand runs. Chains retain the original middle word for the next
link. Split peers capture both inputs in order and promote on the active
payload edge. Native objects retain their access and lifetime rules.

Integer inputs already arrive sign or zero extended to i64. Every admitted
integer width fits that signed word, so a single signed conversion covers
both families. LLVM uses sitofp and fcmp without fast math. Inequality
includes unordered inputs. The other five predicates are ordered. C++ uses
a direct double conversion and comparison. Three-way comparison, checked
arithmetic and full-width unsigned support remain outside this change.

### Measurements

Clang 18 with libc++ and opt 18 at O2, separate bindings and no LTO. Both
versions of both optimized executables returned zero and printed `LRLR`.
The table counts static non-intrinsic call and invoke sites in each optimized
function, including cleanup. The remaining call in checked LLVM ordering is
the required carrier check.

| Probe | C++ before → after | LLVM before → after |
| --- | --- | --- |
| int less than float | 0 → 0 | 2 → 0 |
| nullable int equal to nullable float | 0 → 0 | 1 → 0 |
| float equal to nullable int | 0 → 0 | 1 → 0 |
| checked nullable float at least int | 3 → 3 | 3 → 1 |

The checked integer pair still reads each payload once. Across the expanded
LLVM main module, optimized runtime function adapter sites fell from 160
to 118. These counts do not measure elapsed execution time.

| Bytes | Before | After |
| --- | ---: | ---: |
| Warm retained preparation | 1,318,696 | 1,318,696 |
| Warm retained lowered IR | 1,037,440 | 996,776 |
| Emitted LLVM main text | 332,258 | 320,745 |
| Optimized LLVM main bitcode | 73,264 | 67,140 |
| Optimized LLVM binding bitcode | 33,788 | 29,172 |
| Optimized C++ main bitcode | 86,764 | 86,044 |

Bitcode sizes use llvm-as 18 on optimized textual IR with matching source
path lengths. The six changed shared lowering files lost 16 lines. The
three emitters gained 16 and preparation and conversion code gained three.
Across eleven handwritten compiler files, 5,887 lines became 5,890. The
generator changed one line. The generated definitions remain build products.

### Verification

On dev002 the default suite passed 948 of 973 in 88.78 seconds at 24 jobs.
The 25 failing names matched the baseline. All 22 capability tests passed
at four jobs in 10.21 seconds. Numeric payloads passed alone in 1.28 seconds
and structured IR in 1.77 seconds. Mixed equality, ordering and numeric
family checks passed incremental edits and fresh recovery. A separate local
C++ and LLVM probe covered the uint32 maximum and int32 minimum. The
generator verified all 39 local compiler artifacts. The 303 normalized
PHP style findings were unchanged.

## Direct numeric promotion outside comparisons

Baseline `efd4297ed`. The same prepared conversion now drives comparison,
arithmetic, short selection, casts, storage, fields, arguments and returns.
Compound updates capture the old value before evaluating the RHS, promote
both inputs before arithmetic and retain independent checked write-back.
The standalone `numeric_operand_conversion` recipe and the compound RHS
conversion expression were removed. The shared scalar adapter still
handles conversions such as checked narrowing.

Integer words use the existing integer-to-float instruction. Boolean cast
inputs are normalized first. Split integer results already hold either
the integer or the canonical sentinel word. A projected result chooses
its active arm before converting. Ordinary nullable and result reads keep
their existing checks, including proven presence and failure order. Source
admission, physical layouts and native ABI are unchanged.

### Optimized calls and IR

Clang 18 with libc++ and opt 18 at O2, separate bindings and no LTO.
The review probe covers mixed addition and division, casts from int, bool,
nullable int and result int, typed initialization, a call argument, a return
and compound addition. LLVM adapter call sites fell from 12 to 3 and
distinct targets fell from 8 to 3. Only addition, checked division and
compound addition remain. The result cast uses one checked payload read.
Including support and cleanup, static non-intrinsic call and invoke sites
in the probe went from 22 to 14 in LLVM and stayed at 14 in C++.

The larger [numeric fixture](../../../compiler/tests/compiler_capabilities/numeric_payloads.phs)
uses identical inputs on both revisions, including the new tests.
LLVM adapter sites fell from 165 to 129 and distinct targets from 75 to 65.
The following sizes use the same path normalization and toolchain as the
predicate measurements above. Call counts and sizes do not measure speed.

| Bytes | Before | After |
| --- | ---: | ---: |
| Warm retained preparation | 1,680,776 | 1,680,776 |
| Warm retained lowered IR | 1,160,168 | 1,142,816 |
| Emitted LLVM main text | 356,778 | 351,393 |
| Optimized LLVM main bitcode | 77,028 | 73,288 |
| Optimized LLVM binding bitcode | 31,868 | 29,512 |
| Optimized C++ main bitcode | 90,004 | 89,720 |

The three handwritten lowering files went from 1,991 to 1,984 lines.
Pairing replacements within zero-context hunks gives 18 added, 45 changed
and 25 removed. No emitter, generator or runtime changes were needed.
Both optimized executables on both revisions returned zero and printed
`LRLR` on success. All 17 failure cases matched their expected exit code,
output and diagnostic in each build.

On dev002 all 22 capability tests passed in 10.30 seconds at four jobs.
The numeric fixture passed alone in 1.32 seconds. The default suite at
24 jobs passed 948 of 973 in 88.44 seconds with the same 25 failing names
as the baseline. The mixed arithmetic, compounds, comparison and family
checks passed incremental edits and fresh recovery. The 303 normalized
PHP style findings were unchanged.

## Remaining numeric and carrier lowering worklist

Baseline `88a447ed9`. This is a proposed worklist for review. All batches
are pending. The previous section describes the build and fixture.

### Inventory

The optimized LLVM main module for the [grouped numeric tests](../../../compiler/tests/compiler_capabilities/numeric_payloads.phs)
contains 129 static calls or invokes to 65 distinct runtime function adapters.
The counts below classify each site once by the job its generated binding
performs. A site can contain several operations. Counts indicate coverage
in this fixture, not runtime frequency or guaranteed savings.

| Batch | Sites | Binding bodies observed |
| --- | ---: | --- |
| A. Floating operations | 15 | 10 binary additions, subtractions or multiplications, 3 compound additions, 1 negation and 1 truth test |
| B. Integer operations | 20 | 5 int64 operations after conversion or extraction, 10 narrow arithmetic operations, 3 narrow bitwise operations and 2 unary operations |
| C. Checked numeric operations | 10 | 3 floating divisions, 2 integer divisions or remainders, 2 shifts and 3 checked integer conversions |
| D. Three-way comparison | 4 | 3 integer comparisons and 1 floating comparison |
| E. Native payload reads | 27 | 14 result float, 11 result bool and 2 result-or-false float reads |
| F. Active alternatives | 26 | 15 comparisons, 9 casts or formatting operations, 1 truth test and 1 presence test |
| G. Carrier construction | 16 | Wrapping successful payloads and constructing sentinel states |
| H. Text and runtime functions | 11 | 5 float outputs, 2 string truth tests, 2 integer formatting calls and 2 string searches |
| **Total** | **129** | **49 numeric, 53 reads and alternative observations, 16 constructions and 11 text or runtime calls** |

### Proposed order and decisions

**Goal A–D. Shared numeric execution.** Plan these together around the
prepared operation, scalar representation and failure behavior. Reuse one
calculation for expression values and write-back. Keep place capture,
checked extraction, conversion and final storage separate. Do not select
an operation by enumerating every operand pair.

- [ ] **A.** Lower binary64 signs, addition, subtraction, multiplication
  and truth directly. Cover admitted compounds and both increment and
  decrement forms. Preserve NaN, signed zero, infinities and rounding.
- [ ] **B.** Reuse integer instructions after promotion or extraction where
  the execution domain permits. Cover arithmetic, bitwise operations,
  complement and updates by width and signedness. Check narrow wrap and
  extension rules before reusing a wider instruction.
- [ ] **C.** Separate the failure check from the calculation where both
  backends can execute the successful path safely. Cover division, remainder,
  shift counts and narrowing. Include zero of either sign, signed minima,
  invalid counts, non-finite inputs, failure cleanup and unchanged destinations.
  Retain helpers wherever direct execution cannot preserve the contract.
- [ ] **D.** Share three-way comparison with the predicate machinery where
  the ordering contract agrees. Verify unordered floating inputs against
  the existing helper before replacing it.

**Goal E–G. Carrier representation and lifetime.** Review the measured
numeric changes first. Native access, cleanup and exception behavior set
the limits on this group. Keep the existing layouts and ABI.

- [ ] **E.** Reuse one checked read per reached operand. Distinguish proven
  presence from a fresh check and preserve snapshots across RHS mutations.
- [ ] **F.** Share active-state selection for comparisons, conversions,
  truth and presence. Delegate the selected payload operation. Keep
  sentinel booleans, successful absence and structured failure distinct.
- [ ] **G.** Review construction and forwarding together. Remove redundant
  temporaries only after demonstrating equivalent ownership, active-state
  initialization, rollback and destruction.

**H. Separate runtime review.** Count formatting, output and string search
as real runtime work. Investigate redundant copies or wrappers separately.
Keep this group out of the numeric savings estimate.

### Coverage and completion

The fixture does not exercise every route. Include other admitted updates,
integer power, floor and true division, checked casts, all relevant flavors,
and local, reference, field and indexed destinations in the inventory.
Record an explicit decision to lower directly, share an existing path, or
retain a helper for each family. Preserve current admission and the uint64
deferral. Discuss any proposed source or ABI change before implementation.

For each goal, run grouped C++ and LLVM behavior and failure tests, compare
incremental recovery with fresh output, and repeat the same optimized probe
and fixture measurements. Report handwritten additions, changes and
deletions, adapter sites and distinct targets, support calls, and IR sizes.
Count helpers moved across an ABI boundary separately from removed work.
