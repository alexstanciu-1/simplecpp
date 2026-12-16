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
