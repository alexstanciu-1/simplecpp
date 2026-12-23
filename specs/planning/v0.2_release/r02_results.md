# R02 — Independent LLVM by default

Doc Status: planning

[Roadmap](README.md) · [Checklist](checklist.md) · [SDK contract](../../authored_libraries.md#standard-runtime-selection-for-the-v02-preview) · [R01](r01_results.md)

## Decision and rollback

Candidate `74e3ca4e3` on `codex/r02-independent-default` changes the default application and source library backend. The authored provider stays selected. The contract landed first at `611cc5207`. For a reference run pass `--ir-cpp` with separate generated and native directories under the same cache root. Remove the flag to restore LLVM. Preserve `3166d5f2a` for full rollback to R01. Provider rollback is a separate development action.

## Eight stages

1. Replayed the [original inventory](r01_independent_gaps.tsv) with the R01 default unchanged. Independent LLVM passed 132/148. A disposable diagnostic pass found 77 distinct operation signatures. A first error can hide later calls.
2. Reused prepared widths and checked arithmetic for scalar updates, conversions and shifts. Ordered bounds on truncated doubles precede integer conversion. Emitted application constant tables as private IR with checked indexing. Published the existing balanced range operation in the SDK.
3. Shared physical carrier recipes between lowering and SDK publication. Used ordinary control flow for split results. Preserved failure checks, active alternatives and owned cleanup for discarded text results.
4. Published two fixed mysqli pack entries. The caller fills aligned 16-byte rows from evaluated operands. Synchronous values last through the call. Retained bindings reference original slots. **Checkpoint A** passed all 148 projects across four configurations before the default changed.
5. Changed the CLI default at `c39bf4868`. Standard application, source library and project builds select independent LLVM. The first independent SDK session binds a retained coordinator to LLVM. Contradictory flags and implicit native model exports fail.
6. **Checkpoint B** ran the relocated consumer without the C++ application emitter. It built the queue report, source and installed library clients and retained JSON edits. A rejecting driver and process tracing checked cold qualification through linking. The extended inventory also covered dumps and managed layouts.
7. Verified stale, missing and altered SDK rejection, restoration, no-op publication and explicit backend rollback. Retained JSON edits reordered fields, removed a required field, recovered and matched fresh IR and execution. LLVM now restores validated expression-provider sites. Provider child processes no longer inherit the bundle reservation.
8. Replayed the differential matrix with implicit standard LLVM, plus both full suites. The initial runs exposed 15 core and 29 all-module failures, with overlap. Tests that inspect C++ artifacts now select that emitter explicitly. Both string regressions also exercise the LLVM default. The translated frontend literal probe links the runtime inputs in its manifest. No suite entries were removed.

## Verification on dev002

Linux x86-64, PHP 8.5, Clang 18, libc++, ordinary executor. Used separate trees with the [baseline build profiles](release_baseline.md), root CMake default preset, rebuilt SDKs and `ctest --preset default -j24`. Times describe suite scheduling only. The wide run overlapped targeted checks. An earlier core run was discarded because a stuck provider needed intervention. The rerun below used the corrected lock throughout.

| Profile | Tests passed | Wall time | SDK generation |
|---|---:|---:|---|
| Core | 986/986 | 90.50 s | `bdd07894a1ec51d6b8afc661a897f3867aadaf20f1c6426034475be393377f61` |
| All twelve modules | 1,056/1,056 | 156.96 s | `33787582abdefe396e2d2823d83cd91084c4d27e6ee57ca144f16a903dadf15b` |

The [collection checks](../../../compiler/tests/compiler_capabilities/standard_collections/) run with Python assertions enabled. Use a disposable WORK directory. For the extended inventory, SDK_ROOT contains the published generation and a `current` file naming it.

| Check | Observation |
|---|---|
| `r01_matrix.py WORK --independent` | 148/148 matched, 592 executions across native reference and authored SDK, each on C++ and LLVM. Every implicit LLVM report excluded application C++ objects, bindings, adapters and native source inputs. |
| `r02.py WORK` with exec tracing | 23 shared collection methods. Queue usage, valid, missing and empty input, unchanged rebuild, project, libraries and retained recovery passed with the emitter directory removed. |
| `independent_inventory.py SDK_ROOT WORK --extended --workers 5` | 170 traces checked individually, 169 executables and one library. Zero C++ frontend invocations. |
| `r01.py WORK` | Both backends, shared cache root, pin and interface damage, frontend recovery and explicit rollback passed. |
| Installed independent client and module checks | Managed lifetime and reuse, reader and writer, structural JSON edits, numeric boundaries, module calls and both mysqli pack paths passed. |
| Provider reuse checks | Site and six-site block tests on LLVM detected provider changes. Unchanged builds made zero parse and generation requests. |

## Code accounting

Relative to R01 through `74e3ca4e3`, excluding this report and release tracking. Within each zero-context diff hunk, paired additions and deletions count as changed lines. Remaining lines count as added or removed.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler | 405 | 90 | 65 |
| Tests | 172 | 90 | 7 |
| SDK producer and tools | 157 | 17 | 20 |
| Contracts and guides | 26 | 21 | 0 |

[Host selection](../../../compiler/host/native_build.php) after resolving the explicit checkout configuration

```php
if ($llvm && !array_key_exists('llvm_independent', $config)) $config['llvm_independent'] = true;
```

[Bundle reservation](../../../compiler/05_backend/cpp_support/reservation.php) closes the descriptor on executing a provider

```php
$lock = @fopen($path, !$writing && is_file($path) ? 're' : 'ce');
```

## Remaining dependencies

- The SDK producer compiles C++ support, including native services and module bridges. Consumers still require compatible runtime archives, system libraries, libc++ and a qualified IR compiler and linker. Clang's driver can be named `clang++` even for IR input.
- The checkout retains the C++ reference emitter, explicit-file `program` and `cpp` tools, native model exports and the translated development frontend. Standalone retained clients without an installed session keep their development convention. Explicit hybrid LLVM and native-reference profiles can still require native source. Standard builds never retry through them.
- Shared compiler code still describes some native operations using C++ recipe objects. Their fixed implementations are built by the SDK producer. Unpublished operations remain diagnostics. This corpus does not establish support for arbitrary application-native code.
- R03 needs a reviewed support matrix. R04 must repeat relocation and discovery on a clean host without manual facts or toolchain inputs. The current proof copied a staged installation on dev002. It does not qualify an installer, threaded execution, LTO or performance.
