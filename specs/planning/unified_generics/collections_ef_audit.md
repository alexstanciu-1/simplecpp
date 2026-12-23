# Goals E and F — Authored vector and insertion-ordered hash

Doc Status: planning

Audit baseline `6a4f8852f90e315412d631f28f1ca8a14b679ae3` on
`codex/unified-generics`. [Roadmap](runtime_roadmap.md) · [D](goal_d_results.md) ·
[P5](managed_record_adapters_results.md). This is a proposal for discussion.
No compiler behavior or normative contract changes in this audit.

## Objective

Ship two ordinary Simple C++ generic data structs as a runtime library,
usable from source and from a verified binary package after removing its
sources. Keep shared method bodies in the provider. Consumers supply the
physical evidence for their actual types. Keep canonical applied identities,
ordinary preparation, lowering and both emitters. Count algorithms separately
from static layouts, C++ construction hooks and native support. Future
specialization remains optional when the optimizer has access to a body.

Use a single ordinary library manifest under `runtime_next/src/collections/`
with separate `vector.phs` and `hash.phs` sources. Proposed implementation
names are `RuntimeVector` and `RuntimeHash`. Do not add a compiler mode,
per-family loader, public C++ template interface or a second set of standard
type identities. The privileged string bootstrap remains independent.
Build in dependency order, starting with the existing boot primitives and
string support, then the ordinary collections library, then consumers.
Exercise explicit dependencies first. G owns the standard-name switch,
automatic loading, native consumer migration and retirement of concrete
publication tables. No use of the old vector/hash algorithms inside the new
provider. The P5 baseline remains available for comparison.

## Audit evidence

These checks used temporary sources and the P5 compiler locally. They
establish admission or emission only. Existing D and P5 reports contain
the separate native execution evidence on dev002.

| Question | Finding | Consequence |
|---|---|---|
| Can an ordinary provider be built without a sample binding? | The [record publisher](../../../compiler/types/library_record.php) accepted Box, PairStore and Dict. The [library build](../../../compiler/host/library.php) prepares declarations and emits the same lowered units. | Reuse the record interface, archive validation and installed imports. |
| Can we reuse the standard names? | Both declarations were rejected as reserved. [Resolution](../../../compiler/types/resolution.php) still asks the specialization registry and collection factories. | Use internal provider names until G. |
| How much vector code already shares? | Both emitters accepted bounded geometric growth, reserve, capacity, size, has, removal by self-range copy and truncation, and explicit-fill resize with rollback. | Start from [Box](../../../compiler/tests/compiler_capabilities/libraries/records.inc). No extra storage operations needed for basic growth. |
| Can we hide helpers? | Generic records admit public synchronous methods only. Duplicate and reserved method names fail. A nonexported generic helper called with an explicit binder and a borrowed buffer passed header generation and both emitters. An ordinary scalar helper call, temporary fixed buffer and whole-field reset via move failed in the probed exports. | Try ordinary internal generic helpers first. Check them in installed builds. Do not publish private bucket mutations as public methods. |
| Can we store the hash index? | The [codec](../../../compiler/types/library_record.php) accepts private buffer fields whose element is a declared binder. Fixed int and byte buffers and an int field failed. A fixed int read can use the existing word position, but inserting a literal reached an invalid promises() call in [slot input](../../../compiler/05_backend/lowering/element_collections.php). | Carry fixed physical field evidence through preparation, validation, reconstruction, forwarding and emission. Start with fixed int only. No fake type parameter. |
| Can we hash? | [HashKey](../../metaprogramming_contract.md) promises hashing and equality. The current [Dict](../../../compiler/tests/compiler_capabilities/libraries/records.inc) uses equivalence and linear search. Native table operations address an existing table. | Expose the key policy's hash to trusted authored code independently of table operations. |
| Can clients use nested types? | The four nested Box/Dict combinations, a managed struct and a class via at emitted together with five shared definitions and zero concrete ones. Direct class indexing failed in [owner writes](../../../compiler/05_backend/lowering/owners.php). Chained reads failed in [receiver selection](../../../compiler/05_backend/lowering/methods.php). | Normalize the already prepared call and preserve the returned receiver until the outer use completes. |
| Do nullable values work? | Box of nullable int or string and Dict of nullable int or shared record emitted explicit at calls but indexed delivery failed on both targets. Nullable int traversal lost the presence layout. | Test indexing, direct calls and traversal as equivalent consumers of the prepared value. Keep key existence distinct from payload state. |
| What is outside the first surface? | Probes rejected authored list literals, indexed compound and increment, nested writes, keyed coalescing and writable iteration. | Track these explicitly before standard cutover. A temporary copy is never a writable path. |
| Does isolated SDK success imply full runtime coverage? | [Isolated tests](../../../compiler/tests/compiler_capabilities/libraries/sdk_records.py) use string/int and nested Values. The SDK has its own boot failures and [string leaf](../../../runtime_next/string/llvm_client.cpp). Ordinary tests have full exception and ownership support. | Test these environments separately. Verify actual link dependencies, exception mapping and key helpers. Never satisfy a missing SDK symbol by accidentally linking the checkout. |

## Proposed decisions

1. Combine E and F under one integration goal, preserving separate provider files and commits. Freeze contracts and interfaces before implementation agents branch.
2. Keep the compact 32-bit counter profile and ordinary shared compilation. Use existing build configuration for the trial. A vector header stays 16 bytes. No flag changes for existing applications.
3. Use PHS and existing List, Map and independent mutation roles. Keep explicit methods and syntax on one path. Reserve the standard names and native interoperability switch for G.
4. Require the core value surface including by-value iteration, nested reads, owner and nullable results. Schedule literals, full compound/update families, nested writes, writable iteration, conditional writes and coalescing together as a required pre-cutover pass. Preserve the [saved-key and receiver rules](../../vector_slice.md) when doing it.
5. Keep Element as the default. Require HashKey for K. Bind hash and equality from the same policy with no public hashing function. Reuse [integer, pointer and byte hashing](../../../runtime/src/hash/concrete_index_impl.hpp) or extract the same leaf implementations into shared support so the installed SDK needs no native table. Use a nonnegative internal word for indexing, keeping all key information in equality. Do not infer identity or equality from slot width.
6. Extend the existing record codec for a fixed int buffer, preserving field order and distinguishing a binder from a closed type. Verify projection consistency and reject malformed metadata before linking. Keep the provider independent of consumer representations. No general arbitrary field export in this goal.
7. For the trial choose dense keys and values in insertion order, cached hash words and an integer bucket index. Use bounded linear probing with an explicit empty sentinel, load below one and geometric growth. Four 16-byte owners cost 64 bytes per empty table with no heap allocation. No dependency on RuntimeVector. Revisit footprint and probe optimizations after semantics stabilize.
8. For the trial only, allow ordered dense erase and index rebuild. Require immediate destruction, preserved survivor order and reinsertion last. This differs from [physical hole preservation](../../hash_slice.md) and [physical traversal](../../collection_traversal.md). Keep those contracts unchanged for existing hashes. If physical holes are mandatory now, first design checked inactive slots, live-only relocation and a hole-aware cursor. A bitmap alongside dense live payloads would retain erased resources incorrectly. Resolve this difference before G.
9. For dense erase, prefer a checked, reusable buffer operation using the existing nonthrowing shift-left and tail destruction contract. Validate the index once before committing. Two independent copy_from calls can leave parallel arrays inconsistent if the second throws. Use the same operation for vector. For hash clear prefer ordinary delivery of empty owners if qualified, otherwise discuss a general release-and-reset operation before adding it. Vector clear retains capacity.
10. Keep has as key existence and preserve the current authored Map isset binding during the trial. Require separate null-sensitive lookup before canonical PHP cutover. Preserve established count, bounds, absent-key and failure semantics. Prove observable error mapping separately for ordinary and isolated builds. No broadening of Element or implied defaults, public unsafe access or silent fallback.

## Implementation slices and dependencies

| Slice | Owner | Deliverable and exit test |
|---|---|---|
| EF0 | Coordinator | After agreement, update owning contracts, pin P5 comparison, commit the common manifest, package conventions, operations, test protocol and branch base. Prove two ordinary exported owners can coexist without a consumer. |
| EF1 | Coordinator | Unify prepared collection result delivery for class handles, nullable payloads and traversal. Keep chained read receivers live through calls and unwinding. Confirm direct and syntax equivalence on both backends. |
| EF2 | Coordinator | Qualify fixed int fields and locals needed for the index, including literal writes, ordinary projection forwarding and installed reconstruction. Pair internal hash and equality policies. Qualify agreed safe erase and reset semantics. Validate adversarial metadata, dependency watches, incremental edits and SDK helper availability. |
| E1 | Vector | Publish RuntimeVector with size, has, at, append, replace, clear, capacity and reserve. Use explicit bounds and checked geometric growth, with single evaluation and alias-safe append. |
| E2 | Vector | Add resize(n, fill) with suffix rollback and ordered remove. Compare negative and excessive counts, retained capacity, empty removal, moves, copies and exceptional paths. No implicit default constructor. |
| F1 | Hash | Publish RuntimeHash with size, has, at, put, key_at and value_at. Probe by hash and verify collisions by key equivalence. Exercise true misses, replacements and growth. No linear-search fallback. |
| F2 | Hash | Add reserve, remove, clear, rehash and reinsertion. Complete all potentially failing acquisitions before committing a bucket. Roll back each acquired suffix. Retain the old index until rebuild is safe, or reserve all storage before a proven nonthrowing rebuild using cached words. Never invoke a fallible survivor copy after mutating a parallel array. |
| T1–T2 | Coverage | Build an independent PHP expectation model, grouped clients, negatives, failure injection and measurement scripts. Compare against source contracts first and old providers second. Commit harnesses only. |
| EF3 | Coordinator | Review each diff and agent results, request corrections, integrate approved commits on a temporary branch. Run the final matrix personally. Report gaps and separately agree the pre-G surface work. |

EF0 is sequential. Vector E1 and independent tests can proceed while the
coordinator completes EF1 and EF2. The hash agent starts with key policy
fixtures, algorithm tests and design against the frozen interface. Its shared
implementation requires EF2. Publish one reviewed infrastructure checkpoint
to all dependent branches before E2 and F1 integration. No agent forks the
compiler or invents a local ABI to proceed. Stop for a decision if an approved
contract proves insufficient.

## Acceptance and release gates

- One shared executable implementation per exported operation on each backend. Verify with archive symbols and emitted calls as client diversity goes from 1 to 4 to 8. Count descriptors, typed hooks and compiler instances separately. Fail on any concrete algorithm fallback in the agreed domain. Keep a source-only concrete control where supported.
- Cover vector of vector, vector of hash, hash of vector, hash of hash, vector of a managed struct and vector of a shared class. Exercise two- and three-level mixed nesting, depth eight smoke tests, aliasing with and without growth, copy independence, shared identity and final release. Check receiver, key and RHS effects exactly once.
- Verify negative and end indices, capacity limits, reserve monotonicity, failed fill, failed insertion, replacement and rollback. Force collisions and rehash. Include zero, negative and narrow integer keys, embedded NUL strings and identity keys. Test nullable values, including present null versus absent. Track compatibility uint64 and unsupported physical profiles explicitly. Do not report the complete HashKey domain until qualified.
- Reuse [record matrix](../../../compiler/tests/compiler_capabilities/libraries/records.sh), [lifetime tests](../../../compiler/tests/compiler_capabilities/libraries/record_ranges.cpp), [nesting](../../../compiler/tests/compiler_capabilities/libraries/nesting.sh) and [scaling](../../../compiler/tests/compiler_capabilities/libraries/record_scaling.php). Add separate E/F tests under `compiler/tests/compiler_capabilities/runtime_collections/`. Derive expected symbols from the reviewed API, independent of the old 19-symbol fixture.
- Run source C++ and LLVM, all four installed provider/client pairings with sources removed, isolated SDK smoke tests, ASan/UBSan C++, ASan LLVM and instrumented lifetime helpers. Compare unchanged, body edit, layout edit, invalid export, deletion and recovery with a fresh build. Require zero relinks on unchanged builds. Run the default suite on dev002 and compare failures to P5.
- Before G also close named standard methods and overloads, vector construction and compact, hash find and integer append rules, all supported flavors, conditional lookup, checked writable paths, sparse storage disposition, SDK closure and legacy runtime consumers. E/F completion alone does not grant production parity.

## Four-slot development procedure

Keep the original WSL checkout for coordination. After EF0 record its full
SHA and create sibling worktrees `simple_cpp_04_ef_vector`,
`simple_cpp_04_ef_hash` and `simple_cpp_04_ef_coverage` on individual
`codex/ef-*` branches at that SHA. Coordinator owns compiler, runtime support,
metadata, contracts, shared manifest, build profiles and integration. Each
provider agent owns its source and focused tests. Coverage owns independent
expectations and cross-provider tests. Each runs validation and commits in its
own worktree. Review commit diffs and tests before merging into
`codex/ef-integration`. Keep unrelated user changes outside integration.

Use independent snapshot, build, cache and TMPDIR roots beneath
`/home/alex-ai/tmp/ef-<run>/<role>/` on dev002. Check free disk, available RAM
and load first. Start with at most four build jobs per agent, cap aggregate
parallel work against available resources and serialize heavy builds if needed.
Reserve the host for the coordinator's default suite and isolated benchmarks.
Report timings for compilation, execution, memory, binary size and algorithm
counts where meaningful. Defer performance tuning. Never move the working
repository to dev002.

Report each lane's elapsed and blocked time, checkpoints, review findings,
corrections, merge status and integrated results. Compare wall time and overlap
with summed active work, identify integration costs and independent defects
found. Avoid claiming a measured serial speedup without a comparable control.
After integration and verification, retain the integrated commits and P5
reference, then remove only this run's temporary worktrees and remote files.
