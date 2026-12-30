# Retained incremental compilation through executable builds

Doc Status: supporting

The boundary is body preparation, source-unit lowering/emission, and native object
rebuilding. The `project` and `build` commands default to Lowered IR → LLVM
and accept `--ir-llvm` as an explicit spelling. Select `--ir-cpp` for C++ reference builds. Repeat `--native-model=NAME` to export
concrete models for supported native consumers. The bundle records the emitter
version and export set so switching either revalidates the generated output.
Pass `--native-model=NAME()` to publish a synchronous free function in the same native
model header. The boundary accepts by-value integers, booleans and shared class
handles, and returns those values or `void`. A handle for an unexported class is
opaque and remains typed by its declared class. Its native owner can be copied
or moved, and exposes `identity()` and `use_count()`. The caller includes the
published header and links the bundle's translation units with its own entry.
Both emitters accept `--optimize-function=NAME` for direct construction of eligible
vector entries in the selected free function. They use the same prepared destination
proof. A missing provider capability or an ineligible body uses ordinary append.
Generated reflection is disabled for every emitter. Both drivers reject a module requesting it before publishing output.

## Ownership and use

```php
$project = new Incremental_Project($application, $output_directory, new entry_target(31), llvm: false);
$report = $project->run();
// Host builds manifest.json translation_units with the existing Ninja writer, then runs the executable.
// Edit source files; retain $project and the native build directory.
$report = $project->run();
// Host updates the graph if membership changed and invokes Ninja again.
```

For retained LLVM emission pass `llvm: true` to the constructor.
When omitted, the first independent SDK session selects LLVM. A standalone
coordinator without such a session retains the checkout C++ convention.
The backend stays fixed for the lifetime of the coordinator. The C++ backend
alone accepts `native_models`.

`Incremental_Project` owns one current session and the last successfully published
`cpp_program_output` or `llvm_program_output`. App path, output directory and native target are fixed for its
lifetime. This is an in-process API; the existing frontend-only socket service and
full-build CLI/panel routes are not silently changed. Changing configuration/target
for a new build context should create a new coordinator. Dependency artifacts still
follow the existing manually-built boundary.

`preparation_work.changed_sources` is one deduplicated source-key set, separate from
pending bodies. Enqueuing a body marks its source. Successful frontend publication
also marks reparsed roots, including files containing only constants or globals.
The set survives successful body preparation, subsequent analysis generations and
publication failures. Only successful bundle publication clears it. Removed
sources disappear from the output inventory; they do not need a body or emission job.

After successful incremental preparation, touched current roots settle their existing
file-completion state. The coordinator creates the existing `prepared_entry` and
`prepared_program` handles. Old program handles reject retired sessions or pending
preparation. Facts remain on the AST; this does not create parallel prepared records.

`Lowered_Cpp_Program::emit()` accepts the prior bundle and changed-source set. It invokes the
existing unit emitter only for those sources (or a source with no prior output), and
reuses prior text for the rest. It still assembles the complete current manifest,
entry adapter and dependency link inputs. Regenerating one unit includes all its
functions, storage definitions, required forward declarations and includes.

`Cpp_Publication` preserves files whose text is identical. `Cpp_Bundle` stages replacements
and the new manifest under an exclusive bundle lock. It holds prior versions in
same-directory reservations until the manifest rename succeeds. This includes artifacts
withdrawn from the new inventory. A recoverable failure restores the previous files and
removes candidate output under that same lock. A restoration failure keeps its backup
and reports the path for recovery. The protocol covers cooperating readers and writers
through ordinary exceptions, with process-crash recovery outside this slice.

Native object names derive from stable generated source paths, so adding/removing a
source does not renumber surviving objects. The existing Ninja writer preserves an
identical graph and uses depfiles as before. The proof uses Ninja8, O2/g0, mold,
libc++, no PCH/LTO and the prebuilt runtime archive. Native compilation/link errors
are host failures, not preparation failures; retry Ninja or repair generated output
through the same coordinator. Do not report an old executable as a successful build.

## Declaration placement

[Generated source-unit headers](unit_headers.md) now hold function/global declarations
with external watchers. Local-only declarations stay in `.cpp`. Header planning follows
successful preparation and can make an unchanged provider eligible for emission when
its first/last external watcher changes. Linkage and language export rules are unchanged.

## Verification

`tests/incremental_executable.php` is a test-only line protocol around the production
coordinator. `tests/incremental_executable_native.py` keeps that PHP process resident,
edits files externally, reuses Ninja's objects and executes each successful result.
It checks all three flavors, exact preparation/emission/object counts, refreshed output,
no-op/no-link, constants, global initialization/types, function signatures, addition,
removal, declaration-only files, stale handles, parse/preparation errors, native failure,
failed publication with a newly added source, and recovery without lost emission work.

No-op still performs input metadata checks and existing declaration/import validation.
Emitted-text comparison may read generated files; source input change detection remains
mtime+size. The [PHP native-build host](native_build.md) can now run after this coordinator
in the same PHP process. The `build` CLI uses the existing full-build project cache;
it does not make that CLI a retained service. Function-level emission, output
transactions across process crashes and retained-service integration remain separate work.

## Recorded proof

The 2026-11-05 run passed 50 selected compiler regressions and the incremental, scalar
and unary native suites. The retained executable fixture verified
48 successful executable runs across cpp/php/js plus the expected failure/recovery
cases. Detailed timings, raw results and native logs are retained at
`build/incremental-executable-complete-proof/report.md`.

## Retained-state inspection

The separate [cleanup slice 1 inventory and verification tool](retained_state.md)
measures repeated successful edits without detaching session history. It changes no
production cleanup behavior and distinguishes intentional caches from retired syntax.

Successful output publication now calls [generation cleanup](generation_cleanup.md).
It releases previous-session and removed-source roots without changing valid caches.

[Failure cleanup](failure_cleanup.md) releases obsolete history after published-generation
failures while preserving current symbols, watches and pending retry work.

## LLVM text bundles

```sh
php compiler/main.php project app build/clang/native-layout/facts.json generated-llvm
```

This default emission path requires 31 signed native int value bits for the
existing entry adapter. This validates the entry contract only. Native toolchain
qualification, object selection and linking run in the [LLVM native build](native_build.md#llvm-native-builds).
Use a dedicated output directory. `--ir-cpp` and `--ir-llvm` are mutually exclusive.
`--force` bypasses reuse. `--optimize-function` uses the ordinary destination plans.

`llvm-manifest.json` maps logical source keys to stable text files and records
artifact SHA-256 digests, per-source adapter names, the optional shared
`runtime_bindings.cpp`, the native support archive source inventory, external
native files and link inputs. Independent SDK builds require empty adapter,
binding and native source inventories. In checkout development builds,
support paths describe inputs for a compatible
archive. The CLI does not build the archive. Consumers must hold the shared
bundle reservation through their last read. A writer stages changed files,
withdraws obsolete ones and commits the manifest last. An invalid manifest
fails closed. Use a fresh output directory to recover if ownership is lost.

The one-shot CLI checks project inputs, source bytes, embedded support text
and artifacts before reuse. A miss runs complete preparation and emission.
The retained path reuses byte strings and rendered adapter contributions.
It selects changed sources before lowering and rebuilds the adapter union
from live contributors. A changed entry or file-once slot map invalidates
all units conservatively. A retained no-op still validates published text.
Restart retained contexts when changing the compiler or support installation.

Run `python3 -B compiler/tests/retention/llvm_emission.py` for the focused check.
On dev002 use `--full` for archive, link, execution, reader locking and 64-unit
timings. Use `python3 -B compiler/tests/retention/equivalence.py --llvm` for
three-flavor retained equivalence, diagnostics and lifetime checks.
