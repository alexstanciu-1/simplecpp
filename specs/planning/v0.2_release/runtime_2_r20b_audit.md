# R2-0B — LLVM emitter mining inventory

Doc Status: planning

Snapshot of `codex/runtime-migration` at `1bac3fe76` with RT-R3.2 changes. See the [instruction inventory](runtime_2_r20b_inventory.csv), [R2-0 link experiments](runtime_2_r20_audit.md) and [runtime_2 direction](../../../runtime_2/README.md). Static audit only. No new runtime or emitter implementation.

## Decision for discussion

Start a small, independent LLVM unit and function renderer for runtime_2. Give it ordinary lowered units and use the existing incremental and native build machinery. Keep the existing emitter available as a reference. Share clean components, extract tested algorithms and allow explicit unsupported diagnostics. Do not select an emitter per instruction or fall back on a failed render. Avoid maintaining two evolving implementations of language semantics.

A new renderer is justified by the concentration of policy in function and unit assembly and by the absence of a compatibility requirement. A complete backend rewrite is unjustified. For a minimal scalar executable alone the existing emitter is cheaper. For a clean LLVM-only runtime, the proposed split avoids untangling all legacy service families before the first delivery. Full parity costs are unknown. Reassess after scalar and managed-lifetime milestones.

## Reading the inventory

Columns identify the lowering declaration or producer, the route to emission, source references and proposed treatment. Paths are relative to [lowering](../../../compiler/05_backend/lowering/) and [emit_llvm](../../../compiler/05_backend/emit_llvm/), respectively. Explicit lowering/ references in the emission column denote decisions resolved upstream. Line numbers belong to this snapshot. Named references can include optimizations and bookkeeping as well as dispatch.

- **Mine** the direct instruction pattern, preserving all required preconditions. No claim that its enclosing PHP class is reusable unchanged.
- **Adapt** the operation or plan, changing its service, representation or effects boundary.
- **Replace** a mechanism with a target primitive, descriptor operation or authored export.
- **Leave** the legacy implementation in the reference backend. Preserve the language feature via ordinary calls or physical capabilities as it enters scope.
- **Defer** a whole feature until its contracts are available. Provide an explicit diagnostic before publication.

| Population | Mine | Adapt | Replace | Leave | Defer | Total |
|---|---:|---:|---:|---:|---:|---:|
| Scalar opcodes | 13 | 31 | 9 | 39 | 54 | 146 |
| Classes implementing lowered_operation | 1 | 46 | 1 | 5 | 16 | 69 |
| Additional step dispatch types | 8 | 5 | 0 | 0 | 21 | 34 |
| Return kinds | 5 | 8 | 0 | 0 | 0 | 13 |

These populations overlap conceptually. For example scalar_instruction carries a scalar_opcode and lowered_exit carries a scalar_return. The 519 CSV rows include all 401 cases of the 23 enums declared in lowering, 103 step types, seven additional generator word implementations, the immediate generator integer, one scope-publication marker and six named bit operations. They are not 519 independent instructions. The enum total includes storage descriptions and cleanup selectors.

Method and checks:

1. Enumerate top-level lowering PHP declarations and enum cases. Compare all direct lowered_operation implementations with distinct LLVM `$step instanceof` tests in function, control, structured and generator rendering. All 69 appear. All 70 distinct types in literal `instructions[] = new Type` writes are also covered. The inline list annotation in [scalar_ir.php](../../../compiler/05_backend/lowering/scalar_ir.php) names only 17 types. Use the actual declarations and dispatch as the baseline.
2. Trace the 99 scalar opcodes named explicitly and the other 47 through [error and result families](../../../compiler/05_backend/emit_llvm/function.php#L1372), [boxes](../../../compiler/05_backend/emit_llvm/boxed.php#L16) and [hashes](../../../compiler/05_backend/emit_llvm/hashes.php#L73). Trace cleanup-only and generator routes separately. Check unique category/name keys, reference line ranges and membership against the source sets.
3. A route is not proof of working source coverage. The LLVM [generator gate](../../../compiler/05_backend/emit_llvm/generators.php#L252) rejects record collections and record traversal before generator_record_word can be used. The [scope publication marker](../../../compiler/05_backend/lowering/cleanup.php#L463) is consumed before emission. Generic, native and metadata-bound operation names are open sets. The census covers their carrier instructions, not every signature, layout, string key or feature combination.

## All 27 emitter files

Physical PHP lines including comments and whitespace. Groups partition 7,352 lines. In addition [native/](../../../compiler/05_backend/emit_llvm/native/) contains 40 files with 1,760 lines including fragments and its 14-source list. None of those support implementations is approved for runtime_2 by this audit.

| Files under emit_llvm/ | Lines | Reuse decision |
|---|---:|---|
| program, bundle, structured | 377 | Share retained source and manifest mechanics. Extract the existing structured expansion and its one-evaluation loop bounds. Exclude native adapter contributions from the new output. |
| control, cleanup | 468 | Preserve block naming, reachability, predecessor intersections, stack marks, action ordering and equivalent-pad sharing. Separate actual drop calls, personality and pending transport. |
| function, unit, sequences | 3,811 | Start new unit and function assembly. Mine operation groups below. Never copy implicit declarations or old container dispatch wholesale. |
| native_abi, generics, owners, fields, packs, enum_cases | 796 | Keep argument timing, integer width, ownership evidence, field activation, bounded byte access and enum tables. Adapt descriptor slots and calls. |
| box_export, result_dump, native_record_layout, record_tables, stored_value, fixed, hashes | 567 | Leave C++ body generators, fixed recipe catalogs and concrete hash routing. Recover useful behavior such as record destructor order and key identity from tests. |
| boxed, structural_reader, structural_writer, generators, tasks, parallel | 1,333 | Defer. Preserve traversal order, suspension state, abandonment and thread effects when those contracts are brought across. |

### Specific extraction points

| Existing implementation | Preserve | Avoid copying |
|---|---|---|
| [Structured expansion](../../../compiler/05_backend/emit_llvm/structured.php#L10) and [control](../../../compiler/05_backend/emit_llvm/control.php#L186) | Labels, jumps, short circuit, ordered floating predicates, terminators, scope exits | Dependencies on a concrete Scalar_Llvm object where a pure operation suffices |
| [Scalar rendering](../../../compiler/05_backend/emit_llvm/function.php#L1703) and [conversions](../../../compiler/05_backend/emit_llvm/function.php#L30) | Wrapping versus nsw, signedness, exclusive float bounds, NaN handling, checked shifts and minimum/-1 quotient | Hardwired C++ failure helpers. Preserve checked edges and the existing arithmetic contract. |
| [Functions and calls](../../../compiler/05_backend/emit_llvm/function.php#L1644) | Symbol identity, evaluation order, result slots, descriptor forwarding, borrowed addresses | Old vector output adapters, native task promises and physical type names as policy |
| [Dense storage](../../../compiler/05_backend/emit_llvm/sequences.php#L115), [sparse reads](../../../compiler/05_backend/emit_llvm/function.php#L82), [bits](../../../compiler/05_backend/emit_llvm/function.php#L489) | Tag checks, bounds before projection, publication order, group masks, cttz with defined zero | Duplicated offsets, runtime-specific container methods and native table providers |
| [Cleanup](../../../compiler/05_backend/emit_llvm/cleanup.php#L93) and [fields](../../../compiler/05_backend/emit_llvm/fields.php#L85) | Safe call versus invoke decision, rollback before publication, partial initialization, field guards, final release | Native helper names, C++ field adapters, C++ personality as an implicit requirement |
| [Generic operations](../../../compiler/05_backend/emit_llvm/generics.php#L74) and [owners](../../../compiler/05_backend/emit_llvm/owners.php#L14) | Width-aware loads, active descriptor argument, exact versus erased evidence, direct versus address uses | Hardwired descriptor field numbers and C++ helper imports |
| [External calls](../../../compiler/05_backend/emit_llvm/native_abi.php#L98) | Exact-width argument mapping, synchronous span projection after argument effects, checked written count | The old string accessor symbols and ownership of library algorithms |
| [Unit](../../../compiler/05_backend/emit_llvm/unit.php#L139) | Declaration deduplication and role registration at actual use | Unconditional compact buffer declarations and [native adapter assembly](../../../compiler/05_backend/emit_llvm/unit.php#L757) |

### Work common to either path

The scan found 63 literal `new cpp_inline_adapter` sites across 14 lowering files, 64 `new lowered_runtime_call` sites across 16, 85 `->cpp_headers(` references and 25 `->cpp_type(` references. Their union spans 21 files. Counts indicate review sites, not emitted adapters, defects or proposed deletions. Boxed lowering accounts for 25 adapter sites and collections for nine. Leave these outside the scalar milestone.

A concrete example is [numeric lowering](../../../compiler/05_backend/lowering/numeric.php#L370). Integer division already has an independent quotient operation. Some floating arithmetic constructs a C++ expression even when the [independent emitter](../../../compiler/05_backend/emit_llvm/function.php#L933) ultimately renders fadd, fsub or fmul. Pass the prepared calculation and representation through common IR and let the reference provider render its recipe where still needed. Do not parse generated C++ or reconstruct a type pair in the new renderer.

[Cleanup](../../../compiler/05_backend/lowering/cleanup.php#L91) has 128 builtin_drop tags, including 51 hash, 37 result and 15 vector prefixes. Keep the cleanup planner. Derive lifetime operations from available physical evidence, retaining distinctions such as unpublished release versus authored destruction. The existence of a tag does not imply a separate implementation is required.

[Element lowering](../../../compiler/05_backend/lowering/element_collections.php#L198) and [sparse storage](../../../compiler/05_backend/lowering/sparse.php#L7) carry multiple operations in a single step. Cover checked ranges, fresh construction, repeat rollback, reset versus clear, slot projection, sparse retirement and replacement independently. The 39 scalar collection opcodes to leave do not include permission to remove physical buffer functionality.

## Incremental and library boundary

- Keep [session invalidation](../../../compiler/compiler/project.php#L40), [changed unit selection](../../../compiler/05_backend/emit_llvm/program.php#L84), lowering publication, requirement validation, bundle reservation and atomic publication. Target, renderer revision, ABI, service identities and imported bodies must participate in reuse decisions. Never reuse an old reference artifact because its filename matches.
- Supply the same renderer to [project builds](../../../compiler/compiler/incremental_project.php#L115) and [library builds](../../../compiler/host/library.php#L132). The library path directly constructs Scalar_Llvm today. Avoid an app-only prototype which cannot compile its own library.
- Retain [IR-only artifact enforcement](../../../compiler/05_backend/emit_llvm/bundle.php#L161), LLVM object graph, cache, failure recovery and executable publication. Change the [fixed archive list](../../../compiler/host/llvm_build.php#L57) and old target qualification from R2-0. Audit optimized object imports and final link dependencies as well as source artifacts.
- Use one target selection before publication. Keep the reference build selectable independently. No per-operation retry, second semantic walk or new parallel lowering pipeline. Diagnose an unavailable service with source, operation and missing capability.

## Effort comparison and decision gates

| Milestone | In place | Fresh rendering with shared infrastructure |
|---|---|---|
| First scalar program | Cheapest. Existing objects nearly suffice. | Re-establish unit, function, entry and scalar dispatch. |
| Independent bootstrap | Must replace old catalog, layout facts, startup and link assumptions. | Same work. |
| No legacy C++ generator reachable | Separate mixed traits, recipe synthesis and meaningful declarations in a running backend. | Admit only required operations from the outset. Common lowering still needs targeted changes. |
| First managed record | Existing effects are valuable but existing helpers import C++ symbols. | Reuse planner and control algorithms. Requalify layout, failure and cleanup explicitly. |
| Full parity | Existing long-tail support is an advantage. | Expensive if all generators, tasks, services and layouts are immediately required. Avoid duplication of maintained infrastructure. |
| Retirement | Remove old decisions individually from mixed files. | Retire the reference renderer only after shared services, tests and tool users have been accounted for. |

No elapsed-time advantage is established by line counts. Follow the [R2-0 gates](runtime_2_r20_audit.md#proposed-r2-1-gates) with two additional checks. First, the same emitter must compile a source library and an application with a cross-unit call, no-op rebuild, helper edit, target change, failure and recovery. Second, before broadening to containers, require an early lifetime test covering two partially initialized fields, early return, failed acquisition and exact release counts. Settle the failure ABI before that test. If the pilot needs a second planner, separate project graph or duplicate semantic path, stop and reconsider the boundary.
