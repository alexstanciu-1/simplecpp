# v0.2 release checklist

Doc Status: planning

[Roadmap and scope](README.md) · [Release procedure](../../git_workflow_release_procedure.md)

Use this file as the release index. Link detailed investigations and measurements from the relevant row. Mark a gate complete only with evidence for the candidate being qualified. When a change invalidates that evidence, reopen the affected gate. Record a named decision and its scope for any accepted limitation.

## Beta platform release gates

The multi-platform SDK may integrate into `v0.2/develop-php` after the
combined CI and 24-job dev002 regression suite pass. Keep the following
gates open until the exact Beta packages have evidence. The
[development qualification](multiplatform/qualification.md) covers
producer trials and earlier revisions. It does not authorize distribution.

- [ ] Verify fresh offline installation, relocation and upgrades for each supported desktop package. Record the producer and consumer, OS and CPU, archive checksum, prerequisites, doctor, target listing, cache isolation, and standalone Debug and Release results after SDK retirement.
- [ ] Run Core and Wide on an [independent Windows 11 guest](../../../runtime_2/platform/windows/consumer.md#validate-a-prepared-offline-guest) with only documented external inputs. Record WebView2 availability. Windows 10 22H2 remains experimental and optional.
- [ ] Verify the [offline Apple Silicon consumer](../../../runtime_2/platform/apple/tools/README.md#evidence-required-from-a-second-mac) on a separate clean Mac with the declared Xcode tools. Retain dependency listings and detached application receipts.
- [ ] Review redistribution permissions for every bundled tool, runtime library and third-party dependency. Reconcile notices and source obligations against the final manifests. Retain required sources in durable storage and verify their provenance, including the [Linux inventories](multiplatform/linux_sources.md).
- [ ] Record and approve the Windows signing and macOS Developer ID signing and notarization policies. Apply and verify them on the final artifacts, recording any explicitly accepted exceptions.
- [ ] Verify final package checksums after signing and repeat clean installation and launch from the exact artifacts intended for publication. Record the release go/no-go before tagging or publishing.

## Baseline

- [x] [G4G at be4611ff3](../unified_generics/runtime_g4_lifetime_audit.md#integrated-replay) recorded 148 projects across six configurations, 888 matching executions and incremental equivalence on four installed pairings.
- [x] The same report records 580 instrumented service-free clients and 12 service configurations. Of the 580 clients, 112 required the scoped libc++abi allocator mismatch workaround on 392 invocations. Retain the qualification caveat when reporting these results.
- [x] [Release baseline](release_baseline.md) at `7bfc8bc99`. Default 965/986 and all modules 1,010/1,056 on first pass. Fresh G4G all-module comparison 1,026/1,056. All [46 initial failures](baseline_failures.tsv) classified, including 27 inherited after isolation.
- [x] Verify local and live integration refs. `209da5043` is 452 commits behind the candidate with no unique integration commits. Recheck before publication.
- [x] [S1–S8 at 18f542af8](stabilization_results.md) corrected 14 LLVM support link failures and the hash relocation assertion. Clean default 986/986 and all modules 1,056/1,056.
- [x] [Inherited and environmental failures](stabilization_results.md#changes-by-cause) resolved in both tested profiles, including header isolation and mysqli repeatability. All 46 original wide failures passed by name.

## Before the default switches

- [x] [K-A](../boxed_values/ka_results.md) — Boxed descriptors and generic composition.
- [x] [K-B](../boxed_values/kb_results.md) — Runtime kinds and checked conversions.
- [x] [K-C](../boxed_values/kc_results.md) — Consolidated lowering and generation. Post-K revision `cbf347e51`.
- [x] [T](../type_family_completeness/results.md) and [T-C1/T-C2](../type_family_completeness/consolidation_results.md) — Physical composition and lifetime, through `432ee7209`.
- [x] [RT-C](rt_c_results.md) — Fixed runtime services through `9e2e44135`.
- [x] [L1–L4](llvm_application_results.md) and [L5](llvm_l5_results.md) — Opt-in installed independence through `7bfc8bc99`. Requalify the actual release package after each switch.
- [x] Review R01–R09 and agree on the [thirteen preview decisions](README.md#agreed-preview-decisions).
- [x] [PR #247](https://github.com/alexstanciu-1/simplecpp/pull/247) integrated `bf8c10441` into `v0.2/develop-php` at `a1e3f6785`. Verified identical trees.

## Migration checkpoints

[R02 verification](r02_results.md) covers the standard SDK candidate on dev002. [R05](r05_results.md) covers relocated developer commands. Repeat on a clean host with the R08 package.

Use one unchanged source corpus and ordinary Clang throughout. Attach the commit, rollback point, SDK identity where applicable, actual backend and test report to each row.

- [x] Establish the [versioned support matrix](support_v02.tsv) by operation, profile, flavor and target. Review changes to scope and freeze at Beta.
- [x] [Capture the pre-switch reference](release_baseline.md#r01-and-r02-probes) with explicit C++ emission, unchanged queue inputs, expected failures and separately packaged library clients.
- [x] Audit R01 and R02 together. Exercise installed builds outside the checkout, no-flag selection and cross-backend output protection.
- [ ] Verify actual relocation on a clean host, flag-free discovery and recovery using isolated backend directories within one cache root.
- [x] Qualify the [LLVM application build](llvm_application_build.md) against the installed candidate before switching defaults. Confirm zero generated C++ units and zero C++ frontend calls on cold, incremental and library builds, including qualification.
- [x] [R01 provider candidate](r01_results.md) selects authored collections with C++ emission, isolates the translated frontend on the native reference and verifies rollback. Keep the private tool outside the preview.
- [x] Resolve or explicitly scope all [16 independent LLVM rejections](r01_independent_gaps.tsv) before the R02 switch.
- [x] Switch the emitter second. Verify LLVM selection without flags and rebuild in an existing cache. Test rollback without changing the provider.
- [x] Disable the full C++ application emitter. Exercise JSON decode, dumps, managed layouts, library exports and ordinary builds. Inventory generated C++ units and reasons. Keep native support enabled.
- [x] Exercise version, check, build and run from outside the checkout without manual toolchain files, layout facts, SDK pins or backend selection.
- [x] [R01](r01_results.md) ran unchanged queue-report and source and installed library clients on both backends. Preserve these inputs for R02 and the broader R06 portfolio.
- [x] Confirm missing or incompatible SDKs fail with actionable diagnostics. Verify no implicit provider or backend fallback.

- [x] [Qualify the ordered hash](r04_results.md) from `dd84a3314` against R03C before promotion.

## Continuous checks

- [ ] Triage each unexpected case with an owner, reproducer and disposition. Require a tested fix, reviewed restriction or documented deferral. Treat internal compiler failures as defects.
- [ ] Check source locations, operation names, unmet generic capabilities and dependency recovery advice. Resolve unexplained lowering and verifier failures on supported inputs.
- [ ] Track collection complexity, nesting growth, retained memory, unchanged rebuilds and allocation amplification. Record baseline, budget and disposition for each material regression. Qualify G4.H under R07.
- [ ] Document stable-subset source compatibility, corrections, preview binary compatibility limits, exact artifact validation and rebuild instructions.
- [ ] Recheck installation and update documentation as dependencies and defaults change.

## Release gates

| Track | Current evidence | Evidence needed to close |
|---|---|---|
| R01 Runtime | [Runtime 2 default qualified for Alpha](runtime_2_default_switch_qualification.md) | Default authored collections, supported profiles, retained frontend distribution, fresh SDK pins, native boundaries and retirement inventory verified |
| R02 LLVM | [LLVM 2 checkout and installed defaults qualified for Alpha](runtime_2_default_switch_qualification.md) | Ordinary CLI, SDK, library, retained and incremental builds select LLVM. Supported exports work without full C++ application emission. No silent fallback |
| R03 Composition | [Installed composition replay](r03_results.md) | Review [R03C](r03c_results.md) for owned temporaries and fresh results. At Beta replay the empty local route list, projection inventory, split-file applications and separate oversized fallback. |
| R04 Reliability | [R04](r04_results.md) passed 987 core and 1,057 wide. Review ten host-specific retries | Supported release suite green, diagnostic and sanitizer results reviewed, rollback, confinement and incremental recovery qualified |
| R05 Developer workflow | [Published Alpha Core and Wide smoke](#alpha-closeout) and [relocated public CLI](r05_results.md) | Review command behavior and source dependency publication. Repeat clean-host installation with the R08 package. |
| R06 Applications | Queue and fixtures | Portfolio executes from the installed distribution with independent expected output and documented service prerequisites |
| R07 Performance | Subsystem baselines | Comparable compile, execution, memory, size, allocation, generic scaling and incremental measurements reviewed |
| R08 Distribution | SDK and source ZIP | Reproducible packages, installation, dependency manifests, documentation, release CI and distribution permissions reviewed |
| R09 Candidates | Open | Exact release candidate qualified, approved and published according to the release procedure |

## Beta general operations

- [ ] Integrate `codex/general-operations` at `bccd29a10` on top of PR #252
  (`db343eb828`). Scope includes physical operations, writable paths, weak-key
  maps and [GC01–GC15](../general_operations.md), including GC14E and GC14G.
  Record the merged revision and verify the installed SDKs on that tree.
- [x] Record branch evidence from GC15. The last dev002 default run passed
  1,160 tests at 24 jobs. C++ and Runtime 2 LLVM 2 each passed 396 expression
  cases, including 80 expected diagnostics. Both dependency checks ran strictly.
- [ ] Resolve or explicitly document the existing specialized reference-layout
  limitation before freezing support. The supplemental emission matrix has 16
  `iteration_destinations` and eight `nested_walks` failures on both revisions.
  Shared controls emit in all 24 cases. Preserve aliasing and exception behavior
  when borrowing narrow vector slots.

[Ownership relationships and cycle reclamation](../ownership_relationships_and_cycle_reclamation.md)
remains a future design discussion outside the Beta acceptance criteria.

## Decisions and evidence still needed

- [ ] **Beta priority 1** — Qualify the [Beta platform baselines](README.md#beta-platform-baselines), including WSL2 separately. Record host, ABI, CPU minimum and installed profile evidence for each target.
- [ ] Publish exact flavor, module and target rows. Keep offline checks separate from live service claims.
- [ ] Qualify retained frontend private artifacts without weakening SDK isolation. Resolve or explicitly restrict both mysqli variadic packs.
- [ ] Classify raw native sources, model exports and the C++-only legacy `program` command.
- [ ] Complete [Simple C++ selector catalog publication and consumers](runtime_2_alpha_joined_review.md#alpha-selector-compatibility-decision). The preview native C++ caller API and generated consumer header are an approved Alpha compatibility change.
- [x] [Runtime 2 and LLVM 2 default switches](runtime_2_default_switch_qualification.md) record both commits, independent rollback, checked missing-SDK behavior and fresh Core and Wide qualification.
- [ ] Confirm the release package omits the C++ application emitter while keeping native runtime support.
- [ ] Approve measured budgets including qualification time, managed record traversal and ordered hash complexity.

## Milestones

- [x] [RT1 static inventory and publication audit](rt1_audit.md) recorded against `2bbde7811`. See [integrated evidence](rt1_results.md).
- [x] RT1. Reconcile native sources, generated services, archive definitions and actual client references per SDK profile. Document retained native responsibilities.
- [x] RT1. Build the migrated native core subset without authored headers or archives. Verify zero static imports of authored symbols, exercise supplied callbacks and record outstanding reverse dependencies.
- [x] RT1. Prove compiler-derived metadata for managed exports, join, split, CSV and one new supported function added solely in authored source. Verify privacy, flavor parity, rollback, package invalidation and relocated consumption on C++ and LLVM.
- [x] RT1. Repeat affected R01–R05 gates including zero application C++ compilation in supported installed LLVM builds. Track the [RT-R migration](../unified_generics/runtime_roadmap.md#direction) separately.
- [ ] Before promoting the migration branch, reconcile its native inventory and deferred test ledger with release scope. A migration subset alone cannot qualify the release.
- [x] **Alpha** — R01–R05 and RT1 proof accepted. Architecture and defaults frozen, basic installation usable, known issues classified. [Published Alpha closeout](#alpha-closeout).
- [ ] **Beta** — R06–R08 accepted. Supported surface frozen, release configuration green, applications, performance and clean installation verified.
- [ ] **RC1** — Exact artifacts tested from a clean environment. Review known issues, compatibility notes, checksums and rollback. No unresolved release-blocking correctness issues.
- [ ] **Final** — Integration lines reconciled, release branch reviewed, root changelog finalized, approved main commit tagged and matching assets and notes published.

## Alpha closeout

[Simple C++ v0.2.0-alpha.1](https://github.com/alexstanciu-1/simplecpp/releases/tag/v0.2.0-alpha.1)
is published at `1fab511c1989b2e224c2cf413e618e5e2ecd7c85`. The
reconciled release passed 992 default tests and all 19 installed support
rows on dev002 at 24 jobs. [Release reconciliation](https://github.com/alexstanciu-1/simplecpp/blob/v0.2.0-alpha.1/specs/planning/v0.2_release/runtime_2_alpha_main_reconciliation.md)

| Check | Result |
| --- | --- |
| GitHub CI on `main` | Compiler and runtime smoke passed for the exact tagged commit. [CI run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52699273417) |
| Published Core install on dev002 | Downloaded directly from the release, checked SHA-256, and extracted into a fresh SDK directory. The ordinary LLVM 2 launcher passed project creation, checking, tests, and Debug and Release build and execution. [Published checksums](https://github.com/alexstanciu-1/simplecpp/releases/download/v0.2.0-alpha.1/SHA256SUMS) |
| Published Wide install on dev002 | The same fresh-install and launcher checks passed. The full Wide module-selection smoke and its boxed variant passed in Debug and Release. [Published checksums](https://github.com/alexstanciu-1/simplecpp/releases/download/v0.2.0-alpha.1/SHA256SUMS) |

The dev002 smoke used PHP 8.5.12 and Clang 18.1.3 with a fresh home and
separate test projects. Both Release builds selected the sealed text archive.
The recorded SDK file hashes matched after execution. R08 retains the broader
Beta distribution and clean-host qualification.

## Evidence to retain per checkpoint

Record commit, reference, toolchain, SDK pins, module profile, backend and executor, host, command, counts, failures, retries, sanitizer exclusions, performance deltas and outstanding decisions. Keep generated test corpora and build outputs outside version control.

Run focused checks locally. Use dev002 for long tests, full matrices and sustained timing. Keep disposable work under `/home/alex-ai/tmp/` and source control in WSL. Use the root configure and build presets and `ctest --preset default -j24` for the default suite. Rerun slow tests individually before changing suite placement. Keep benchmark runs isolated from other builds.
