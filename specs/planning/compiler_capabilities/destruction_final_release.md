# Composition 1.6 — Destruction and final release

Doc Status: planning

Audit at `bed703e34`. [Destruction contract](../../destructors_v0_2.md) · [Cleanup after calls](conditional_cleanup.md) · [Inactive storage](inactive_storage.md). No source or compiler changes. The probes below tested preparation and emission locally. They did not execute generated programs.

## What should be shared

Preparation answers whether a particular context may end a lifetime. [Value_Storage](../../../compiler/types/definition.php) already separates nonthrowing native destruction evidence (DESTROY), reusable retirement (RETIRE), managed storage, ownership and authored or nested destructor effects. A positive DESTROY alone says nothing about whether an action is required, who owns it or whether it is visible here. A missing proof is not permission to skip cleanup.

[Record preparation](../../../compiler/types/struct.php) combines field facts and checks lexical versus runtime access. [Layout collection](../../../compiler/05_backend/lowering/declarations.php) chooses subobject paths, completion flags and early member resets. [Cleanup_Planner](../../../compiler/05_backend/lowering/cleanup.php) already resolves the live range for each exit. Reuse it. Focus on the ordered actions supplied to it and to the callbacks that release heap values.

## Family inventory

| Family | Current lifetime boundary | Audit finding or next verification |
|---|---|---|
| Integers, floats, bool, null, integer enums, fixed bytes | No owned resource in the plain representation. Void and never produce no live result slot. | Keep trivial destruction separate from lack of a value. Preserve operand effects. |
| Payload enums and restricted unions | The admitted alternative and backing layout determine storage. | Keep existing payload restrictions. Prove a trivial representation before omitting cleanup. Test case transitions independently of nullable state. |
| String, text builders, Exception, imported values and handles | String and published native storage use the generated registry. C++ can rely on native lifetime, LLVM calls the binding or a guarded slot adapter. Builders and exception state have their own permissions. | Provider facts cover individual storage. Ordered nested cleanup has a narrower set of operations. Preserve provider aliasing, borrowed views and thread affinity. |
| Struct, value class, base and derived record | After successful construction run the body, then members in reverse declaration order, then base cleanup. Partial construction unwinds only completed subobjects. | Confirmed depth and sibling failures below. Layout selection depends on record kind, constructors and field spelling. Test protected bases, inaccessible destructors, virtual views and failed construction. |
| Shared, implicit class, weak, unique | [Control](../../../tools/api_generator/templates/ownership/application_control.cpp.tpl) destroys the payload at zero strong references, releases its implicit weak hold, then disposes at zero weak references. [Unique](../../../compiler/05_backend/native/owner_support.hpp) destroys and disposes directly. | Reuse the payload plan. Keep handle release distinct from final payload destruction and allocation disposal. Check expired locks, alias replacement, transfer and concrete cleanup through base views. |
| Nullable and result families | [Payload guards](../../../compiler/05_backend/lowering/optional_records.php) share a presence flag. Split words, native wrappers and authored records differ. | Reuse the completed payload order on reset, replacement and exit. Failure state may itself own storage. Distinguish inactive, moved-from live backing and transferred responsibility. |
| Fixed arrays, vectors, hashes, segments | Element or entry lifetime belongs to owned storage. [Sequences](../../../compiler/05_backend/native/sequence.hpp) have separate strong and weak operations. Borrowed views do not own elements. | Test partial element construction, replacement, erase, pins and last release. Preserve collection-defined ordering and eligibility. |
| Mixed, dynamic, callbacks and captures | The box or environment owns its retained contents. Reference parameters and aliases do not acquire that responsibility. | Reuse outer release selection. Keep runtime kind and capture-specific disposal in their providers. |
| Generators, suspended frames, async tasks, workers | [Cursor cleanup](../../../compiler/05_backend/emit_llvm/generators.php) uses live frame slots. Task failure and handler exits have distinct destinations. | Test abandonment, resume failure, finally ordering, join and indirect final release on the permitted thread. Keep frame state. |
| Globals, static locals, temporaries and call boundaries | C++ static lifetime and LLVM storage destructors differ from lexical guards. Return publication can transfer responsibility. | Check once-only shutdown within the established ordering guarantees, discarded values and failed argument construction. No cross-unit ordering promise. |
| Generic parameters and imported declarations | Symbolic storage evidence precedes concrete layout selection. | Resolve the physical action once a representation exists. Do not require a public Destructible constraint or runtime lookup for static fields. |

## Reproduced gaps

Used `php compiler/tools/lowered_ir.php <cpp|llvm> <source-or-module> <output>` on both backends. Both failures originate in common lowering after preparation.

### Nested authored destructors

```php
struct Leaf { public int $n; public function __destruct() { echo "L"; } }
struct Middle { public Leaf $leaf; public function __destruct() { echo "M"; } }
class Root { public Middle $mid; public function __destruct() { echo "R"; } }
$x = new Root();
```

For each outer storage form, varied the field between Leaf and Middle and toggled the Leaf destructor. Middle and Root retained their destructors. Of 20 sources, 18 emitted on both targets. The two failures were the shown class and its `$x value<Root> = new Root();` variant with both nested destructors. Both reported unsupported instance field at Root.mid. All four variants of each struct form (inline, shared, unique) emitted. The layout rejects nested subobject drops when inline_subobjects is false. Emission success alone does not establish correct order.

### Sibling fields with provider storage

Use the JSON module dependency from the [inactive storage fixture](../../../compiler/tests/compiler_capabilities/inactive_storage/module.json).

```php
struct Leaf { public json_pull_reader $field; public function __destruct() { echo "L"; } }
struct Pair { public Leaf $left; public Leaf $right; public function __destruct() { echo "P"; } }
$x Pair;
```

Of four combinations of Leaf and Pair destructors, both cases with the Leaf destructor failed at the Pair declaration. Both without it emitted. Substituting string, shared or weak fields with both destructors emitted. This declaration probe does not establish live reader behavior. A second probe with explicit constructors assigning both children also failed at the first Pair field. Trace constructor eligibility separately. The sibling cleanup path recognizes a small list of kinds and the ordered fallback only recognizes four member resets. Simply adding a reader reset would confuse ending a live slot with assigning an empty value.

## Dispatch and proposed order

Counted 134 builtin_drop cases, all referenced by [LLVM cleanup](../../../compiler/05_backend/emit_llvm/cleanup.php). [C++](../../../compiler/05_backend/emit_cpp/function.php) has its own native guard exclusions. There are 92 direct lowered_cleanup_local constructions across 19 lowering files and 30 owned_storage calls across nine. These are textual sites, not 92 equivalent branches. File guards, construction scopes, job batches and cursors have independent obligations.

1. D1. Freeze the two reproductions, add ordered event traces for completion, partial failure, replacement and final release. Record current permissions separately from emission.
2. D2. Derive a reusable ordered description per existing layout from field storage, base and authored destructor facts. Preserve incremental dependencies. Keep activation and transfer state on each place.
3. D3. Use it for completed and partial nested records across inline and allocated storage. Preserve the concrete allocation callback and visibility checks.
4. D4. Handle interleaved siblings and guarded native members. Retire a live field at its correct position and disarm the backing guard exactly once. Preserve ordinary memberwise assignment.
5. D5. Reuse completed ordering in carrier retirement, call transfers and final owner release. Exercise weak observers and failure alternatives.
6. D6. Consolidate only equivalent ordinary native drop recipes across registration and emission. Count removed dispatch separately. Keep specialized protocols and existing ABI.
7. D7. Verify both backends on dev002 with grouped traces, failure injection, sanitizers, incremental edits, eligibility replays, IR volume and compiler/runtime measurements. Exercise other families as regression controls.

Discuss any source permission or ordering changes separately. No evidence here calls for changing reference counting, changing provider ABI or widening published collection element domains.

## D1–D7 implementation and verification

The audit above describes the starting point at `bed703e34`. The implementation preserves source permissions, published physical layouts, native ABI, provider contracts and thread admission. No metadata or runtime changes.

| Slice | Implementation |
|---|---|
| D1 | [Focused matrix](../../../compiler/tests/compiler_capabilities/final_release/matrix.php) and [grouped native checks](../../../compiler/tests/compiler_capabilities/final_release/run.sh). The native probe marks actual reader disposal and injects construction failure. |
| D2 | [Layout release_fields](../../../compiler/05_backend/lowering/declarations.php) supplies reverse member order to both allocation callbacks. [completed_subobjects](../../../compiler/05_backend/lowering/record_values.php) projects the authored paths already held on each layout for deferred locals, copies, pending returns and carriers. No new retained per-place descriptor. |
| D3 | Inline-capable classes can use nested authored cleanup. [Constructor rollback](../../../compiler/05_backend/lowering/methods.php) uses existing completion words for descendants as well as direct fields. Visit a completed parent before its children, clear their flags and release that subtree once. If a parent never completes, its completed children still have their own ranks. |
| D4 | Ordered guards use the existing field storage capability. C++ resets an active slot, LLVM clears the live byte before calling its provider. The remaining backing guard must observe that retirement. A failed second acquisition releases only the first completed sibling. |
| D5 | [Carrier publication](../../../compiler/05_backend/lowering/optional_records.php) disarms successful subobject construction guards. The carrier owns the payload until reset or exit. A scope without local guards emits an ordinary leave. Owner callbacks preserve concrete destruction and separate weak disposal. |
| D6 | C++ leaves ordinary native cleanup to automatic storage and explicitly guards raw owners. LLVM uses the conventional binding for ordinary builtins. Files, construction, sequences, record tables, ownership and cursors keep their specialized rules. |
| D7 | dev002 comparisons below. The full driver and matrix are on demand. Generated combinations and build products stay outside Git. |

The old C++ local cleanup block named 125 builtin cases, now four. LLVM cleanup named 134, now seven. This eliminates 248 explicit references in the emitters. The shared predicate names the three owner forms. The 134 semantic and physical identifiers in builtin_drop remain. These counts measure case references, not independent conditionals or destructor invocations. Handwritten compiler source shrank by 6,935 bytes despite more physical lines.

### Matrices and runtime evidence

| Focused emission shapes | Baseline per target | D7 per target |
|---|---:|---:|
| Depth, outer storage and authored leaf | 18/20 | 20/20 |
| Sibling storage and authored parent or child | 14/16 | 16/16 |
| Explicit construction and live replacement | 0/1 | 1/1 |
| Total | 32/37 | 37/37 |

Both targets showed the same five failures before and none after. The other six replays matched their baseline outputs byte for byte. They cover 876 class, 520 control, 756 field, 600 replacement, 450 reset and 225 carrier boundary observations. These 3,427 comparisons include expected rejections. An intermediate replay found four C++ emission regressions on borrowed inputs without guards. The ordinary scope leave fixed all four.

The grouped trace ran normally and at eight injection points for each backend and each of `-O0` and `-O2` (36 invocations). Native sources used ASan and UBSan, generated LLVM used ASan, archives were reused. The trace checks inline, shared, unique, weak expiration, nullable reset, result exit, constructor body failure, partial nested construction and heap rollback. In the constructor body failure case, `D4-D3-` means the right destructor runs, its native reader is destroyed, then the left destructor runs and releases its reader. The enclosing destructor must stay silent. The existing inactive storage driver passed another 288 entry invocations plus the over-aligned slot test. [Incremental checks](../../../compiler/tests/compiler_capabilities/inactive_storage/revisions.php) now add and remove an authored destructor across units, comparing resident and fresh outputs including error recovery.

To reproduce from the repository root with the default Clang build on dev002, use a temporary working directory for the matrix.

```bash
src=compiler/tests/compiler_capabilities
php "$src/final_release/matrix.php" "$(mktemp -d)"
for opt in -O0 -O2; do
    OPT="$opt" bash "$src/final_release/run.sh"
    OPT="$opt" bash "$src/inactive_storage/run.sh"
done
```

### Measurements

Clang 18, libc++, `-O2 -g0`, one job, mold, reused runtime archives, no PCH, build cache or LTO. Medians of six alternating complete builds for each small workload and four for the expanded publication. All executables ran with checked output or checked sums. Time trace frontend and backend values sum the native units. Optimizer time is included in backend time. Native wall includes linking. Overall wall includes launching the PHP compiler, emission, native compilation and linking. Times are milliseconds, measured independently.

| Workload and backend | Frontend | Backend | Optimizer | Link | Native wall | Overall wall |
|---|---:|---:|---:|---:|---:|---:|
| Nested C++ | 31.95 → 30.78 | 28.32 → 28.23 | 20.53 → 20.42 | 31.96 → 34.22 | 121.28 → 120.02 | 231.18 → 234.83 |
| Nested LLVM | 0 → 0 | 20.63 → 20.44 | 11.27 → 10.51 | 34.05 → 33.81 | 80.82 → 80.00 | 195.79 → 190.12 |
| Reader control C++ | 49.61 → 51.90 | 15.63 → 15.68 | 7.64 → 7.65 | 34.95 → 33.69 | 126.97 → 128.22 | 240.84 → 233.60 |
| Reader control LLVM | 47.47 → 47.46 | 19.65 → 18.74 | 9.58 → 8.61 | 34.29 → 31.19 | 152.55 → 148.55 | 263.42 → 261.58 |
| 33 providers C++ | 817.29 → 821.15 | 1,905.86 → 1,933.74 | 952.38 → 964.30 | 45.14 → 45.03 | 2,847.21 → 2,875.75 | 3,274.04 → 3,293.79 |
| 33 providers LLVM | 212.26 → 210.54 | 1,498.97 → 1,510.81 | 529.66 → 534.46 | 40.12 → 38.05 | 1,876.90 → 1,889.72 | 2,326.27 → 2,321.59 |

The 33-provider outputs remained 896,293 C++ and 2,075,392 LLVM bundle bytes. PHP peak bytes changed from 51,907,944 to 51,890,296 for C++ and 54,517,488 to 54,514,600 for LLVM. Nested output changed from 15,783 to 15,873 C++ bytes and 18,300 to 18,232 LLVM bytes. The nested LLVM module needed no C++ binding unit. Small changes in wall time do not establish a general compilation improvement.

The nested microbenchmark used a parent containing an inline leaf, both with authored destructors incrementing static counters. Each entry returned the change in the leaf counter. Times are ns per call, medians over 19 alternating trials pinned to CPU 6 with 500,000 calls per entry. Clang can eliminate unobservable allocations in these small examples.

| Operation | C++ before | C++ after | LLVM before | LLVM after |
|---|---:|---:|---:|---:|
| Inline | 1.12 | 1.12 | 5.58 | 5.58 |
| Shared with alias | 21.46 | 21.31 | 31.23 | 31.19 |
| Unique | 1.12 | 1.12 | 31.94 | 31.96 |
| Nullable reset | 1.12 | 1.11 | 7.58 | 6.02 |
| Result success and exit | 2.46 | 2.46 | 9.80 | 8.02 |
| Shared with weak observer | 21.25 | 21.24 | 31.21 | 30.97 |

Both baselines reported two leaf destructions each for nullable and result. Both updated executables reported one for every entry. Those two timing comparisons include the correctness fix. The reader control gave C++ construction 12.81 → 12.79 ns and copy 14.93 → 14.93 ns, LLVM construction 13.04 → 13.04 ns and copy 15.37 → 15.39 ns.

The new cases that previously failed emission have no executable baseline. Specialized frame, collection, boxed and task protocols keep their own activation rules. The results do not establish coverage of every combination.

### Final regression review

The final dev002 run of `ctest --preset default -j24` passed 962/990. The 28 failing test names matched the CL baseline. PHP lint and whitespace checks passed. The normalized compiler style report matched all 376 existing findings. No source contract changes were needed.
