# C3 — Compact string transfer and comparison results

Doc Status: planning

[Audit](string_c3_audit.md) · [C2 baseline](string_c2_results.md) at `7d57174ef`. Measurements on dev002, x86-64, Clang/LLVM 18, libc++, -O2, CPU 6, no LTO. The compact provider stays in the isolated SDK. Its private manifest adds a whole-append role and requires a matching SDK generation. Production string ABI, provider choice, public operations and build defaults are unchanged.

## Implementation and evidence

1. C3.1 supplies fresh move construction, live move, live copy replacement and literal assignment through the existing SDK special members. The [grouped consumer](../../../runtime_next/string/tests/transfers/ops.phs) covers a returned string and a writable alias changing the left operand, comparisons in both directions, embedded zeros, short circuiting and a later bounds failure.
2. C3.2 lets preparation authorize borrowing a direct local with identity conversions across an inert direct local or literal. Conditions and spaceship consume the same decision. Other left operands keep their snapshot. The IR check requires one explicit copy in the ordinary consumer and one snapshot in the mutation test. The right literal still constructs an owned temporary. The current comparison ABI accepts two string objects. Skipping construction also removes a possible allocation failure. A span contract and its failure semantics need agreement first. Switch labels and arbitrary effect analysis are outside this change.
3. C3.3 uses the generated integer family strategy on seven normalized integer types. Both emitters compare evaluated words directly, including signed extremes, without subtracting the operands. No uint64 extension. The two static numeric adapter sites in the LLVM provider disappear, including the loop call. The inventory fixture now links its generated adapter file only when emitted.
4. C3.4 moves whole append inside the PHS provider, retains the range method and gives the facade unnamed padding. The byte constructor acquires storage before publishing the header, with statically nonthrowing default construction. Both providers lost the temporary record alloca and 16-byte header memcpy in optimized IR. The payload copy remains. Empty construction allocates nothing.

## End-to-end consumer

[Workload](../../../runtime_next/string/tests/consumer/use.phs) with one million calls per sample. [Interleaved replay](../../../runtime_next/string/tests/stages.py) of the actual stage binaries, one warmup and nine timed samples, separate operator new counters. Provider first. Each column gives median ns/call. The penultimate column isolates whole append and padding before direct construction.

| Provider / client | C2 | Transfers | Borrow | Integer | Append | Final | Final Q1–Q3 | Executable bytes C2 → final |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| C++ / C++ | 120.55 | 118.56 | 89.40 | 90.27 | 87.57 | 73.14 | 72.44–74.75 | 25448 → 25600 |
| C++ / LLVM | 134.40 | 130.61 | 97.97 | 97.84 | 93.64 | 78.45 | 77.27–78.77 | 26480 → 26856 |
| LLVM / C++ | 130.10 | 129.88 | 98.55 | 93.31 | 91.49 | 75.57 | 75.32–75.87 | 25624 → 25520 |
| LLVM / LLVM | 142.31 | 139.55 | 106.45 | 99.72 | 98.53 | 82.08 | 81.47–83.33 | 30744 → 30872 |

All four pairs measured 6, 6, 4, 4, 4, 4 allocations respectively. The four remaining acquisitions are the initial literal, independent copy, self-append growth and comparison literal. The noinline std::string reference measured 15.23 ns (14.09–15.75), zero allocations, 17456 bytes. This short case fits native inline storage.

Clang -O2 consumer IR before and after the comparison and facade changes, prior to linking the provider. Both go from five to three logical slots. Consumer stride remains 24 bytes around the 16-byte owned payload. The assembly figure is the stack subtraction excluding register saves.

| Client | Emitted source bytes | Optimized IR bytes | Stack bytes | Static SDK calls incl. cleanup | Successful path | Copy sites |
|---|---:|---:|---:|---:|---:|---:|
| C++ | 1245 → 1193 | 9388 → 6960 | 96 → 80 | 22 → 15 | 17 → 12 | 3 → 1 |
| LLVM | 3352 → 2779 | 4646 → 3786 | 120 → 80 | 20 → 14 | 16 → 12 | 3 → 1 |

Successful path counts follow the executed branch through both successful comparisons, including normal destruction. Additional static sites include exceptional cleanup. LLVM hides the preliminary size call inside its old append wrapper. IR text sizes include path metadata.

## Visibility experiment

[Harness](../../../runtime_next/string/tests/visibility.py) regenerates a matching SDK, verifies generation and headers, links provider and facade IR and uses the existing executor's digest-checked available-externally imports. No target attribute stripping or forced inlining. The fallback archive is linked in all cases. Small selects size, checked read and comparison. All selects the eight directly referenced entry points, leaving lower-level runtime dependencies external. Zero SDK relocations does not mean zero native calls.

| Provider / client | Executor base / small / all ns | Object generation ms | Object bytes | SDK relocation sites |
|---|---|---|---|---|
| C++ / C++ | 73.22 / 70.53 / 56.35 | 14.62 / 23.12 / 38.14 | 2856 / 5728 / 9112 | 15 / 12 / 0 |
| C++ / LLVM | 79.06 / 72.50 / 57.85 | 17.38 / 23.93 / 35.30 | 2600 / 6176 / 9008 | 14 / 11 / 0 |
| LLVM / C++ | 77.25 / 71.40 / 60.37 | 14.30 / 23.56 / 35.61 | 2856 / 3504 / 8792 | 15 / 12 / 0 |
| LLVM / LLVM | 82.28 / 75.23 / 57.93 | 13.65 / 23.69 / 36.66 | 2600 / 3992 / 8600 | 14 / 11 / 0 |

All twelve configurations checked results and four allocations. Object time includes tool startup, reading the prebuilt IR, digest work and writing an object, median of three after warmup. C++ input already passed through Clang. Bundle preparation, frontend and link are excluded. Bundles were 29804 / 34068 bytes, full-import executables 25600 / 24776 bytes by provider. ThinLTO was unnecessary. Keep this experiment opt-in. The cost and larger objects warrant a separate multi-unit study before publishing any sidecar or incremental import policy.

## Long comparisons and allocation workloads

[Prefix test](../../../runtime_next/string/tests/prefix.cpp), 4096-byte operands constructed before timing. A mismatch uses unsigned 255. Median ns/comparison. The byte loop remains scalar even after removal of numeric calls.

| Common prefix | Native | C2 C++ | Final C++ | C2 LLVM | Final LLVM |
|---:|---:|---:|---:|---:|---:|
| 0 | 2.86 | 1.54 | 1.54 | 3.56 | 2.20 |
| 7 | 2.92 | 5.74 | 5.71 | 14.06 | 6.87 |
| 127 | 3.29 | 80.66 | 80.81 | 204.08 | 92.08 |
| 4095 | 38.39 | 2269.70 | 2255.02 | 6304.73 | 2712.27 |
| Equal | 38.17 | 2261.54 | 2258.23 | 6305.41 | 2707.05 |

[Private SDK driver](../../../runtime_next/string/tests/bench.py), ns/iteration in native / C++ / LLVM order. Each includes copy, observation, length, checked read and destruction. Append uses the full range. Push reserves then adds 32 bytes.

| Bytes | Copy | Append | Push |
|---:|---|---|---|
| 8 | 1.32 / 17.83 / 18.06 | 8.11 / 40.48 / 41.57 | 130.37 / 98.72 / 98.13 |
| 22 | 1.34 / 17.54 / 17.89 | 19.01 / 40.29 / 41.25 | 130.07 / 98.18 / 97.94 |
| 23 | 13.67 / 17.59 / 17.82 | 30.12 / 39.71 / 41.11 | 141.41 / 98.12 / 97.64 |
| 128 | 13.94 / 17.57 / 17.86 | 30.18 / 39.78 / 41.25 | 141.25 / 101.67 / 99.36 |
| 4000 | 65.77 / 70.08 / 69.63 | 184.38 / 197.34 / 196.27 | 241.74 / 214.45 / 208.48 |
| 4096 | 994.91 / 74.95 / 72.10 | 2977.39 / 209.35 / 208.11 | 2110.35 / 225.21 / 215.77 |
| 4200 | 58.79 / 62.91 / 62.52 | 172.51 / 184.21 / 185.23 | 230.10 / 194.50 / 191.77 |

Treat the native 4096 anomaly separately. SDK copy / append / push use 1 / 2 / 2 allocations across these sizes. Native uses 0 / 0 / 1 at 8, 0 / 1 / 1 at 22 and 1 / 2 / 2 above 22. Clean SDK build medians were 684 / 750 ms, archives 33168 / 43620 bytes. Compiling and linking the private driver took 976 / 951 / 951 ms (native / C++ / LLVM). Host contention affected separate runs. Use within-run comparisons.

## Verification and reproduction

On dev002 use a scratch directory under the user's home, the default build and the optional scpp_llvm_executor target. Run from the repository root with TMPDIR set to scratch.

```bash
sdk=runtime_next/string/tests
bash "$sdk/boot.sh"
bash "$sdk/run.sh" "$TMPDIR/release"
SANITIZE=1 bash "$sdk/run.sh" "$TMPDIR/san"
bash "$sdk/recovery.sh"
taskset -c 6 python3 "$sdk/visibility.py" "$TMPDIR/release"
taskset -c 6 python3 "$sdk/bench.py" "$TMPDIR/release"
taskset -c 6 python3 "$sdk/prefix.py" "$TMPDIR/release"
```

For cross-version prefix runs place the matching package.php and provider.json in each historical output root's sdk directory. Pass multiple roots to prefix.py. Pass roots containing the loop binaries to stages.py.

Both bootstraps passed. All four backend pairs passed release and ASan/UBSan, both allocation-failure runs and both recovery/stale checks passed. The direct ordering tests include all seven integer types and signed 64-bit extremes. The full default run had 987/997 passes. Three environment-sensitive checks passed in isolation and the inventory fixture passed after the harness fix, as did sorted key vectors. This leaves the same six failures as C2 (compiler_style, compiler_mysqli_native, compiler_json_native, generator_parity, runtime_family_contract, scalar_contract). No additional normalized style findings. The final SDK-only byte constructor and width fixtures were rechecked with focused release and sanitizer runs.

Next discuss checked byte-range comparison, observable literal allocation failures, and import budgeting. Inline storage, a production string migration and changing the public slot remain separate decisions.
