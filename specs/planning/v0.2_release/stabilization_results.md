# Pre-switch stabilization S1–S8

Doc Status: planning

[Roadmap](README.md) · [Checklist](checklist.md) · [Original baseline](release_baseline.md) · [Failure inventory](baseline_failures.tsv)

The original measurements remain at `7bfc8bc99`. Work started at the planning checkpoint `33ae0b7b9`. The two clean verification trees used the same tracked revision `18f542af8`, excluding the historical archive. Provider selection, backend selection, source permissions and the on-demand boundary stayed unchanged.

## Verification

On dev002 (Ubuntu 24.04 x86-64, PHP 8.5.12, Clang 18.1.3), configure and build each profile from the root with the default preset, eight build jobs and `ctest --preset default -j24`. Use the [baseline module list and staged dependencies](release_baseline.md) for the wide build. Both builds used the staged libc++ include path. Run the suites sequentially. Wall times describe these runs only.

| Profile | Original | Stabilized | Previously failing names now passing | Wall time |
|---|---:|---:|---:|---:|
| Default | 965/986 | 986/986 | 21/21 | 99.88 s |
| All twelve modules | 1,010/1,056 | 1,056/1,056 | 46/46 | 119.78 s |

Compared distinct passing names against the TSV for each profile. The profiles overlap. The earlier remote checkpoint `3d031e59f` also passed the default suite in 98.37 s. Separate SDK publication overlapped the final default run.

## Installed verification and decisions before R01

The fresh LLVM collection publication pinned `dae0f0e4f106ff076c544fce9427d826779da8c2a5ed4fa2a8a12f7dfc76ca1d` with 23 shared methods. All six [queue configurations](release_baseline.md#r01-and-r02-probes) matched the original generated file counts, normal output and two error exits. All six reused the second build. Independent LLVM emitted three IR units and zero C++ units. Checkout LLVM still emitted one of each. Negative tests rejected an omitted independent backend flag, incorrect pin and reuse of the other backend's directory. Original directories remained reusable.

Both backends passed the source library, package after source removal and source-to-package reuse checks. Indexed JSON passed C++, LLVM and independent LLVM. A consumer stripped of the C++ emitter, native sources and headers passed retained versus fresh IR, failure recovery, no-op and indexed JSON checks.

Review the translated native frontend separately. The independent package still rejects its raw custom toolchain, and removing those flags exposes an incompatible dependency closure on both backends. Decide whether to retain this tool solely for development. The two unpublished mysqli packs, provider selection, backend selection, integration PR and rollback rehearsals remain open. No switch was made.

## Changes by cause

1. **S1** — Backend test drivers link the published LLVM support archive built with the test targets. All 14 affected wide cases use the normal build. No diagnostic object was injected into the runtime.
2. **S2** — The relocation proof checks the function header and four nullable hash entries against their metadata owners, and checks unrelated registry text for drift. Both relocated and shared variants remain covered.
3. **S3** — The translated fixture extracts results before use. The retained observers and native driver follow the current scalar symbols and vector recipe. The 17 retained tests share the repaired input.
4. **S4** — Extract the CSV stream and grant the selector fixture JSON. Resume decoding from a started reader and use published bulk readers where available. Transfer owned record snapshots while preserving pending authored drops. The JSON test covers local extraction, forwarding, forbidden result parameters, all three native growth paths, nullable access and absent payload failure. Copy counters check both zero unintended copies and deliberate copies. Borrowing a native nullable vector for an immediate method is limited to the proven argument forms.
5. **S5** — Check the profile-dependent scalar header dependency explicitly. The [generator review](../../../tools/api_generator/README.md#release-baseline-fixture-review) records the historical replay and reviewed CLI, runtime and scalar corpus changes. The CLI keeps 17 accepted and 37 rejected inputs.
6. **S6** — Isolate two host-library allocation proofs from injected libc++ headers. Native qualification selects its standard library explicitly. For mysqli, read the completed log and distinguish a different session's delayed quit from commands on the measured connection. Five isolated repetitions passed. This does not publish additional mysqli operations.
7. **S7** — The style pass addressed 444 findings across 64 files. Check member token preservation and surrounding statements independently of ordering, preserve property order and lint the PHP. The full style check passed across 540 files.
8. **S8** — Repeat both suites and exercise installed consumers, retained state, recovery and package reuse separately.

## Implementation evidence

Counts compare `33ae0b7b9..18f542af8`. Pair additions and deletions within each zero-context hunk as changed lines. Count the remainder separately. Documentation includes the generator review and excludes this subsequent report.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler including translated example | 718 | 92 | 403 |
| Tests including frozen evidence | 301 | 990 | 214 |
| Runtime and SDK | 19 | 2 | 2 |
| Build | 6 | 3 | 0 |
| Documentation | 20 | 2 | 0 |

Member ordering accounts for much of the compiler diff. The style commit alone accounted for 668 added, 49 changed and 401 removed compiler lines by this method. Three isolated worktrees covered fixtures, generator evidence and style. The coordinator integrated and checked their changes, and completed the JSON repairs. Parallel work separated independent reviews. No serial control was run to quantify speedup.

For eligible unstaged aggregate calls, [record extraction](../../../compiler/05_backend/lowering/optional_records.php) checks success before transferring the payload.

```php
$this->function->define(scalar_opcode::carrier_checked, [$this->carrier_success($operand), 0]);
$this->transfer_success($target, $operand->slot, true);
```

The [field commit](../../../compiler/05_backend/lowering/record_values.php) reuses the existing replacement instruction for owned storage.

```php
$operation = $owned ? scalar_opcode::collection_move_replace : scalar_opcode::collection_assign;
```
