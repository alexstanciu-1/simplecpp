# Unordered sparse hash study

The experiment is private to this worktree. The ordered SDK provider remains unchanged. See [storage invariants](CONTRACT.md), [Simple C++ algorithm](table.phs), [storage](sparse.hpp), [entry composition and relocation](entry.hpp), [native leaves](abi.cpp), [handwritten control](hand.hpp) and [fixture binding](bind.php).

## Boundaries

The host grants buffer operations only to the experimental module. An experimental private field projection carries a separate layout for sparse_buffer<Entry<K,V>>. The host resolves the declaration's generic components, composes one record descriptor per layout and passes it through the ordinary projected context. The fixture accepts two direct generic fields in key/value order. This private interface is not an installable SDK contract. The native caller owns final cleanup and supplies the specialized type bindings. Neither emitted provider specializes the algorithm. There are eight shared methods in each, including the group observation used for testing.

Controls use 0–127 for tags, 128 for empty, 254 for a tombstone and 255 for the sentinel. Fifteen trailing clones permit an unaligned 16-byte group read. A snapshot holds four masks for hits, empty, deleted and occupied. Live slot checks consult the current primary control. Simple C++ owns the triangular group probe, tombstone selection, growth and placement. The group operation is emitted directly as vector operations. The other checked primitives still call shared native support. The initial prototype uses entry-specific primitives for borrowing the first field for equality and hashing, inserting two fields, and replacing the second field. General projection APIs remain future work.

The header occupies 24 bytes. A separate dense 16-byte plan header makes the study owner 40 bytes. Growth temporarily needs an eight-byte plan per destination and a validation byte per old slot. This scratch is distinct from the authoritative occupancy bytes. The plan is built while the source stays live, checked for unique complete coverage and then applied with nonthrowing relocation and internal release. A failed operation may retain private plan storage until retry or owner destruction. Deletion always leaves a tombstone. There is no tombstone compaction policy or small-table optimization yet. Layout qualification is limited to the tested x86-64 Linux Clang 18 target.

## Reproduction

Use a fresh output directory per build, the standard SDK and Abseil 20250127.1 built with the same libc++ toolchain. AB_BUILD and AB_INCLUDE select the Abseil build tree and source root. The default paths assume sibling directories relative to the checkout.

```sh
cmake --preset default
cmake --build --preset default --target scpp_standard_sdk -j4
s=experiments/sparse_hash
OUT=build/sparse-san SANITIZE=1 bash "$s/build.sh"
OUT=build/sparse-san SANITIZE=1 bash "$s/checkpoint.sh"
OUT=build/sparse bash "$s/build.sh"
OUT=build/sparse bash "$s/bench.sh"
```

On dev002 run the copied run.py alongside the seven benchmark executables on a pinned CPU. No post-emission rewrites, forced ISA extensions or ThinLTO. The compiler emits the same probe for all layouts. The by-value controls change only the source declaration through the private publisher.

## Evidence

Both emitters passed 8,192 group observations against scalar expectations, invalid boundaries and tags, 40,000 randomized mutations each and forced full-hash collisions across wraparound and deletion. The native suite tested over-aligned records, acquisition failure in a second field, copy rollback, ordinary retirement, invalid plans and transfer without logical retirement. C++ and the harness used ASan and UBSan, LLVM used ASan and opt verification. Prebuilt support archives are uninstrumented.

[Paired repeat on CPU 15](median.csv) and [first paired run on CPU 8](paired_busy.csv) each contain medians from 15,190 checksum-verified timings on shared dev002. Each run shuffled seven arms at 256 and 4,096 entries with one warmup and 31 measured repetitions. Compare within runs. CPU load varied and neither run had guaranteed core isolation. [Initial five-arm run](by_value_initial.csv) predates the read-only parameter and uses 11 measured repetitions.

All values are ns per operation, per element for build and traversal, or per remove/reinsert pair for churn. Insert reserves first, grow starts empty. Traversal uses the same native harness for both generated providers and the handwritten controls. The Abseil arm uses unordered flat_hash_map with the same input hash function and its own internal mixing, placement and allocation. It has no insertion-order sidecar.

- ii, si and is represent integer/integer, string/integer and integer/string key/value pairs. iv and sv carry nested managed buffers of eight integers. They do not measure installed vector syntax.
- cpp and llvm use a const reference for the probe key. copycpp and copyllvm use a by-value parameter. The read-only form removed dynamic key scratch, descriptor copy and cleanup from emitted lookup.
- hand uses a separately compiled erased algorithm with an explicit context. typed exposes the key type to hashing and equality. Both use the same physical entry descriptors and placement algorithm. Their calling conventions and helper visibility differ from the generated exports, so the gap cannot be attributed entirely to code generation.
- swiss uses unordered Abseil. Each timed build and mutation is validated by checking every key, value and missing counterpart. Iteration compares order-independent checksums.

## Growth and lookup follow-up

Use the same OUT as build.sh and bench.sh. Run growth.sh and lookup.sh with Bash from this directory. Copy the resulting executables and the two Python drivers to a dedicated benchmark directory on dev002. Run each driver there separately with taskset -c 14 python3 followed by the script name. Both runs here used that CPU on a shared host, one warmup, 31 measured repetitions and shuffled arms. The tables report medians, with no guaranteed core isolation. No generated source or IR was edited. All variants are experimental and opt-in.

### Growth

[growth.csv](growth.csv) covers 2,232 checked doublings. Each starts at the 7/8 threshold with a populated table. Building it and verifying every key and value afterwards are outside the timed interval. Times are ns per existing entry. Plan includes the authored placement loop and plan initialization. Validate includes temporary storage. Allocate includes control initialization. Move includes first touches of new data pages. Free includes discarding moved-from shells. Tail includes releasing scratch and returning. Each column has its own median.

At 3,584 integer pairs, LLVM took 61.56 ns per entry. Validation was 6.04, allocation 0.43, relocation 30.76 and release 9.10. Allocation alone understates memory costs because pages may be backed on first write.

- Dense saves the occupied destination indices during preflight and avoids a second sparse scan. It costs four additional bytes per live entry plus an allocation. LLVM took 56.10 ns.
- Trivial propagates absent move and retirement callbacks across the plain product when all children allow it. Copy stays independent. LLVM took 41.46 ns. This inference requires the plain unguarded product contract and cannot be assumed for authored destruction or arbitrary records.
- Combined took 36.31 ns in LLVM and 36.04 in C++. String keys took 88.84 to 84.78 ns in LLVM and nested values 68.56 to 63.34. Managed shells retain their normal retirement.

Prefer preserving trivial physical evidence first. The destination list trades peak memory for less branching. Evaluate a lower-memory alternative before making it the default.

### Integer lookup

[lookup.csv](lookup.csv) contains 28,210 checksum-verified timings summarized by median. The growth arm uses both growth changes without lookup changes. The four lookup arms use the original growth path. Opaque links ordinary objects. Word adds a checked comparison using the existing word equality function identity. Visible uses full LTO only between the emitted provider and its native helpers. Both combines visibility with the word path. The caller and concrete descriptors always stay in a separate native object. All four use LLD. Visibility can affect other optimizations too, so this measures the build configuration as a whole.

At 4,096 integer pairs LLVM hit/miss times in ns were 9.27/8.26 opaque, 9.21/8.11 word, 8.21/7.31 visible and 8.08/7.27 both. Typed handwritten C++ took 5.46/5.09 and unordered Abseil 4.84/4.81. The small differences between visible and both do not establish a reliable benefit from adding the word check. Separate growth changes reduced total LLVM build time per inserted element from 125.49 to 89.85 ns, including insertion and every growth step.

In objdump -d of both generated providers, visibility removes calls to scpp_sparse_capacity and scpp_sparse_equal from probe. The combined variant has a direct word comparison with indirect fallback. LLVM retains pcmpeqb and pmovmskb, the position-to-probe call, and empty/deleted handling for a shared search and insertion result. Next isolate that call and the cost of computing insertion positions on read-only searches. This run does not attribute the remaining gap to either one.
