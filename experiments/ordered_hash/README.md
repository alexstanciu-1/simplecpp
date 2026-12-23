# Ordered hash production candidate

This branch preserves the measured implementation for integration review. The default SDK still uses its existing hash. The opt-in `scpp_ordered_hash_sdk` publishes the same source with the ordinary SDK calling convention. Only the standalone benchmark bundles the descriptors into its private context. Its direct-call timings do not measure installed clients.

## Reproduce

From the repository root on x86-64 Linux with PHP 8.5, Clang and LLVM 18 and libc++ installed, run

```sh
cmake --preset default
cmake --build --preset default --target scpp_standard_sdk -j4
bash experiments/ordered_hash/check.sh
SANITIZE=1 bash experiments/ordered_hash/check.sh
# Optional on an AVX2 host
AVX2=1 bash experiments/ordered_hash/check.sh
```

The check publishes [hash.phs](hash.phs) through the PHP compiler, verifies LLVM, and compiles the original emissions and [erased C++ control](erased.cpp) separately at -O2 without LTO. It compares all 45 checksums and runs [fault and ordering checks](fault.cpp). It prints the temporary output directory under build. Keep sustained timing on dev002. The two compiler outputs corresponding to the selected study inputs have SHA-256 digests

```
5fd4e97031d15daf97dbb0f81b3918bd72016aede43b09bda35ea3dc769c71fa  C++
4b3194461e14284cb738ae521f3cfd81e68012c26b7f915a9d578672b7d5ac19  LLVM
```

[Consolidated measurements](CONSOLIDATION.md) and [earlier results](RESULTS.md) include comparison variants and controls. Only the selected algorithm is maintained here. The driver uses one erased provider across five profiles. The optional SWISS reference requires external Abseil 20250127.1. No third-party sources or compiled artifacts are included.

## Integration map

- The authored algorithm keeps insertion order in dense buffers and stores 32 control bytes per probe group. It uses nonzero byte fingerprints, a cached full hash check, one packed hit/empty mask, 24/32 growth, and position repair with a rebuild for full groups. It retains public checks and stages key/value acquisition.
- Parser and preparation changes expose trusted study operations. Lowering borrows stable keys across restricted synchronous reads, observes checked slots directly, carries an explicit inline request, and retains the physical word layout for the index.
- The runtime-only control load consumes a checked 32-byte group starting at an element index. Preparation certifies integer storage and obtains the stride from Physical_Storage. Each emitter checks the initialized prefix before computing the address. Inline and wide headers are excluded. Word operations return the canonical language integer.
- In standalone benchmark mode both emitters bundle projected providers on exported methods. [bind.php](bind.php) reads the published method interfaces, generates the caller contexts, and pairs key hash and equality through the existing generic policy. The check compares both backend bindings. The selected word callback identities enable direct physical operations. Every other policy uses its real callbacks, even for an eight-byte key.
- LLVM helpers expose checked append, checked borrowed replacement, no-op truncate, deferred exception initialization and integer hashing. Only the benchmark and candidate package publishers enable SCPP_RUNTIME_PRIMITIVES. The host grants private operations to individual library source units. Their sorted identities participate in the binding digest.

## Installed SDK qualification

Run from the root with a fresh work directory on dev002. The differential matrix additionally needs all twelve modules enabled in the default build tree and their native reference archives built.

```sh
cmake --build --preset default --target scpp_ordered_hash_sdk -j4
tests=compiler/tests/compiler_capabilities/standard_collections
python3 -Bu "$tests/run.py" "$work/client" --ordered-hash --sanitize
python3 -Bu "$tests/r01_matrix.py" "$work" --ordered-hash
```

The candidate has a separate selection and work tree. Its source is an explicit build dependency. The standard SDK has no dependency on the experiment. Shared support, compiler emitters (including LLVM snippets), target facts and runtime publications are inputs to both builds. A no-op build republished neither SDK. Touching only the candidate republished only that SDK and preserved both pins. Each installed client also exercised object reuse, a field layout edit, clean equivalence and restoration.

On dev002 all 148 projects matched across the native reference and pinned candidate for C++ and LLVM (592 builds and executions). The isolated client suite passed both provider backends crossed with both application backends, with sanitizer and unwind checks. The C++ provider's new grouped-growth case ran separately on both clients. It tests 257 nested vector values, a snapshot, reserve, removal, reinsertion, order, clear and reuse. The LLVM provider shard was rerun after fixing the sanitizer runner's provider source directory. The clients used only installed artifacts.

Each provider published 11 vector and 12 hash methods plus three private algorithms. The 1, 4 and 8 layout trials retained the same provider set. Existing caller-side forwarding fixtures still report four concrete local functions. No provider monomorphization was enabled. Both ordinary SDK archives and the study link word equality from key_hash.cpp. Only the exact word callback identity permits a direct comparison.

## Portability and remaining limits

The qualified target is native x86-64 Linux, Clang 18 and 64-bit libc++. The compact header, little-endian word packing and Clang vector masks have no cross-target qualification. Baseline C++ and LLVM objects used pmovmskb without YMM registers. Optional AVX2 builds used vpmovmskb and YMM registers. Both builds and a baseline sanitizer run passed 45 checksums per arm, custom policy checks, injected failures and randomized operations.

The index caps growth at 2^26 groups of 32 slots so its 36 words per group plus header fit a compact buffer. At the public maximum of 2^31 - 1 entries one slot remains free. That upper band exceeds the usual 75% load. Its arithmetic was reviewed without attempting a multi-gigabyte allocation. Removal still repairs dense positions linearly. Requalify against newer compiler branches before merging. The earlier timing tables cover the private benchmark context before the SDK integration changes.
