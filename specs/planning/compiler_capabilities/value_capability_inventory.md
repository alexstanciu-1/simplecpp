# Value capabilities for nullable, ownership and result composition

Doc Status: planning

Audited at `c8dfffe4b` on 2026-12-16. The original probes below record the baseline.
[Goal 1 review](#goal-1-review) records the implementation, verification and remaining boundaries.
[Carrier composition](../../type_use_modifiers.md#carrier-composition) ·
[Result use](../../carrier_slice.md#source-result-use) ·
[Nullable integer checkpoint](result_operations.md#nullable-integer-checkpoint) ·
[Owner coverage](matrices/owner_handles.md) · [Stage checklist](audit_checklist.md)

## Main finding

The compiler already has most of the individual operations. It lacks a reliable
answer to “can this value be constructed, transferred and destroyed in this
destination?” Source copyability, native recipe evidence, permission to use a
particular place, and executable backend support are four separate answers.
Using any one of them as the sole eligibility test would admit broken programs
and exclude working ones.

The best first regression case is a nullable record with one shared field.

```php
struct S { public int $n; }
struct R { public shared<S> $field; }
$r ?R = null;
return 0;
```

Preparation accepted this. Both the generic copy query and all four concrete
storage queries answered yes. Shared lowering rejected the local before C++
emission. A field in an inline record is a legitimate composition. It does
not constitute the forbidden outer shape `nullable<shared<S>>`.

## What exists today

All implementation links below are relative to the audited checkout.

| Question | Existing evidence and implementation | Gap or reuse decision |
|---|---|---|
| What value is this? | [Resolved_Value and modified_value](../../../compiler/types/definition.php#L665) expose payload, inline/shared/unique/weak storage and an absence bit. The protocol keeps its exact success type separately. | Reuse both. An inline storage mode alone says nothing about triviality, completeness, nullability or ownership of fields. Resolve the success type before asking about its payload. |
| Is the shape legal? | [Type resolution](../../../compiler/types/resolution.php#L241) resolves owner targets, nullable shorthand, record defaults and published families. [Result formation](../../../compiler/types/resolution.php#L455) checks boolean overlap, the PHP nullable integer and JSON data records. | Keep formation restrictions ahead of storage. Separate authored eligibility from generated native bindings and JSON decoding. |
| Can it occupy this place? | [Storage and place queries](../../../compiler/types/definition.php#L844) include concrete storage evidence, inferred locals, globals, fields and statics. [Layout collection](../../../compiler/05_backend/lowering/declarations.php#L456) computes aggregate members and actual transport. | No single yes/no covers all destinations. Keep local-only result restrictions, reference lifetime, completeness and visibility independent of physical layout. |
| How is it constructed? | [Local initialization and conversion](../../../compiler/types/definition.php#L1203), [carrier construction](../../../compiler/types/carrier.php#L283) and [conversion flags](../../../compiler/types/conversion.php#L44) distinguish identity, wrap, extract, empty, result success and forwarded error. | Preserve source context, expression effects and whether the destination is fresh or already live. An empty optional needs no default payload. An exception return must retain its diagnostic. |
| Can a value be copied? | [supports_value_copy](../../../compiler/types/definition.php#L849), [Generic_Capabilities](../../../compiler/04_analyze/prepare/generics.php#L244), [carrier copy](../../../compiler/types/carrier.php#L24) and [nullable record delegation](../../../compiler/types/carrier.php#L438) answer related questions. | Generics also recognize abstract copy evidence and shared handles. Native evidence may be unknown. A source copy can allocate, retain, or have observable effects. A whole result is restricted even for a copyable success type. |
| Can it move? | [Concrete traits](../../../compiler/types/definition.php#L85) distinguish nonthrowing move construction and assignment. [Last-use transfer](../../../compiler/04_analyze/prepare/transfer.php#L7) proves a restricted private optimization. [Owner operations](../../../compiler/05_backend/lowering/owners.php#L7) include retain and take. | Nonthrowing move evidence does not grant permission to consume a source. Distinguish explicit move, safe last use, return forwarding and borrowing. A negative nonthrowing trait alone would not prove immovability. |
| Can it be borrowed? | [Operand and receiver facts](../../../compiler/03_parse/structures/abstract.php#L400), [unique borrow checks](../../../compiler/04_analyze/prepare/prepare.php#L1779) and [owner snapshots](../../../compiler/05_backend/lowering/owners.php#L320) retain the selected object or reject unsafe mutation. | A loan needs a source, validity interval and an invalidation rule. A weak observer requires explicit lock. No generic implicit result member access is authorized. |
| Is a value available? | [Presence interface](../../../compiler/types/definition.php#L40), [success and isset preparation](../../../compiler/04_analyze/prepare/prepare.php#L2639), [split reads](../../../compiler/05_backend/lowering/carriers.php#L98) and [aggregate checked read](../../../compiler/05_backend/lowering/optional_records.php#L562). | Keep result success, inner presence, truth, required-handle checks and weak liveness separate. A failed result cannot select a nullable fallback. |
| How is it replaced or reset? | [Record copy](../../../compiler/05_backend/lowering/record_values.php#L77), [optional publication](../../../compiler/05_backend/lowering/optional_records.php#L405), [owner assignment](../../../compiler/05_backend/lowering/owners.php#L301) and [string construction](../../../compiler/05_backend/lowering/strings.php#L272) already stage or transfer values. | Preserve the old destination until all potentially failing work succeeds. A failed take leaves it alone. A successful empty payload replaces it. Separate reset, default construction, and destruction. |
| Who cleans it up? | [String metadata](../../../runtime/metadata/runtime.json#L584) feeds [native destructors](../../../tools/api_generator/php/render_compiler.php#L923). [owned_storage](../../../compiler/05_backend/lowering/cleanup.php#L303) falls back to builtin drops. [Cleanup_Planner](../../../compiler/05_backend/lowering/cleanup.php#L430), record member guards and authored destructors cover exits. | Reuse existing cleanup scheduling. Derive which subobjects are live, who owns them and whether cleanup transferred. Check partial construction, unwinding and scope exit. |
| How does it cross a call? | [Signature lowering](../../../compiler/05_backend/lowering/scalars.php#L18), [native storage](../../../compiler/05_backend/lowering/native_values.php#L75), [aggregate returns](../../../compiler/05_backend/lowering/optional_records.php#L320) and [take](../../../compiler/05_backend/lowering/carriers.php#L585) use different transports. | Keep ABI selection separate from language semantics. A runtime adapter, split scalar, managed inline aggregate and owner slot need different instructions but can consume the same prepared transfer intent. |

## Direct evidence by family

Focused local probes used PHP 8.5, PHP-flavor `Source_Frontend`, `entry_target(31)`
and the current generated registry. No JSON dependency was enabled in these
source probes. The registry includes optional modules. A generated binding
does not by itself prove source admission. “Unreported” means the query
returned null. It must not be interpreted as a negative answer.

The four concrete requirements are `copy_constructible`,
`nothrow_move_constructible`, `nothrow_move_assignable` and
`nothrow_destructible`. “All” means four positive answers. The copy column
reports the source copy query, cross-checked against generic Copyable.

| Value family | Concrete requirements | Source copy | Representation and admission observations |
|---|---|---|---|
| int8, int16 | Unreported | Yes | No generated nullable or structured result for either in this registry. |
| int32, byte, uint16, uint32 | All | Yes | Nullable bindings exist. Structured result bindings are absent. Numeric module availability still applies. |
| int64 | All | Yes | Split nullable, structured integer result and compiler-owned PHP result of nullable integer. |
| uint64 | All | Yes | Compatibility only. No expansion of arithmetic, casts, literals or constant evaluation. |
| float64 | Unreported | Yes | Nullable and structured result both published. This is a working counterexample to requiring four positive native traits. |
| bool | All | Yes | Nullable and structured result published. Overlapping bool payloads in the sentinel families remain invalid even when a native binding exists. |
| Owned string | All | Yes | Managed storage, copy or transfer, native cleanup. Nullable and structured forms exist. No structured result of nullable string in this pass. |
| Integer-backed enum E | All | Yes | Nominal enum with integer storage. Nullable E has unreported concrete traits and positive source copy. Both a local and an empty optional emitted. |
| Payload enum P with empty and integer cases | All | Yes | Record mechanism with tagged case slots. Empty nullable P emitted. Verify active-case lifetime before extending to managed cases. |
| Struct S and eligible value of class C | All in simple probes | Yes | Inline fields and authored lifetime apply. Both ordinary and nullable locals emitted. The same source name C can denote an inline value or a shared class handle. |
| Required C and optional ?C | All | Yes | One shared handle. Required C disallows absence, ?C permits it. Copy retains identity. |
| Explicit shared and weak | All | Yes | Both allow empty storage. Weak copy retains observation only. Weak lacks the direct presence interface. |
| Explicit unique | Copy false, other three true | No | Empty-capable. Named consuming transfers use explicit move. A moved-from ordinary owner remains valid and empty. |
| Ordinary nullable | Payload and publication dependent | Derived or published | Split scalars, native wrappers and optional record storage coexist. Nullable does not imply a trivial copy or a valid backend layout. |
| Structured result of int or nullable int | Unreported | No for the whole protocol | Identical whole-result forwarding and repeatable copyable payload reads remain separate operations. |
| null, void, never | Special source roles | No ordinary payload inference | Do not infer eligibility from a null literal, no-result return or lack of normal continuation. |
| Collections, boxed values, runtime handles | Separate provider contracts | Varies | Existing native publications remain valid. A vector field was tested as a composition boundary. No new collection, mixed, dynamic, resource or callable policy is implied. |

### Why these observations differ

[Scalar generation](../../../tools/api_generator/php/render_compiler.php#L398)
attaches `concrete_value_storage` based in part on hash key, vector and
collection recipe participation. [Carrier generation](../../../tools/api_generator/php/render_compiler_carriers.php#L53)
uses a nullable lifecycle rule. [Record definitions](../../../compiler/types/struct.php#L28),
[integer enums](../../../compiler/types/enum.php#L20) and
[handles](../../../compiler/types/struct.php#L981) mix in the positive trait.
[Unique](../../../compiler/types/struct.php#L1091) overrides copy construction.
The trait is useful native recipe evidence but is not a recursive proof
about arbitrary authored fields. Avoid tying authored results to a hash or
vector catalog. Keep native size, alignment and ABI facts with the backend
and generated provider. Source metadata should supply built-in operation
contracts where available. Derive user-defined shapes after binding.

### Composition probes

For each field below, substitute its type in the opening example. Test
`$r R;`, `$r R; $copy R = $r;`, `$r ?R = null;` and
`$r ?R = null; $copy ?R = $r;` separately. The table reports preparation
and standalone C++ emission only. It does not claim runtime copy safety.

| Field in R | Plain R and copy | Nullable R and copy | Observation |
|---|---|---|---|
| int, string, ?int | Emitted | Emitted | Three successful controls |
| shared of S, weak of S, vector of int | Emitted | Rejected by lowering | Three late failures even before copying |
| unique of S | Rejected in preparation | Rejected in preparation | Move-only aggregate fields are explicitly deferred |

All six admitted optional records reported the same four positive traits
and passed generic Copyable. [Optional layout selection](../../../compiler/05_backend/lowering/declarations.php#L456)
checks scalar-only or word/string layouts for nullable records. The structured
record path uses a different recursive list, allows some direct shared
fields, and excludes unions, owned subobjects and subobject drops. This is
the first discrepancy to resolve with shared operation evidence. Also,
`function f(?value<C> $x):void {}` emitted where the equivalent instance
method parameter failed in lowering. Check signature transport independently
of local storage.

### Authored result publication probes

Using a plain struct S, ordinary class C, integer enum E and payload enum P,
prepare a function returning `result<T>`, call it and inspect `is_success`.
A valid return expression was used for each working form. For rejected
forms the diagnostic was on the signature before checking the return body.

- Five of 23 emitted. They were int, bool, float, string and ?int.
- Eighteen failed specialization. They were byte, E, P, S, value of C, C,
  shared of S, weak of S, unique of S, ?byte, ?float, ?bool, ?string, ?S,
  ?E, ?P, ?C and nullable value of C.
- This is a representative set, not a count of all compiler publications.
  [Resolution](../../../compiler/types/resolution.php#L455) also has a
  JSON-dependent path for eligible data records in default storage. Existing
  [record tests](../../../compiler/tests/fixtures/lowered_ir/record_result_fields/provider.phs)
  cover that special case. Decoding eligibility and ordinary authored return
  eligibility should have separate owners.

A combined local program verified all five working forms with `is_success`
and passed default-empty shared, weak and unique handles through three
identity functions. The unique call and return both used `move`. The two
executables exited zero with Clang 18 and libc++. LLVM passed `opt-18
-passes=verify`. This smoke check exercises transport and successful status.
It does not assert handle contents after the call. Existing
[grouped result](../../../compiler/tests/compiler_capabilities/nullable_results.phs)
and [owner tests](../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs)
supply detailed behavioral coverage.

## Ownership and signature checks

The [current contract](../../type_use_modifiers.md#owning-and-observing-handles)
and [resolver](../../../compiler/types/resolution.php#L289) reject an
explicit nullable owner globally. The signature path uses the same rule.
Ordinary optional class syntax is a supported distinction on one handle.
Explicit `shared<C>` for a class already using shared storage and
`unique<C>` for such a class remain outside the permitted spelling.

For an ordinary struct S and class C, the following PHP probes distinguish
source syntax from the state of a real value. “Yes” here means the program
passed preparation and standalone C++ emission. The fresh-handle row also
ran in both backends as described above.

| Probe | shared of S | weak of S | unique of S | C | ?C |
|---|---|---|---|---|---|
| Local initialized with literal null | Yes | No | No | No | Yes |
| Assign literal null to existing explicit handle | Yes | No | No | — | — |
| Parameter with null default | Yes | Yes | No | No | Yes |
| Explicit null argument | Yes | No | No | No | Yes |
| Return null from function or instance method | Yes | No | No | No | Yes |
| Pass and return a default-empty named handle | Yes | Yes | Yes via move | — | — |
| Direct isset or strict comparison with null on explicit handle | Yes | No | Yes | — | — |

The optional spellings `?shared<S>`, `?weak<S>`, `?unique<S>` each failed
in preparation for locals, fields, function and method parameters and returns,
and inside structured results. Keep that default. Resolve any signature
exception as a boundary requirement on the existing handle, with no second
presence bit. Existing [required class conversion](../../../compiler/types/struct.php#L1279)
offers the model for known-null rejection and runtime checking of an unknown
value. A weak observer can expire after the check. Only a successful lock
secures a strong reference.

**Decision needed.** Does a bare owner in a signature continue to accept an
empty handle, or will it become required with an optional spelling to relax
that requirement? The latter would change existing programs. A question
mark that merely permits emptiness on today's bare signatures adds no new
check. A question mark that requires presence would reverse its meaning on
classes. Prefer retaining today's spelling and behavior while deciding
whether an explicit required boundary is useful. Treat weak liveness and
literal-null conversion as separate decisions.

## Stage and capability checklist

| Stage | What to keep | What to unify or prove next |
|---|---|---|
| Parse | Type argument tree, shorthand, explicit move and take syntax | Keep optional signature policy contextual. No extra storage node for a handle. |
| Collect and bind | Canonical type identity, stable symbols, aliases, generic arguments, default class storage | Track dependencies on changed fields, enum cases, bases, destructor availability and source module availability. |
| Prepare | Source use restrictions, exact destination, checks, access order, transfer intent | Establish positive evidence per operation and reject unsupported shapes with a field path. Keep a missing fact distinct from a forbidden operation. |
| Lower | Existing scalar, string, owner, aggregate and native implementations | Consume the prepared choice. A shape admitted by preparation must have a supported call, storage and cleanup path. |
| Emit and verify | Direct C++ when valid, LLVM layouts and runtime adapters, existing cleanup planner | Compare successful values, absent states, failed reads, owner counts, destruction, RHS order and diagnostic identity. Check incremental error and recovery against fresh emission. |

| Audit area | Cross-family requirement |
|---|---|
| Types and formation | Permit shapes independently from native exports. Respect special types, visibility, complete records, ownership restrictions and the deferred uint64 surface. |
| Operators | Check a reached result first, then ask its exact success type for the ordinary operation. Keep whole-value equality, presence and short-circuit semantics where specified. |
| Casts and conversions | Separate exact identity, checked presence, payload conversion, lifting and boundary checking. Preserve sentinel overlap exclusions. |
| Calls | Distinguish borrowed, copied and consuming arguments from synchronous return and forwarding. Preserve the local-only restriction on result parameters. |
| Storage, access and lifetime | Track initialization, replacement, reset, destruction, rollback, access interval and consumption separately. A weak observation does not keep its target alive. |
| Control | Verify conditional construction, branch joins, loops, lazy fallback, early return, throw and finally. Do not infer safety across suspension or workers. |
| Declarations and binding | Recompute affected facts on dependency changes. No record field, global or collection slot gains permission to store a whole result. |

## Seven-slice plan and discussion gates

| Slice | State | Exit criterion |
|---|---|---|
| 1. Inventory all relevant families | Complete for review | Evidence above, including the three late layout failures and current signature semantics. |
| 2. Define common contracts | Complete | Agree which facts belong to a type, which to the destination and which to a specific use. Define unknown, prohibited and supported outcomes. |
| 3. Derive composed capabilities | Complete for existing families | Derive record/base and active case operations from members. Reuse nullable inner operations and handle-specific lifetime. Follow an owner edge as a handle, never recursively copy its pointee. Check cycles, visibility, invalidation and recovery. |
| 4. Generalize authored result eligibility and representation | Pending | Select storage from the exact eligible success type independently of JSON and native exports. Preserve the registered ABI where required. No universal Copyable prerequisite. |
| 5. Generalize construction, extraction, forwarding and cleanup | Pending | Reuse selected operations for creation, checked access, transfer and rollback. Resolve unique consumption and join rules before enabling those source uses. |
| 6. Verify eligible families | 6a complete, 6b pending | Group by representation, operation and failure mode. Include positive and negative boundaries, effect traces, C++ and LLVM, optional modules and incremental equivalence. |
| 7. Remove superseded dispatch and measure | 7a complete, 7b pending | Compare handwritten and generated checks separately, retained memory, preparation visits, emitted calls and default test failures with a stable baseline. |

### Original discussion order

1. Decide the signature interpretation above, independently of storage.
2. Agree on operation-specific evidence. A value may be constructible and
   movable without being copyable or assignable. A read may be legal where a
   transfer is forbidden. A result can be forwarded without extracting it.
3. Choose the policy for unsupported layouts. Prefer deriving the missing
   operations from fields. When an operation is unavailable, diagnose it
   before lowering. Do not widen source eligibility through optimistic traits.
4. Decide unique consumption, repeated observation and branch joins before
   enabling move-only extraction. A successful empty owner, a failed result
   and a consumed result must remain distinguishable in preparation.

The existing [comparison and generic publication observations](result_operations.md#review-checkpoint-2026-12-16)
remain open. Also retain the [nullable result measurement notes](result_operations.md#nullable-integer-checkpoint).

## Goal 1 review

The [common storage contract](../../../compiler/docs/types.md#value-storage-evidence)
now covers native evidence, source copy, transfer and lifetime. The existing
record layout walk folds [member facts](../../../compiler/types/struct.php)
once. [Shared lowering](../../../compiler/05_backend/lowering/declarations.php)
reads the prepared managed and nested-drop flags. It no longer walks record
fields or enum alternatives to answer those two questions. The
[optional write path](../../../compiler/05_backend/lowering/optional_records.php)
uses the same recursive reset and nonthrowing collection commit for staged
nullable and structured record storage.

The original inventory replay changed seven outcomes. Three nullable layouts
with a shared, weak or integer vector field now emit both empty initialization
and optional copy. A by-value nullable inline class parameter now works on a
method. The [grouped runtime test](../../../compiler/tests/compiler_capabilities/value_storage.phs)
exercises all six isolated shapes and a nonempty mixed record. It verifies
independent vector copies, observer expiry, reset, exception rollback, early
return through finally and direct instance and static methods. The exact
trace is `FrollbackDE` on both backends. LLVM verification passed.

[Preparation and incremental tests](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php)
cover tri-state evidence, copy restrictions, a self-referential handle,
an inherited layout, both enum families and result protocol separation.
They change a field from integer to string, introduce an unsupported hash
field, recover, remove the declaration and restore it. Resident output
matches fresh output and no-op preparation visits no bodies. PHP, C++ and
JS flavors exercise embedded structs. Python uses an inline class.

An intermediate run exposed a declaration-order dependency in a hash field
whose record argument was still pending. The generated registry now asks
for collection copy once before selecting an appendable or ordinary hash.
The record can be interned before layout completion. Explicitly prohibited
copy still fails. Native assertions remain in place. The hash presence
regression and a forward field probe both pass.

### Measurements against c8dfffe4b

| Scope | Conditional statements | Ternaries | Match expressions | instanceof | Concrete built-in checks |
|---|---:|---:|---:|---:|---:|
| Shared lowering | 614 → 605 | 113 → 113 | 35 → 35 | 319 → 310 | 166 → 160 |
| Type definitions and preparation | 606 → 620 | 154 → 154 | 14 → 15 | 390 → 395 | 84 → 84 |
| Generated registry | 42 → 41 | 9 → 10 | 24 → 24 | 8 → 8 | 2040 → 2040 |

Scope is the 17 changed handwritten compiler PHP files and the one changed
generated PHP artifact. Use PHP tokens for `if`, `elseif`, `case`, `match`
and `instanceof`. Ternaries count whitespace-delimited question marks.
The last column counts literal `type_*::instance()` and `instanceof type_*`
occurrences excluding the generic base `type_definition`. These columns
overlap. They measure static source sites, not executed instructions.
Handwritten conditional statements grew by five overall, while four
`instanceof` sites and six concrete built-in checks disappeared. The generated
copy predicate went from two occurrences to one. The key distinction remains
a ternary, so there is no net generated branch reduction.

| PHP 8.5 preparation sample | Expression visits, both | Retained bytes, both |
|---|---:|---:|
| 200 plain integer sums | 603 | 581,288 |
| 200 nullable and result integer sums | 603 | 582,024 |
| 200 inline and shared field sums | 1,003 | 856,880 |
| 80 distinct records with float, string and optional integer fields | 81 | 948,392 |
| 100 wrap and reset pairs on one record | 203 | 327,192 |

Each sample used a fresh PHP-flavor Source_Frontend, entry target 31,
Xdebug off, one warmup and three identical retained memory deltas from
memory_get_usage after collecting the previous program. These measurements
exclude startup, peak memory and native object size. They do not prove
that a new integer property is free for every PHP allocation size.

The original five-result and three-owner smoke program produced byte-identical
C++, LLVM and LLVM bindings. It retained 156 textual LLVM call or invoke sites.
An optional string-record wrap, pass, reset and extraction probe went from
86 to 79 sites. Counts include cold paths. Both programs passed Clang 18
execution before and after on each backend. No timing improvement is inferred.

On dev002 the default CMake presets and `ctest --preset default -j24`
gave 946/971 passing before and 947/972 after. The same 25 test names
failed on both runs, including compiler style, several collection tests,
generator parity and provider tests. The style checker produced 307 findings
on each side with identical file and message counts after removing line
numbers. The compiler generator freshness check verified 39 artifacts.
All 21 grouped capability tests passed again after extending the fixture.
The new test took 1.66 seconds in isolation.

### Remaining boundaries

- Bare owner signatures retain their empty-handle policy. Explicit nullable
  owners stay prohibited. No additional result specialization was published.
  The same five of 23 authored result probes emitted.
- Lexical optional records can retain raw owners. Optional container elements
  still need a native copy mechanism that retains those owners. Unsupported
  staged layouts such as hash, optional string, nested optional record and
  floating-vector fields in an optional record fail during preparation.
  These limits apply to composition, independently of ordinary field support.
- The prepared staging bit describes the current field operations. It does
  not grant arbitrary ABI transport, virtual dispatch, suspension, or
  permission to consume a source. The structured result member validation
  remains in lowering for the existing JSON contract.
- Review these measurements before slices 4, 5, 6b and 7b. Decide move-only
  consumption, repeated extraction, forwarding and branch joins before
  publishing new result shapes.
