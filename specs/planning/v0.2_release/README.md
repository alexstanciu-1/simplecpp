# Simple C++ v0.2 release roadmap

Doc Status: planning

[Release checklist](checklist.md) · [Runtime roadmap](../unified_generics/runtime_roadmap.md) · [Specification map](../../spec_map.md) · [Integration and release procedure](../../git_workflow_release_procedure.md)

## What we want to ship

A developer can install Simple C++, build a multi-module application using strings, records, generic vectors and insertion-ordered hashes, and run a native executable. The ordinary build uses LLVM and the published standard library without experimental switches, manually assembled layout facts or private compiler dependencies in the application.

## Agreed preview decisions

These are release targets. The default preset publishes the authored SDK. Independent LLVM still requires explicit selection. The linked contracts own language behavior.

1. Ship a developer preview with an explicit compatibility matrix.
2. Target Linux x86-64 with qualified Clang/LLVM and libc++. Qualify WSL2 separately before claiming support.
3. Use PHP 8.5 for the compiler host.
4. Prioritize PHP syntax and document supported C++, JavaScript and Python subsets separately. Source flavor is independent of backend.
5. Make the authored string, vector and insertion-ordered hash the standard runtime surface.
6. Make independent LLVM the default application and library backend.
7. Use ordinary Clang by default. Keep the threaded executor optional and qualify LTO separately.
8. Keep C++ application emission for development and differential verification. Exclude it from the preview package and review deletion separately.
9. Retain justified C++ runtime implementations and native support.
10. Integrate native dependencies through published metadata and qualified precompiled artifacts. Review raw application-native sources and model exports separately.
11. Freeze feature expansion except where required by the agreed surface. Review any source permission or ABI change before implementation.
12. Investigate pathological scaling immediately. Schedule broad tuning after Alpha.
13. Preserve and integrate the reviewed pre-switch checkpoint through the [release procedure](../../git_workflow_release_procedure.md) before changing defaults. Keep the provider and backend switches separately reversible.

## Completed foundations

- [K-A](../boxed_values/ka_results.md), [K-B](../boxed_values/kb_results.md) and [K-C](../boxed_values/kc_results.md) qualified boxed storage, runtime kinds and shared lowering through the post-K revision `cbf347e51`. Boxed generic use remains limited to Element.
- [T](../type_family_completeness/results.md) and [T-C1/T-C2](../type_family_completeness/consolidation_results.md) qualified composed physical capabilities, storage limits and field lifetime. Retain the publication exclusions and record-walk cost under R03 and R07.
- [RT-C](rt_c_results.md) and [L1–L4](llvm_application_results.md) moved reusable services into the SDK and enabled installed IR-only compilation. [L5](llvm_l5_results.md) covered 170 projects, two publishers and [twelve offline profiles](llvm_module_profiles.md). These qualify the tested configurations only.

## Release baseline

[S1–S8 stabilization](stabilization_results.md) at `18f542af8` passed 986/986 default and 1,056/1,056 with all modules on dev002. All names in the [original failure inventory](baseline_failures.tsv) passed. Keep the [original baseline and R01/R02 audit](release_baseline.md) for comparison. Review frontend packaging, module exclusions and integration before switching defaults.

At `be4611ff3` on `codex/unified-generics`, [G4G integrated verification](../unified_generics/runtime_g4_lifetime_audit.md#integrated-replay) supersedes the earlier 127/148 checkpoint. All 148 projects matched across six configurations, including the 21 previously blocked lifetime cases. The new collection SDK is still opt-in. The [distribution boundary](../unified_generics/runtime_surface_g4.md#distribution-boundary-for-the-retained-frontend) and default-suite failures remain open.

## Sequence

| Work package | Acceptance evidence |
|---|---|
| Baseline · R01/R02/R04 | Clean default suite, integration history, starting support matrix, explicit C++ reference and joint migration audit |
| Runtime switch · R01 | Resolve private frontend dependencies, native bridges and the two mysqli packs. Qualify authored collections with C++ emission and test rollback. |
| LLVM switch · R02 | Hold the provider and executor fixed. Require flag-free LLVM selection, emitter exclusion, incremental recovery and rollback. |
| Installed workflow · R05/R08 | Discover the packaged tools and SDK and run the first project outside the checkout. |
| Application portfolio · R06 | Run unchanged source and independent oracles, beginning with queue-report, a multi-module library and hotel data processing. |
| Composition · R03 | Reconcile matrix expectations and application failures across published families and flavors. |
| Reliability · R04 | Resolve diagnostic, lifetime, concurrency, sanitizer and incremental failures for supported operations. |
| Alpha | Accept R01–R05, freeze architecture and defaults, and classify outstanding issues. |
| Performance · R07 | Review budgets and matched scalability, resource and execution measurements, including G4.H. |
| Distribution · R06/R08 | Qualify the portfolio, clean packages, upgrades, documentation and release CI. |
| Beta and candidates · R09 | Accept R06–R08, freeze the supported surface and qualify exact artifacts before approved publication. |

Keep triage, diagnostics, documentation and installation checks running throughout. Record each switch commit, rollback point and identical source fixtures in the [checklist](checklist.md). Evaluate the threaded executor and LTO independently after establishing the LLVM baseline.

## Scope and compatibility

Agree on the intended language surface before closing implementation gaps. Version the matrix by flavor, module profile and target. Record each operation's required capabilities and expected outcome. Review later changes to the intended scope explicitly. Freeze the qualified support matrix at Beta.

| Classification | Release expectation |
|---|---|
| Supported | Prepare, lower, emit and execute correctly for every published binding satisfying its requirements. |
| Restricted | Reject with the specified source diagnostic. |
| Unpublished | The selected distribution lacks a binding. Report the missing provider or profile. |
| Experimental | Available without a compatibility commitment. |
| Deferred | Outside v0.2. |

Preserve source compatibility within the published stable subset, with reviewed corrections documented in the release notes. Preview builds offer no general cross-release binary compatibility guarantee. Validate compiler, SDK and dependency compatibility against exact publication pins and identify what to rebuild on mismatch. Never silently change backend or runtime.

### R01 — Complete runtime migration

[Provider switch and verification](r01_results.md) records the development-only native frontend decision, the new default, reference rollback and module limitations.

1. Preserve the G4G evidence and reconcile the development line with `v0.2/develop-php`. Review divergent changes before integration. Keep a reproducible pre-switch reference.
2. Qualify the retained frontend against the same runtime as applications. Separate the PHP analysis service from the translated native development tool. If shipped, qualify the latter’s private adapter, binary64 support and OpenSSL through declared native dependencies and artifacts. Keep linker selection in the qualified build configuration. Keep ordinary installed SDK dependency validation intact.
3. Qualify supported optional modules, partial profiles, removal and recovery. Republish SDKs from clean inputs. Exercise source and installed clients, including clients without provider sources.
4. Track G4.H under R07, independently of the provider switch. Review hash performance using equivalent ordered semantics, including traversal, erase and reinsertion. Record regressions and decide whether any block release.
5. Switch authored vector and hash together as the standard collection provider. Check one canonical applied identity per binding across inference, calls, fields, nested carriers and native boundaries. Retire obsolete publication recipes only after establishing reachability and compatibility. Delivered collection generics must work without imported specialization lists.

### R02 — Make LLVM the production backend

Start with the [independent LLVM failure inventory](r01_independent_gaps.tsv) from the R01 differential corpus. Reproduce all 16 rejected projects before changing emission or the default. Review the 15 non-mysqli cases alongside the two native argument packs.


1. Inventory explicit and implicit backend selection across CLI, retained sessions, project bundles, examples, SDK publication, libraries, build scripts and tests. Cover [host options](../../../compiler/host/program.php), [incremental builds](../../../compiler/compiler/incremental_project.php) and the [native build guide](../../../compiler/docs/native_build.md). Resolve the C++-only `program` route and native model exports explicitly.
2. Compare the supported language and runtime surface across emitters. Close LLVM gaps using ordinary preparation and common lowering. Retain the installed structural JSON and dump paths and qualify native record layout requirements separately. Record any remaining generated native adapter units and why they are needed.
3. Verify clean, retained, no-change and incremental builds, including switching backends under one cache root with separate backend outputs, stale SDK pins, failed edits, recovery and executable publication. Keep the ordinary Clang executor as a reference. Decide threaded compilation and LTO independently.
4. Make LLVM the default for application and library builds. Assert backend identity in tests without passing a backend flag. Verify release builds with the C++ application emitter unavailable, without silent fallback. Preserve explicit reference runs through qualification.

Track the full application emitter separately from native bindings. The installed profile has passed the independence gate. Audit residual reference and checkout paths including the optional [runtime_bindings.cpp](../../../compiler/05_backend/emit_llvm/bundle.php#L98) and [library support selection](../../../compiler/host/library.php#L111). Classify each operation as a direct ABI call, reusable native support or application-specific adapter. Prove JSON decoding, structural dumps and managed record layouts work with the full C++ emitter unavailable. Keep required native support available for that test. Verify the cold build also avoids C++ qualification probes and generated adapters.

### R03 — Close generic and language composition gaps

Use the agreed support matrix and early application failures to bound this work. Refresh actual provider eligibility and generic temporary storage limits. Test large managed records, nullable payloads, repeated and reordered binders, field and method forwarding, constraints and independently compiled libraries. Count shared bodies, concrete fallbacks and physical adapters separately. Require a reason for each retained fallback.

Extend the existing declarative matrices across operators, conversions, calls, storage, aliases, lifetime, control flow, suspension, declarations and binding. Exercise nested vectors and maps in both directions. Check each published case from parsing and symbol collection through preparation, lowering and execution. Distinguish intentional diagnostics, unpublished combinations and implementation failures. Keep generated programs outside Git.

### R04 — Establish release reliability

Classify every default failure by reproducer, baseline, environment, owner and disposition. Review frozen expectations against the owning contracts before changing them. Qualify diagnostics, construction rollback, relocation, exceptional exits, final release, concurrency and thread confinement. Verify clean and incremental equivalence after edits, removals, invalid inputs and recovery. Check deterministic SDK publication and rejection of incompatible artifacts.

For every unexpected failure, add a regression test with a fix, agree on a restriction with a preparation diagnostic, or document a reviewed deferral outside the supported surface. Internal compiler errors always count as defects. Diagnose known source violations during preparation. Report the location, attempted operation and unmet generic requirement where applicable. Name incompatible libraries and give recovery instructions. Track unexplained lowering and LLVM verifier errors as blockers.

### R05 — Make the normal developer workflow usable

Audit existing launchers before adding commands. Immediately after the switches, qualify version discovery, check, build and run outside the checkout. Discover the SDK, compiler tools, layout facts, include paths and output locations automatically. Keep backend flags and manual pins out of the ordinary workflow. Complete the remaining work before Alpha. Provide a runnable starter, a test workflow, debug and release profiles, incremental rebuilds, source locations and actionable diagnostics. Evaluate stdin execution separately. Proposed command names such as `scpp build` require CLI review. Test from outside the repository.

### R06 — Qualify representative applications

Start a permanent source compatibility corpus during R01–R02. Preserve unchanged valid applications, expected diagnostics and library consumers with independent oracles. Run them at both switches and during R03. Qualify the complete installed portfolio here. Start with the [queue report](../../../examples/queue-report/check.py), a multi-module library and a realistic data transformation such as grouping hotel offers by supplier and destination, filtering prices and serializing JSON. Include a service, database, worker and large incremental project where supported. Separate offline and service-backed checks. Use a compiler subset as a future bootstrap probe.

### R07 — Measure performance and scalability

Use matched builds on dev002. Separate SDK publication, cold startup, warm qualification, preparation, emission, native compilation and linking. Compare clean, unchanged, single-function and archive-only edits. Measure peak and retained memory, worker scaling, generic depth, implementation counts, IR, binary size, runtime, allocations and peak storage. Publish workloads, toolchain, repeated samples and accepted regressions. The existing sub-200 ms small LLVM build question is an investigation target.

Start small scaling checks during migration. Investigate accidental quadratic collection operations, uncontrolled growth with generic nesting, unbounded retained memory, repeated rebuilding of unchanged dependencies and severe allocation amplification as soon as they appear. Establish budgets from matched baselines and record release decisions separately from tuning.

### R08 — Package and document the release

Define separate compiler-host, SDK and application dependencies. Qualify a clean installation, source archive without the historical tree, compiler launcher, SDK, native support, examples and checksums. Document target versions, installation, upgrades, supported flavors and modules, known limitations and diagnostics. Review licensing and third-party notices before distribution. Expand [CI](../../../.github/workflows/ci.yml) and the [source archive workflow](../../../.github/workflows/active-source.yml) with release-candidate checks.

### R09 — Qualify and publish

Freeze the supported scope, reconcile integration lines, create a reviewed release branch and rehearse candidate installation and rollback. Close release blockers, finalize [CHANGELOG.md](../../../CHANGELOG.md), and publish the reviewed notes and verified artifacts from the approved tag on main. The proposed tag is `v0.2.0`. Follow the repository release procedure for actual publication.

## Scope held for later

Keep self-hosting for [v0.3](../v03_bootstrap_implementation_plan.md). Defer automatic constraint inference, general monomorphization, automatic borrowing, a general optimization scanner, arbitrary immovable source values and full uint64 arithmetic until independently approved. Broad platform expansion, full flavor parity, a UI framework, a full IDE, a tracing GC and a custom machine-code backend are outside this release. Importing C++ templates and rewriting every native helper are unnecessary for the distribution.

## Planning granularity

The eleven work packages express dependencies and review points. Split a package when qualification exposes independent work. The original 19–34 goal estimate predates K, T and LLVM independence and is retired.
