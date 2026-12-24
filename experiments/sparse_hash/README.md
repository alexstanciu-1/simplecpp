# Unordered sparse hash study

See the [branch handoff](STATUS.md) for the ordered SDK candidate, sparse storage, compiler optimization and full reproduction sequence.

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

## Read-only position and smaller relocation scratch

The sparse experiment now preserves trivial move and cleanup evidence by default. The separate SDK and production provider are unchanged. The earlier tables above are historical measurements from commit 53bf8d804. Use that revision for the original controls.

[Bitmap growth medians](bitmap.csv) cover 2,790 verified doublings on dev002. The bitmap variant puts source validation and occupied destinations into one zeroed allocation. It enumerates destination bits in order after full validation. Only the original control bytes determine liveness. For 4,095 old slots, 8,191 new slots and 3,584 live entries, the dense list and validation array requested 18,431 bytes in two allocations. The bitmaps use 1,536 bytes in one. Both retain the 65,528-byte destination plan, excluding allocator rounding and spare capacity. Total requested plan and validation bytes fall from 83,959 to 67,064. LLVM integer growth took 37.38 ns per live entry versus 36.31 dense and 41.39 with a repeated scan. String keys took 84.59 versus 84.60 dense. The bitmap remains a selectable storage experiment.

[Read-only medians](read.csv) cover 36,890 checked samples. Both runs used CPU 14, one warmup, 31 shuffled repetitions and the previous shared-host caveats. Use a fresh directory and the SDK and Abseil builds described above.

```sh
s=experiments/sparse_hash
export OUT=build/read1
bash "$s/build.sh"
SPARSE_SHARED_POSITION=1 OUT="$OUT/shared" bash "$s/build.sh"
SPARSE_SHARED_POSITION=local OUT="$OUT/local" bash "$s/build.sh"
bash "$s/growth.sh"
bash "$s/read.sh"
```

On dev002 run growth.py as above and lookup.py with --read, each separately with the matching executables. Save growth.csv as bitmap.csv and lookup.csv as read.csv. The publisher varies authored source before preparation. Each variant builds its host with its own exported interface. All lookup arms except Abseil use the same bitmap relocation. Ordinary opaque objects and provider-only LTO (visible) both keep the concrete caller outside LTO. No emitted IR edits or Simple C++ monomorphization.

- Shared calls the insertion-capable probe from position. Local puts the same algorithm directly inside position and clamps negative results. Read uses the dedicated source loop in table.phs. It checks matching live keys before terminating at an empty slot and continues past tombstones. Insertion still uses probe.
- The direct variants both omit the plan argument and forwarded word descriptor. This comparison includes binding and optimizer changes alongside call overhead. In the linked LLVM visible binaries, shared position calls probe. Local and read have no such call. Local emits three pmovmskb instructions and read emits two. Their position bodies occupy 557 and 461 bytes respectively, versus 187 for the wrapper with a separately retained probe.
- At 4,096 integer pairs LLVM visible hit/miss medians were 8.23/7.15 ns shared, 6.93/5.84 local and 6.97/5.31 read. The direct body explains most of the hit improvement. Removing insertion work helps misses further. Typed handwritten C++ read took 5.37/4.52 and erased handwritten C++ read took 16.54/13.53. The erased control calls hash and equality indirectly. These controls do not isolate pure lowering cost. Unordered Abseil took 4.84/5.43. Small differences should be treated as ties.
- Both emitted read variants passed collision, deletion, wraparound and 40,000 randomized operations per backend with the bitmap path under ASan, plus UBSan on C++ sources. Prebuilt support archives are uninstrumented. Native tests cover invalid plans across bitmap words and managed shell retirement.

## Successful lookup investigation

[CPU 14](candidate.csv) and [CPU 15 repeat](candidate_repeat.csv) each cover 14,136 verified samples on dev002. Use the read-only build above, then run `OUT=build/read1 bash experiments/sparse_hash/candidate.sh` from the repository root. Transfer only candidate.py and *-bench from the candidate subdirectory. Run `taskset -c 14 python3 candidate.py` there and repeat on CPU 15. Each trial shuffles the 19 builds with a fixed seed. There is one warmup plus 31 measured repetitions. Compare within each run. The contiguous shuffled queries and timed repetition counts differ from the earlier indirect index walk.

Both emitted backends use provider-only LTO, with the caller compiled separately. The shared read-only Simple C++ source stays unchanged. Two integer-key profiles use integer values and nested managed buffers. For 4,096 and 7,168 entries the study table has 8,191 usable slots and a sentinel. These correspond to 50% and 87.5% of the 8,192 probe positions. Abseil chooses its own capacity. Home and displaced split hits by whether the key landed on the first lane. Clean and collision are separate miss cohorts with zero and at least one candidate tag in the groups searched. An untimed placement model verifies every study key position. Abseil receives those same queries but may place them differently. The cohorts have different working sets and do not sum to the aggregate.

All combinations of three independent helper changes were compared with the checked baseline. S clamps invalid indices to the always-dead sentinel on allocated storage, still rejecting empty headers and dead slots. A uses a shift when the stride is a power of two, otherwise ordinary multiplication. E recognizes the existing word equality provider and performs the same byte comparison, with a callback for other policies. None changes the default.

For integer pairs on CPU 14, LLVM hit medians at half load were 6.484 ns baseline, 6.684 S, 6.723 A and 6.139 E. At high load E improved 7.142 to 6.864 but worsened ordinary misses from 11.643 to 12.325. The repeat confirmed the trade-off. At half load, a clean LLVM miss took 4.481 ns and a miss with candidate tags took 7.149. These are separate workloads, not a pure estimate of one equality call.

The linked typed C++ control still checks the bound and control byte, loads the stride and multiplies. Its inner loop keeps group state in registers and directly compares the key. LLVM S uses a conditional move, A adds a power test and bit scan, and E retains a callback fallback. Both baseline and E reserve 72 stack bytes in position and spill SIMD state across possible calls. Inspect with objdump -dC on the linked binaries. The evidence supports keeping the original slot checks and multiply. A future study should isolate the callback's effect on loop state without assuming user-provided equality is pure.

For safety validation compile grid.cpp, abi.cpp and the emitted provider with SPARSE_BITMAP_PLAN, SPARSE_CANDIDATES, SPARSE_SENTINEL_CHECK, SPARSE_SHIFT_OFFSET and SPARSE_WORD_EQUAL. Both providers passed invalid index, vacancy, tombstone, collision and randomized checks with ASan and C++ UBSan. Prebuilt archives remain uninstrumented.

## Selecting physical policies at entry

[CPU 14](dispatch.csv), [CPU 15 repeat](dispatch_repeat.csv) and [ordinary workloads](dispatch_general.csv) cover 28,272 classified timings and 21,700 general timings on dev002. Use the same read and candidate builds above, then run `OUT=build/read1 bash experiments/sparse_hash/dispatch.sh` from the repository root. In the dispatch directory run candidate.py --dispatch on each pinned CPU in isolation. In dispatch/general run lookup.py --dispatch on CPU 14. Each driver needs its own adjacent benchmark executables. The second driver uses indirect indexing, different working sets and repetition counts. Compare within each run.

The experimental C++ binding obtains the hash and equality fields from exported metadata. Its wrapper recognizes existing physical provider addresses and calls the same unmodified Simple C++ position export with a local bound context or the original context. The caller stays outside LTO. The provider, wrapper and native helper use full LTO. No type tests, source pattern matching, Simple C++ monomorphization or post-emission rewrites are involved. The optimizer does duplicate the loop by physical policy.

- Base and e use no wrapper. E checks word equality at the candidate. All wrapper arms start with the same helper as e.
- Entry binds equality and pair binds both hash and equality. Ordinary optimization left a context copy and call, making both slower.
- Inline and dual request Clang call-site inlining on the bound call. Both loops then share one stack frame with the fallback.
- Split and splitpair additionally keep the generic call out of line. The LLVM splitpair fast path has no successful-path calls and keeps SIMD state in registers. It still saves registers and checks bounds and liveness. The original 72-byte scratch reservation is absent on that path. The fallback retains indirect calls. Linked lookup code grows from 461 bytes baseline to 377 plus 516 bytes in splitpair. GNU size reports 584 additional text bytes for that benchmark executable.

At 4,096 integer pairs LLVM splitpair took 4.82 ns per hit versus 6.61 base, 4.77 typed and 4.34 Abseil. At 7,168 it took 5.30 versus 7.16, 5.24 and 4.91. The repeat gave 4.79 and 5.34. Timings for integer keys with nested values also improved. In the general run at 4,096 string keys with integer values LLVM splitpair took 34.87/17.41 ns hit/miss versus 34.20/16.85 base. The fallback is not free.

Both split modes passed 40,000 randomized operations per backend per mode plus forced collisions, invalid accesses and tombstones with ASan and C++ UBSan, linking the dispatch binding, generated provider and checked helpers with LTO. This is a feasibility study. A general compiler policy needs code-size limits and a way to bypass redundant entry checks when the caller can already select the correct shared physical entry.

## Compiler-selected physical providers

[CPU 14](policy.csv) and [CPU 15 repeat](policy_repeat.csv) each include 15,128 verified timings on dev002. The isolated publisher opts in with SPARSE_POLICIES=1. The ordinary PHP lowering policy examines structured loops and existing physical projections. The prototype admits synchronous bodies with one equality projection and up to 160 counted steps including nested regions. It tests the identity of word equality, plus word hashing if requested for the same binder. Other binders and every remaining provider stay dynamic. This heuristic checks for a loop and a projected equality provider anywhere in the function. It does not yet prove the comparison is hot or even inside the loop.

Both emitters render the ordinary lowered body once as a private function. The original entry checks provider identities, requests call-site inlining for the matching call and keeps the general call out of line. The final variant passes the original arguments unchanged through both branches. The optimizer uses the guard facts. There is no handwritten dispatch wrapper in either policy arm. The earlier wrapper only supplies a comparison. The compiler still knows two physical marker symbols. Other equality contracts, including same-width custom policies, stay on the fallback. No language permissions or public signatures change.

### Reproduce

Build the preceding read, candidate and dispatch controls with the optimization disabled in build/read1. Use distinct output directories when changing the study switch, which is not an incremental cache option.

```sh
s=experiments/sparse_hash
export REF=build/read1 OUT=build/policy3
SPARSE_POLICIES=1 bash "$s/build.sh"
bash "$s/policy.sh"
```

Run policy.py in the policy output directory with taskset on each pinned CPU in turn. It needs the *-bench, *-general, *-control and scan-* executables. Each arm has one warmup and 31 measured repetitions with shuffled order. The scan argument is a repetition multiplier. Scan reports ns per inspected element when finding the last of 256 words or 32 strings. Candidate and general retain the previous study's separate workload definitions. Compare only within each cohort. Base is the unguarded provider with callback equality. E and general control use visible physical word equality inside the helper. Policy and general use that same helper and compiler selection. Opaque pairs keep the helper in a separate native object. All concrete callers stay outside LTO.

### Findings

- Both hash builds still export eight methods with unchanged interface bindings. Position and probe each get one additional physical path. Integer keys with plain and nested values share the same position symbol and loop. LLVM position has 369 bytes of guarded code and 516 bytes of fallback. GNU size reports 1,072 more text bytes across both methods on each backend compared with base. The fast path retains the bounds and live checks without a normal-path call or SIMD stack spill.
- LLVM integer hits at 4,096 entries measured 6.468 ns base, 6.159 inside-helper equality, 4.694 handwritten dispatch, 4.635 compiler policy and 4.698 typed C++. The repeat measured 4.650 for the compiler policy. Without visibility the corresponding opaque pair measured 6.962 and 6.968. Provider-only LTO currently exposes sparse candidate access and equality.
- A separate linear search over buffer<K> uses equality alone. Without LTO, LLVM word scanning improved from 2.468 to 2.245 ns per element. C++ was essentially unchanged. Candidate copy and drop callbacks remain. The same export passed custom parity equality, a distinct ordinary callback and string comparisons.
- String-key integer-value misses regressed from 16.671 to 20.771 ns on LLVM, reproduced on the second CPU. An earlier flattened argument experiment also regressed. The exact cause is unresolved. The fallback tail jump still follows register saves and restores. Leave disabled until the trade-off, ordinary helper visibility, cache keys and profitability are addressed.

Both providers passed randomized, collision, rollback and invalid-slot checks including sanitizer runs with the bitmap implementation. The scan fixtures passed with sanitizer instrumentation too. LLVM IR was verified and C++ used ASan and UBSan. Prebuilt archives remain uninstrumented. With the switch off, both generated hash sources matched their pre-experiment references byte for byte.

## V1–V4 without LTO

The [primary run](visibility.csv) and [repeat](visibility_repeat.csv) used dev002 CPUs 14 and 18 respectively. Each run shuffled 14 executables for one warmup and 31 measured rounds, checking results before recording 9,176 samples. The study compiled separate objects at O2, without LTO, concrete generic instantiation, a dispatch wrapper or edits to emitted code. Both arms enable the existing provider guard. Only the visible arm exposes checked storage and immediate key observation. The [earlier LTO measurements](policy.csv) are historical.

| Integer lookup, ns | C++ opaque | C++ visible | LLVM opaque | LLVM visible | Typed C++ | Unordered Abseil |
|---|---:|---:|---:|---:|---:|---:|
| 4,096 hits | 6.843 | 4.837 | 6.951 | 4.759 | 4.724 | 4.302 |
| 4,096 misses | 5.513 | 4.290 | 5.548 | 4.525 | 4.434 | 4.957 |
| 7,168 hits | 7.528 | 5.306 | 7.618 | 5.280 | 5.214 | 4.920 |
| 7,168 misses | 12.903 | 9.476 | 12.984 | 9.256 | 8.959 | 10.167 |
| 7,168 collision subset | 23.056 | 18.681 | 23.116 | 18.813 | 17.404 | 14.604 |

The collision subset uses the same queries for every executable, classified by the authored probe sequence. Abseil can place those keys differently. Historical LLVM hits took 4.635 and 5.143 ns with LTO. The second no-LTO run took 4.717 and 5.212 ns. Both runs stayed within 5% of the previous LTO hit timings on both backends.

V1 and V2 exposed header loads and checked slot projection to the existing hash and equality instructions. The checkpoint passed both randomized grids on dev002. Eight shared exports remain, with one additional internal fallback each for position and probe. Interface bindings matched across both arms. Size-reported text bytes for the eight-method objects changed from 6,462 to 6,402 for C++ and 4,686 to 4,590 for LLVM.

Optimized position IR no longer calls sparse capacity or candidate equality. Both word paths guard provider identities, load 16 bytes with movdqu, extract masks with pmovmskb, use a bit scan, check occupancy, multiply by physical stride and compare a word directly. Clang's fixed-length bcmp in C++ IR becomes a machine comparison. A cold invalid-access call remains. Other providers can call through hash and equality pointers. Sparse insert, replace, erase, clear and relocation remain native. LLVM also references buffer construction, growth, truncation, drop, failure and the SDK guard. The C++ object retains allocation, memory and exception support.

V3 removed dynamic scratch and copy/drop calls from a separate buffer linear scan. Median ns per inspected element changed from 2.688 to 0.471 for C++ words and 2.246 to 0.468 for LLVM words. String scans changed from 23.979 to 6.994 and 24.194 to 7.620. Custom parity equality and ordinary callbacks still use their selected provider. The general LLVM string-key miss changed from 17.982 to 17.492 ns. Growth and managed operations still need separate work. The native harness implements traversal and owns final cleanup.

V4 checked the direct candidate with a test-only ninth export, including empty, negative, oversized, sentinel, cloned, vacant, live and retired slots. Both sanitizer grids passed 40,000 randomized operations across five layouts, collisions and growth. Storage and transfer tests cover rollback and 8,192 group comparisons. C++ and the harness used ASan and UBSan, emitted LLVM used ASan, and prebuilt archives were uninstrumented.

Run with a built SDK and the Abseil inputs from the candidate study.

```bash
bash experiments/sparse_hash/visibility.sh
bash experiments/sparse_hash/visibility_checks.sh
```

The build retains optimized IR and assembly under build/visibility/{opaque,visible}. Copy run and san/checks to a fresh dev002 study directory, run each check there, then execute `taskset -c 14 python3 policy.py --visibility` inside run. Save policy.csv before repeating on a second CPU.

## N1–N8 sparse ownership and physical operations

N2 checkpoint on dev002 passed C++ and LLVM randomized grids and the transfer tests. The private library binding derives a product descriptor from declaration-order binders and selects an owner with copy, move, rollback and final cleanup. The header stays 24 bytes. Ownership is implemented by native support selected by the compiler's private C++ host binding for both targets. Standalone LLVM application ownership and installed SDK consumption remain outside this fixture.

N5 checkpoint passed both grids and transfer on dev002 after adding authored at, key_at, value_at and next_live. Named projections are resolved during preparation. Equality and hashing borrow a checked field through the ordinary key operations. Insertion carries one complete declaration-order field pack. Replacement shares replace_live with dense buffers. A second product orders the fields as V, K, V. Tests reject a missing operand, a misplaced operand and an unknown field.

N6–N8 share retirement between erase, clear and reset. The relocation plan contains source positions plus one, with zero meaning vacant. Tags come from the original controls. Validation and allocation precede nonthrowing relocation. Final ASan grids passed 40,000 operations per backend per product (160,000 total), including managed and nested values. The native harness and C++ used UBSan too. Prebuilt archives were uninstrumented. Both private exporters produced 13 methods with a single outlined fallback for position. The test-only candidate adds a fourteenth. Object text grew from 6,402 to 6,908 bytes for C++ and 4,590 to 5,041 for LLVM. The word position path retains the provider checks, SIMD masks, bit scan and direct comparison with only a cold failure call. Probe no longer has a separate guarded body. Its general equality path and the extra replacement checks warrant measurement independently.

Four sparse-specific native operations remain (construct, erase, retire and relocate), plus the shared live member replacement bridge. The five removed read helpers were already absent from optimized V4 objects. Symbol count alone overstates the reduction. Managed callbacks, allocation, failure and unwind support remain. LLVM also calls dense buffer helpers for the scratch plan. The native host drives the traversal loop and consumes results. Slot selection and field copies execute in authored exports.

### No-LTO comparison

[First run](storage.csv), [second run](storage_repeat.csv) and [third run](storage_check.csv) on dev002 CPUs 14, 18 and 14. Each run shuffled 10 executables, discarded one warmup, checked output agreement and retained 31 rounds (8,804 timings per run). V4 controls are the saved visible binaries from commit 2dc32ef71. Machine conditions varied considerably. Typed integer hits at 4,096 ranged from 5.02 to 13.28 ns. Compare the median of three within-run N8/V4 ratios. Lower is faster.

| Workload at 4,096 unless indicated | C++ | LLVM |
|---|---:|---:|
| Integer hit | 1.017 | 0.971 |
| Integer miss | 1.057 | 0.918 |
| Integer hit at 7,168 | 1.035 | 0.956 |
| Integer miss at 7,168 | 0.988 | 0.957 |
| Integer insertion | 1.031 | 0.978 |
| Integer growth | 0.999 | 1.010 |
| Integer replacement | 1.187 | 1.162 |
| Integer removal and reinsertion | 1.064 | 1.026 |
| String-key hit | 0.999 | 1.012 |
| String-key miss | 1.012 | 1.008 |
| Integer traversal | 5.655 | 5.443 |
| String-key traversal | 5.990 | 6.127 |
| Nested buffer traversal | 11.495 | 10.851 |

Traversal changes semantics at the harness boundary. V4 borrows directly in C++. N8 calls next_live, key_at and value_at, acquiring owned copies and releasing them. This comparison measures the cost of the new interface. It cannot isolate compiler overhead. Investigate borrowed traversal in one authored body and compare against a C++ arm with identical ownership. Measure replacement independently of probing. Keep this unordered study separate from ordered production maps.

### Reproduce

Use the V4 visible binaries from the earlier checkpoint in BASELINE. Use a fresh output directory with the SDK and Abseil prerequisites above.

```bash
export OUT=build/n8
BASELINE=build/v4/run bash experiments/sparse_hash/visibility.sh
bash experiments/sparse_hash/visibility_checks.sh
bash experiments/sparse_hash/products.sh
```

Copy run, san/checks and products/checks to an isolated dev002 directory. Execute both check directories with leak detection, then run `taskset -c 14 python3 policy.py --storage` inside run. Save the CSV outputs between runs. Historical opaque sparse helpers and packed relocation inputs require the V4 checkout.

## P1–P9 independent ownership and traversal

Experimental follow-up to bb0217a55. Production and ordered storage remain unchanged.
All timings below are medians on dev002 CPU 18, Clang 18 -O2 with separate native objects, no LTO and no per-type generic implementations. Builds ran in the isolated local worktree. Only executable bundles and drivers were staged remotely.

### P4 ownership checkpoint

The private archive importer validates declaration-order product fields and projects each binder from the application. The compiler emits 24-byte owners with external descriptors. Even a trivial projected record needs its offsets and child descriptors. Independent consumer client.inc exercises an ordinary local, copy, mutation, move, a managed table inside another record and unwind after a missing key. Both archived consumers passed on dev002. The client driver checks that the exceptional invocation throws, without inspecting its diagnostic. LLVM needs no client-specific C++ owner binding. The separately linked native support object remains required.

### P6 provider and replacement checkpoint

The guard counts executable work and nested operations once, excluding labels and structural regions. The probe now costs 145 within the unchanged 160 budget. A shared physical word equality address allows an independent consumer to pass the same guard as the harness. Checked replacement uses the child layout's null copy callback for overlap-safe byte transfer. Managed replacement still stages acquisition.

[p6.csv](p6.csv) contains profile, operation, backend-arm and ns/op. Profiles use i for integer, s for managed string and v for nested integer storage, key first. Control restores the old budget accounting and outlined replacement. Probe and direct change one decision each. Both enables both. The four variants use the same source, harness and native ABI. One warmup and 21 measured shuffled rounds at 4096 elements with per-arm checksums. These are matched controls built together, not a byte-for-byte N8 checkout.

| Integer replacement | Control | Guard only | Direct only | Both |
|---|---:|---:|---:|---:|
| C++ | 12.453 | 10.977 | 10.515 | 9.906 |
| LLVM | 12.252 | 10.794 | 10.483 | 9.725 |

Hits stayed near 5.2 ns. Misses rose from 4.35 to 4.57 ns in C++ and from 4.50 to 4.57 ns in LLVM. String-key integer insertion rose from 82.00 to 85.07 and 83.06 to 84.86 ns. Managed string replacement was essentially flat. Object text grew from 6908 to 7524 bytes and 5041 to 5633 bytes respectively. Each provider has 13 exported shared methods.

### P7–P9 read-only observations

The separate visit fixture requires HashKey for both operands because it observes both by equality. The table still admits ordinary Element values. A conservative check on the whole remaining lexical scope allows stable projections for synchronous key observers and scalar work. Other uses retain copies. The negative control reads a managed value, clears the owner and compares the surviving snapshot.

[p8.csv](p8.csv) records the first traversal run. [p9.csv](p9.csv) adds an independently compiled, descriptor-erased handwritten C++ arm with the same context and slot checks. Columns are profile, holes flag, enclosing binary backend, implementation and ns/live entry. The hand code is C++ in both binaries. Each trial starts with 4096 entries, then removes alternating input keys. Each timing covers 12 traversals. One warmup and 15 measured shuffled rounds per binary. External combines both builds of the three-export copying loop. Within each process the workloads run in a fixed order. The score counts needle and target matches. It differs from the general harness checksum, so compare only within the traversal study.

| Fresh profile | External | Owned | Borrowed | Hand borrowed |
|---|---:|---:|---:|---:|
| C++ integer pair | 9.15 | 5.28 | 3.56 | 3.52 |
| LLVM integer pair | 9.82 | 5.28 | 3.83 | 3.50 |
| C++ string pair | 70.75 | 53.03 | 16.30 | 16.17 |
| LLVM string pair | 69.90 | 53.13 | 18.05 | 17.35 |

Optimized traversal inlines next_live. Both borrowed assemblies retain two indirect equality sites and a cold failure call. The copy and drop sites disappear. The base algorithm has 13 methods. The visit fixture adds two qualification methods. Native dependencies include allocation, atomic insertion, relocation, erase, retirement, managed replacement, owner lifetime and exception support. LLVM also references the dense scratch-plan operations. The private importer handles flat products of bound fields. Arbitrary product composition, SDK-wide publication, target portability beyond the LP64 study and unrestricted callback borrowing remain open.

### Verification

Run the scripts from the checkout root with the study SDK available. Use fresh output directories. Run the benchmark drivers only on dev002 inside their respective run directories.

```bash
s=experiments/sparse_hash
OUT=build/owner SANITIZE=1 bash "$s/client.sh"
OUT=build/owner SANITIZE=1 bash "$s/reuse.sh"
OUT=build/check bash "$s/visibility_checks.sh"
OUT=build/check bash "$s/products.sh"
OUT=build/pair bash "$s/paired.sh"
OUT=build/visit bash "$s/visit.sh"
OUT=build/visit-check SANITIZE=1 bash "$s/visit.sh"
```

Local republishing produced no rebuild, rebuild, no rebuild, rebuild and no rebuild across unchanged, edited, unchanged, restored and unchanged client sources. Restoring reproduced the original manifest digest for both targets. Both final consumer binaries passed remotely. The 14 sanitizer-linked executables covered storage, transfer, collisions, randomized grids, reordered products, scan, clients and both visit modes. The mutation fallback was rerun on both backends and modes. ASan/UBSan cover instrumented C++ and native support. Passing sanitizer flags to raw LLVM IR does not provide equivalent source-level instrumentation. No claim of exhaustive LLVM instrumentation or a complete SDK release suite.
