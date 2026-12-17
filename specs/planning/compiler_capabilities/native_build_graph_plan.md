# Native build graph · incremental audit and implementation plan

Doc Status: planning

2026-12-17 · Baseline `d7d8a4467` · [Worker comparison](llvm_build_workers.md) · [Import study](physical_descriptor_b11.md) · [Queue](physical_type_descriptors.md#goal-queue)

**Status update.** [Goal I results](incremental_llvm_emission.md) cover slices 1–3. [Goal II results](native_llvm_build.md) cover slices 4–5 with ordinary Clang. [Goal III results](threaded_llvm_executor.md) cover slices 6–7. [Goal IV](selective_llvm_imports.md) added opt-in helper dependencies. The audit below describes the pre-implementation baseline.

**Recommendation.** Keep one project coordinator and give it an LLVM output path alongside the existing C++ path. Establish correct LLVM builds through a reference Clang invocation first. Then run the same dirty object list through the native thread pool. Keep the existing C++ build and saved Ninja graph compatible. No production changes in this audit.

## What happens today

The two existing ways of building a project have different reuse boundaries.

* [Retained compilation](../../../compiler/compiler/incremental_project.php) keeps a current session, previous successful C++ output, destination plans and provider records. [Project_Compiler](../../../compiler/compiler/project.php) can reset frontend reuse when selection changes. [Watches](../../../compiler/compiler/dependencies.php) and [pending work](../../../compiler/04_analyze/prepare/structures.php) track affected bodies and source keys, including declaration-only changes. Entry and destination-plan changes augment the emission set. Changed hidden receiver contracts can already invalidate every source. Output publication acknowledges emission. The native build is a separate step.
* [One-shot build](../../../compiler/host/program.php) uses [project input snapshots](../../../compiler/01_prepare_inputs/changes.php), C++ manifest validation and reuse across invocations. On a source miss it can prepare the whole project. Fresh processes do not inherit the retained AST or watches. Either path can still reuse identical emitted bytes and native objects.
* [C++ project emission](../../../compiler/05_backend/emit_cpp/program.php) reuses previous source text and partitions. [Lowering_Publication](../../../compiler/05_backend/lowering/publication.php) publishes program contracts, then accepts a selected source set in finish(). Some work, including destructor handling, precedes that filter. Skipping publication entirely when nothing changed is valuable.
* [LLVM tooling](../../../compiler/tools/lowered_ir.php) prepares and lowers the full input, creates one emitter per source, merges runtime call requirements and writes files directly. The command is a reference for equivalence. It has no retained LLVM bundle or production native build graph. The [comparison harness](../../../experiments/llvm_helper_imports/batch_checks.py) rebuilt emitted files and hashed them in Python. Its one-object edit result proves neither selective LLVM emission nor integration with the PHP host.

## Nine agreed decisions

| Decision | Reuse | Missing work and boundary |
|---|---|---|
| 1. Compiler owns graph and generation | Module inventory, project snapshots, frontend sessions, dependency watches, destination plans, [generation cleanup](../../../compiler/compiler/generation_cleanup.php) | Separate emitted generation from successful native generation. A project has one backend per retained output context. Keep the current C++ default. |
| 2. Compiler owns LLVM object reuse | Source selection, stable source keys, per-unit LLVM output, existing qualification and stamp patterns | Persist LLVM unit identities, code generation configuration and validated object receipts. Missing or damaged outputs rebuild even with unchanged source. |
| 3. Ninja owns C++ dependencies | [Native_Build](../../../compiler/host/native_build.php) already writes compile, depfile, PCH, qualification and link rules | Factor an object-only target for LLVM companions and native sources. Keep normal C++ projects and the standalone saved graph unchanged. Never infer header dependencies again in PHP. |
| 4. One build-scoped LLVM process | [Batch prototype](../../../experiments/llvm_helper_imports/worker.cpp) already distributes jobs dynamically, with per-lane machines and per-unit contexts | Validate a versioned job manifest, target, flags and unique staged outputs. Return unit diagnostics, reject incomplete output, join on cancellation and skip empty batches. |
| 5. Reusable C++ library | The experiment shares its compile routine between process and thread modes | Extract a callable batch engine with explicit inputs and results. Keep argument parsing, transport and exit codes in a thin executable. No PHP extension or daemon. |
| 6. Compiler controls concurrency | [Toolchain configuration](../../../compiler/host/build_records.php) validates jobs and passes them to Ninja | Start with sequential native phases under one job limit. Bound LLVM lanes by dirty count, jobs and memory allowance. A later overlapping schedule must divide the same budget. |
| 7. Compiler owns link plan | Ordered module libraries, native inputs, existing driver flags, build lock and process reporting | Build a link identity from ordered active inputs, driver context and options. Let Ninja execute existing C++ links. Invoke the qualified driver once for a dirty LLVM link. Preserve libraries, order and duplicates. |
| 8. Independent units and safe publication | [Bundle](../../../compiler/05_backend/cpp_support/bundle.php) protects readers, stages files, reserves rollback copies, retires removed files and replaces its manifest last. [Publication](../../../compiler/05_backend/cpp_support/publication.php) preserves identical bytes | Share file and locking primitives. Keep C++ inventory and partition semantics local. Publish a successful LLVM executable generation only after all objects and the link succeed. Protect concurrent readers and test interruption during publication. |
| 9. Text IR first | [Scalar_Llvm](../../../compiler/05_backend/emit_llvm/unit.php) emits text and builds sorted native adapters | Record input kind, identity and path separately. Keep the existing text emitter and inspection tool. Defer bitcode transport and in-memory lowering. |

## Three correctness issues to resolve first

1. **A selected emitter cannot reconstruct all native bindings from changed files alone.** If A and B require the same adapter, removing A must retain B's contribution. Removing the last user must withdraw it and its object. Retain a deterministic, handle-free contribution per unit, merge across the current inventory, validate conflicting definitions and regenerate the companion only when needed. Preserve aggregate headers and shared definitions. Do not retain ASTs through adapter objects. Start with full emission as the oracle.
2. **Some LLVM inputs span source boundaries.** The current publication assigns file-once ordinals by traversal order. [Calls](../../../compiler/05_backend/lowering/calls.php) embed indices and [entry lowering](../../../compiler/05_backend/lowering/function.php) uses the total count. A change to the mapping can invalidate unchanged files. Compare stable target identities and assigned ordinals, never PHP object IDs across generations. Initially invalidate all potentially affected units on a mapping change. Exercise removal, insertion and reordering against fresh output. Apply the same scrutiny to entry selection, layouts, selectors, signatures and provider changes. This is an invalidation risk, not a reproduced production failure.
3. **Runtime support needs an authoritative inventory.** Existing [fixture lists](../../../compiler/tests/compiler_capabilities/run.py) choose support sources per test. They cannot define a production graph. The LLVM [entry adapter](../../../compiler/05_backend/emit_llvm/native/entry.cpp) fixes the entry target at 31. Qualify this explicitly. Start with a compatible support inventory checked against emitted requirements, including generated C++ bindings, entry, native sources and ordered archives. Prefer prebuilt compatible support where available. Do not assume a pure LLVM project can skip Ninja while it still has C++ inputs.

## Invalidation and publication contract proposed for review

Use three independent questions. Does a source need emission? Does an LLVM object need compilation? Does the program need linking? A source key is a candidate for emission, never proof that its object changed.

| Event | Emission | Native compilation | Link |
|---|---|---|---|
| Warm no-op, valid outputs | None | No LLVM worker. Ninja can check C++ dependencies if present | Skip |
| Reparsed body, identical IR and binding requirements | Affected source | Reuse objects | Skip |
| Body changes IR | Affected sources | Changed IR objects and any changed C++ inputs | If link identity changes |
| Signature, layout, entry or global slot mapping changes | Consumers selected by watches plus program-wide dependencies | Compare resulting identities | Re-evaluate |
| Source removed | Retire its contributions, re-emit affected consumers | Never schedule removed object | Drop removed input and relink |
| Missing object or program | Reuse valid emitted files | Rebuild missing object only | Restore missing program or relink when needed |
| C++ header change | None unless it also contributes to generated text | Ninja rebuilds consumers | Re-evaluate native inputs |
| Library contents or link-only option changes | None for a compatible target | Reuse compatible objects | Relink |
| LLVM codegen configuration or worker changes | Reuse IR if compatible | Invalidate affected LLVM objects | Relink |
| Target ABI changes | Recreate context and revalidate preparation and emission | Requalify all affected inputs | Relink |

Keep three records with different lifetimes. The emitted manifest owns membership, byte identities, companion contributions and dependency facts. Object receipts identify verified objects by input bytes, target, layout, CPU/features, code generation options, toolchain and worker identity, and any relevant path-sensitive settings. The successful native record owns the ordered link plan, artifact identities and executable location. Helper imports stay disabled. Reserve a place for future imported implementation dependencies only when they exist.

The [qualification cache](../../../compiler/host/qualification.php) currently considers compile and link options together. Reuse its validation approach but avoid treating every link-only change as a code generation change. Options affecting both stages must participate in both keys. Validate newly discovered dependencies and missing files. Do not rehash every source and archive unconditionally on a warm build without measuring the cost.

Hold the emitted bundle reader reservation before the native build-directory lock, matching the existing host. Workers write only assigned staging paths. Validate all results before publishing any successful native record. Prefer immutable object names or generation directories with an atomic commit marker. Do not copy the prototype's sequential final renames as a crash guarantee. On link failure keep the prior runnable generation, retain valid independent object receipts where safe and retry the pending link. On preparation or emission failure preserve pending work under the existing [failure rules](../../../compiler/docs/failure_cleanup.md). Retire native files only after readers finish. Do not extend AST history just to keep native builds alive.

## Recommended implementation order

| Slice | Work | Evidence required before advancing |
|---|---|---|
| 1 | Freeze current C++ and fresh LLVM reference behavior. Define the opt-in backend context, qualified target and supported input inventory. | Record cold, unchanged, edit and recovery outputs and timings. Unsupported options fail explicitly. Existing commands remain compatible. |
| 2 | Publish a complete LLVM bundle using existing lowering and text emission. Include all companion contributions, support requirements and membership. | Compare every unit and generated companion with fresh tool output. Test collisions, deletion, identical text and reader protection. |
| 3 | Connect retained selection to LLVM emission and one-shot snapshot reuse. Resolve cross-unit invalidation. | No-op lowers no units in a retained session. Compare fresh and retained outputs after body, contract, file-once, adapter, entry, deletion and recovery edits. |
| 4 | Add the LLVM object planner, qualification, staged outputs and receipts. Use ordinary Clang per dirty unit as the reference executor. | No object for identical IR changes. Restore missing or corrupt objects. Verify configuration and ABI invalidation. |
| 5 | Integrate Ninja's C++ object target, ordered link planning and recovery-safe executable publication. Keep the native phases sequential initially. | Run pure and mixed applications, link-only changes, external headers, archive replacement, failed links, interrupted publication and clean retry. Preserve standalone C++ graph behavior. |
| 6 | Extract the build-scoped threaded library and CLI, then execute the same planned jobs under the same budget. | Compare with slice 4 on the same manifest. Exercise bad requests, diagnostics, killed process, partial writes and deterministic retry. No automatic fallback on invalid IR. |
| 7 | Review incremental correctness and performance on dev002, including real applications, C++ regressions and worker memory. | Compare fresh and retained behavior, cold and warm builds, compiler phase counts, actual launches, object and link reuse, throughput, RSS/PSS and execution. Decide default policy separately. |

**Suggested goals.** I for slices 1–3, review the emitted inventory and invalidation. II for slices 4–5, review complete native builds with the reference executor. III for slices 6–7, review the threaded executor against the same graph. These are implementation checkpoints, not three competing build systems.

Reuse the [retained equivalence sequence](../../../compiler/tests/retention/equivalence.py), [native build tests](../../../compiler/tests/native_build.py), [qualification tests](../../../compiler/tests/native_toolchain_qualification.py), [Ninja publication tests](../../../compiler/tests/native_ninja_publication.py) and [manifest replacement tests](../../../compiler/tests/native_manifest_replacement.py). Add grouped LLVM-specific checks for the gaps above. Keep generated applications, IR, objects and timing traces in scratch. Run sustained measurements and the default suite on dev002.
