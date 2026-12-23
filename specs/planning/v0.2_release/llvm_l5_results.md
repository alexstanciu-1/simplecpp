# Installed LLVM consolidation

Doc Status: planning

Baseline `6362bf9f5`. Ordinary Clang remains the default. The [audit](llvm_followup_audit.md) defines the two review points. A new SDK publication is required for the revised private service identities.

## Qualification and service identity

The host takes an IR qualification lock, checks the normalized compiler job and digests resolved components. Large files can use two concurrent SHA-256 processes when jobs permit. Isolated dev002 library hashing took 102–103 ms with GNU sha256sum and 120–122 ms with PHP. This measures only digesting the two libraries.

Published fixed services separate declaration and policy from ordered physical transport. The SDK validates the recomputed symbol against each published signature. The reference route can still use private C++ recipe identities. The [identity test](../../../compiler/tests/retention/llvm_service_identity.php) covers changes to native implementation spelling, declaration identity, operator, argument transport, reference mode and explicit search-offset policy.

The integrated five-module SDK published locally from LLVM. The [host test](../../../compiler/tests/retention/llvm_independent_host.py) passed with ordinary Clang and an installed executor, including a rehashed manifest with a changed failure convention, tool mutation, object corruption and recovery after a failed sibling. The same host gate passed on dev002 with the installed executor.

The publisher checks repeated definitions within and across modules before sharing an archive member. The first integrated twelve-module trial exposed a real alias mismatch. The SDK selected `dt_now` and an application selected `time`. Both declarations now share the metadata operation key. Resource modules, direct PHP aliases and datetime use the same rule. Independent wrappers keep separate identities where the conversion or policy differs. Twelve-module signature discovery fell from 1,048 to 982 entries after alias consolidation. These are discovery counts, a subset of the full manifest.

## Projections, codecs and installation

Lowering selects physical collection slots. The independent reader uses decoded field names and an immutable lookup index. Parser duplicate state is independent of construction and rollback state. Both emitters share the decision to borrow eligible input or retain a snapshot.

The isolated codec run on dev002 used an LLVM-published SDK with C++, ordinary LLVM and independent LLVM consumers. It covered the 63/64/65-field boundary and diagnostics. On an 8,199-byte input the snapshot path made one allocation of at least 8,192 bytes and the borrowed path made none of that size. Smaller allocations were outside this observation.

The integrated local Hotel round trip printed `37Ada` on both Clang and the threaded executor. Each rebuilt one IR unit and reused two after the value edit, then reused three without linking. Both reported zero application C++ objects and empty adapter and support source inventories.

## Integrated dev002 verification

The [inventory](../../../compiler/tests/compiler_capabilities/standard_collections/independent_inventory.py) passed 170 projects in all three modes with the five-module LLVM SDK. Ordinary LLVM and independent LLVM through Clang and the executor agreed on exit status and output for 169 applications. The remaining project built a generic library. All 340 independent process traces passed the no-C++-frontend gate. Standalone applications had zero generated C++ units. The host gate covered source dependencies, receipt invalidation, stale signatures, worker changes and failed sibling recovery.

Both C++ and LLVM SDK publishers produced 681 independent entries with five modules and 1,263 with twelve. The [wider offline gate](llvm_module_profiles.md) covered 568 declaration keys, ran 27 positive cases per publisher, checked combined profiles and dependency isolation, and confirmed rejection of both variadic mysqli calls. These counts include aliases and declaration-only grants. Live services were outside the trial.

Both publishers passed the stripped consumer gate, retained versus fresh IR, lifetime, structural JSON and ASan/UBSan checks. The malformed input path used the existing dev002 libc++abi allocator mismatch workaround. The normal input path kept the full checks. C++ and ordinary LLVM consumers also passed the lifetime and structural codec comparisons against each publisher. Indexed tests exercised decoded duplicate names, malformed syntax, nested errors, default edits and 63/64/65 fields. The independent IR oracle required seven borrowed reads and five snapshots.

The production replay caught a byte hash emitted with a widened C++ output reference. C++ now uses the physical slot prepared for LLVM as well. The [production gate](../../../compiler/tests/compiler_capabilities/standard_collections/json_records.py) runs the shared structural writer oracle, including boolean vector and byte hash slots. Production C++ and LLVM and both installed SDKs passed.

## Build measurements

dev002, Clang 18.1.3, libc++, GNU ld 2.42, `-O1`, no debug flags or PCH. Reused installed runtime archives, no helper imports. No concurrent L5 validation during timing. Build wall time includes startup, compilation and native publication. Executable output was checked separately. No application C++ frontend ran. Object time combines IR compilation, optimization and code generation. Native phase times are nested in total wall time. The executable launch column includes process startup and is too short to establish a runtime speedup.

Hotel round trip, median milliseconds across three runs with fresh caches. No-op, relink and edit use separate CLI processes. Relink removes the actual stored executable, since removing only the public link just restores it. The edit changes the output from 0 to 1 and rebuilds one of three objects. Retained no-op uses six requests across three long-lived processes.

| Configuration | Cold | No-op | Relink | Edit | Retained no-op | Cold native | Qualification | Objects | Link/publish |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Baseline Clang 1 | 537 | 303 | 372 | 406 | 171 | 379 | 237 | 72 | 65 |
| L5 Clang 1 | 522 | 300 | 363 | 406 | 165 | 357 | 225 | 66 | 62 |
| Baseline Clang 2 | 506 | 299 | 364 | 399 | 173 | 355 | 234 | 49 | 65 |
| L5 Clang 2 | 457 | 260 | 318 | 355 | 126 | 299 | 182 | 47 | 64 |
| L5 executor 2 | 428 | 265 | 328 | 356 | 134 | 270 | 188 | 21 | 62 |

The matched two-job Clang rows come from a separate paired run. In the executor trial two-job Clang measured 464 ms cold and 260 ms no-op. No-op qualification still cost 103 ms for two-job Clang and 110 ms for the executor. Hotel IR grew from 13,130 to 13,344 bytes and executable size from 983,080 to 987,840 bytes.

Queue and documents, two jobs, median of three fresh output directories after a warm-up, warm qualification cache, nine launches per build. Wall clock resolution was 10 ms for fresh builds.

| Program | Mode | Wall ms | No-op ms | Native ms | Objects ms | Link ms | Launch ms | IR bytes | Executable bytes |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|
| Queue | Baseline | 540 | 302 | 366 | 72 | 62 | 1.12 | 49,594 | 985,728 |
| Queue | Clang | 490 | 259 | 328 | 75 | 63 | 1.15 | 49,570 | 996,680 |
| Queue | Executor | 470 | 266 | 308 | 51 | 62 | 1.06 | 49,570 | 996,680 |
| Documents | Baseline | 620 | 303 | 457 | 161 | 58 | 1.13 | 230,268 | 850,048 |
| Documents | Clang | 580 | 262 | 412 | 162 | 61 | 1.08 | 230,615 | 850,304 |
| Documents | Executor | 560 | 269 | 388 | 138 | 59 | 1.08 | 230,615 | 850,304 |

Keep ordinary Clang as default. Two-job qualification accounts for most of the Clang improvement. The executor saves object time on fresh builds but adds verification work on reuse. Unresolved boundaries include the two mysqli packs, raw native source and model export, and unsupported structural decoder schemas. Runtime and SDK publication still require native compilation.


## Change footprint

Relative to `6362bf9f5`, pairing removed and added lines within each zero-context diff hunk, excluding unrelated worktree changes.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler | 335 | 95 | 32 |
| Tests | 429 | 15 | 5 |
| Runtime and SDK publication | 152 | 27 | 6 |
| Generator | 12 | 5 | 0 |
| Documentation | 211 | 2 | 0 |

The [lowered call](../../../compiler/05_backend/lowering/runtime_calls.php) selects `$binding->service_name ?? $binding->name()`. The [C++ writer](../../../compiler/05_backend/emit_cpp/dump.php) uses `$entry_type = self::result_type($shape->slot);` for native iteration.
