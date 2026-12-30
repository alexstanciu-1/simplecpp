# R01 — Authored runtime provider

Doc Status: planning

[Roadmap](README.md) · [Release gates](checklist.md) · [Pre-switch evidence](stabilization_results.md) · [SDK contract](../../authored_libraries.md#standard-runtime-selection-for-the-v02-preview)

## Scope and checkpoints

[PR #247](https://github.com/alexstanciu-1/simplecpp/pull/247) integrated `bf8c10441` at `a1e3f6785` with identical trees. R01 work was isolated on `codex/r01-authored-provider`. The selection change is `e6dc26b9e`. The verification candidate is `97ca68187`. C++ remains the default application emitter. Use the pre-switch revision for a complete rollback.

1. **Publication.** The [default CMake target](../../../cmake/StandardSdk.cmake) builds the string and collections SDK with the LLVM publisher and writes a trusted selection after verification. Cold publication worked without building the checkout runtime archive. An unchanged build skipped publication. Enabling filesystem changed the pin and disabling it restored the original core pin. The target currently requires the Linux x86-64 default preset directory. Alternate build roots and cross builds need their own publication strategy.
2. **Session alignment.** Resolve the provider before dependency traversal. The PHP frontend service, project command and retained clients use the existing library session builder. The physical storage selection is scoped to the dependency walk. Generation changes invalidate cached inputs and retained output conservatively. A live PHP frontend rejected a missing selection, then recovered in the same process. Independent retained LLVM matched fresh IR after layout edits, a failed edit and recovery, then skipped compilation and linking on an unchanged run.
3. **Default and reference.** Ordinary application and library builds use the selected generation. The translated frontend and probes that supply private native modules, synthetic layouts, checkout archives or exact checkout emission expectations select the development reference explicitly. Keep the translated tool outside the preview. Expression-provider discovery recollects imported record declarations with their published plans so empty interface stubs never become source bodies.
4. **Qualification.** Reuse the [queue](../../../examples/queue-report/check.py), library clients, collection oracles and controls. Keep the checkout and authored providers independently selectable in tests. Reference selection never follows a failed SDK lookup.

## dev002 verification

Ubuntu 24.04 x86-64, PHP 8.5.12, Clang 18.1.3, libc++, ordinary Clang executor. Build from separate Git archives without historical sources using the [baseline profiles](release_baseline.md), root default preset and eight build jobs. Run `ctest --preset default -j24`. The clean trees came from `9e2857895` with the launcher example help corrected by `97ca68187` before the final passes. Timings are operational observations only.

| Profile | Tests passed | Wall time | SDK generation |
|---|---:|---:|---|
| Core | 986/986 | 96.83 s | `31e50035582cce3b7a97953f97963303282a322c73682ddb9a79f7dcc367224b` |
| All twelve modules | 1,056/1,056 | 113.93 s | `dae0f0e4f106ff076c544fce9427d826779da8c2a5ed4fa2a8a12f7dfc76ca1d` |

The initial migration run exposed 22 failures, including the lost interface plans, private dependencies, manual links and retained comparisons against another provider. All passed after focused corrections. The later full run found one launcher help mismatch. Its isolated rerun passed in 1.56 seconds. No tests were removed or moved to on-demand.

From the repository root, with a writable absolute scratch directory and the all-module preset already built, run the following gates.

```sh
tests=compiler/tests/compiler_capabilities/standard_collections
python3 -B "$tests/r01.py" "$work"
python3 -B "$tests/r01_matrix.py" "$work"
python3 -B "$tests/r01_matrix.py" "$work" --independent
```

- The [relocated client](../../../compiler/tests/compiler_capabilities/standard_collections/r01.py) ran the queue snapshot, usage, missing input and empty input cases without checkout runtime sources. C++ and explicit independent LLVM passed source, installed and replacement library use, cache reuse, damaged metadata and pin rejection. The same C++ output directory switched to the explicit native reference and back. A separate probe rotated all modules → core → all modules in each backend's existing cache. Each pin change rebuilt, linked only the selected artifacts and allowed a warm no-op. The Python-flavor example also ran on the core SDK.
- The [ordinary matrix](../../../compiler/tests/compiler_capabilities/standard_collections/r01_matrix.py) passed 148 projects in each of four configurations, 592 executions in total. Both providers used C++ and ordinary LLVM. The corpus contains 75 oracle projects, 70 controls and three service fixtures using local curl input, FastCGI and a disposable MariaDB instance. A first reference build detected concurrent input changes during test synchronization. The untouched replay passed all rows.
- The core [collection gate](../../../compiler/tests/compiler_capabilities/standard_collections/run.py) exercised both provider backends and both application emitters, with 32 successful ASan/UBSan checks. The [lifetime gate](../../../compiler/tests/compiler_capabilities/standard_collections/authored_lifetime.py) added 16 instrumented checks across those four pairings. These are grouped probes, not a sanitizer replay of the entire matrix. Each producer published 23 shared collection methods and three private helpers. The forwarding fixture still recorded four concrete local generic bodies per pairing. That count is separate from the shared SDK implementations.

## Before R02

The third command intentionally measures the independent LLVM requirement. With the same sources and native references, authored C++ passed 148/148 and independent LLVM passed 132/148. All 16 differences were explicit publication rejections. See the [complete operation inventory](r01_independent_gaps.tsv). Group them by checked scalar operations, result delivery and failure access, nullable operations, tagged output, parallel partitioning and the two mysqli argument packs. The ordinary LLVM path can still use C++ companion units. Do not infer independence from its green run.

The relocation proof uses a separate directory on dev002. A clean host install, live qualification of every optional service, flag-free tooling and the LLVM default remain separate gates. The low-level explicit-file and native development tools keep their existing contracts.

## Implementation review

The publisher and migration probes were prepared in separate worktrees from `85a4777b8`. The coordinator reviewed both changes and integrated them with the host and fixture corrections. This allowed cold SDK qualification and test preparation to overlap. No serial control was timed.

For `bf8c10441..97ca68187`, line counts pair additions and deletions in each zero-context hunk. The table excludes later documentation and evidence.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler and compiler examples | 67 | 23 | 6 |
| Tests | 242 | 30 | 1 |
| Build and queue example | 34 | 2 | 1 |
| Runtime publisher | 6 | 0 | 0 |
| Contracts | 26 | 0 | 0 |

The [build entry](../../../compiler/host/program.php) scopes the physical convention around ordinary compilation.

```php
return $config->with_storage(static fn() => self::compile($arguments, $options, $config));
```

The [retained compiler](../../../compiler/compiler/incremental_project.php) includes the selected SDK generation in its reuse decision.

```php
$sharing = Generic_Policy::cache_key(Generic_Policy::route()) . $candidate?->sdk_generation;
```
