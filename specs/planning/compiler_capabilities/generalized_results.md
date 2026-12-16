# Generalized authored results

Doc Status: planning

Goal 2 follows [payload delegation](payload_delegation.md). The normative decisions
are in [carrier transfer](../../carrier_slice.md#authored-result-payloads-and-transfer)
and [active alternatives](../../error_values_and_take.md#php-result-operations).

## Implementation and review

| Slice | Evidence |
| --- | --- |
| 1. Formation | Resolve existing runtime publications first. Intern each additional synchronous authored result by protocol and canonical success type. Admission requires supported storage, including staged record copies or safe handle transfer. |
| 2. Access | Preparation retains the outer protocol and delegates the admitted operation to one success type. A successful empty handle or absent nullable counts as success. |
| 3. Construction and cleanup | Use a presence flag, one payload slot and either an exception or a boolean alternative. Publish success after construction. A pending return survives finalization. |
| 4. Copy and forward | Repeated extraction uses ordinary value copies, shared retention or weak observation. Direct forwarding can use caller storage. |
| 5. Consumption | Derive consumption from copyability. Successful take consumes once. A failed take preserves the destination and the original failure. A named move-only return requires explicit move. Track possible consumption across branches and exceptional transfers. |
| 6. Protocols | Apply the same transfer rules to result, result_or_false and result_or_bool. Compare active alternatives in source order before comparing successful values. Preserve each protocol's output rules. |
| 7. Verification | [Grouped executable fixture](../../../compiler/tests/compiler_capabilities/generalized_results.phs), [admission](../../../compiler/tests/compiler_capabilities/carrier_admission.php) and [incremental revisions](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php). |
| 8. Cleanup | Removed the nullable-int-only factory and admission exception, recursive backend record whitelist and separate shared-handle transfer paths. Existing published runtime layouts remain supported. |

The grouped fixture exercises inline records, value classes, nullable records,
strings, scalars and enums, shared identity, weak locking, and unique transfer.
It checks active boolean casts and equality with effectful peers, mixed published
and authored layouts, exceptional cleanup, and a successful empty owner through
a finalizer. The incremental test changes a shared return to unique and back,
compares fresh and resident publication, and checks recovery and no-op visits.

## Measurements against 11c5b3b44

PHP 8.5 with Xdebug off, equal-length snapshot paths, identical input and
garbage collection between rounds. Counts cover the 21 changed implementation
files. The backend group includes both emitters. Token counts use PHP
token_get_all and include validation, flow and cleanup alongside dispatch.

| Measure | Goal 1D | Goal 2 |
| --- | ---: | ---: |
| Frontend and type system if + elseif | 1,435 | 1,458 |
| Backend if + elseif | 1,139 | 1,178 |
| Backend match expressions | 54 | 55 |
| Backend direct carrier class tests | 52 | 50 |
| Frontend direct carrier class tests | 75 | 81 |
| Generated branch changes | 0 | 0 |
| Loaded PHP bytes including lowering | 22,112,456 | 22,220,792 |
| Warm preparation bytes, value storage | 1,195,144 | 1,195,144 |
| Warm retained lowering bytes including IR | 1,288,520 | 1,288,520 |

Direct tests count instanceof with nullable, shared, weak or unique record
definitions, aggregate results, type_nullable_string and generated type_result_*
classes. The new flow checks and alternative handling increased total handwritten
branching by 62 if/elseif tokens. The old recursive record whitelist alone had
five conditional statements and a separate caller guard. No generated pair
table was added or removed.

Eight additional preparation probes retained the same visits and bytes.
Plain and carried sums each took 603 visits, record reads 1,003, presence 402,
joins 603, null tests 602, declarations 81 and resets 203. The existing value
storage fixture's emitted code has different field reference numbering and
publication order. The executable checks govern equivalence. There is no
runtime throughput claim.

## Boundaries

Existing storage and operation contracts still apply. The result layer does
not add record staging, implicit owner transfers, collection publications,
mixed or dynamic support. Published runtime ABI and pre-substitution generic
signature limitations remain. Preparation conservatively rejects a take from
an outer move-only result inside a repeating statement. The grouped tests
sample capability boundaries and do not exhaust all source expressions.

## Verification

A separate two-unit probe produced `88cross` on both C++ and LLVM with an
instance method returning unique ownership, explicit forwarding, a static method
returning shared ownership and nullable text fallback. The permanent negative
tests include 12 move-only probes per protocol and two boundaries on implicit
typed-local extraction. The existing PHP integer exception stays specific to
`result<?int>`. The style checker reported 303 findings against 307 before,
with no additional findings after normalizing line numbers.

On dev002 the default preset with 24 jobs passed 948 of 973 in 91.47 seconds.
The failing names matched all 25 baseline failures. The capability group passed
22 of 22 in 10.11 seconds with four jobs. The generalized fixture took 1.45
seconds in isolation, including both native builds and executable checks.

## Consumption and active alternatives after Goal 2

The follow-up preserves the source contracts. The baseline is commit `7f5e2dbaa`.

- Preparation carries unavailable owner and result storage on the same control-flow
  edges. A conditional consumption points to the exact take. Only its failure
  restores that result. Distinct consumption sites at a join lose that proof.
  Fresh output readiness still requires evidence on every incoming path.
- A finalizer sees pending transfers, including returns. Only its changes carry
  through to a normal successor or a pending break. Sibling catch bodies start
  from the same protected state.
- The canonical protocol derives its projection once from its sentinel factories.
  [Lowering](../../../compiler/05_backend/lowering/optional_records.php) shares
  active selection for authored truth, casts and output. A scoped set of evaluated
  operands serves the ordinary operation. [Equality](../../../compiler/05_backend/lowering/selection.php)
  stages operands in source order before comparing active domains. Native and
  split storage retain their physical adapters.
- Added twelve preparation rejections across the three protocols, covering
  switch exits, finalization, success-only reads and stale status checks.
  The grouped executable covers lazy failure reads, normal continuations through
  finally, string calls on both sides, native string alternatives, and two
  failure traces. A structured failure on the left prints only E. Reversing the
  operands prints SE before the same failure.

### Measurements

PHP 8.5 with Xdebug off, equal-length snapshot paths and warm rounds with cycle
collection. Counts use the twelve changed implementation files on both sides.

| Measure | Goal 2 | Follow-up |
| --- | ---: | ---: |
| Frontend if and elseif tokens | 1,079 | 1,075 |
| Backend if and elseif tokens | 587 | 587 |
| Combined instanceof tokens | 1,349 | 1,346 |
| Combined match expressions | 43 | 44 |
| Generated branches changed | 0 | 0 |
| PHP bytes after loading lowering | 22,220,792 | 22,221,648 |
| Goal 2 result fixture preparation bytes | 919,992 | 920,264 |
| Goal 2 result fixture retained lowering bytes including IR | 741,760 | 741,920 |

The eight preparation probes above retained their visits and bytes. The value
storage fixture retained identical preparation and IR memory and byte-identical
C++ and LLVM output. For the unchanged Goal 2 result fixture, C++ grew by 6
bytes and LLVM IR shrank by 279 bytes. All four executables produced the same
output and exit status under Clang 18 at -O0. These measurements do not establish
a speedup. The style checker retained 303 existing findings with no additions.

Final dev002 verification passed 948 of 973 default tests in 91.37 seconds
with 24 jobs. All 25 failing names matched the baseline. All 22 capability
tests passed in 10.23 seconds with four jobs. The expanded result fixture
passed in 1.47 seconds in isolation.

## Physical adapters after consumption tracking

Baseline `87088fcb7`. This pass keeps the prepared protocols, layouts, native
ABI and source contracts. No change to either emitter or generated sources.

| Physical storage | Observation and transfer |
| --- | --- |
| Split scalar words | Read the presence flag separately from the payload. A true sentinel can satisfy presence without being a success. Preserve width and enum identity. |
| Structured integer result | Use the existing result operations for presence, checked word access and the original diagnostic. |
| Native scalar, text and opaque wrappers | Use the published result operations or C++ recipe, including for LLVM snapshots. Copy through the existing native payload operation. |
| Aggregate result or nullable record | Read the outer tag, then stage record copies or use the prepared payload transfer. Preserve a successful inner absence and move unique payloads only on success. |
| Owner and exception slots | Preserve the distinct owner and error presence operations. Neither slot acquires a result tag. |

An evaluated operand borrows storage inside its existing lifetime. It is local
to lowering. Success, presence, sentinel, diagnostic and payload reads share
that view. A proven split read loads its word directly. Checked native access
can still check again inside the published wrapper. A single take operation
now selects the success edge, transfers the payload, arms cleanup after a
successful write and publishes the diagnostic and status. Failure preserves
the destination. Comparison snapshots, casts, conditions, output and selection
reuse these operations or their argument adapters. Indexed presence and native
recipe selection retain their specialized storage rules.

### Measurements against 87088fcb7

Counts cover PHP tokens in the seven changed lowering files. The rows overlap.
The new opaque enum member identifies a published wrapper for an evaluated
operand. It adds no runtime tag or layout.

| Measurement | Before | After |
| --- | ---: | ---: |
| if and elseif | 660 | 651 |
| instanceof | 528 | 520 |
| match expressions | 17 | 17 |
| Generated branches changed | 0 | 0 |
| PHP bytes after loading lowering | 22,221,648 | 22,210,064 |
| Value storage warm preparation / IR bytes | 1,195,144 / 1,288,520 | 1,195,144 / 1,288,520 |
| Generalized results warm preparation / IR bytes | 1,116,600 / 900,184 | 1,116,600 / 900,184 |
| Value storage process bytes between warm iterations | 22,897,016 | 22,950,928 |

All eight preparation probes retained their visit counts and bytes. The value
storage process retained 53,912 additional bytes between iterations. The
difference appeared on the first lowering and stayed flat through 16 rounds.
The cause remains unconfirmed. These figures do not establish a speedup.

For the unchanged generalized results, nullable results, numeric payloads and
value storage fixtures, all five C++ files and nine LLVM output files matched
after normalizing the internal label take_record to take_value. That rename
accounts for 54 fewer bytes per backend across the fixtures. All four LLVM
binding files matched byte for byte. LLVM 18 verified the five IR modules.
The grouped transfer checks exercise preserved destinations, diagnostic reset,
zero, empty text, and successful inner absence on both backends.

For the expanded fixture, the two compilers also emitted identical LLVM
bindings and equivalent IR after label normalization. The unified success
scope adds braces around two native C++ string writes. Clang 18 at -O0
produced byte-identical object files using the same input path. The style
checker reported the same 303 pre-existing findings after line normalization.

Final dev002 validation passed 948 of 973 default tests in 95.55 seconds with
24 jobs. All 25 failing names matched the baseline. All 22 capability tests
passed in 10.79 seconds with four jobs. The expanded generalized results test
passed in 1.48 seconds in isolation.

## Adapter consolidation against fd2161338

Active-alternative casts, tagged output and prepared peer comparisons used to
assemble native parameters and IR arguments independently. They now bind both
together in `bind_input`. The two-word form transports the flag and raw payload
in that order, including a boolean sentinel. Native wrappers retain their
const-reference transport. Comparison recipes still reconstruct split operands
where the existing C++ comparison expects a wrapper.

Immediate binding reads split words before the sibling runs. Deferred
comparisons retain snapshots across both arms. A checked left operand fails
before the right operand runs. Reuse an already staged string, including the
effectful `text_peer()` case in the generalized results fixture.

Checked record assignment and record extraction share staged replacement.
Nullable record copy and short selection also share staging. Keep fresh
construction, whole-state publication and consumption separate. Construction
arms cleanup for completed subobjects. Publication retires the old state and
writes presence last. Consuming a successful owner transfers its handle and
clears the source tag. The existing field copy operation already handles
ordinary member transfer. A common assignment fallback would lose these
differences or need additional flags.

### Measurements

Seven changed PHP backend files, including the native recipe builder. Counts
of construction sites are textual. Conditional and type checks use PHP tokens.

| Measurement | Before | After |
| --- | ---: | ---: |
| Handwritten lines | 4,134 | 4,115 |
| Parameter construction sites | 30 | 25 |
| Runtime argument construction sites | 40 | 37 |
| if and elseif | 575 | 576 |
| instanceof | 414 | 412 |
| match expressions | 15 | 15 |
| PHP bytes after loading lowering | 22,210,064 | 22,212,952 |
| Warm generalized results preparation / IR bytes | 1,254,128 / 991,888 | 1,254,128 / 991,888 |
| Warm value storage preparation / IR bytes | 1,195,144 / 1,288,520 | 1,195,144 / 1,288,520 |

The eight preparation probes kept the same visits and retained bytes. No
generated branches changed. C++, LLVM IR and binding sources matched byte for
byte for generalized results, nullable results, numeric payloads, value storage
and a focused result-string output probe. LLVM 18 verified the five grouped
IR modules. No source, layout or ABI change was needed.

### Optimized checks

Clang 18 at -O2 with separate runtime definitions and no LTO retained both
checked_ref calls before the numeric payload fixture's result comparison.
The successful comparison still calls has_value and value on each operand.
The LLVM binding adapters retain those calls too. In the string output probe
the binding still calls has_value followed by checked_ref on success.
These are surviving calls, not counts of machine branches inside the runtime.
The observations do not establish a speedup or predict LTO behavior.

A separate optimization experiment could reuse the checked scalar value at
the original evaluation point and compare captured words. A borrowed string
requires an independent lifetime proof. Keep the existing runtime contract.

On dev002 the default suite passed 948 of 973 tests in 95.55 seconds with
24 jobs. The 25 failing names matched the baseline. All 22 capability tests
passed in 10.50 seconds with four jobs. Generalized results passed alone in
1.50 seconds. Style findings remained at the same 303 after line normalization.

## Checked scalar comparisons against 5240bfaa6

The shared comparison type query projects a checked integer, floating or
boolean payload by value. Ordinary operands retain their type. Nullable and
sentinel peers keep their independent state. Managed results retain their
existing validation and snapshots. No new runtime entry point, layout, source
admission rule or per-expression field was introduced.

Capture each reached scalar once in source order. The capture is the snapshot,
including across a sibling call or a deferred comparison of active alternatives.
The exact word path compares the captured words. Mixed operations keep their
prepared conversions. A fixed strict outcome still evaluates both reached
operands and a failed left check skips the right operand.

### Optimized observations

The grouped numeric payload fixture includes a checked_pair function comparing
two effectful result<int> calls with strict inequality. Both compiler versions
compiled the same expanded source. Clang 18 used -O2 and libc++ without LTO.
LLVM 18 optimized the emitted module at O2, with native bindings compiled
separately. Counts below follow the successful path through those bindings.

| Observation | Before | After |
| --- | ---: | ---: |
| checked_ref calls | 2 | 0 |
| has_value calls | 2 | 0 |
| value calls | 2 | 2 |
| Whole-result snapshot copies | 1 | 0 |

The remaining value calls enforce failure. LLVM uses the two existing
scpp_result_payload calls followed by an integer comparison. The former LLVM
path used two validation adapters, a snapshot constructor and a comparison
adapter. These counts exclude producer calls, initialization and cleanup.

### Measurements

| Measurement | Before | After |
| --- | ---: | ---: |
| Handwritten lines in four compiler files | 2,808 | 2,828 |
| if and elseif tokens across the four files | 261 | 263 |
| instanceof tokens | 156 | 156 |
| PHP bytes after loading lowering | 22,212,952 | 22,226,512 |
| Warm expanded fixture preparation bytes | 958,632 | 958,632 |
| Warm expanded fixture retained IR bytes | 825,056 | 748,728 |
| Expanded fixture C++ source bytes | 118,772 | 111,655 |
| Expanded fixture LLVM IR bytes | 312,710 | 269,751 |
| Expanded fixture LLVM binding source bytes | 43,895 | 29,007 |

Handwritten compiler code grew by 20 lines. The common projection and deferred
word handling coexist with the managed and alternative-state paths. No
generator branch changed. Eight preparation probes retained their visit counts
and bytes. The generalized results, nullable results and value storage fixtures
kept byte-identical C++ and LLVM output. The emitted sizes are text sizes.
No execution-time speedup was measured.

The expanded runtime fixture also exposed a baseline error on both backends.
A successful result<bool> containing false compared unequal to the active false
sentinel of result_or_bool<?int>. The baseline jumped to the unequal branch
without comparing the boolean. Both baseline programs returned 80. The shared
comparison input now exposes the boolean to the alternative comparison, as
required by the existing active-boolean rule. The grouped fixture also checks
the success arm, mixed promotions, narrow integers, strict disjoint types,
null, left and right failure order and the emitted two-read comparison.

Final dev002 verification passed 948 of 973 default tests in 91.60 seconds
with 24 jobs. The 25 failing names matched the baseline. All 22 capability
tests passed in 10.15 seconds with four jobs. The numeric payload fixture
passed alone in 1.24 seconds. Style findings remained at the same 303 after
line normalization.

## Carrier equality control flow

Measured against `0b8c68ac3`. The source contracts, native ABI and physical
layouts stay unchanged. The seven steps covered the state inventory, ordered
operand capture, common branching, split comparisons, aggregate comparisons,
native expression generation and verification.

| Active operands | Equality decision |
| --- | --- |
| Two successful payloads | Delegate to the prepared comparator with its conversions |
| Two absent nullable values | Equal |
| Two boolean alternatives, or an alternative and an active boolean | Compare boolean values |
| Absence versus a sentinel or an incompatible active value | Different |
| Checked failure | Fail at that operand before proceeding |

Lowering captures each operand in source order. Split words and deferred
aggregate snapshots use the same state branches. Inequality swaps the state
destinations once and keeps the prepared predicate on the payload edge.
An absent `?bool` can equal a successful null payload. A present false value
can equal a false sentinel in `result_or_bool<?int>`. The latter failed in
an isolated baseline probe. The grouped numeric fixture tests both orders.
Native expressions use the split flags and words directly. Physical adapters
still handle mixed promotion and native objects.

Across the four handwritten PHP files, 2,278 lines became 2,237. Pairing
replacements within zero-context hunks gives 48 added, 53 changed and 89
removed. Token counts for `if` plus `elseif` fell from 244 to 241 and
`instanceof` from 146 to 134. The generator and generated files did not change.
Eight preparation probes retained the same visits and bytes. Warm PHP
retained preparation for the expanded numeric fixture stayed at 1,188,400
bytes and lowered IR fell from 963,240 to 951,368 bytes.

Clang 18 with libc++ and opt 18 at O2, separate bindings and no LTO, on the
same expanded numeric source before and after. Counts are static call and
invoke sites excluding LLVM intrinsics, including exceptional paths. The
binding column counts sites inside the exact adapter called by the LLVM
function. These counts do not measure execution time.

| Probe | C++ function | LLVM function | LLVM binding |
| --- | --- | --- | --- |
| Split bool and false sentinels | 14 → 0 | 1 → 0 | 16 → removed |
| Nullable integer and float | 12 → 0 | 1 → 1 | 12 → 0 |
| Checked integer pair | 20 → 20 | 14 → 14 | No comparison binding |

The checked pair totals include the producers and cleanup. Both builds keep
exactly two checked reads followed by direct integer inequality. The grouped
test checks read order and guards against a split comparison adapter.

On dev002 the default suite passed 948 of 973 in 88.85 seconds at 24 jobs.
The 25 failing names matched the baseline. All 22 capability tests passed
in 10.24 seconds at four jobs. Numeric payloads passed alone in 1.26 seconds.
Local C++ and LLVM runs passed numeric payloads, generalized results and
nullable results. The 303 normalized style findings were unchanged.
