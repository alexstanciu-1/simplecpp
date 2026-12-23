# Simple C++ v0.2 release roadmap

Doc Status: planning

[Release checklist](checklist.md) · [Runtime roadmap](../unified_generics/runtime_roadmap.md) · [Specification map](../../spec_map.md) · [Integration and release procedure](../../git_workflow_release_procedure.md)

## What we want to ship

A developer can install Simple C++, build a multi-module application using strings, records, generic vectors and insertion-ordered hashes, and run a native executable. The ordinary build uses LLVM and the published standard library without experimental switches, manually assembled layout facts or private compiler dependencies in the application.

Target a developer preview with an explicit support matrix. Start with Linux x86-64, a qualified Clang/LLVM and libc++ toolchain, and the PHP 8.5 compiler host. Verify WSL2 separately before claiming support. Publish the supported subsets of PHP, C++, JavaScript and Python syntax. Source flavor and emission backend are independent choices.

**LLVM is a v0.2 production objective.** Keep C++ application emission available for differential testing during migration. The release must work without the full C++ application emitter. Native C++ runtime code, Clang, ABI helpers and C++ interoperability remain supported. Freeze the reference emitter after LLVM qualification and review deletion separately. Prioritize [eliminating C++ compilation from LLVM application and library builds](llvm_application_build.md) before the default switches. Keep runtime publication separate.

The roadmap records intended outcomes. The linked contracts own language behavior. Review changes to source permissions, public ABI and supported distribution before adopting them.

## Work before the release switches

Review each phase before starting the next. The original T probes were taken during K-A.

1. [K-A](../boxed_values/goal_ka.md) — Qualify boxed physical descriptors and generic composition.
2. [K-B](../boxed_values/goal_kb.md) — Align runtime kinds, conversions and semantic rules.
3. [K-C](../boxed_values/goal_kc.md) — Consolidate boxed lowering and generated implementations. Pin the reviewed revision.
4. [T](../type_family_completeness/goal_t.md) — Refresh the [type-family audit](../type_family_completeness/README.md) against that revision. Complete T1–T8 and review installed SDK composition and any physical gaps.
5. [LLVM independence](llvm_application_build.md) — Refresh the inventory and enforcement after T. Remove application-generated C++ and C++ frontend work from supported LLVM builds. Retain prebuilt native runtime support.
6. Release roadmap — Refresh R01–R09, the checklist, support scope and qualification evidence. Keep provider and backend switches independently reversible.

## Starting point after G4G

At `be4611ff3` on `codex/unified-generics`, [G4G integrated verification](../unified_generics/runtime_g4_lifetime_audit.md#integrated-replay) supersedes the earlier 127/148 checkpoint. All 148 projects matched across six configurations, including the 21 previously blocked lifetime cases. The new collection SDK is still opt-in. The [distribution boundary](../unified_generics/runtime_surface_g4.md#distribution-boundary-for-the-retained-frontend) and default-suite failures remain open.

**Release baseline review** — refresh the integration history, inventory the 27 outstanding tests, and audit the SDK and LLVM switches together. Reuse earlier evidence only where the candidate and inputs still match.

## Sequence

| Checkpoint | Acceptance evidence |
|---|---|
| Baseline | Refresh refs, classify inherited failures and agree on the intended v0.2 support matrix. Start packaging probes and a permanent application corpus. |
| R01 and R02 audits | Audit both in parallel. Capture the current runtime with explicit C++ emission and ordinary Clang as the reference. |
| R01 switch | Qualify the published runtime with C++ emission and ordinary Clang. Preserve an independently reversible provider change. |
| R02 switch | Keep the runtime and executor fixed. Qualify LLVM as the default, then run without the C++ application emitter. |
| Early R05 and R06 | Build and run the first real applications outside the checkout using the minimal CLI. Feed failures into R03. |
| R03–R05 closure | Verify composition, freeze the architecture and complete reliability and workflow checks for Alpha. |
| R06–R08 closure | Qualify the installed portfolio, performance, packages and documentation for Beta. |
| R09 | Qualify exact release candidates and publish v0.2.0 after approval. |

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

1. Preserve the G4G evidence and reconcile the development line with `v0.2/develop-php`. Review divergent changes before integration. Keep a reproducible pre-switch reference.
2. Qualify the retained frontend against the same runtime as applications. Describe its private adapter, binary64 support and OpenSSL through declared native dependencies and artifacts. Keep linker selection in the qualified build configuration. Keep ordinary installed SDK dependency validation intact.
3. Qualify supported optional modules, partial profiles, removal and recovery. Republish SDKs from clean inputs. Exercise source and installed clients, including clients without provider sources.
4. Track G4.H under R07, independently of the provider switch. Review hash performance using equivalent ordered semantics, including traversal, erase and reinsertion. Record regressions and decide whether any block release.
5. Switch authored vector and hash together as the standard collection provider. Check one canonical applied identity per binding across inference, calls, fields, nested carriers and native boundaries. Retire obsolete publication recipes only after establishing reachability and compatibility. Delivered collection generics must work without imported specialization lists.

### R02 — Make LLVM the production backend

1. Inventory explicit and implicit backend selection across CLI, retained sessions, project bundles, examples, SDK publication, libraries, build scripts and tests. Cover [host options](../../../compiler/host/program.php), [incremental builds](../../../compiler/compiler/incremental_project.php) and the [native build guide](../../../compiler/docs/native_build.md). Resolve the C++-only `program` route and native model exports explicitly.
2. Compare the supported language and runtime surface across emitters. Close LLVM gaps using ordinary preparation and common lowering. Separate JSON, dump and native record layout helpers from full C++ application emission. Record any remaining generated native adapter units and why they are needed.
3. Verify clean, retained, no-change and incremental builds, including switching backends in an existing cache, stale SDK pins, failed edits, recovery and executable publication. Keep the ordinary Clang executor as a reference. Decide threaded compilation and LTO independently.
4. Make LLVM the default for application and library builds. Assert backend identity in tests without passing a backend flag. Verify release builds with the C++ application emitter unavailable, without silent fallback. Preserve explicit reference runs through qualification.

Track the full application emitter separately from native bindings. Inventory the optional [runtime_bindings.cpp](../../../compiler/05_backend/emit_llvm/bundle.php#L98) and the [library integer error helper](../../../compiler/host/library.php#L111). Classify each operation as a direct ABI call, reusable native support or application-specific adapter. Prove JSON decoding, structural dumps and managed record layouts work with the full C++ emitter unavailable. Keep required native support available for that test. Verify the cold build also avoids C++ qualification probes and generated adapters.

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

## Planning estimate

The initial estimate is 19–34 substantial goals across R01–R09, with overlap possible. Re-estimate after the first integration and LLVM audits. This is a scope estimate, not a calendar commitment. Prioritize a demonstrated release gap, architectural obstacle or qualification requirement over adding new language features.
