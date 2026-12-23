# Release baseline and joint R01/R02 audit

Doc Status: planning

Reviewed 2026-12-23. [Roadmap](README.md) · [Gate index](checklist.md) · [Individual failures](baseline_failures.tsv)

## Decision

Keep both defaults unchanged. Address the two new test integration failures first, replay the suites, and review the private frontend packaging boundary before switching the provider. The unchanged queue application and a separately packaged generic library already work through the proposed installed paths. A normal invocation still requires manual configuration.

## Provenance and reproduction

- Candidate and rollback reference for this review is `7bfc8bc99d704278381d522f3467c44d94a663ba`. Historical comparison is G4G `be4611ff30daf91d0bd2520e9165a1c78c235bd3`, 59 commits earlier. Both came from Git archives excluding `v0.1`, local edits, generated publications and caches. Separate directories kept publications isolated.
- Live `origin/v0.2/develop-php` and the local integration branch both resolved to `209da50433b3cd73ae0285299d5d9c0406a4cd86`. The comparison had zero integration-only and 452 candidate-only commits. No remote `codex/unified-generics` head was advertised. Recheck before publishing the branch and opening the reviewed integration PR. This audit did not push or merge.
- dev002 Linux x86-64, Ryzen 9 5950X, PHP 8.5.12, Clang 18.1.3, libc++, mold, Ninja, CMake 3.28.3, Release. PHP 8.2 on the original PATH was replaced for these commands by the staged PHP host. System Clang lacked libc++ headers. The initial attempt failed on standard headers. A clean restart used staged libc++ include and library paths. All disposable files were under the user's home temporary directory.
- For each profile use the root commands below. The unmodified default disables optional runtime modules. For the wide profile append `-DSCPP_ENABLE_<NAME>=ON` to configure for NUMERIC, DATETIME, FILESYSTEM, IO, JSON, REGEX, PROCESS, CURL, MYSQLI, UI, WEBVIEW and FCGI. Keep on-demand tests off. Wide runs also used staged FastCGI and JSON-GLib development dependencies. The wide build used four jobs on the candidate and six on G4G. Test parallelism was 24 in both. Timings are operational observations, not performance baselines.

```sh
cmake --preset default
cmake --build --preset default
ctest --preset default -j24
```

| Revision and profile | First pass | Failed | CTest seconds | Passed on scoped rerun | Remaining |
|---|---:|---:|---:|---:|---:|
| Candidate default | 965 / 986 | 21 | 110.58 | 3 | 18 |
| Candidate wide | 1,010 / 1,056 | 46 | 132.02 | 4 | 42 |
| G4G wide replay | 1,026 / 1,056 | 30 | 132.70 | 3 | 27 |

The historical report had 31 first-pass failures including mysqli. The fresh G4G run passed that probe. All 30 fresh historical failures recurred on the candidate. The 21 failing default cases were also run against a separate default G4G build. Seven failed there, including the three environment cases. This was a targeted historical core comparison. Do not sum overlapping profiles or count diagnostic experiments as suite passes.

## Triage

Every row of the [inventory](baseline_failures.tsv) failed the wide candidate run. Use the test name with `ctest --preset default -R '^NAME$' -j1 --output-on-failure` in the matching profile. IDs are local to the wide configuration. Groups below assign follow-up ownership.

| Group | Wide count | Evidence and action |
|---|---:|---|
| integer-link | 14 | New since G4G. R02 test drivers link selected helper sources and omit `scpp_generic_integer_error` after RT-C separated it from cleanup. Use the existing support archive or its authoritative input inventory. |
| relocation | 1 | New. R01 generator test expects only function header relocation. Four nullable hash entries moved with the provider. Verify their exact metadata owner and keep unrelated registry entries byte-identical. |
| retained | 17 | Inherited. The same translated lowering fixture uses result payloads at lines 25 and 39 without the required extraction. R04 should repair the common source first, then rerun all downstream cases. The failures do not establish that each incremental algorithm is broken. |
| result-csv, result-json | 2 | Inherited. CSV passes a result as a file handle and the reader fixture declares result parameters. R03 should align the fixtures with the agreed result contract, preserving valid negative checks. |
| selector | 1 | Inherited. Native selector preparation rejects Customer.Codes as an unavailable sequence decoder. R01/R03 should inspect module grants and schema setup in the standalone selector harness. The separate installed JSON tests do not cover this route. |
| driver | 1 | Inherited. The translated driver unpacks three items from the five-item vector recipe. R04 should reconcile that interface and rerun execution. |
| includes | 2 | Inherited. Stable hash and application namespace pass core and fail wide on generated header dependency assertions. R01 should establish whether numeric scalar and string helper inclusion is required before changing either assertion. |
| frozen | 3 | Inherited. Generator parity, string family fixtures and scalar artifact keys differ. Generator owners should review contract changes before refreshing snapshots. Failure names match across revisions even where artifact keys differ. |
| style | 1 | Inherited. Compiler style check fails. R04 should track the mechanical backlog separately from functional failures. |
| headers | 3 | Environment. Both ownership tests and native qualification passed individually without the extra CPLUS_INCLUDE_PATH on both wide builds and the candidate core. Mixed standard-library headers caused the initial errors. Isolate toolchain environments in CI. |
| timing | 1 | The mysqli status probe failed under load, passed in isolation and passed three more serial runs. R04 should check its zero-command assertion under contention. This is separate from the two unsupported installed calls. |

**Controlled diagnostics.** A disposable copy of each runtime archive received only the existing `integer_error.cpp.o`. The unchanged CTest commands with this alternate archive passed all 13 affected core cases and all 14 wide cases. The [support inventory](../../../compiler/05_backend/emit_llvm/native/sources.txt) already contains the object. Fix [capability tests](../../../compiler/tests/compiler_capabilities/run.py) and the lowered IR errors, collections, modules and string call drivers. Keep application support separate from the runtime archive.

An in-memory diagnostic of [hash provider relocation](../../../tools/api_generator/tests/hash_providers.py) allowed the four observed nullable header substitutions back to the original header only where the original line existed. Both relocated and shared-carrier variants passed the full proof including C++ syntax and recovery. No oracle or production code was changed. The 15 new failures remain open until permanent corrections pass unmodified suites.

## R01 and R02 probes

The [unchanged queue source](../../../examples/queue-report/main.phs) ran outside the checkout with the compiler and facts supplied explicitly. Source SHA-256 `1d9c33bd5ea72084503137279862f451320a94862bdcae170fc61f3dcb9f36f7`. The wide LLVM-published collections SDK pin was `01520c4cd9fed6edd3a84c956a8f76357beea7e54bbb85aa629d8c174ed532de`. Native facts SHA-256 `390b499a413e43866a5a8e70eb200b1234147070f4cbb82fc219bca25f18000f`. Ordinary Clang, two jobs, C++23, libc++ and -O1 throughout. Each row passed the snapshot oracle, usage exit 2 and missing-file exit 1, then reported no rebuild. Counts are generated application files, excluding the SDK publisher.

| Provider | Selection | C++ files | LLVM files |
|---|---|---:|---:|
| Checkout | Omitted | 2 | 0 |
| Checkout | Explicit C++ | 2 | 0 |
| Checkout | Explicit LLVM | 1 | 1 |
| Installed | Explicit C++ | 4 | 0 |
| Installed | Omitted, ordinary config | 4 | 0 |
| Installed | Independent, explicit LLVM | 0 | 3 |

The [library client](../../../compiler/tests/compiler_capabilities/standard_collections/library_clients.py) passed C++ and independent LLVM through source, separately packaged library after source removal and reuse of the original output directory with the package. Each installed client verified four exported definitions exactly once and cache reuse. The SDK contained 23 shared collection methods. A wrong pin was rejected. The independent configuration without a backend flag failed explicitly.

**R01.** [Authored string storage](../../../cmake/AuthoredString.cmake) already participates in checkout builds. [Build configuration](../../../compiler/host/program.php) selects compact collections from the pinned SDK. Reuse [library session validation](../../../compiler/host/library.php) and module grants. Do not relax native dependency checks. Rehearse profile removal and recovery and check shared library resolution on a clean host. Decide how to handle the two [mysqli packs](llvm_module_profiles.md#remaining-mysqli-calls).

Separate three frontend paths. The PHP CLI builds the application. The PHP frontend service handles discovery and analysis and needs matching runtime selection. The [translated native frontend](../../../compiler/examples/retained_frontend/socket/CMakeLists.txt) bakes in a runtime path, compiler-private adapter, binary64 and OpenSSL. Its checkout config with an SDK pin failed on custom linker flags. Removing checkout flags still failed dependency validation on both emitters. Recommend keeping this translated tool development-only pending explicit review, or qualifying it as a separate relocatable artifact. The PHP host can run the installed application without it.

**R02.** Resolve omitted versus explicit selection once for applications, source dependencies and libraries. Carry the same verified SDK session into [project](../../../compiler/compiler/project.php) and [retained](../../../compiler/compiler/incremental_project.php) entry points. Recreate retained state on a provider or backend change. Separate development-only program, cpp, selector-writer and model outputs from the preview CLI. Existing LLVM success still requires both the configured profile and explicit flag.

Both attempts to reuse a single native directory across emitters were rejected. The original C++ and LLVM outputs remained reusable afterwards. Keep [LLVM generation ownership](../../../compiler/host/llvm_store.php) and [C++ output checks](../../../compiler/host/native_build.php). Use distinct generation and native subdirectories beneath one user cache root. Require failed-edit recovery and rollback while retaining the last successful executable.

## Initial support matrix at 7bfc8bc99

| Surface | Intended classification | Outstanding evidence |
|---|---|---|
| Linux x86-64, PHP 8.5 host, PHP syntax | Supported candidate | Clean installation, diagnostics and no-flag defaults |
| C++, JS and Python syntax | Supported subsets | Publish per-operation rows and independent expectations before R03 closes |
| Authored string, List and Map, shared generics | Supported candidate | Provider switch, identity and nested application replay |
| Independent LLVM via ordinary Clang | Supported candidate | Flag-free builds and rollback with the full C++ emitter absent |
| Threaded executor | Optional | Keep separate from default qualification |
| Twelve module profiles | Offline subset tested | Confirm live prerequisites and operation availability by distribution |
| Two mysqli packs | Unpublished in independent builds | Bridge or explicitly document restriction before support is claimed |
| Unique ownership as Element and whole result copies | Restricted | Preserve source diagnostics |
| WSL2, native model export, translated frontend | Pending scope review | No implicit compatibility claim |
| Automatic inference of constraints, general monomorphization, full uint64 arithmetic | Deferred | Outside the preview |

## Proposed next gate

1. Correct the shared test link inputs and narrow the hash relocation oracle. Replay both suites unchanged after the fixes.
2. Resolve the 27 inherited failures by cause, starting with the shared translated fixture. Track header isolation and mysqli contention separately.
3. Review private frontend scope, native bridges and the integration PR. Keep `7bfc8bc99` available, capture a green pre-switch reference and record each actual switch and rollback commit.
4. Switch only the provider with explicit C++ first. Repeat queue, library, failure and incremental checks. Then switch to independent LLVM with the same provider and ordinary Clang. Leave the executor opt-in.
