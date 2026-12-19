# Physical type descriptors and internal storage

Doc Status: planning

2026-12-17 · Audit at `d17774e8e` · [Prior lowering audit](lowering_representation.md) · [Carrier study](../benchmarks/descriptor_carriers/README.md) · [Vector study](../benchmarks/descriptor_vector/README.md)

## Decision and scope

Agreed direction — **one canonical internal representation per semantic type for a given target and build, with explicit adapters at native boundaries**. A local, field, internal parameter and internal return agree on the meaning and layout of the stored value. Passing it in registers, by address or through a caller-owned slot is a transport decision. Eliminating a temporary does not create another storage policy.

Separate semantic identity, storage layout and executable operations. Equal size does not establish assignment compatibility or equal cleanup. Distinct types may share algorithms. Preserve existing source contracts, exports and runtime layouts during consolidation. Keep the existing descriptor pointer in native vector storage. Derive physical decisions in lowering from the prepared capabilities. The compiler-side descriptor is the common source for selecting operations and adapters. Each runtime consumer receives only the data it needs.

## Native library boundary

The imported-generics goal is retired. C++ implementations may use templates internally without Simple C++ needing to understand them. Simple C++ consumes explicit callable contracts for concrete adapters or compatible descriptor-based operations. The native implementation owns template selection, instantiation and C++ constraints. Publication must describe the combinations the library can execute, the physical argument convention, ownership, failure and lifetime. Keep per-operation inputs minimal and preserve the existing ABI during G4.

Future distribution of Simple C++ generic declarations between Simple C++ libraries is a separate language and [dependency publication](../dependency_artifacts_debt.md) question. The [authored collection goal](generic_collection_composition.md#authored-collections-after-g4) follows G4. Neither requires general C++ template ingestion.

## Goal queue

Recorded 2026-12-17. Review each goal against the original baseline and its own starting revision.

| Order | Scope | Status | Review point |
|---|---|---|---|
| 1 | A1–A3 · Baselines, lazy resolver, internal storage and ABI boundaries | [Committed in `db0847992`](physical_descriptor_a1_a3.md) | Baseline retained for subsequent comparisons |
| 2 | A4–A6 · Managed writes, alternatives and removal of duplicate dispatch | [Committed in `434d01f65`](physical_descriptor_a4_a6.md) | Compare emitted operations, lifetime behavior and compiler costs |
| 3 | B0 · Dead code audit | [Committed in `7e4e1101c`](physical_descriptor_b0.md) | Review retained candidates before changing optimizer visibility |
| 4 | B0.1 · Legacy generated lowering contracts | [Committed in `c81209b9a`](physical_descriptor_b01.md) | Review compiler, generator and generated reductions before B1 |
| 5 | B1 · Ownership optimizer visibility | [Committed in `b9e435ea3`](physical_descriptor_b1.md) | Allocation visibility explored in B1.1 |
| 5a | B1.1 · Selective imports and compiler workers | [Experiment on dev002](physical_descriptor_b11.md) | Followed by Goal IV |
| 5b | Build-scoped LLVM workers | [Three-way comparison on dev002](llvm_build_workers.md) | Review memory, scheduling and failure handling before integration |
| 5c | Native build graph | [Incremental audit and seven proposed slices](native_build_graph_plan.md) | Review LLVM publication, object planning and executor integration |
| 5d | Goal I · Incremental LLVM emission | [Verified on dev002](incremental_llvm_emission.md) | Complete |
| 5e | Goal II · Native objects and publication | [Reference builds on dev002](native_llvm_build.md) | Complete |
| 5f | Goal III · Build-scoped LLVM executor | [Threaded comparison on dev002](threaded_llvm_executor.md) | Review before changing defaults |
| 5g | Goal IV · Selective native implementation imports | [Ownership results and replacement study](selective_llvm_imports.md) | Opt-in, followed by Goal V |
| 5h | Goal V · Retire handwritten ownership LLVM | [Generated visibility and archive fallback](ownership_llvm_retirement.md) | Followed by Goal VI |
| 5i | Goal VI · Selective ownership visibility | [Unit demand and import profiles](selective_ownership_visibility.md) | Review compilation cost and code balance |
| 6 | B2–B3 · Vector optimizer visibility with the current ABI | Planned | Compare ownership and vector workloads, including nested and managed elements |
| 7 | C1–C4 · Representation experiments and shared generic bodies | Deferred for design review | Review each experiment before changing production storage or ABI |

## Deferred discussion after Goal VI

These are open questions, separate from the scheduled vector work. See the [Goal VI measurements](selective_ownership_visibility.md).

1. **Consolidate the offline generator.** Can the LLVM C++ API produce the indexed artifact directly and eliminate the Python indexing step? Compare maintenance cost and verify dependency closure, deterministic publication and ABI parity.
2. **Retire redundant import profiles and replacement machinery.** The canonical profile imported 96 bodies versus 288 with replacement on the mixed fixture, with little execution benefit from replacement on the carrier workloads. Review broader equivalence and compatibility for existing configuration names before removing paths.
3. **Identify the compilation bottleneck.** Reducing IR volume by 23.2% left ordinary Clang time essentially unchanged. Measure how much optimization and code generation time comes from repeated inlining of shared destruction and replacement across units. Compare against a controlled out-of-line variant and check execution cost before choosing a change.

## Constraints for every goal

- **Preserve optimization opportunities.** The canonical representation defines how to materialize a value when needed. A future optimizer may keep only the payload of a `?T` local if it proves presence throughout the relevant lifetime. A proof for one read permits skipping that check only. Respect aliasing, writes, control-flow joins, observable identity and ABI boundaries. Keep such proofs out of the cached type descriptor. Nullable storage elimination is deferred.
- **Keep compilation as fast as the baseline or close to it.** In A1 measure cold full builds, warm no-change runs and incremental rebuilds after a local edit and a cross-unit layout change. Time preparation, lowering, emission and native compilation/linking separately alongside end-to-end wall time. Track peak and retained memory and how many units rebuild.
- **Keep execution as fast as the baseline or close to it.** Measure real C++ and LLVM output separately on dev002. Retain the ordinary production build as the primary comparison. Report optimizer-visible and ThinLTO builds separately. Include direct scalar paths as controls alongside managed and nested workloads.
- **Review regressions explicitly.** Preserve the A1 baseline and compare each goal with both A1 and its starting revision. Use the same host, toolchain, flags and inputs, interleave repeated runs and report medians, variability and per-workload changes. Investigate repeatable slowdowns outside run-to-run variation before continuing. Surface any tradeoff for review, including cumulative drift. No fixed percentage tolerance has been agreed.

## What already exists

| Area | Evidence | Reuse or gap |
|---|---|---|
| Preparation | [Value_Storage](../../../compiler/types/definition.php#L97) and [carrier responsibilities](../../type_use_modifiers.md#carrier-capability-responsibilities) | Source copy permission, native evidence, staged replacement and managed members already compose. Unknown evidence cannot authorize byte copy, relocation, zero initialization or omitted destruction. A nonthrowing destructor may still do work. |
| Layout | [Lowered_Declarations](../../../compiler/05_backend/lowering/declarations.php#L375) and [scalar_signature](../../../compiler/05_backend/lowering/scalar_ir.php#L272) | Record layouts, field order, destructor registration and passing modes already have owners. Reuse target layout queries for size, alignment and offsets. Keep registration of required declarations per output unit even on a cache hit. |
| Carriers | [Classification](../../../compiler/05_backend/lowering/carriers.php#L22), [optional storage](../../../compiler/05_backend/lowering/optional_records.php#L7) and [result writes](../../../compiler/05_backend/lowering/errors.php#L140) | Nine storage categories include owners and exceptions. Split scalars and aggregates already support direct access. Integer and text result choices still reach individual consumers. A weak cache covers stable carriers only. |
| Emission | [C++](../../../compiler/05_backend/emit_cpp/function.php#L266), [LLVM](../../../compiler/05_backend/emit_llvm/function.php#L262) and [native adapters](../../../compiler/05_backend/lowering/runtime_calls.php#L30) | Both emitters infer clear, wrap or assign from the nullable string source. Shared lowering can select the operation once. Native spellings, helper calls and exception edges remain backend responsibilities. |
| Ownership | [Owner operations](../../../compiler/05_backend/lowering/owners.php), [allocation](../../../compiler/05_backend/native/owner_support.hpp) and [LLVM fast paths](../../../compiler/05_backend/emit_llvm/owner_fast_paths.json) | Retain, take, observe and lock are already distinct operations. Handles share control storage. Last strong destruction and final weak disposal are separate. Changing unique allocation is independent work. |
| Collections | [Vector publication](../../../tools/api_generator/php/render_compiler_vectors.php#L48), [application sequence](../../../compiler/05_backend/native/sequence.hpp) and [element hooks](../../../runtime/src/sequence/vector_element_layout.hpp) | Named native exports coexist with application vectors. The latter already share storage and element operations. Look for duplication by physical operation and exported interface before adding specializations. |
| Generics | [Generic preparation](../../../compiler/04_analyze/prepare/generics.php#L75) and [call binding](../../../compiler/04_analyze/prepare/prepare.php#L4267) | Current generic instantiation binds concrete arguments and prepares instances. The prototype call renderer starts after binding. Shared generic bodies, imported signatures and descriptor forwarding still need a separate design. |

### How nesting grows today

Focused local emission with Xdebug off used `$v vector<vector<int>> = [[6]]; echo $v[0][0]; return 0;` and varied type depth, literal nesting and index count together. Counts are for emitted main units before optimization. No native timing or execution is implied.

| Depth | Distinct C++ vector_element_layout arguments | Distinct LLVM scpp_vec_ and scpp_seq_ declarations | C++ bytes | LLVM bytes |
|---:|---:|---:|---:|---:|
| 1 | 0 | 4 | 475 | 1,355 |
| 2 | 1 | 9 | 8,143 | 2,478 |
| 3 | 2 | 12 | 8,349 | 3,307 |
| 4 | 2 | 12 | 8,555 | 4,122 |
| 5 | 2 | 12 | 8,761 | 4,977 |
| 6 | 2 | 12 | 8,967 | 5,868 |

The leaf uses `vector_int64`. The next level stores that wrapper in a sequence. Deeper levels store sequences in sequences. Extra levels add operations and cleanup, but this probe stops adding helper declarations after depth three. It says nothing about the number of published regex collection types, arbitrary combinations of distinct payloads, optimized function bodies or imported generics.

### Two 24-byte headers with different contracts

| Property | [Production storage](../../../runtime/src/sequence/shared_vector_storage.hpp#L13) | [Vector prototype](../../../experiments/descriptor_vector/model.hpp) |
|---|---|---|
| Qualified 64-bit fields | Layout pointer, data pointer, two 32-bit counts | Data pointer, two target-sized counts |
| Element operations | Width, alignment, range copy, move, destroy and suffix shift | Stride, alignment, single-element copy, destructive relocation and drop |
| Lifetime after growth | Move constructs new elements, then the caller destroys old ones | Relocate ends each old lifetime |
| Descriptor identity | Static per native element type, checked on assignment | Supplied externally for every operation including cleanup |

[LLVM checks field offsets](../../../compiler/05_backend/emit_llvm/native/packs.cpp#L66). [Production growth and erase](../../../runtime/src/sequence/shared_vector_storage_impl.hpp#L101) also depend on different lifetime rules. Never reinterpret these headers or substitute one hook table for the other. Preserve count limits, alignment, partial-copy rollback and overlapping erase semantics. A destructive relocation followed by production cleanup would destroy the source twice.

The [native vector contract](../../vector_slice.md#representation-and-publication) requires a stable descriptor identity across translation units. Two private lowering caches can generate equivalent plans, but independent descriptor addresses can still fail native assignment. Keep the existing native descriptor owner. An external descriptor for an internal operation must have a proven route to every cleanup, including exceptional exit, suspended frames and destruction nested inside other values. A context-free drop callback cannot recover an arbitrary erased child type from three header words alone. Retain the stored descriptor until a bound hook or explicit context proves that route.

## Proposed descriptor contract

1. **Owner and lifetime.** A private lowering context associated with `Lowered_Declarations` lazily resolves an immutable plan for each used canonical definition. Target and build settings belong to the context. Reuse layout objects and compact operation IDs. Avoid per-expression objects, process-global mutable caches and new fields on every definition.
2. **Contents.** A layout reference with target-resolved size, aligned stride and alignment, proven physical traits, a representation kind and operation recipes for construction, copy, move, assignment, destruction and optional relocation. Distinguish unsupported, unknown, trivial, direct, composed and external operations. Keep move construction, replacement, destructive relocation and bulk shift distinct. Use explicit evidence for byte operations. Only emit a runtime hook if a consumer needs it.
3. **Composition.** A tagged value describes its state encoding and alternatives. Each alternative can carry a value, including an error. Reuse existing layout and cleanup guards. A handle terminates by-value layout traversal. Resolve its referent operations separately so a recursive node with a shared link can be described. Reject unresolved by-value cycles through the existing declaration rules.
4. **Use-site facts.** Preparation owns admission, consumption, presence proofs, aliases and evaluation order. A lowering instruction selects the particular operation and source/destination places. A type descriptor never retains AST occurrences, current state, selected receivers, cleanup depth or per-use proofs.
5. **Publication.** Private workers read settled declarations only. Use deterministic symbols and generation-scoped identities. Track layout, member, destructor, provider and signature dependencies. Retire invalidated plans with their generation after readers finish. Failed work remains pending. Test incremental recovery against fresh output. No synchronization changes in the PHP bootstrap.
6. **Boundaries.** Model both directions of native conversion explicitly for inputs, outputs, references and cleanup. Prefer direct passage when compatible. Preserve identity, pin lifetime, mutation visibility and exception guarantees. A temporary copy cannot substitute for a live writable alias. Keep the current canonical layout for a family until every required boundary is safe.
7. **Runtime convention under review.** For a genuinely shared body, pass immutable descriptor arguments in declaration order before receiver and values. Forward already-bound arguments in generic callers. Keep equality, hashing and other constrained operations separate. Resolve static operations directly. A null hook may mean a proven trivial operation only in a contract that already excludes unsupported operations. The two 40-byte experimental tables do not establish a universal ABI.

## What the measurements justify

I recomputed all 144 vector medians from 1,296 saved samples, ran the descriptor ordering check and reproduced both recorded vector emission hashes. The local review did not rerun dev002 timings.

- At 4,096 integers, visible descriptor C++ fill and scan cost 0.561 and 0.207 ns/element, versus 4.481 and 1.255 with opaque bodies. The specialized control took 0.575 and 0.212. Test visibility before changing storage.
- Current C++ with runtime ThinLTO grew at 0.784 ns/element versus 2.431 for the ThinLTO descriptor model. Keep production growth as a control. The model's specialized control also took 2.386. The experiment does not isolate a cause.
- Carrier success and unpinned nullable string models show allocation opportunities. Their transfer models use the same C++ caller. Neither proves full compiler equivalence or escaped pin safety. The most direct ownership evidence is the same emitted LLVM with visible helpers, where live weak lock fell from 30.47 to 21.47 ns per kernel.

## Implementation slices

### Goal A — One internal plan, unchanged layouts

| Slice | Implementation | Exit evidence |
|---|---|---|
| A1 | Freeze representative physical decisions for locals, fields, parameters, returns, nested carriers and native calls. Include a scalar, a managed value, a move-only owner and a recursive record. | Baseline layouts, symbols, cleanup traces, allocations, compiler memory and optimized calls from the same revision and toolchain. |
| A2 | Add a private lazy descriptor resolver beside existing layout ownership. Derive plans from prepared facts and the current classifier. Begin with split scalar carriers and record layout dependencies. | Cross-check legacy answers in tests. One completed plan per requested type per context, no construction for unused publications, no stale references after recovery. |
| A3 | Route internal places and signatures through the same plan. Mark existing runtime and exported boundaries explicitly. Keep direct internal calls free of wrapping when layouts already agree. | Multi-unit caller/callee agreement on C++ and LLVM. Native identity, writable alias and failure tests. No new published symbols or layout changes. |
| A4 | Have lowering select clear, wrap and whole-value assignment for nullable strings. Retain the native wrapper and existing pinned storage. Remove duplicate source classification in both emitters. | Empty, present, aliasing, throwing copy, old pinned view and exceptional cleanup match baseline. Check borrowed versus copied reads. |
| A5 | Compose active alternatives for existing aggregate and scalar result paths. Reuse prepared transfer, staging and owner operations. Keep direct scalar fast paths and native recipes where required. | Exercise success with absent payload, error, both sentinels, self-replacement, partial initialization, forwarding and unique consumption. Exactly one destruction for each live nontrivial value. |
| A6 | Remove migrated duplicate decisions, keeping intentional physical distinctions. Recheck memory, code size and generated dispatch. | No parallel classifier left for migrated uses. Review cost and coverage before changing any representation. |

**First review point after A3.** If the resolver only wraps old switches, increases retained memory materially or needs occurrence-specific decisions in the cache, revise the design before expanding it. A4 is the first managed-value application. A5 can be split by operation if a single change cannot preserve both backend paths.

### Goal B — Optimizer visibility with the current ABI

| Slice | Implementation | Exit evidence |
|---|---|---|
| B1 | Expose existing small weak retain, release and lock operations to LLVM with native fallback. Preserve thread confinement, overflow checks and last-owner behavior. | Compare unchanged caller IR plus visible helpers, normal build and ThinLTO. Check live and expired locks, disposal and unwinding. |
| B2 | Pilot checked vector access and reserved append on the existing header. Reuse current element layouts and growth. Make the hot bodies available in C++ and LLVM. | Compare ordinary and runtime-visible controls. Inspect optimized bounds checks, loads, stores, indirect calls and SIMD. Verify self-append staging and invalidation. |
| B3 | Exercise nested vectors and two unrelated same-layout element types across translation units, plus over-aligned managed elements. | Count layouts, hook bodies, wrappers and helper declarations separately. Check copy failure rollback, move then destroy, erase, deep copy and cleanup after throw. Preserve [nested write order](../../vector_slice.md#nested-collection-writes). |

### Goal C — Representation experiments requiring a new review

1. **C1 — Inline authored results.** Start with the existing checked result protocol and a scalar success payload. Preserve error lifetime and all native entry/exit shapes. Verify allocation removal in actual emitted C++ and LLVM before extending by capability to managed payloads.
2. **C2 — Managed nullable storage.** Prove how a pinned view survives replacement across calls and failures. Evaluate a single canonical layout with stable backing on pin. Defer the layout change if identity or pinning cannot be preserved. Keep the same representation for all internal uses of the type.
3. **C3 — Unique ownership.** Evaluate pointer-only exact structs independently using escaping addresses, authored drops, construction failure, transfer and native interoperability. Review ABI implications first.
4. **C4 — Shared generic bodies.** Keep native templates private to their implementations. Prototype descriptor forwarding with two parameters and a nested managed element. Compare against production stored descriptors. Require a complete cleanup path before considering any header change. Defer a general monomorphization policy, new source features and hash implementation changes.

## Verification and decisions

- Keep permanent grouped tests in [compiler_capabilities](../../../compiler/tests/compiler_capabilities/). Reuse [incremental storage](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php), [generalized results](../../../compiler/tests/compiler_capabilities/generalized_results.phs), [nullable results](../../../compiler/tests/compiler_capabilities/nullable_results.phs) and [owner collection storage](../../../compiler/tests/compiler_capabilities/owner_collection_storage.phs). Include an affecting edit, deletion or invalid intermediate state and recovery in supported flavors. Compare fresh and incremental output and check generation release.
- Run focused checks locally. Use dev002 for both native backends, LLVM verification, the [154,872 write decisions and separate state checks](carrier_closeout.md), default CTest with 24 jobs and sustained timings. Re-establish the baseline failure list before attributing changes. Keep generated programs outside Git.
- Report handwritten compiler, generator, generated PHP and runtime totals separately. Record preparation visits, descriptor requests/builds, retained and peak PHP memory, emitted bytes, optimized IR, call sites, allocations and stripped text size. Compare equivalent visibility and packaging. Include vector sizes 64, 4,096 and 262,144, both successful and failing alternatives, escaping owners and managed elements. A microbenchmark improvement alone cannot justify an ABI migration.

**Review after B1** — [Ownership measurements](physical_descriptor_b1.md) separate existing handles from construction and destruction. Review the [B1.1 import and worker measurements](physical_descriptor_b11.md) before B2. The runtime descriptor ABI, generalized imports, published wrapper removal and layout replacement remain open.
