# Simple C++ v0.2 release roadmap

Doc Status: planning

[Release checklist](checklist.md) · [Runtime roadmap](../unified_generics/runtime_roadmap.md) · [Specification map](../../spec_map.md) · [Integration and release procedure](../../git_workflow_release_procedure.md)

## What we want to ship

A developer can install Simple C++, build a multi-module application using strings, records, generic vectors and insertion-ordered hashes, and run a native executable. The ordinary build uses LLVM and the published standard library without experimental switches, manually assembled layout facts or private compiler dependencies in the application.

## Agreed preview decisions

These are release targets. The default preset publishes the authored SDK. The R02 candidate selects independent LLVM for standard application and library builds. The linked contracts own language behavior.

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

See the [application hotfix inventory](../v03_application_language_review.md#v02-hotfix-inventory)
for the scope of PRs #249 and #250 and the remaining cooperative async limitations.

## Beta priorities

1. **Multi-platform support.** Qualify the [Beta platform baselines](#beta-platform-baselines).
   Start with the installed Linux SDK on WSL2. Target Linux Wide functionality
   on native Windows and macOS. Track [embedded SDKs](mobile_sdk_targets.md)
   separately from desktop packages.
2. **Applications (R06).** Qualify a representative portfolio against the
   installed packages, with independent output checks and separate service
   prerequisites.
3. **Performance (R07).** Establish budgets from matched Alpha measurements on
   dev002, including incremental builds and scalability.
4. **[Distribution (R08)](checklist.md#beta-platform-release-gates).** Qualify clean installation and upgrades on each
   approved platform, then review dependency manifests, notices, checksums and
   release automation.
5. **Compiler diagnostics.** Keep cooperative async support limited in v0.2.
   Document [known SDK limitations](../../../runtime_2/README.md#cooperative-async-limitations)
   and improve diagnostics without adding support for new operations.
   The [seven-case replay](../v02_diagnostics_hotfix_handoff.md#focused-replay)
   covers the installed cooperative SDK.

## Beta platform baselines

Track [MP-01 through MP-08](multiplatform/roadmap.md) and the [qualification matrix](multiplatform/support_matrix.tsv).

These are deployment targets. The published Alpha baseline remains Linux
x86-64. Qualify compiler hosts, target packages and execution separately
before claiming support.

| Environment | Minimum OS | CPU baseline |
| --- | --- | --- |
| Linux | Ubuntu 24.04 LTS reference | x86-64-v2 or ARMv8-A (64-bit) |
| WSL2 | Ubuntu 24.04 LTS guest on Windows 11 25H2 reference host | x86-64-v2 exposed to the guest |
| Native Windows | Windows 11 | x86-64-v2 |
| Native Windows (experimental) | Windows 10 22H2 (build 19045) | x86-64-v2 |
| macOS | macOS 15 Sequoia | Apple Silicon, M1 or newer |
| iPhone and iPhone Simulator | iOS 18 | ARM64 |
| Android device | Android 13 (API 33) | arm64-v8a |
| Android emulator | Android 13 (API 33) | Android x86_64 ABI |

Qualify the native Windows provider on Windows 11. Windows 10 22H2 is
experimental for v0.2. Keep the same provider and the older SDK compatibility
checks. Execution on build 19045 is optional and its absence does not block
v0.2. Record any results separately from Windows 11. Keep WSL2
qualification separate. Retain the Android API 35 smoke test and verify the
minimum independently. Simulator and emulator results cover only those environments.

Use static platform providers and let Runtime 2 discover capability availability
at run time. Default application code and required runtime libraries must run
on the target baseline regardless of the build machine's CPU.

Runtime 2 names logical native services. Validated SDK target metadata binds
each service to a qualified symbol and physical signature. Emit a direct call
when the binding is fixed. Keep platform selection and OS-specific behavior
in the SDK and Runtime 2. Prefer shared Simple C++ for adaptation and use a
small native adapter where the platform boundary requires one. A fixed call
target does not guarantee that a capability is currently available.

Only SDK-authorized modules may use metadata-defined native types. Use
ordinary Simple C++ declaration, field, call and move syntax. Validate handle
ownership, record layouts and scoped byte projections under the existing
[private native ABI contract](../../native_abi.md). Application imports do
not grant native access.

Represent native failures internally with an allocation-free record carrying
a portable status, native domain and original code. Capture native errors
before cleanup can change them. Expose these details through public
`SystemException` derived from `Exception` where a system failure already
uses an exception channel. Preserve existing result layouts, sentinels and
ordinary outcomes, including successful false on try-lock contention.
Providers translate native errors in the context of the operation.

Keep the [filesystem contract](../../filesystem_module.md) and extend it
to desktop targets. Use ordinary strings with UTF-8 for portable paths.
Preserve non-UTF-8 POSIX names byte for byte. Windows accepts both separators
for ordinary paths, converts to UTF-16 in its provider and rejects invalid
UTF-8 through the operation's failure channel. Return ordinary paths with
forward slashes. Preserve root and namespace meaning, including UNC paths.
On POSIX a backslash remains a filename byte. Respect filesystem case rules
and preserve spelling without implicit Unicode normalization.

Share lexical path logic in Simple C++ and keep it separate from physical
resolution. Preserve exact file bytes, whole Unix seconds for public timestamps
and ascending byte order for scans. Qualify staging, locks, pins and checked
snapshots on each desktop target, including alias behavior and failure cleanup.

Keep CPU specialization optional. If measurements justify it, group the few
CPU-sensitive routines in separately compiled libraries behind the same calls.
Runtime 2 could select or load a compatible implementation while retaining a
baseline fallback. Defer loader design, CPU dispatch and multi-executable
packaging. No public CPU API is needed for this milestone.

### SDK distribution objective

Ship a self-contained development SDK for each desktop host with its native
target included. The ordinary developer workflow should run through `scpp`
without a separate system PHP installation. Built applications must run
independently of the compiler and its PHP runtime.

| Host or target | Packaging objective |
| --- | --- |
| Windows | Bundle PHP and LLVM tools. Minimize and document external Windows SDK requirements. |
| Linux | Bundle PHP and LLVM tools where practical. List required system libraries. |
| macOS | Bundle PHP and use qualified Apple development tools. |
| Mobile targets | Use the host's Android NDK or Apple SDK. |

Verify each bundle on a clean host and record external prerequisites,
redistribution permissions, notices and checksums. Qualify cross-compilation
for each supported host and target pair separately.

## Completed foundations

- [K-A](../boxed_values/ka_results.md), [K-B](../boxed_values/kb_results.md) and [K-C](../boxed_values/kc_results.md) qualified boxed storage, runtime kinds and shared lowering through the post-K revision `cbf347e51`. Boxed generic use remains limited to Element.
- [T](../type_family_completeness/results.md) and [T-C1/T-C2](../type_family_completeness/consolidation_results.md) qualified composed physical capabilities, storage limits and field lifetime. Retain the publication exclusions and record-walk cost under R03 and R07.
- [RT-C](rt_c_results.md) and [L1–L4](llvm_application_results.md) moved reusable services into the SDK and enabled installed IR-only compilation. [L5](llvm_l5_results.md) covered 170 projects, two publishers and [twelve offline profiles](llvm_module_profiles.md). These qualify the tested configurations only.

## Release baseline

[S1–S8 stabilization](stabilization_results.md) at `18f542af8` passed 986/986 default and 1,056/1,056 with all modules on dev002. All names in the [original failure inventory](baseline_failures.tsv) passed. Keep the [original baseline and R01/R02 audit](release_baseline.md) for comparison. See the subsequent [R01](r01_results.md) and [R02](r02_results.md) migration evidence.

At `be4611ff3` on `codex/unified-generics`, [G4G integrated verification](../unified_generics/runtime_g4_lifetime_audit.md#integrated-replay) supersedes the earlier 127/148 checkpoint. All 148 projects matched across six configurations, including the 21 previously blocked lifetime cases. At that checkpoint the collection SDK was opt-in. The [distribution boundary](../unified_generics/runtime_surface_g4.md#distribution-boundary-for-the-retained-frontend) and default-suite failures were addressed by R01 and stabilization.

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
| Runtime publication · RT1 | Review the [integrated results](rt1_results.md), including the linked size increase and remaining native services, before the freeze. |
| Alpha | Accept R01–R05 and the RT1 proof, freeze architecture and defaults, and classify outstanding issues. |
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

[R02 verification](r02_results.md) records the [16 original rejections](r01_independent_gaps.tsv), both migration checkpoints and the installed consumer tests. Standard `project` and `build` commands select independent LLVM, including source library dependencies. Keep the authored SDK fixed when using `--ir-cpp` to compare backends.

Repeat emitter exclusion and the process trace on the relocated R04 consumer. R05 owns clean discovery and R08 qualifies the distribution. Keep native support and application emission separate. The checkout still has development workflows that generate C++ and the producer builds native support before distribution. The release packaging gate must exclude those application workflows and qualify discovery on a clean host.

### R03 — Close generic and language composition gaps

Use the [v0.2 support matrix](support_v02.tsv) and early application failures to bound this work. The [R03 replay](r03_results.md) separates language coverage from implementation sharing. [R03B](r03b_results.md) isolated two remaining local algorithms. [R03C](r03c_results.md) shares both in the installed matrix. Preserve the oversized storage fallback and count owner initialization hooks separately. Refresh actual provider eligibility and generic temporary storage limits. Test large managed records, nullable payloads, repeated and reordered binders, field and method forwarding, constraints and independently compiled libraries. Count shared bodies, concrete fallbacks and physical adapters separately. Require a reason for each retained fallback.

Extend the existing declarative matrices across operators, conversions, calls, storage, aliases, lifetime, control flow, suspension, declarations and binding. Exercise nested vectors and maps in both directions. Check each published case from parsing and symbol collection through preparation, lowering and execution. Distinguish intentional diagnostics, unpublished combinations and implementation failures. Keep generated programs outside Git.

### R04 — Establish release reliability

[R04 qualification](r04_results.md) adopted the grouped ordered hash from `dd84a3314` in the standard SDK. Preserve the collision, order, rollback and old/new SDK replay as release checks. Keep the four-buffer ABI and exclude experimental calling conventions. R07 will measure speed and deletion costs.

Classify every default failure by reproducer, baseline, environment, owner and disposition. Review frozen expectations against the owning contracts before changing them. Qualify diagnostics, construction rollback, relocation, exceptional exits, final release, concurrency and thread confinement. Verify clean and incremental equivalence after edits, removals, invalid inputs and recovery. Check deterministic SDK publication and rejection of incompatible artifacts.

For every unexpected failure, add a regression test with a fix, agree on a restriction with a preparation diagnostic, or document a reviewed deferral outside the supported surface. Internal compiler errors always count as defects. Diagnose known source violations during preparation. Report the location, attempted operation and unmet generic requirement where applicable. Name incompatible libraries and give recovery instructions. Track unexplained lowering and LLVM verifier errors as blockers.

### R05 — Make the normal developer workflow usable

[R05 results](r05_results.md) cover the [public launcher](../../../compiler/docs/developer_commands.md), project and standalone execution, tests, incremental profiles and automatic discovery outside the checkout. Preserve the relocated checks on both SDK profiles. Review source dependency publication during check, diagnostics and the debug profile before Alpha. R08 repeats discovery on a clean host with the packaged distribution.

### Runtime consolidation before Alpha

Apply the [authority contract](../../authored_libraries.md#runtime-implementation-and-authority) and [RT1–RT9 roadmap](../unified_generics/runtime_roadmap.md#direction). RT1 must demonstrate ordinary source-only additions to the runtime within a qualified signature profile. Recheck R01 provider compatibility, R02 LLVM independence, R03 composition, R04 lifetime and R05 installed workflow on the resulting candidate. Remaining algorithm migrations can follow Alpha. Preserve ordered hashes and evaluate optimization policy separately under R07.

RT1 establishes the [one-way native dependency](../../native_abi.md#native-core-dependency-direction) for migrated components. Track remaining reverse dependencies separately. [Authored reference counting and ownership optimization](../unified_generics/runtime_roadmap.md#independent-core-and-ownership-follow-ups) are later qualification work outside the Alpha gate.

The [RT2 production plan](rt2_integration.md) reviews the P9 sparse storage checkpoint and its optimizations. [RT2B results](rt2b_results.md) qualify an 8-byte count header for closed local groups and a 16-byte dynamic header for escaping application records. Neither changes the Alpha gate. After RT7A, follow the [RT-R0–RT-R7 migration](../unified_generics/runtime_roadmap.md#direction). The migration branch may temporarily omit providers. Review restoration against the release checklist before promotion. See [component review gates](../unified_generics/runtime_roadmap.md#component-consolidation) and the [independent optimization backlog](../runtime_optimizations/README.md).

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

Keep self-hosting for [v0.3](../v03_bootstrap_implementation_plan.md). Defer automatic constraint inference, general monomorphization, automatic borrowing, a general optimization scanner, arbitrary immovable source values and full uint64 arithmetic until independently approved. The [Beta platform review](#beta-priorities) defines which additional targets enter qualification. Full flavor parity, a UI framework, a full IDE, a tracing GC and a custom machine-code backend are outside this release. Importing C++ templates and rewriting every native helper are unnecessary for the distribution.

## Planning granularity

The eleven work packages express dependencies and review points. Split a package when qualification exposes independent work. The original 19–34 goal estimate predates K, T and LLVM independence and is retired.
