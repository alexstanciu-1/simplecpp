# Ordered hash production candidate

This branch preserves the measured implementation for integration review. The default SDK still uses its existing hash. Only this experiment's publisher enables the study ABI and compiler optimizations. Do not mix the generated study exports with ordinary clients.

## Reproduce

From the repository root on x86-64 Linux with AVX2, PHP 8.5, Clang and LLVM 18 and libc++ installed, run

```sh
cmake --preset default
cmake --build --preset default --target scpp_standard_sdk -j4
bash experiments/ordered_hash/check.sh
SANITIZE=1 bash experiments/ordered_hash/check.sh
```

The check publishes [hash.phs](hash.phs) through the PHP compiler, verifies LLVM, and compiles the original emissions and [erased C++ control](erased.cpp) separately at -O2 without LTO. It compares all 45 checksums and runs [fault and ordering checks](fault.cpp). It prints the temporary output directory under build. Keep sustained timing on dev002. The two compiler outputs corresponding to the selected study inputs have SHA-256 digests

```
378c93b6fca34560df612b36bf14b33372b38f8042e511b3eff0aeefef300ab3  C++ cpp-tags-avx
d08952cf3e97276977793b07fde4f8126875e93f725478d4214b8e47d5051bfa  LLVM llvm-pick-avx
```

[Measured results](RESULTS.md) include comparison variants and controls. Only the selected algorithm is maintained here. The driver uses one erased provider across five profiles. The optional SWISS reference requires external Abseil 20250127.1. No third-party sources or compiled artifacts are included.

## Integration map

- The authored algorithm keeps insertion order in dense buffers and stores 32 control bytes per probe group. It uses nonzero byte fingerprints, a cached full hash check, one packed hit/empty mask, 24/32 growth, and position repair with a rebuild for full groups. It retains public checks and stages key/value acquisition.
- Parser and preparation changes expose trusted study operations. Lowering borrows stable keys across restricted synchronous reads, observes checked slots directly, carries an explicit inline request, and retains the physical word layout for the index.
- Both emitters bundle projected providers on exported methods. [calls.inc](calls.inc) freezes the measured projection order. Null hash and equality callbacks denote the tested integer policy. Replace those conventions with validated capability metadata before a production ABI change.
- LLVM helpers expose checked append, checked borrowed replacement, no-op truncate, deferred exception initialization and integer hashing. S7_APPEND, S7_WIDTH, S7_TRUNCATE, S7_PENDING, S7_HASH and S9_WRITE select the measured options inside the study. Use standard compiler configuration and cache dependencies for a production rollout.

## Before enabling by default

Reconcile with ongoing shared generic and installed SDK changes since e3b3cc3b9. Generate caller projections from the interface, verify target layout and hash equivalence, and qualify the borrow proof, exception paths, aliasing and allocation failure. Replace temporary intrinsic names and remove unused experimental alternatives. Exercise the full collection API, SDK publication and incremental consumers across all supported types and targets. The benchmark calls the provider directly and times dense traversal in the driver. Its vector-shaped payloads do not qualify arbitrary nested source programs. The prototype retains a conservative reserve limit and uses a linear correction pass on removal.
