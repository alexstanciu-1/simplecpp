# E and F — shared runtime collections

Doc Status: planning

[Audit and gates](collections_ef_audit.md) · [Roadmap](runtime_roadmap.md) · [Provider](../../../runtime_next/src/collections) · [Permanent tests](../../../compiler/tests/compiler_capabilities/runtime_collections)

P5 baseline `6a4f8852f`, common contracts and manifest `775ccfd23`. Applications explicitly depend on collections and use RuntimeVector<T> and RuntimeHash<V,K>. The trial uses SCPP_COMPACT_BUFFER=1 and SCPP_SHARED_GENERICS=unified. Existing names, defaults and built-in algorithms remain available. No standard-name cutover yet.

## Integrated result

The 16-byte vector owns one compact buffer. The 64-byte map keeps keys, values, cached hashes and buckets in four buffers. All collection algorithms live in Simple C++. Hash and equality come from the same key policy. The compiler projects fixed word fields and binder-dependent fields through ordinary shared calls. The runtime supplies five table-independent hash leaves. A prepared hashing projection lowers through the existing policy selection in scalar_ir.php.

```php
generic_projection::hashing => 'key_hash_' . generic_call_binding::equality_provider($type),
```

Checked erase keeps capacity and delegates nontrivial relocation to the physical layout in compact_buffer.hpp.

```cpp
if (l.shift_left) l.shift_left(&l, first, suffix);
else std::memmove(first, first + l.width, suffix * l.width);
```

The live prefix then shrinks by one. Vector clear retains capacity. Hash clear uses the approved buffer.reset() to restore fresh storage. Failed vector fill rolls back its suffix. Failed insertion releases the staged key. Reserve may already have grown private storage. Removal preserves insertion order by shifting the dense suffix and rebuilding the index from saved hashes. Removal is linear.

## Verification on dev002

From the checkout root, use compiler/tests/compiler_capabilities/runtime_collections as the test directory. Run vector/run.sh, hash/run.sh and SANITIZE=1 bash run.sh there by path from the root. Run coordinator/check.sh and coordinator/rollback.sh with disposable paths. Run coordinator/sdk.py against the installation produced by runtime_next/string/tests/installed.py.

- Both source clients, all four installed C++/LLVM pairings without provider source, plus all four isolated SDK pairings passed. Each isolated pairing also returned status 1 and the expected boot message for vector bounds, missing key and invalid reserve. Ordinary clients caught Exception. The current messages identify buffer failures.
- Independent order and lookup oracle, nested collections through depth eight, managed records, shared identity, nullable values, narrow keys, collisions, copy independence, aliasing and evaluation order passed. Denials include invalid keys, non-Element, const mutation, private fields and eight inconsistent package cases. The census uses a clean package copied before malformed fixtures are created.
- C++ ASan/UBSan and LLVM address instrumentation with leak checks passed. LLVM IR does not get C++ frontend UB instrumentation. Checked rollback with injected copy failures passed for both providers. Erase/reset passed retained and compact profiles including wide and inline cases. P5 record and nesting regressions passed.
- Unchanged builds avoided relinking. Provider edits and restoration, invalid exports and missing source with pinned publication, client layout changes and recovery agreed with clean controls.
- Each provider had 19 exported algorithms and three shared helpers. Each full client reached 19 methods at 181 static sites with zero local collection bodies and zero concrete algorithms. At 1, 4 and 8 nominal records the site counts were 4, 16 and 32. Layouts were 1, 4 and 8 with zero per-record hooks in that probe. The vector-only concrete control produced 2, 8 and 16 implementations versus two shared. No whole-map concrete control was assumed.
- Default ctest --preset default -j24 passed 984/994 in 106.83 s. List and keyed initialization ownership and native qualification cache passed in isolation without CPLUS_INCLUDE_PATH. The seven persistent failures match [P5](managed_record_adapters_results.md) and reproduced in isolation. They are compiler_style, compiler_stable_hash_native, compiler_json_native, compiler_app_namespace_native, generator_parity, runtime_family_contract and scalar_contract. The local checker reports 427 diagnostics on both baseline and final trees.

## Serialized comparison

Run coordinator/measure.py from the root. Clang 18.1.3, libc++, -O2, no debug flags, two jobs, GNU ld 2.42, no PCH, reused runtime archives and qualification cache. Independent output directories, prebuilt same-backend provider, integrated compiler for both arms. Provider publication separately took 449 ms C++ and 233 ms LLVM in single observations. Three clean client builds and nine alternating executions per arm, medians in ms. One no-op and one peak RSS observation per arm. Each process inserts 100,000 integers into each collection, reads both and prints 9999900000. Process startup and destruction included. No other project benchmark or suite ran concurrently during this comparison.

| Client | Overall | Native | No-op | Run | Peak KiB | Executable bytes |
|---|---:|---:|---:|---:|---:|---:|
| C++ built-in | 270.6 | 137.9 | 99.4 | 10.14 | 7116 | 1025664 |
| C++ authored | 408.7 | 265.4 | 103.6 | 21.27 | 8344 | 1038472 |
| LLVM built-in | 234.5 | 106.6 | 132.2 | 10.66 | 7372 | 1350112 |
| LLVM authored | 258.8 | 124.3 | 134.4 | 23.33 | 8344 | 1102624 |

Separate verified replay of emitted client units with Clang time traces. Cumulative frontend and backend times and a separate link wall time in ms. These are independent measurements and cannot be summed into parallel driver wall time.

| Client | Clang frontend | Optimization and codegen | Link |
|---|---:|---:|---:|
| C++ built-in | 54.2 | 9.0 | 63.7 |
| C++ authored | 184.9 | 15.8 | 51.9 |
| LLVM built-in | 0 | 8.0 | 62.9 |
| LLVM authored | 0 | 10.8 | 55.6 |

The combined workload took 2.10× and 2.19× the built-in time. This does not isolate a particular algorithm. Keep tuning separate from semantic migration.

## Coordination and remaining work

Vector E1–E2 took about 5m46s, hash F1–F2 about 10m including roughly two minutes of coordination and probes, and independent coverage about 14m20s. No prolonged independent wait was reported for vector or coverage. These overlapping estimates total about 30 lane-minutes. Reviewed merges 665936c3a, 8c5ece74f and f94027290 retain the separate development histories. Coordinator work included fixed-field publication, bounded probing review, receiver mutability, exception transport in the isolated SDK, failure injection, correcting the isolated string linkage and separating invalid fixtures from the census. Parallel development gave independent checks while compiler work proceeded. No serial control was measured.

Relative to P5, added / changed / removed lines by paired zero-context hunk, excluding this results page and unrelated work, are compiler 168 / 34 / 12, tests 1149 / 0 / 0, runtime and library 250 / 0 / 0, build 0 / 1 / 0 and contracts and planning 157 / 1 / 0.

Before G, address automatic dependencies and standard names, named overloads, constructors and compact, find and integer append rules, missing versus stored-null behavior in PHP isset, conditional and compound writes, all flavors and native consumer migration. Keep physical Element qualification as separate debt. Compatibility uint64 still lacks a buffer layout. No production parity or optimization claim.
