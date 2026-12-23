# v0.2 release checklist

Doc Status: planning

[Roadmap and scope](README.md) · [Release procedure](../../git_workflow_release_procedure.md)

Use this file as the release index. Link detailed investigations and measurements from the relevant row. Mark a gate complete only with evidence for the candidate being qualified. When a change invalidates that evidence, reopen the affected gate. Record a named decision and its scope for any accepted limitation.

## Baseline

- [x] [G4G at be4611ff3](../unified_generics/runtime_g4_lifetime_audit.md#integrated-replay) recorded 148 projects across six configurations, 888 matching executions and incremental equivalence on four installed pairings.
- [x] The same report records 580 instrumented service-free clients and 12 service configurations. Of the 580 clients, 112 required the scoped libc++abi allocator mismatch workaround on 392 invocations. Retain the qualification caveat when reporting these results.
- [ ] Reconcile the default suite. G4G passed 1,025/1,056 initially. One MySQLi probe and three environment-sensitive tests passed in isolation, leaving 27 inherited failures. Capture the individual cases and compare the next candidate with its unchanged reference.
- [ ] Refresh integration refs before deciding the merge plan. At the G4G checkpoint, local `v0.2/develop-php` was 393 commits behind `be4611ff3` with no commits unique to that local integration ref. This is a local observation, not remote verification.

## Before the default switches

- [ ] [K-A](../boxed_values/goal_ka.md) — Qualify boxed physical descriptors and generic composition.
- [ ] [K-B](../boxed_values/goal_kb.md) — Align runtime kinds, conversions and semantic rules.
- [ ] [K-C](../boxed_values/goal_kc.md) — Consolidate boxed lowering and generated implementations. Pin the reviewed revision.
- [x] [T](../type_family_completeness/goal_t.md) — T1–T8 verified against post-K-C. Review [measurements, native provider limits and outstanding costs](../type_family_completeness/results.md) before refreshing LLVM independence.
- [ ] [LLVM independence](llvm_application_build.md) — Refresh the inventory and enforcement after T. Remove application-generated C++ and C++ frontend work from supported LLVM builds. Retain prebuilt native runtime support.
- [ ] Release roadmap — Refresh R01–R09, the checklist, support scope and qualification evidence. Keep provider and backend switches independently reversible.

## Migration checkpoints

Use one unchanged source corpus and ordinary Clang throughout. Attach the commit, rollback point, SDK identity where applicable, actual backend and test report to each row.

- [ ] Agree on the [versioned support matrix](README.md#scope-and-compatibility) before R03. Assign supported, restricted, unpublished, experimental or deferred status by operation and profile.
- [ ] Capture the current provider with C++ emission. Preserve application sources, independent outputs, diagnostic cases and separately built library clients.
- [ ] Audit R01 and R02 together. Start installation probes and continuous failure triage.
- [ ] Qualify the [LLVM application build](llvm_application_build.md) against the installed candidate before switching defaults. Confirm zero generated C++ units and zero C++ frontend calls on cold, incremental and library builds, including qualification.
- [ ] Switch the runtime first. Verify authored collections with C++ emission, qualified private frontend dependencies and ordinary application isolation. Test rollback.
- [ ] Switch the emitter second. Verify LLVM selection without flags and rebuild in an existing cache. Test rollback without changing the provider.
- [ ] Disable the full C++ application emitter. Exercise JSON decode, dumps, managed layouts, library exports and ordinary builds. Inventory generated C++ units and reasons. Keep native support enabled.
- [ ] Exercise version, check, build and run from outside the checkout without manual toolchain files, layout facts, SDK pins or backend selection.
- [ ] Run queue-report and the first multi-module or data-processing workload before R03 closure. Track composition failures against the original sources.
- [ ] Confirm missing or incompatible SDKs fail with actionable diagnostics. Verify no implicit provider or backend fallback.

## Continuous checks

- [ ] Triage each unexpected case with an owner, reproducer and disposition. Require a tested fix, reviewed restriction or documented deferral. Treat internal compiler failures as defects.
- [ ] Check source locations, operation names, unmet generic capabilities and dependency recovery advice. Resolve unexplained lowering and verifier failures on supported inputs.
- [ ] Track collection complexity, nesting growth, retained memory, unchanged rebuilds and allocation amplification. Record baseline, budget and disposition for each material regression. Qualify G4.H under R07.
- [ ] Document stable-subset source compatibility, corrections, preview binary compatibility limits, exact artifact validation and rebuild instructions.
- [ ] Recheck installation and update documentation as dependencies and defaults change.

## Release gates

| Track | Initial status | Evidence needed to close |
|---|---|---|
| R01 Runtime | Open after G4G | Default authored collections, supported profiles, retained frontend distribution, fresh SDK pins, native boundaries and retirement inventory verified |
| R02 LLVM | Open | Ordinary CLI, SDK, library, retained and incremental builds select LLVM. Supported exports work without full C++ application emission. No silent fallback |
| R03 Composition | Open | Published combinations, nested records and collections, managed values and forwarding checked against independent expectations. Unexpected fallbacks resolved |
| R04 Reliability | Open | Supported release suite green, diagnostic and sanitizer results reviewed, rollback, confinement and incremental recovery qualified |
| R05 Developer workflow | Open | Clean user can discover, check, build, run, test and rebuild a project outside the source tree |
| R06 Applications | Open | Portfolio executes from the installed distribution with independent expected output and documented service prerequisites |
| R07 Performance | Open | Comparable compile, execution, memory, size, allocation, generic scaling and incremental measurements reviewed |
| R08 Distribution | Open | Reproducible packages, installation, dependency manifests, documentation, release CI and distribution permissions reviewed |
| R09 Candidates | Open | Exact release candidate qualified, approved and published according to the release procedure |

## Decisions to review first

1. Confirm the supported host, targets, flavors, modules and developer-preview compatibility promise.
2. Verify the retained frontend's declared private artifacts against the common SDK and preserve application isolation.
3. Decide the migration path for native-model exports and the legacy `program` command. Freeze reference C++ emission after LLVM qualification. Review deletion separately.
4. Record baseline commits and rollback points for the runtime switch followed by the LLVM switch. Keep provider selection, backend selection and optional LLVM executor policy independently observable.
5. Agree on meaningful performance budgets once comparable baselines exist.

## Milestones

- [ ] **Alpha** — R01–R05 accepted. Architecture and defaults frozen, basic installation usable, known issues classified.
- [ ] **Beta** — R06–R08 accepted. Supported surface frozen, release configuration green, applications, performance and clean installation verified.
- [ ] **RC1** — Exact artifacts tested from a clean environment. Review known issues, compatibility notes, checksums and rollback. No unresolved release-blocking correctness issues.
- [ ] **Final** — Integration lines reconciled, release branch reviewed, root changelog finalized, approved main commit tagged and matching assets and notes published.

## Evidence to retain per checkpoint

Record commit, reference, toolchain, SDK pins, module profile, backend and executor, host, command, counts, failures, retries, sanitizer exclusions, performance deltas and outstanding decisions. Keep generated test corpora and build outputs outside version control.

Run focused checks locally. Use dev002 for long tests, full matrices and sustained timing. Keep disposable work under `/home/alex-ai/tmp/` and source control in WSL. Use the root configure and build presets and `ctest --preset default -j24` for the default suite. Rerun slow tests individually before changing suite placement. Keep benchmark runs isolated from other builds.
