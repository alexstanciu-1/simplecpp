# RT6 — Allocation and physical primitives

Doc Status: planning

[Plan and baseline](rt6_audit.md). On dev002, clean default CMake presets, Clang 18, staged libc++ 18, PHP 8.5, 24 test jobs. The baseline was exported from `3e2685a67` without unrelated working tree changes.

## Checkpoint 1

The first run passed 986/990. Regenerated the private authored string include and updated the three generator snapshots. Compared all 129 accepted runtime inventories against the prior snapshots. Only the new physical storage header and inventory changed. All four failed gates then passed. The full runtime generator replay also rejected 244 negative cases.

The [provider fixture](../../../compiler/tests/compiler_capabilities/rt6/storage.cpp) passed ordinary and ASan/UBSan builds. It wraps all six allocation and release symbols. Empty capacity, invalid alignment and overflow make no requests. Forced first and second sparse allocation failures leave an empty destination and no live region. Failed dense growth preserves the prior block and value. The existing compact lifetime fixture passed sanitizers including inline spill, managed rollback and 64-byte alignment. Installed sparse tests passed four variants for all four publisher/consumer pairs. Installed ownership tests passed all four pairs including no-op, changed layout, clean and reverted compilation.

Compact benchmark medians at 4,096 elements, five builds and 21 measured executions, no LTO. Both checkouts used the default archive set with the unused optional JSON archive omitted from the benchmark driver.

| Build | Lower and emit ms | Native and link ms | Integer ns | Byte ns | Prepared byte ns | Managed ns |
|---|---:|---:|---:|---:|---:|---:|
| Baseline C++ | 2.152 | 306.16 | 0.743 | 1.387 | 1.194 | 105.60 |
| RT6 C++ | 2.193 | 309.79 | 0.735 | 1.179 | 1.195 | 106.84 |
| Baseline LLVM | 1.905 | 95.36 | 0.357 | 0.256 | 0.244 | 109.35 |
| RT6 LLVM | 1.925 | 98.32 | 0.363 | 0.464 | 0.242 | 109.80 |

LLVM optimized application IR was identical after removing the two filename lines. A controlled relink inserted 16 bytes of text before the unit. Over nine repetitions the RT6 byte loop moved from 0.462 to 0.255 ns, with the baseline moving from 0.255 to 0.242. The original slowdown is reproducible and sensitive to code placement. No production padding or flag changes.

## Checkpoint 2

The [pending block](../../../compiler/05_backend/native/owner_support.hpp) holds the single unpublished allocation obligation for the exact and dynamic paths. Its nonthrowing header initialization precedes payload construction. Throwing construction unwinds the guard. Publish only after construction succeeds. Retire completed fields through existing evidence, then dispose once with the original alignment. The separate control uses class allocation functions and the independent byte-array pair. Foreign callbacks retain their own disposal rules.

The private exact bridge accepts the two possible LP64 offsets, 8 and 16. The formerly unchecked intermediate offset 9 fails before allocation. The [archive crossing test](../../../compiler/tests/compiler_capabilities/rt6/owners.cpp) verifies invalid sizes, throwing construction, last strong and delayed weak releases and ordinary unique disposal against the checkout and both installed archives. Rebuilding the LLVM visibility index moved one declaration in publication order. Every body and dependency was identical. Four exact drop/replace bodies still inline ordinary delete, matching the fixed provider. The main branch exact allocator is an archive declaration. No O2 side-branch allocation body was imported.

The threaded executor passed validation, interruption and recovery, O0 through O3 and switching. All four import profiles passed clean and incremental checks including replacement, withdrawal, damaged SDK and archive-only fallback. Both backend traces matched B2RXD1B1Y and D1D2D3D4rollback with and without sanitizers. All four installed publisher/consumer pairs passed sanitized execution and no-op, changed, fresh and restored builds. Both backends matched baseline allocation CSVs exactly across seven workloads, including 16 requested bytes for a tiny exact owner and 136 retained for the large expired owner.

### O3.1 handoff

For the isolated prototype only, use a zeroed eight-byte typed header with 32-bit fields at offsets 0 and 4. Supply checked aligned prefix, payload extent and block alignment to pending_block. Use storage only for inactive construction and project live payloads after publication. The runtime policy owns expiry and pool state. Keep the saved index across callbacks and reacquire by index. The escaping edge needs its own one-shot entry before the rollback label in [construct_members](../../../compiler/05_backend/lowering/methods.php#L214). The existing label also receives the ranked loop back-edge. Constructor-local callbacks see a zero strong count. Caught exceptions that resume construction must preserve the observation. The production compiler has no pool action on that edge. Keep RT2B and the production ABI unchanged.

## Ownership measurements

RT2B driver on dev002, nine measured rounds of 200,000 iterations per case after warmup. Separate counter executable. These are sequential baseline and checkpoint 2 runs with alternating backends inside each run. They predate the final equivalent two-offset predicate used to avoid an extra population-count dependency in the experimental side publisher. Values in ns per operation.

| Case | Baseline C++ | RT6 C++ | Baseline LLVM | RT6 LLVM |
|---|---:|---:|---:|---:|
| Tiny | 20.65 | 15.97 | 26.92 | 24.40 |
| Class | 17.24 | 16.77 | 22.98 | 24.80 |
| Copy | 17.98 | 17.83 | 24.77 | 26.25 |
| Lock | 18.01 | 17.49 | 24.42 | 26.60 |
| Managed | 67.87 | 65.69 | 67.57 | 65.47 |
| Cast | 12.01 | 14.14 | 24.82 | 26.43 |
| Expired | 12.10 | 12.32 | 16.51 | 18.21 |

Some runs slowed, particularly C++ cast and LLVM expired. Treat these as follow-up measurements. The two samples of compile and link wall time including emission were 649 → 639 ms for C++ and 304 → 312 ms for LLVM. The counting executables' text sections grew by 420 and 1,132 bytes respectively. No overall speedup is established.

## RT6.4 isolated proof

The [retained fixture](../../../compiler/tests/compiler_capabilities/rt6/retained.cpp) binds [authored observation words](../../../compiler/tests/compiler_capabilities/rt6/pool/ops.phs) to test-only native storage. Both C++ and LLVM execute the word operations. A C++ test driver supplies the header, managed over-aligned member, protected projection and lifecycle events. It uses an eight-byte header, 16-byte observer and four-byte words. The 64-byte-aligned member requires padding before the payload. The explicit test pool always grows by index and does not implement a production free list.

Ordinary and ASan/UBSan/leak builds passed with completed destruction and injected rollback, nested pool growth, overflow, expired copy and transfer, and a substituted live address under an expired position. The latter models address reuse deterministically. The first optimized projection loaded the owner address unconditionally then selected null, despite the sanitizer run passing. A single volatile pointer-field read in the test kept the load inside the valid branch. The IR check now rejects speculation. Clang 18 x86-64 showed the expired path returning zero before the load. This is a private test constraint, with no atomics or production volatile accesses.

The independent optimization branch replayed its ordinary reentry witness from `9bc6ae8bc`. The main track repeated `21:21:321` on all four installed pairs, ordinary and sanitized. In the independent staged experiment `0f747d4cb`, a one-shot edge called authored expiry before ranked member cleanup. Both emitters showed expiry counts `010` for success, escaping failure and recovered failure respectively. These throwing witness runs retained the existing libc++abi allocator mismatch suppression. The storage and retained fixtures run without that suppression. The staged experiment uses RT2B callback transport. Neither experiment supplies a production weak ABI.

## Remaining boundaries

- The metadata validator accepts one fixed C++ provider. Its generated header travels in the SDK file inventory and the compiler's header cache. The [cache fixture](../../../compiler/tests/compiler_capabilities/rt6/cache.php) verifies rejection and recovery on both SDKs. The malloc/free service remains a separate probe. Supporting another allocator will require an implementation, requalification of matching LLVM helper bodies and rebuilding dependent archives.
- Native reference vector storage and concrete index helpers retain their own allocation families. Cursor arrays, exception objects, task frames and foreign handles keep their existing lifecycle boundaries. No process-wide allocator substitution was attempted.
- RT7 needs a reviewed private binding for retained projections, an explicit observation domain and safe transfer of split weak handles. Exact and dynamic production owners retain RT2B delayed weak disposal. Pointer-only unique and the indexed pool remain candidates pending review.

## Integrated verification

Final default preset on dev002 passed **991/991** in 93.13 s with 24 jobs. An earlier run overlapped a file transfer and three PHP processes read a partial generator file. All three passed on retry and the complete fixed-tree run was green. The installed sparse replay also passed all 16 combinations with instrumentation. Both final SDKs passed provider pin and cache recovery checks, cross-archive owner tests and the four ownership edit/recovery pairs.

Reproduce from a built checkout on Linux LP64 with the default numeric module. For the SDK checks supply a fresh workspace with `sdk-cpp` and `sdk-llvm` publications and corresponding sanitized publications under `san/`.

```bash
t=compiler/tests/compiler_capabilities
bash "$t/rt6/storage.sh" -fsanitize=address,undefined -fno-sanitize-recover=all
bash "$t/rt6/owners.sh"
bash "$t/rt6/retained.sh"
for mode in cpp llvm; do
    sdk="$work/sdk-$mode"
    php "$t/rt6/cache.php" "$sdk" "$work/cache-$mode"
    bash "$t/rt6/owners.sh" "$sdk/$(cat "$sdk/current")"
done
python3 -B "$t/rt2b/installed.py" "$work" --sanitize
python3 -B "$t/rt2/installed.py" "$work" --sanitize
cmake --build --preset default --target scpp_llvm_executor scpp_llvm_helpers scpp_check_owner_visibility
python3 -B compiler/tests/retention/llvm_executor.py
python3 -B compiler/tests/retention/llvm_imports.py
```
