# Carrier preparation, storage, and publication

Doc Status: planning

The [carrier composition contract](../../type_use_modifiers.md#carrier-composition)
defines permitted source shapes. The [result use contract](../../carrier_slice.md#source-result-use)
defines where a result can live and when preparation can select checked access.
This plan proposes implementation order. The [owner handle matrix](matrices/owner_handles.md)
records verified behavior to preserve.

The preparation work covers nullable presence and checked access, shared and
unique ownership, explicit weak locking and published inline record access.
Result admission is part of this pass. New nested payload shapes are deferred.

## Starting point at 064060adc

| Area | Finding |
|---|---|
| Formation and identity | Nullable resolution already resolves its payload once and selects a record, enum, owner, collection, or published representation. Nominal record handles retain the record identity. Required and optional shared class handles have distinct source identities and share a native representation. [Resolution](../../../compiler/types/resolution.php#L226), [shared handle definition](../../../compiler/types/struct.php#L1105) |
| Prepared occurrence facts | Expressions already record a checked receiver borrow, whether its payload must be retained, an exact required payload, and a nullable presence proof. Preparation resets these facts on reuse. A nominal field read already records an access route for inline, shared, unique and temporary receivers. [Expression facts](../../../compiler/03_parse/structures/abstract.php#L399), [field access selection](../../../compiler/03_parse/structures/structs.php#L504) |
| Conversion and lowering | The shared conversion word uses eight bits for the scalar operation and separate extraction and wrap bits. The numeric operand lowering still reselects an extraction transport using the carrier identity and obtains the payload type again. C++ and LLVM should consume the prepared operation and its access route. [Conversion word](../../../compiler/types/conversion.php#L30), [LLVM numeric operand lowering](../../../compiler/05_backend/lowering/numeric.php#L332) |
| Result admission | Call argument conversion falls through to the typed-destination path. Plain returns also use typed-destination conversion. Member binding, indexing, counting, iteration and formatting have additional preparation paths. Restricting one conversion entry point leaves those paths open. Existing fixtures exercise both the agreed operations and older source admissions that must change. [Conversion entry](../../../compiler/types/definition.php#L1133), [return preparation](../../../compiler/04_analyze/prepare/prepare.php#L3583), [implicit conversion matrix](../../../compiler/tests/php_carrier_implicit_matrix.php) |
| Generator and metadata | The carrier planner checks family state tables against hardcoded expected states. The owner planner validates fixed binding, access and family rules. The metadata also carries variable inputs such as provider and specialization routing. Native extraction has two accepted policies today. [Metadata](../../../runtime/metadata/runtime.json#L742), [carrier planner](../../../tools/api_generator/php/families.php#L732), [ownership planner](../../../tools/api_generator/php/families.php#L1053) |

These are code-path observations. The audit has identified repeated lookups and
branching. A removed body traversal or a storage reduction still needs evidence.

## Representation

Keep the canonical source identity for type equality, overloads, exact
references, generic specialization and diagnostics. Preparation queries the
payload identity and selects the access, transfer and lifetime rules for a
particular use. It can start with queries on existing canonical definitions.
Record only the decisions that consumers need on the existing occurrence or
conversion owner. The declared type supplies the canonical payload reference
when the consumer can already reach it.

- Use enum cases for mutually exclusive choices. Storage can be inline,
  shared, unique or weak. A separate access choice can express a direct
  value, checked extraction, checked borrow or state observation where those
  routes share a consumer. Use an existing narrower enum where it serves
  the operation.
- Use bits for independent facts that the same consumer needs. Examples
  are a valid presence proof and retaining the selected owner across an
  effectful sibling. The presence proof belongs to the occurrence where
  preparation established it. Weak expiration still requires the published
  locking operation. Required and optional shared class uses can select the
  same representation while preserving their different presence contracts.
- Keep `result*` as a distinct return protocol with its own success,
  error or sentinel state. On success it exposes the selected payload,
  which has its own access and lifetime contract. An empty handle or an
  absent nullable can be the successful payload.

Use named enums and typed accessors at the preparation and lowering boundary.
If several settled facts can replace existing fields, a single integer of
native `uint8` or `uint16` intent can hold enum fields and independent bits.
Reuse the current conversion word when its facts already express the decision.
Choose the width and layout after enumerating the actual consumers. In the
native port, verify the enclosing record size and alignment. In PHP 8.5,
several declared properties still occupy separate value slots even when
their logical values fit in a byte. A packed integer can save a PHP slot
only when it replaces stored fields. Compare retained memory and preparation
time before and after the pilot, including ordinary programs without carriers.

## Coverage by family

Slices 1–8 cover existing published payloads. Each entry names the path
exercised or the admission boundary. **Reject** means the frontend must stop
before lowering. The Value column includes plain structs and eligible
[`value<Class>` records](matrices/inline_struct.md#explicit-inline-class-values).

| Area | Nullable | Shared | Unique | Weak | Inline values | Result families |
|---|---|---|---|---|---|---|
| Formation | Optional and shorthand | Class and explicit handle | Exact struct | From shared | Inline record | Published protocols only |
| Operators | Checked scalar and string | Through fields | Through fields | Lock first | Through fields | Checked operands, reject updates |
| Casts and conversions | Wrap and extract | Class upcast | Explicit move | Observe and lock | Exact copy | Cast and exact local extraction |
| Calls | Value and exact reference | Retain and return | Borrow receiver, move and return | Copy and return | Record arguments and methods | Forward return, reject parameters and arguments |
| Storage, access and lifetime | Absent and present receivers | Retain before release | Empty and temporary receivers | Expired lock | Fields and cleanup | Bind once, reject properties, globals and collection slots |
| Control structures | Presence and traversal | Branch joins and cleanup | Unwind after move | Match and lock | Return and unwind | State tests and selection, reject direct traversal |
| Declarations and binding | Reject stacking | Required vs optional class | Reject stacking | Reject stacking | Member binding | Reject aliases, captures and generic storage |

The [grouped tests](../../../compiler/tests/compiler_capabilities/) cover
`numeric_payloads`, `record_field_reads`, `scalar_field_writes`,
`owner_formation`, `owner_construction`, `owner_capture_lifetime`,
`inline_structs` and `carrier_value_arguments`. The latter runs
[admission checks](../../../compiler/tests/compiler_capabilities/carrier_admission.php)
including all three result protocols × class/struct × instance/static.
[Incremental checks](../../../compiler/tests/carrier_types.php) compare recovery
with clean preparation. The [implicit-use matrix](../../../compiler/tests/php_carrier_implicit_matrix.php)
and lowered IR fixtures cover state and effect ordering. These are representative
capability checks. No new suspension, nested result or owner conversion rules
are implied.

## Implementation order for slices 1–8

1. **Baseline.** Count handwritten and generated dispatch separately. Record
   preparation visits, retained memory, backend coverage and affected fixtures.
   Identify the diagnostic and supported replacement for each obsolete use.
2. **Resolved queries.** Expose payload, storage, presence and result protocol
   on canonical definitions. Preserve signature identity, reference invariance,
   generic substitution and incremental watches. Measure packing before adding
   stored facts. A candidate byte uses two storage bits, one presence bit and
   two protocol bits. Keep access and lifetime decisions on their occurrence.
3. **Fixed definitions and publication.** Give the generator built-in recipes
   for fixed carrier and ownership definitions. Retain provider routing, module
   signatures, publication requests, native extraction policy and target facts.
   Compare generated APIs and provider checks before removing old readers.
4. **Composition and result uses.** Validate resolved forms including generic
   substitutions. Apply the source result allowlist to all conversion, argument,
   return, receiver, storage, update and formatting paths. Preserve local binding,
   explicit extraction, compatible forwarding and state operations. Migrate
   fixtures and test diagnostics through ordinary frontend entry points.
5. **Numeric and string reads.** Reuse packed conversions and prepared execution
   strategies. Check both operand orders, failure before later effects, and
   managed string lifetimes. Measure retired predicates and retained facts.
6. **Record access.** Complete the existing prepared field route for inline,
   value, nullable inline, shared, unique and explicitly locked weak receivers.
   Review indexed and temporary selection and early release. Preserve receiver
   lifetime across subsequent effects and verify empty and expired paths.
7. **Storage and calls.** Share preparation of assignments, by-value arguments,
   returns, transfers and lifetime decisions. Preserve exact references,
   unique moves, retain-before-release, rollback and cleanup on every exit.
8. **State and control.** Review presence, conditions, comparison, coalescing,
   selection, traversal and suspension. Preserve distinct sentinel, error,
   absence and falsy payload behavior. Close the matrix with grouped tests,
   incremental recovery and separate before/after counts of handwritten
   branches, generated predicates, retained fields and expression visits.

## Baseline and progress

At `064060adc`, the local PHP 8.5.7 frontend prepared 200 repeated PHS
echo statements per sample. After warming each sample and collecting prior
cycles, the retained allocation delta and entry expression visits were as follows.

| Operand pair | Visits | Retained bytes |
|---|---:|---:|
| Two int locals | 603 | 581,192 |
| Nullable int and structured int result | 603 | 581,928 |
| Inline and shared int fields | 1,003 | 856,696 |

### Implementation evidence

The final samples retained exactly the same bytes and visit counts as the
baseline. Three warm local preparations per case measured 10.6–11.4 vs
10.5–10.8 ms for plain operands, 11.8–12.3 vs 11.8–12.1 ms for carriers
and 15.8–16.2 vs 16.1–16.2 ms for fields. These small samples establish
neither a speedup nor a removed traversal. Canonical definitions supply
payload, storage and protocol queries. Existing conversion bits and field
routes carry occurrence decisions. No additional modifier byte was needed.
The indexed receiver extraction and foreach result payload fields disappeared.

| PHP source under comparison | Before | After | Net |
|---|---:|---:|---:|
| Compiler parse, analysis, backend, types and compiler services | 6,775 | 6,750 | −25 |
| Backend alone, included above | 3,704 | 3,672 | −32 |
| Generator PHP | 956 | 956 | 0 |
| Generated compiler PHP | 355 | 354 | −1 |

Counts include line-leading `if` and `elseif`, allowing a preceding closing
brace. They exclude expression predicates, match arms and tests. Both
generators used the same local publication and layout facts. Full publication
also loses one four-family match and its default. Partial publication keeps
a membership guard. The generated write guard gains a protocol predicate.
Fixed definitions moved to generator code. Provider selection, native
extraction policy and specialization requests remain metadata inputs.

### Verification outcome on dev002

On 2026-12-16 the default build and `ctest --preset default -j24` passed
945/970, with exactly the same 25 failing test names as at `064060adc`.
All 19 capability fixtures passed, including C++ and LLVM execution.
The combined carrier argument and admission fixture took 2.98 s in isolation.
Incremental carrier tests, generated lowering and carrier provider checks
passed. The optional JSON selection improved from 19/21 to 20/21. The
remaining `compiler_json_native` harness already failed at baseline. It
declares result parameters and asserts earlier receiver pinning and mutation
behavior. Its first failure is now the parameter diagnostic. The separate
lowered IR JSON module, boxed extraction and record result tests pass.
The local style checker still has 307 findings with the same grouping by
file and message. Compiler generation verified all 39 artifacts.

The prepared field route still limits early release of returned shared
receivers to the existing int64 and bool cases. Widening that optimization
needs lifetime evidence for other field representations. The legacy JSON
harness remains separate work. The subsequent inline record pass shares
the prepared access choice between method receivers and fields.

## Resolved values, slices 1–7

This follow-up compares the implementation with `d540d0bd0`. It preserves
the existing source surface. Slice 8, including new nested results, stays open.

| Slice | Outcome |
|---|---|
| 1. Ordinary value contract | Canonical definitions expose payload identity, storage mode and permission for absence. A payload reference alone grants no read or transfer. |
| 2. Representation | Plain and inline values use themselves. Nullable and handle definitions reuse their existing payload link. Fixed modifiers need no PHP slot. Shared handles replace their required flag with a packed integer and derive requiredness from it. |
| 3. Result protocols | Generated and application-defined results implement a separate protocol. They have no ordinary resolved payload. Admitted operations can project one success type. A future nullable success keeps its own presence rules. |
| 4. Payload reads | Preparation scopes presence proofs to eligible reads, clears them on reset and supplies the existing conversion for formatter operands. Numeric reads and formatting share word transport. Managed string reads preserve checked copying and ownership across RHS effects. |
| 5. Records and lifetime | Declared records, instance receivers and retained owners have separate queries. Unique receivers remain usable without becoming default declarations. Weak observers require a lock. Union and intersection views retain their base owner. |
| 6. Lowering | Conversions, peer comparisons, state output and extraction share native operand selection. Split representations share argument transport and factor sentinel family from payload width. Native ABI choices remain in the backend. |
| 7. Evidence | Grouped positive and negative tests, emitted-file comparison, incremental recovery, dispatch counts and paired preparation probes are recorded below. |

### Cost and dispatch

The dev002 probe used PHP 8.5.12 with CLI OPcache and Xdebug disabled on
CPU 0. Three rounds of baseline, candidate, candidate, baseline gave 18 warm
observations per version and sample. Each process discarded the first run,
released the prior program and collected cycles before the next preparation.
Each PHS source repeated one echo 200 times and returned zero. The classes
sample prepended 100 distinct empty class declarations to the plain program.
Times are frontend medians in milliseconds. Byte deltas use
`memory_get_usage()` across preparation and include the retained source.

| Sample | Visits, both | Retained bytes, both | Before ms | After ms |
|---|---:|---:|---:|---:|
| Two int locals | 603 | 581,208 | 7.552 | 7.510 |
| Nullable int plus structured int result | 603 | 581,952 | 8.246 | 8.238 |
| Inline plus shared int fields | 1,003 | 856,848 | 11.245 | 11.395 |
| 100 classes plus two int locals | 603 | 865,920 | 9.129 | 9.165 |

The fixed cost of loading `compiler/boot.php` rose from 15,348,272 to
15,555,112 bytes (+206,840, 1.35%). Both snapshots used equal-length paths
and the same publication. A local PHP 8.5.7 prototype with an integer on
every definition cost another 3,200 retained bytes for the classes sample.
Keeping constant modifiers on their families removed that per-program cost.
The data shows no traversal reduction or consistent speedup. It does not
measure native compiler layout or end-to-end build time.

| PHP source | Before | After | Change |
|---|---:|---:|---:|
| Parse, analysis, types and compiler services | 3,089 | 3,092 | +3 |
| Backend | 3,662 | 3,661 | −1 |
| Generator PHP | 956 | 956 | 0 |
| Generated compiler PHP | 354 | 354 | 0 |

Counts use the previous line-leading `if` and `elseif` convention. The net
handwritten count grew by two, including proof and formatter validation.
Across those compiler directories, lines testing concrete shared, unique or
weak definitions fell from 155 to 144. Lines comparing `->family` with
nullable or result spellings fell from 54 to 27. Ten lines now test the
nullable base class. These overlapping predicate counts include expressions
and match arms and cannot be added to the branch count. Generation removed
46 constant `accepts_empty()` methods (230 lines) and zero conditional
branches. The shared implementation reads the absence bit.

### Verification and remaining gaps

On dev002 all 19 capability fixtures passed on C++ and LLVM. The default
suite passed 945/970 with exactly the same failing names as the prior record
closeout. The JSON selection passed 20/21 with the existing result-parameter
diagnostic in `compiler_json_native`. Both incremental failures seen during
migration now pass. Missing contextual types and deleted declarations reach
the normal fallback or source diagnostic. All 39 generated artifacts verified.
The style checker retained 307 findings grouped identically by file and message.

For identical inputs, C++ and LLVM output trees each matched their own
baseline byte for byte for `numeric_payloads`, `record_field_reads` and
`carrier_value_arguments`. The expanded payload fixture covers a mutating
string RHS, absent and failed LHS reads suppressing later effects, successful
results, guarded arithmetic and narrow formatting. The admission fixture
checks identities, read proofs, invalidation and reset. Sequential reruns of
three slow owner tests took 3.18–3.31 s. Compiling their LLVM support sources
together brought those times to 2.72–2.97 s with the same assertions.

- The native string copy ABI still calls checked `value()` even under a
  valid proof. Split scalar reads can omit that check. Any faster string
  path must preserve ownership and invalidation across mutation.
- Layout selection still distinguishes split words, native wrappers and
  structured int results. Some signatures, dedicated exception storage,
  collection adapters and early release of shared receivers still use
  concrete types. The queries cover ordinary values and record owners.
  They do not describe all runtime representations.
- Audit fixed PHP startup cost before expanding the common base further.
  Check the enclosing native structure size when a native port exists.
- Keep the outer result state independent from payload absence. Agree on
  move-only success consumption before adding unique result payloads.

## Next goal

Enable new nested result shapes by payload capability only after this goal.
Start with independent outer failure and successful nullable absence, then
shared and weak handles. Agree how repeated extraction, consumption and
forwarding work for unique payloads before admitting them. Verify each new
shape on both backends with cleanup and unwinding checks.

## Verification

Use the [family matrices](matrices/README.md) and [stage checklist](audit_checklist.md)
from parsing and symbol collection through preparation, lowering and emission.
Group permanent tests under [compiler capabilities tests](../../../compiler/tests/compiler_capabilities/README.md)
by operation and state. Reuse the numeric payload, record field, owner
formation and carrier argument fixtures. Cover allowed and rejected cases,
including invalid generic substitution, a failed left result that skips an
effectful RHS, successful zero or false, and single-layer extraction. Check single evaluation, lifetime and cleanup in both
backends. Verify incremental recovery from an affecting edit, deletion or
error against a fresh compilation. Use focused local checks and run full
matrices and the default suite on dev002.

## Agreed boundaries

- Use existing canonical definitions for the first resolved queries.
  Use packing where it replaces fields or lets an existing word carry the
  decision. Compare each path with its baseline before widening the change.
- Keep existing source syntax. Treat an inferred result local as a whole
  result binding initialized once and test that inference never extracts.
  Review closure and suspension boundaries for escape behavior before
  granting any additional result use.
- Keep the native extraction policy for the first metadata migration.
  Review any removal of its configurability as a separate native API decision.
