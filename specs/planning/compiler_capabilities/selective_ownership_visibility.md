# Goal VI · Selective ownership visibility

Doc Status: planning

2026-12-17 · dev002 · Reference `a23503ff6` ([Goal V](ownership_llvm_retirement.md)) · [Build guide](../../../compiler/docs/native_build.md#ownership-visibility-and-the-archive-fallback)

## Review

Selective emission reduced total LLVM text by 23.2% on the 256-unit fixture. The optimized carrier objects were byte-identical to Goal V on both executors. The smaller input did **not** recover the ordinary Clang compilation cost seen in Goal V. The largest clear build win was on no-op builds with imports enabled. The native host no longer reads and scans IR a second time to discover helper calls.

## Implementation and evidence

1. **Inventory.** Ownership writes, direct calls, invokes, method and callable checks, returns, local and exceptional cleanup, record destruction, selectors, namespace-global destruction, generator captures and cleanup contribute references. The cursor clear operation takes a replacement function by address. The mixed fixture used six of eleven bodies in each of 32 units, the carrier benchmark eight. A coarse owner flag previously selected all eleven in both workloads.
2. **Publication.** The LLVM 18 [publisher](../../../compiler/06_native/llvm/visibility.cpp) retains native owner declarations alongside the selected definitions. A [build-time indexer](../../../compiler/06_native/llvm/index.py) splits the verified printer output, expands numbered attributes and records type and external dependencies. It targets this specific printer format. The [distributed index](../../../compiler/05_backend/emit_llvm/owner_fast_paths.json) replaces both distributed LLVM files. The parity check passed. The application never runs either publication step.
3. **Demand.** The [emitter](../../../compiler/05_backend/emit_llvm/owners.php) registers each symbol when rendering it. A direct reference wins over an address reference in either order. Destruction emitted while finishing the unit contributes before selection. No source rule, physical layout or native ABI changed.
4. **Assembly.** The emitter loads the index once on first use and walks selected entries in publication order. Address-only references get declarations. Calls and invokes can request bodies and supporting definitions. No helper dependency currently calls another selected body. If that changes, the index supplies its ABI declaration unless the application also calls it directly. The six-operation probe verifies order, deduplication and dependency closure. Local LLVM verification passed all 52 single-symbol direct/address modules.
5. **Incremental publication.** A retained source carries its direct calls. The [manifest](../../../compiler/05_backend/emit_llvm/bundle.php) seals the sparse per-artifact list and withdraws removed requirements on publication. Older manifests lacking the field require republication. The native host intersects the selection with the SDK inventory in policy order. Selected symbols, permissions and bundle digest still participate in the consumer key. The index itself participates in project reuse.
6. **Profiles.** Recommend disabled or `owners`. The latter selects allocation from a value, identification and unique destruction. The legacy last-owner symbol remains exported but is no longer an import candidate. `owners4` is equivalent to `owners`. For compatibility `owners3` retains its smaller selection and `owners-native` retains replacement permission. The canonical profile imports 96 bodies across the mixed fixture versus 288 with replacement. Distinct legacy behavior has not been removed.
7. **Correctness.** All 36 grouped runs with C++ controls passed across three fallback modes and three import modes. The lifecycle and saturation probes passed. Archive-only SDKs passed O0/O2/O3. An explicit missing bundle failed safely. All four profile names passed fresh-versus-retained artifact, demand and executable checks. Switching equivalent profiles reused all objects. The single-unit edit added and withdrew imports while the neighboring scalar unit remained reusable. A changed SDK invalidated four consumers out of 32. Invalid target, damaged bundle, retry, worker cancellation and interruption checks passed. The full emission comparison passed 13 generations.
8. **Measurements.** The figures below compare the same source workloads under Goal V and VI. Treat small timing differences as observations, especially for concurrent processes.

The final dev002 default suite passed 954/979 in 89.58 seconds at 24 jobs. The 25 failing names matched Goal V, including the existing compiler style failure. The ownership capture and lifetime check passed in 2.82 seconds in isolation. Local syntax, isolated LLVM verification, generated index parity on dev002 and whitespace checks passed.

## IR volume

| Input | Goal V | Goal VI | Change |
|---|---:|---:|---:|
| All 256 units, bytes | 908,178 | 697,074 | −23.2% |
| 32 owner units, bytes | 869,616 | 658,512 | −24.3% |
| 224 other units, bytes | 38,562 | 38,562 | unchanged |
| Optimization bodies | 352 | 192 | −45.5% |
| Single carrier unit, bytes | 50,988 | 45,904 | −10.0% |

All 32 owner units used allocation, identification, checked access, shared drop, weak retain, lock, weak drop, unique drop and take. Three are declarations in the baseline IR, six have visible bodies. The measurement harness independently checks direct references against the manifest after timing each build.

## Compilation and memory

Six alternating paired rounds on CPUs 0–15, eight jobs, O2, Clang 18, libc++, LLD, cached qualification, fresh objects. Each entry is a median in ms. Three separate 5 ms sampled runs measured peak object-worker RSS/PSS in MiB, excluding the PHP host and linker. Summed Clang RSS includes shared pages and depends on process overlap.

| Mode | Total before → after | Native | Objects | No-op | RSS | PSS |
|---|---:|---:|---:|---:|---:|---:|
| Clang | 1969.29 → 1980.78 | 1729.63 → 1741.56 | 1653.63 → 1663.05 | 33.32 → 32.91 | 465.16 → 470.64 | 168.88 → 152.83 |
| Threaded | 556.78 → 549.25 | 315.09 → 311.55 | 236.29 → 233.81 | 33.84 → 33.19 | 76.06 → 76.08 | 72.20 → 72.23 |
| Threaded, owners4 → owners | 538.19 → 528.29 | 297.61 → 290.85 | 218.04 → 214.61 | 37.38 → 34.15 | 77.79 → 77.78 | 73.98 → 73.93 |

The mixed executable remained 1,148,504 bytes without imports and 1,104,064 with the canonical selection. In the single carrier O3 control, ordinary Clang object compilation took 58.23 → 58.55 ms. Plain worker compilation took 53.21 → 52.78 ms with parsing at 1.41 → 1.35 ms. Optimization and code generation remained about 17.5 and 23.4 ms respectively. Removing unused text does little for the cost of optimizing reachable destruction paths.

## Execution

Median ns per driver call on CPU 7 across 20 rotated samples, 192 repetitions per sample, O3. The old and new LLVM units used the same driver, support and runtime. The canonical import column uses the current SDK. Its carrier object and stripped executable matched the retained Goal V owners4 artifacts byte for byte.

| Operation | Clang before → after | Threaded before → after | owners | owners-native |
|---|---:|---:|---:|---:|
| Shared copy | 26.04 → 25.92 | 25.84 → 26.08 | 21.05 | 21.11 |
| Shared class | 26.08 → 25.95 | 25.84 → 26.20 | 21.00 | 21.07 |
| Live lock | 26.22 → 26.18 | 26.13 → 26.36 | 21.13 | 21.32 |
| Expired lock | 26.23 → 26.20 | 26.06 → 26.31 | 21.13 | 21.32 |
| Unique move | 26.63 → 26.64 | 26.51 → 26.81 | 1.98 | 1.99 |
| Unique result | 33.83 → 33.87 | 33.67 → 34.00 | 26.25 | 26.41 |
| Shared result | 29.93 → 29.93 | 29.81 → 29.94 | 25.98 | 25.55 |

The unimported objects matched byte for byte within each executor. All four unimported stripped executables had the same SHA-256. The unrelated error workload varied from 48.33 to 53.52 ns on identical binaries, so that variation cannot establish a code-generation regression. Imports remain opt-in. The previously observed differences for unrelated small kernels persist, for example nested result at 4.19 ns plain versus 4.62 with imports.

## Code accounting

Against Goal V, compiler and build-host PHP added 92 and removed 99 lines. Removing the host scanner saved 27 net lines, and the remainder of PHP grew by 20. The offline publication indexer adds 54 handwritten lines. Existing C++ and CMake edits are line-neutral. This yields **47 more handwritten lines** across implementation and tooling, excluding tests, documentation and policy data. The SDK policy grew by one line. Generated distribution changed from 324 LLVM lines (10,926 bytes) to 155 JSON lines (12,331 bytes). Compact formatting accounts for some of the emitted savings. The body counts give a format-independent comparison.

## Reproduction

Use the [build guide](../../../compiler/docs/native_build.md#ownership-visibility-and-the-archive-fallback). Preserve the previous emitted carrier unit from `a23503ff6`. From a scratch directory with `root` pointing to the checkout run

```sh
python3 -Bu "$root/experiments/llvm_helper_imports/benchmark.py" emit
taskset -c 7 python3 -Bu "$root/experiments/llvm_helper_imports/integrated.py" retirement /path/to/goal-v-current.ll
python3 -Bu "$root/experiments/llvm_helper_imports/integrated.py" fixtures
python3 -Bu "$root/experiments/llvm_helper_imports/integrated.py" fallback
CXX=clang++-18 python3 -Bu "$root/compiler/tests/retention/llvm_imports.py"
CXX=clang++-18 taskset -c 0-15 python3 -Bu "$root/compiler/tests/retention/llvm_imports.py" --measure
```

For paired builds use the `sample` function from each revision with its own warmed qualification directory. Alternate checkout order each round. The last three fields of the Goal VI measurement report total IR bytes, owner-unit bytes and visible bodies.
