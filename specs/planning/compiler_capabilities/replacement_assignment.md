# Composition 1.5 — Replacement and assignment

Doc Status: planning

The original audit below describes `6295f161c`. See [R1–R10 verification](#r1r10-verification) for the implemented changes.

## What assignment must establish

A writable place, a permitted RHS delivery and a way to update that place are separate requirements. A by-value parameter owns its value, a writable reference borrows a slot, and a member or index may need a receiver retained across evaluation. A reference can be a destination without granting permission to consume its current contents through the reference.

- [Parsing](../../../compiler/03_parse/structures/common.php#L496) preserves assignment intent and operator. [Generic binding](../../../compiler/04_analyze/prepare/generics.php#L263) knows Copyable and Movable independently. Neither is a general promise of native assignment.
- [Local preparation](../../../compiler/04_analyze/prepare/prepare.php#L1879) resolves a writable binding. Plain assignment prepares a conversion and restores availability on the normal edge. [Fields](../../../compiler/04_analyze/prepare/prepare.php#L326) already distinguish deferred initialization and receiver selection. Conditional assignments, global writes and indexed destinations have their own rules. [Settling a local](../../../compiler/03_parse/structures/common.php#L546) records the binding and conversion. No common prepared fact identifies how an existing lifetime is updated.
- [Storage evidence](../../../compiler/types/definition.php#L101) includes native nonthrowing move assignment. [The generator](../../../tools/api_generator/php/concrete.php#L32) probes this separately. Unknown evidence does not authorize an infallible commit. The private transfer marker identifies potential optimizations. Indexed replacement already has its own interface.
- [Local lowering](../../../compiler/05_backend/lowering/function.php#L388) dispatches on carriers, boxes, owners, arrays, sequences, text, scalars and records. [Field lowering](../../../compiler/05_backend/lowering/owners.php#L80) has a second set of decisions. [Deferred establishment](../../../compiler/05_backend/lowering/records.php#L31) can stage a constructor on a path where an earlier branch may already have initialized the slot.
- [Managed records](../../../compiler/05_backend/lowering/record_values.php#L77) have a staging path and a memberwise copy path. Ordinary live assignments can use the latter directly. [Record source selection](../../../compiler/05_backend/lowering/record_values.php#L166) misses a prepared move that initialization already understands. [Optional records](../../../compiler/05_backend/lowering/optional_records.php#L478) distinguish changing alternatives from updating a live payload.
- Both emitters consume the lowered store, transfer, cleanup and helper instructions. The failures below occur before the emitters. This does not prove that every emitted operation is correct at runtime.

## Family boundaries

| Family | Current behavior and remaining question |
|---|---|
| Integers, float, bool, null, integer enums | Ordinary identity writes use scalar or enum stores. Preserve checked conversion and compound write-back before publication. Void and never cannot occupy these parameter slots. Null and protocol sentinels keep their existing destination rules. |
| Text, builders | Text already uses borrowed replacement or owned transfer. Preserve pinning, RHS snapshots and direct append proofs. Both builders fail the inline field layout control. |
| Inline records, value classes and payload enums | Plain record copies work in the sampled cases. Managed move replacement fails for both inline spellings. Assignment to a live record is memberwise under the [destructor contract](../../destructors_v0_2.md#L46). Preserve active enum alternatives. |
| Shared classes, shared, weak and unique | Preserve selection and incoming ownership before releasing old ownership. Unique requires explicit move from named storage. Weak assignment cannot acquire strong ownership. A reference destination does not transfer its own lifetime. |
| Nullable and result protocols | Distinguish absent/present transitions from present-to-present updates. Result bindings remain single initialization. Checked payload use on the RHS is independent of permission to replace a result. |
| Fixed arrays, vectors, hashes, segments | Fixed arrays have local/field restrictions. Whole-container replacement differs from entry replacement, insertion and traversal. Keep [borrow restrictions](../../collection_traversal.md#L138). Segment parameter rebinding passes preparation and fails lowering. |
| Mixed and dynamic | Direct assignment probes emitted. Inferred local initialization from a moved parameter can fail before the second write. Preserve dynamic alias semantics and checked kind changes. |
| Callables, cursors, async and workers | Owned callback and cursor parameter modes are restricted. Live cursor reassignment was rejected. Keep suspension, cancellation, captured storage and worker grants separate. No new concurrency or async runtime coverage claimed. |
| Exceptions and imported types | Exception lacks an ordinary move proof. Module values pass the direct assignment sweep. Their field layout coverage varies by enclosing representation. Thread affinity and provider lifetime restrictions still apply. |

## Evidence on dev002

Temporary PHP-flavor programs used the expanded provider publication. Each row used a separate probe with two parameters of the same type. The 40 spellings include deliberately invalid parameter types. Rejection counts include declaration restrictions. An emission success requires the probe function in both outputs.

| 40 spellings | Both emit | Frontend rejects | Lowering fails |
|---|---:|---:|---:|
| By-value destination, copy | 30 | 9 | 1 |
| By-value destination, explicit move | 27 | 11 | 2 |
| Self-copy | 30 | 9 | 1 |
| Self-move | 27 | 11 | 2 |
| Writable reference destination, copy | 27 | 13 | 0 |
| Writable reference destination, move | 24 | 14 | 2 |
| Infer local by moving x, then assign move(y) | 24 | 12 | 4 |
| Inline struct field, copy | 24 | 13 | 3 |
| Total | 213 | 92 | 15 |

The 40 spellings were int, float, bool, byte, int8, uint32, uint64, null, void, never, string, ?int, ?string, S, ?S, C, value<C>, shared<S>, unique<S>, weak<S>, E, P, vector<int>, hash<int,string>, fixed_array<byte,2>, segment<int>, mixed, dynamic, text_builder, string_parts_builder, Exception, function<int()>, cursor<g>, all three result protocols over int, result<unique<S>>, D, R and ?R. S has an integer member, C and R have a string member, D has an authored destructor, E is integer-backed and P has an integer payload.

The same eight shapes across all 33 module types yielded 231 emissions, zero frontend rejections and 33 lowering failures. Combined totals are **584 probes, 444 emissions, 92 frontend rejections and 48 lowering failures**. All 420 successful non-field functions were compiled together and linked on C++ and LLVM with Clang 18. Empty drivers exited successfully. This verifies native compilation and linkage only.

### Controls separating the 48 failures

- **36 field layouts.** All 33 module types, both builders and Exception failed even with the assignment removed. The [layout selection](../../../compiler/05_backend/lowering/declarations.php#L598) has class-only branches. Ordinary class fields emitted for 23 module types. Ten still failed, including both regex captures, JSON reader and parse error, curl response, FastCGI request, mysqli transaction state, function fragment, process output and file stamp. Inline value classes emitted for JSON document and node, rejected 21 and failed lowering for ten. Shared and unique receivers over the same struct did not fix its missing layout.
- **Eight managed record moves.** Four primary shapes each for R and value<C>. A plain local control with two already live records reproduced the issue. Additional field-move probes reproduced it through inline, shared, unique, class and value-class receivers. No need for a fix per receiver.
- **Two boxed initializations.** Removing the second write reproduced both failures. Starting from an existing typed mixed or dynamic local allowed the moved assignment to emit.
- **Two segment rebindings.** Copy and self-copy to a segment parameter reached unsupported assignment lowering. The grant's elements can have write permission independently of whether the grant itself can be rebound.

Additional probes confirmed local fixed-array and payload enum writes emit, all three result-local reassignments reject, and a live cursor reassignment rejects. Sixteen symbolic bodies tested copy, move, self-copy and self-move under Copyable, Movable, DefaultConstructible and Copyable plus Movable. Eight passed symbolic preparation and eight rejected as expected. Uninstantiated bodies do not establish concrete replacement support.

A separate real program ran on both backends. Both printed `record|false|12|abc|beforeafter2|D2D2`. Two writable references aliasing one string-bearing record preserved its member. Unique self-move kept the handle nonempty. Shared self-copy preserved the weak observer. Generic string assignment preserved the value. Overwriting an inline record holding 1 with a record holding 2 caused no destructor at assignment and two destructions observing 2 at scope exit. This agrees with memberwise assignment. It does not establish failure atomicity for throwing member operations.

## Suggested order for discussion

1. Keep replacement an internal destination capability. Check copy, explicit consumption or fresh construction independently. Validate concrete generic substitutions even when symbolic delivery is legal. Defer a public Assignable constraint until a real distinction requires it.
2. Share one prepared write decision across ordinary locals, value parameters, writable references and fields. Distinguish first initialization, live replacement and path-dependent storage. After move, source availability and physical liveness remain distinct.
3. Repair managed record moves and boxed initialization. Preserve memberwise record lifetime and [alias rules](../../native_reference_safety.md#L44). Keep direct scalar stores. Select staging for aliasing or throwing work when needed. Preserve RHS effects on failure. Specify any stronger guarantee for a throwing commit separately.
4. Preserve explicit self-move evaluation and availability rules. Support identity self-replacement when already legal. Prove any elision after checks and effects. Keep result and cursor restrictions. Recommend rejecting segment rebinding during preparation after agreement.
5. Handle provider field layout separately. Decide which providers promise safe inline construction, replacement and cleanup before expanding admission. Keep indexed insertion, reset, compound calculation and worker permissions with their owners.
6. Verify grouped runtime success, failure, cleanup, aliasing and incremental edits, then repeat the sweeps. Count dispatch removed and check preparation and execution time before broadening the shared path.

## R1–R10 verification

The [replacement contract](../../metaprogramming_contract.md#replacement-of-writable-values) and [segment rule](../../compiler_entry_v0_2.md#segment-binding-stability) were updated first. No public constraint, physical layout, runtime ABI or generated type changes.

| Slice | Implemented result |
|---|---|
| R1 | Defined live replacement, source delivery, aliasing, preservation on RHS failure and segment binding stability. |
| R2–R3 | Separate internal copy and move assignment queries. A legal copy can implement consumption. Native move construction alone supplies no assignment proof. Inline members, bases, enum alternatives and nullable payloads contribute their operations. Handles refer to their own storage. |
| R4–R5 | Ordinary local and field assignments use the same prepared replacement decision. Writable references and value parameters use the local path. Generic bodies require the source promise and concrete preparation checks destination support. Deferred subobjects and path-dependent local establishment keep distinct handling. |
| R6–R7 | Local and field lowering share managed record assignment. Prepared explicit moves transfer supported string and sequence members. Other members retain their own operations. Exact named self-replacement can omit the write after validation. |
| R8 | Moved mixed and dynamic locals use ordinary box initialization. Segment rebinding is rejected in preparation. |
| R9 | Shared string replacement across local and field stores, shared member traversal, and removed the separate field initialization flag. Direct string moves avoid a temporary. Representation-specific stores and collection mutation rules remain. The compiler grew overall. |
| R10 | [Runtime cases](../../../compiler/tests/compiler_capabilities/value_move.phs) and [negative and incremental cases](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php) cover the changes. |

### Replay against the audit

| 584 PHP-flavor cases | Before | After |
|---|---:|---:|
| Both emit | 444 | 454 |
| Frontend rejection | 92 | 94 |
| Shared lowering failure | 48 | 36 |

Exactly twelve outcomes changed. Eight managed record moves and two boxed initializations now emit. Segment copy and self-copy now reject during preparation. The 36 unsupported inline layouts remain unchanged. The separate 16 symbolic bodies retained eight acceptances and eight rejections. Additional receiver controls confirmed the two managed record shapes now emit through shared, unique, class and value-class receivers.

All 454 admitted probe functions were combined and compiled and linked on dev002 with Clang 18 for C++ and LLVM. The drivers were empty. Grouped tests executed representative operations on both backends, including writable aliases, managed fields, exception-before-publication, self-move, boxed aliasing and memberwise destruction. Incremental tests covered invalidation after withdrawing Movable, recovery, fresh equivalence and zero work on a no-op. The two groups passed in isolation in 1.97 and 1.98 seconds. Root default presets with `ctest --preset default -j24` passed 963/989 with exactly the same 26 failed names as M10. An earlier concurrent sync interrupted a PHP file read during compiler_cpp_partitions. Its isolated rerun and the stable full run passed. No additional normalized style findings.

### Performance on dev002

Ryzen 9 5950X. Alternated M10 and R10 on CPU 7 for 18 PHP processes each per fixture. Each collected fresh sources, warmed up once and measured ten preparations. The time is the median of process upper medians, excluding collection, emission and native compilation. IQRs overlapped for both fixtures.

| Fixture | Preparation ms before → after | PHP peak bytes before → after | C++ output bytes before → after | LLVM output bytes before → after |
|---|---:|---:|---:|---:|
| Value storage | 6.686 → 6.710 | 15,967,928 → 16,135,232 | 180,769 → 180,757 | 363,150 → 363,150 |
| Authored generic records | 13.674 → 13.680 | 16,583,456 → 16,683,768 | 127,034 → 127,121 | 307,295 → 305,465 |

The assignment probe called `write_text(string &$x, string $y) { $x = move($y); }` with the same 47-byte string as both arguments one million times and verified the text and counter. Clang 18, libc++, -O2 without LTO, reused runtime archives. Alternated executables on CPU 9 with two warmups and 18 measured processes each. Process wall time includes startup. These are execution and emitted volume measurements, with no end-to-end build claim.

| Backend | Median ns per call before → after | Emitted source bytes before → after | Optimized textual IR bytes before → after |
|---|---:|---:|---:|
| C++ | 31.16 → 27.19 | 1,752 → 1,667 | 11,601 → 10,155 |
| LLVM | 32.54 → 27.84 | 3,764 → 3,521 | 6,026 → 4,629 |

The emitted LLVM write helper now uses one string move instead of empty construction, two moves and a drop. The scalar reference assignment control remained one i64 store and a return. No general speedup is inferred for other families. Memory and handwritten code growth warrant review before extending this mechanism. Remaining provider layout work needs a separate admission and lifetime decision.
