# Hash and generic lowering handoff

The branch `codex/sparse-buffer-swisstable` contains both studies, compiler changes, native support, tests, benchmark drivers and measured medians. The implementation checkpoint is `7f66ebe17`. The branch starts from the ordered candidate at `dd84a3314`, preserved separately on `codex/ordered-hash-optimizations`. The common baseline before the ordered work is `e3b3cc3b9`. Production defaults remain unchanged.

## What to use

| Component | State | Entry points |
|---|---|---|
| Insertion-ordered hash | Opt-in SDK candidate with grouped probes, dense iteration and removal repair. Use this for integration review where order is observable. | [Build](../ordered_hash/README.md), [algorithm](../ordered_hash/hash.phs), [qualification](../ordered_hash/CONSOLIDATION.md) |
| Sparse storage | Private runtime experiment. Control bytes govern liveness. The compiler selects a native owner in the private host binding. | [Contract](CONTRACT.md), [storage](sparse.hpp), [entry lifetime](entry.hpp), [checked native operations](abi.cpp) |
| Unordered SwissTable-style hash | Authored Simple C++ with thirteen shared methods. Its traversal order cannot substitute for ordered map semantics. | [Algorithm](table.phs), [binding](bind.php), [study](README.md) |
| Capability-based optimization | Opt-in compiler experiment. Both emitters select a physical path using equality and optional hashing from the same binder. An outlined fallback covers other providers. | [Lowering](../../compiler/05_backend/lowering/elements.php), [C++](../../compiler/05_backend/emit_cpp/generics.php), [LLVM](../../compiler/05_backend/emit_llvm/unit.php), [independent linear search](scan/scan.phs) |

## What the evidence supports

The compiler can produce near-typed C++ performance for integer lookup with provider visibility. At 4,096 integer pairs on dev002, LLVM hits took 4.64 ns, compared with 6.47 ns before selection, 4.70 ns for typed C++ and 4.33 ns for unordered Abseil. The compiler-generated variant uses the original exported interface. The handwritten dispatch wrapper remains a benchmark control. One authored body produces two physical paths shared across value layouts. See [measurements](policy.csv) and [repeat](policy_repeat.csv).

These figures measure the standalone unordered fixture. The ordered SDK, unordered fixture and installed application have different semantics or calling arrangements. Measure each separately. The [ordered comparison](../ordered_hash/CONSOLIDATION.md) includes an insertion-order sidecar for Abseil.

## Remaining integration decisions

1. Preserve insertion order for existing maps. Qualify sparse storage separately, including compiler-owned cleanup, general record projections, tombstone compaction and target portability. The [N1–N8 study](README.md#n1n8-sparse-ownership-and-physical-operations) qualifies two-field and reordered three-field products. General SDK lifetime integration, traversal costs and replacement remain open.
2. Keep the compiler policy disabled by default. [V1–V4](README.md#v1v4-without-lto) recovered the integer-hit gain without LTO in the private study. The following regression was observed in the earlier LTO comparison. LLVM string-key misses rose from 16.67 to 20.77 ns in the general workload. The repeat confirmed this. Investigate provider visibility and fallback overhead before widening eligibility.
3. Account for code size and caching. The two guarded methods added 1,072 text bytes in the measured LLVM build. The current heuristic counts structured steps and checks for a loop and equality projection. It does not establish hotness. Include optimization settings in incremental build identities before production use.
4. Keep physical storage and algorithm policy separate. The bitmap relocation option shares validation scratch and avoids an extra list allocation. It still needs a placement plan. Managed relocation, allocation and dense removal remain independent performance topics.

## Reproduce the final comparison

Use the [study prerequisites](README.md#reproduction), including matching libc++ and Abseil builds. Start with fresh build directories. Run from the repository root.

```sh
set -e
cmake --preset default
cmake --build --preset default --target scpp_standard_sdk -j4
s=experiments/sparse_hash
unset SPARSE_POLICIES SPARSE_SCAN SPARSE_DISPATCH SPARSE_SHARED_POSITION SPARSE_BY_VALUE SANITIZE
export REF=build/read1
OUT="$REF" bash "$s/build.sh"
SPARSE_SHARED_POSITION=1 OUT="$REF/shared" bash "$s/build.sh"
SPARSE_SHARED_POSITION=local OUT="$REF/local" bash "$s/build.sh"
OUT="$REF" bash "$s/read.sh"
OUT="$REF" bash "$s/candidate.sh"
OUT="$REF" bash "$s/dispatch.sh"
export OUT=build/policy3
SPARSE_POLICIES=1 bash "$s/build.sh"
bash "$s/policy.sh"
```

For sustained measurements on dev002 use a separate disposable directory for each run. Copy the policy directory's executables matching `*-bench`, `*-general`, `*-control`, `scan-*` and its `policy.py`. Run `taskset -c 14 python3 policy.py` there and repeat on another available CPU. The script writes raw samples and medians locally. Build products, external dependencies and disposable timing directories are excluded from Git.

The [detailed study](README.md) records sanitizer coverage, controlled variants, assembly observations and limits. Prebuilt support archives were uninstrumented. The optimization-disabled generated hash sources matched the baseline byte for byte in the last compiler experiment.
