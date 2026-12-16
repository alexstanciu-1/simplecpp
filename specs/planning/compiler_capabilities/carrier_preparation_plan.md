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

## Follow-up goals

Baseline commit `d98008b10`. Goals 1–3 are complete with
[measurements and remaining boundaries](#follow-up-evidence-for-goals-13).
They preserve source admission. Goals 4–5 would extend the surface under the
[composition](../../type_use_modifiers.md#carrier-composition) and
[result use](../../carrier_slice.md#source-result-use) contracts. Review any
new source or public runtime contract before implementing it.

| Order | Goal | Dependency | Review point |
|---|---|---|---|
| 1 | Startup cost and payload representation | Existing published carriers | Choose where to store the shared decision after measuring it |
| 2 | Proven-present owned string reads | Read strategy from 1 | Keep checked copying unless a safe path removes work in both backends |
| 3 | Record transfer, cleanup and receiver lifetime | Storage queries from 1, independent of 2 | Separate equivalent dispatch from observable destruction timing |
| 4 | Nested results with copyable payloads | 1 and 3, checked strings suffice | Review state semantics and first publication before widening |
| 5 | Move-only result payloads | 4 and explicit consumption decisions | Agree on repeat access, borrowing and forwarding first |

### Goal 1. Measure startup cost and centralize payload reads

**Completed.** Consolidate the physical read of already admitted
numeric and string payloads. Keep admission and proof validity in preparation.
Keep native layout names and ABI selection in shared lowering.

1. Repeat the paired boot and preparation probes above. Compare equal-length
   checkout paths, identical module sets, PHP versions and OPcache settings.
   Measure after boot, first preparation and warm preparation separately.
   Attribute the 206,840-byte increase with isolated variants of the base
   methods, family subclasses and generated methods. Measure rather than
   assume PHP stores the logical flags in one byte.
2. Trace the same payload from a split optional, a split sentinel result,
   a structured integer result and a native wrapper. Include successful
   zero, false and empty text. Record the prepared conversion, presence
   proof, source storage and destination lifetime for each read.
3. Compare a shared lowering query against a compact prepared strategy using
   existing facts. Prefer the smaller representation that removes repeated
   selection. Avoid per-expression objects, raw metadata lookups and mutable
   process-wide caches. If a cache wins, specify its publication, dependency
   watches, concurrent readers and retirement before adopting it.
4. Migrate numeric operands, casts, formatter inputs and string extraction
   together. Remove replaced dispatch from the callers. Preserve whole-state
   output, comparison and coalescing paths that inspect alternate states.
   Keep the checked string ABI for this goal.

Start at [numeric reads](../../../compiler/05_backend/lowering/numeric.php),
[split and native operands](../../../compiler/05_backend/lowering/carriers.php),
[native wrappers](../../../compiler/05_backend/lowering/native_values.php)
and [formatting](../../../compiler/05_backend/lowering/strings.php).

**Exit evidence.** Show where the three physical routes are selected. Count
remaining family predicates, match arms and handwritten and generated branches
separately. Report boot cost, retained bytes, expression visits and paired
timings against both the previous measurements and the new baseline.
Compare emitted trees and explain any differences. Exercise failure before
an effectful RHS, RHS replacement, both operand orders and incremental edits.
If startup attribution points to a separate PHP-wide redesign, report that
work separately and proceed with the bounded read migration.

### Goal 2. Prove when a string check can disappear

**Reviewed.** Checked copying remains in place. The generated nullable string owns private storage. Both
[C++](../../../compiler/05_backend/emit_cpp/errors.php) and the
[LLVM helper](../../../compiler/05_backend/emit_llvm/native/errors.cpp)
copy through checked `value()`. A valid presence proof says nothing about
how long a borrowed string remains alive.

- Inspect optimized output first. Establish whether the second check survives
  in each backend and what copy or retain is still required.
- Trace a guarded local, a by-value parameter and an early-return guard.
  Test writes, aliases, reference calls, branch joins, loop backedges,
  suspension and preparation reset. An invalidated proof uses checked access.
- Keep an owned snapshot when later evaluation can replace the source.
  Never infer presence from result success or read private layout directly.
  Review any proposed new runtime accessor, including its safety preconditions.

**Exit evidence.** Compare guarded and unguarded IR, runtime failures, empty
strings, effect order and cleanup on exceptions. Retain the checked route
if no safe measurable improvement is available. Record that outcome explicitly.

### Goal 3. Share owner transport and lifetime decisions

**Completed with existing release timing.**

1. Inventory [signatures and sequence slots](../../../compiler/05_backend/lowering/declarations.php),
   [callbacks](../../../compiler/05_backend/lowering/callables.php) and
   [owner operations](../../../compiler/05_backend/lowering/owners.php).
   Separate payload identity, storage, transfer, release and exception ABI.
2. Reuse prepared decisions for by-value parameters, results and existing
   collection adapters. Preserve exact references, required class checks,
   retain-before-release, explicit moves, observer expiry and lock semantics.
   Keep collection work limited to owner transport.
3. Audit [receiver selection](../../../compiler/03_parse/structures/structs.php).
   Returned shared receivers currently get early release for int64 and bool
   fields. Compare an independent scalar, owned text, a reference and an
   indexed receiver. Show when the last use ends and whether a destructor
   or weak observer can see a timing change before widening this rule.

**Exit evidence.** Assert destructor order relative to RHS and arguments,
self-assignment, failed construction, empty and expired access, normal return
and unwinding. Report residual concrete cases with the ABI or lifetime reason
for each. Defer any change in observable destruction order for discussion.

### Follow-up evidence for goals 1–3

#### Startup and physical reads

The PHP implementation keeps the payload link on canonical definitions.
`modified_value` supplies packed modifiers and the payload for nullable
values and record handles. `record_owner_type` supplies the retained identity
for handles and class views. The stateless `Resolved_Value` queries give
plain types their defaults. This removes eight methods and one constant from
the common base. No query allocates a descriptor or publishes a cache.

Local PHP 8.5.7 boot-only experiments isolated the cost. Removing the
inherited constant saved 46,000 bytes. Removing the eight common methods
alone saved 146,832 bytes. Redirecting generated subclasses to the former
carrier base alone saved zero. In a separate pre-migration snapshot, removing
the 46 generated constant methods and supplying one base method already saved
38,560 bytes. These diagnostic variants only loaded definitions. They do
not independently implement the language, and their deltas are not additive.

On dev002 the fully working frontend loaded in **15,370,336 bytes**, down
184,776 from 15,555,112 at `d98008b10`. This recovers 89.3% of the earlier
206,840-byte increase. The remaining difference from `d540d0bd0` is 22,064
bytes. First and warm retained preparation deltas and expression visits
matched the baseline exactly. The first run of the classes sample includes
one-time initialization because it ran first in every process.

| PHS sample | Visits | First bytes | Warm bytes | Prepare ms before → after | Prepare + lower ms before → after |
|---|---:|---:|---:|---:|---:|
| 100 classes | 603 | 1,055,392 | 865,920 | 8.734 → 8.744 | 10.404 → 10.453 |
| Plain integers | 603 | 581,208 | 581,208 | 7.247 → 7.182 | 8.715 → 8.770 |
| Nullable and result integers | 603 | 583,216 | 581,952 | 7.927 → 7.871 | 12.449 → 12.673 |
| Inline and shared fields | 1,003 | 938,648 | 856,848 | 10.899 → 10.937 | 14.020 → 14.200 |

The probes used the four sources and dev002 settings above. Each version had
six fresh PHP processes and 18 warm observations per sample. The combined
probe preloaded lowering for every version, rotated the order of three
variants and timed preparation through `Lowering_Publication::finish()`.
Separate medians cannot be added. Combined medians rose by 0.4–1.8%.
These measurements establish a memory saving and no compilation speedup.

An isolated binary-operand prototype stored the three read routes in bits
10–11 of each extracted numeric conversion. It produced identical C++ and
LLVM for the expanded numeric fixture. In the mixed carrier sample, selecting
the route during preparation increased median preparation from 7.943 to
8.247 ms with lowering loaded. Median lowering fell from 4.771 to 4.451 ms,
while combined time moved from 12.673 to 12.713 ms. Packing did not reduce
warm retained memory. It also required preparation to know backend layout.
The implementation therefore keeps conversion and proof on the occurrence
and uses the shared [payload read selector](../../../compiler/05_backend/lowering/carriers.php)
for split words, structured integers and native adapters. Exact managed
string reads use the existing native copy route. Whole-state operations
retain their separate state semantics.

#### String proof and ownership boundaries

The expanded `numeric_payloads` fixture was lowered on both backends.
Clang 18 at `-O2` and LLVM 18 `default<O2>` retained the presence call
followed by checked copying in the guarded mutation case. This observation
covers separate runtime compilation without LTO. The generated
`nullable_string` owns private storage. `value()` checks presence before
copying, `checked_ref()` also checks and `pin()` obtains a checked reference.
An unpinned reference cannot preserve the old string across RHS replacement.
We kept checked copying. Revisit this only with a reviewed runtime mechanism
that safely ties the proof to the selected storage and preserves ownership.

Permanent tests cover empty and absent strings, an early return, a
by-value parameter, a branch join, loop backedge, alias write, reference
call, yield, reset and failure before a later effect. The proof tests inspect
prepared facts separately from runtime behavior so the checked ABI cannot
hide an invalid proof.

[Owner transport](../../../compiler/05_backend/lowering/declarations.php)
now distinguishes direct handle storage, ordinary signatures excluding
exception ABI, retained views or callable environments, and copyable
collection slots. Callback and generator signatures share the same query.
Weak map traversal and hash key selection use the common storage mapping.
Unique is excluded from copyable slots. Existing prepared field write
selection continues to retain the selected owner across an effectful RHS.

The new `record_field_reads` trace ends in `!DN|T!D`. The first destructor
runs before the numeric RHS prints `N`. The string RHS prints `T` and the
second destructor runs after the final marker. Both traces match the prior
compiler. Keep the existing early release boundary for returned shared int64
and boolean fields. Widening it can change destructor and observer timing.
Reference, indexed and temporary receiver lifetimes remain distinct.

#### Counts and verification

| Metric | Baseline | Follow-up |
|---|---:|---:|
| Frontend line-leading if or elseif | 3,092 | 3,094 |
| Backend line-leading if or elseif | 3,661 | 3,661 |
| Generator PHP and generated PHP respectively | 956 / 354 | 956 / 354 |
| Backend lines testing concrete shared, weak or unique definitions | 59 | 47 |
| Frontend and backend carrier family spelling lines respectively | 8 / 19 | 8 / 19 |

The new frontend guards cover modified payloads and unresolved declarations.
The direct result match lost one arm and the owner storage match gained
one inline case. The net change in handwritten match arms is zero.
Generated output is unchanged. The 12 fewer concrete owner predicate lines
include substitutions with shared queries, so they do not represent 12
eliminated runtime branches.

On dev002, `ctest --preset default -j24` passed 945/970 with exactly the
same 25 failing names as the baseline. The JSON selection passed 20/21
with the prior `compiler_json_native` result-parameter failure. All 19
capability fixtures passed again sequentially, with a maximum of 2.76 s.
Incremental recovery, AST lifetime and duplicate-link tests passed.
The 39 generated artifacts verified and style findings remained at 307
with unchanged grouping by file and message.

For identical expanded inputs the full C++ and LLVM output trees each
matched their respective baseline byte for byte for `numeric_payloads`,
`record_field_reads`, `carrier_value_arguments`, `owner_construction`,
`owner_collection_storage`, `owner_capture_lifetime` and
`required_owner_initialization`. No source rules or runtime ABI changed.

### Goal 4. Publish nested results with copyable payloads

Follow the [result operation plan](result_operations.md) for the equality
decision, migration order and verification before widening publication.

The [nullable integer checkpoint](result_operations.md#nullable-integer-checkpoint)
covers the first publication. Other payloads still require review.

Begin with `result<nullable<int>>` to distinguish failure, successful
absence, zero and nonzero. Exercise the same state transitions across all
three protocols where publishable. Then add representative copyable text,
inline records including eligible `value<Class>`, shared and weak payloads.
Include ordinary optional class handles. Check each specialization against
its storage and lifetime capabilities before publication.

| Operation | Required distinction |
|---|---|
| Exact typed local or admitted operand | Check the outer protocol once. Pass its exact success type to ordinary preparation. Only the inner operation can require presence. |
| `take` | Successful absence or an empty handle is still success. Preserve separate error and sentinel outcomes. |
| State-sensitive operations | Trace presence, truth, equality, selection, coalescing and output separately. Review unspecified outcomes before admission. |
| Transfer and cleanup | Forward compatible whole results. Retain or copy the successful payload as required. Destroy only initialized storage on every exit. |
| Invalid uses | Keep result parameters, fields, globals, collection slots, forbidden stacking and implicit rewrapping rejected during preparation or earlier. |

**Exit evidence.** Show the new publication inventory and state table, grouped
C++ and LLVM runs, failure ordering, exact-once cleanup and incremental
recovery. Verify that adding a supported payload reuses the established read
strategy without a new result-family by payload dispatch table.

### Goal 5. Decide how unique success is consumed

Before implementation, agree on the following source behavior.

- Which operations may consume a successful unique payload? Consider explicit
  `take`, exact local initialization and compatible whole-result forwarding.
- Which operations may observe or borrow without consuming, and how long can
  that borrow remain valid?
- After consumption, what happens on a second extraction, state test,
  forwarding attempt or control-flow join where only one path consumed it?
- How do failure, a successful empty owner and a moved-out result differ?

**Recommendation for discussion.** Start with explicit consuming extraction,
permit whole-result forwarding before consumption and reject provable reuse.
Decide the join rule before adding implicit reads. Once agreed, update the
contracts first. Verify move counts, failure before transfer, rollback,
destruction exactly once and both backend diagnostics and execution.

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
