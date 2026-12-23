# Applied record types and shared method bindings

Doc Status: planning

Compared with `a12490ad2` on dev002, PHP 8.5 and Clang 18. The two compiler snapshots used the same generated runtime and native archives. No change to source permissions, installed library format or native ABI.

## Checkpoints

1. A family interns its ordered arguments by canonical type identity. A lightweight application records its origin and arguments. The ordinary record type remains the semantic handle. Existing unary and binary native names are preserved.
2. The parser reads the record once. Layout consumers request a bound view through the existing record API. Fields share the written type syntax and own their mutable preparation facts and initializer expressions. The view still uses an AST record shell. There is no second parse of the family for each application.
3. Eligible calls bind the receiver and method arguments to the symbolic header. Preparation selects the shared plan. Lowering projects a signature for the binding on demand. A source fallback can still request a concrete declaration and body. Installed consumers use the published plan. Tests cover a change of route in both directions, role removal, deletion and recovery.

## Preparation scaling

Fifteen paired fresh PHP processes per size. Each program declares N nominal item types, N boxes, N reads and N² inferred method calls. Timings cover prepare_sources, excluding source generation and startup. Memory is process PHP memory_get_usage and memory_get_peak_usage in bytes. The permanent bindings.php check additionally repeats an explicit call to check reuse.

| N | Median ms before → after | Retained bytes | Peak bytes | Method entries | Concrete declarations | Shared implementations |
|---|---|---|---|---|---|---|
| 4 | 5.995 → 5.116 | 15,530,288 → 15,452,728 | 15,804,848 → 15,674,664 | 22 → 22 | 20 → 0 | 2 → 2 |
| 24 | 76.909 → 60.725 | 21,499,512 → 18,963,016 | 21,607,352 → 19,068,800 | 602 → 602 | 600 → 0 | 2 → 2 |

The 602 entries comprise two symbolic headers and 600 distinct receiver/method bindings. Their number still scales with actual use. In the separate 1×1, 1×3, 3×1 and 3×3 scale fixture, unified lowering emitted five shared algorithms and zero concrete implementations throughout. The specialization control emitted 5, 17, 17 and 39 concrete bodies respectively. The full record executable retained eight shared definitions on both backends.

## Small application

Split units, default visibility, O2, no LTO. Used unified_records/workload.inc with records.phs, ops.phs and the generic_visibility driver. Medians of 13 alternating pairs, 250,000 iterations per native workload. Wall includes PHP startup through emission, excludes Clang and linking. Backend covers publication, lowering and emission. This small sample does not establish a general execution speedup.

| Backend | Wall ms | Backend ms | PHP peak bytes | Emitted bytes | Executable text bytes (size) |
|---|---|---|---|---|---|
| C++ | 126.441 → 123.870 | 3.069 → 3.055 | 24,749,280 → 24,660,496 | 46,852 → 47,160 | 647,426 → 647,410 |
| LLVM | 131.885 → 131.109 | 3.215 → 3.081 | 25,052,424 → 24,963,640 | 56,878 → 57,133 | 653,788 → 653,788 |

| ns/op | C++ before → after | LLVM before → after |
|---|---|---|
| constant | 1.377 → 1.369 | 1.377 → 1.374 |
| identity | 1.376 → 1.376 | 1.354 → 1.369 |
| borrow | 2.202 → 2.178 | 2.182 → 2.189 |
| forward | 2.202 → 2.192 | 2.197 → 2.190 |
| repeat | 2.214 → 2.188 | 2.462 → 2.464 |
| deep | 2.203 → 2.189 | 4.643 → 4.698 |
| pair | 2.204 → 2.190 | 2.456 → 2.452 |
| mixed | 94.502 → 93.573 | 95.704 → 95.047 |
| string | 41.429 → 41.282 | 35.405 → 35.436 |

The emitted code grew slightly. The C++ diff includes caller-visible forwarding code and inline attributes. Physical adapter sharing and broader Element eligibility remain separate work.

## Verification

From compiler/tests/compiler_capabilities, run unified_records/run.sh and SANITIZE=1 libraries/records.sh from the repository root using their full paths. Both passed, including ASan/UBSan, lifetime checks, incremental versus clean edits, source builds and all four installed provider/consumer pairings.

With numeric and JSON enabled, unified_composition/matrix.php --verify across all 48 suites matched 4,407 shared cases, 76 unpublished, 32 rejected and 3 arity errors. No unexpected fallback. Six suites also ran native groups on both backends (methods, receivers, replacement, indirect, sequences and member_destinations). Of 174 executions, 146 passed directly. The 28 expected failures hit an ASan allocation/deallocation mismatch in the local libc++ exception path, reproduced with the baseline and a standalone std::invalid_argument throw. With only alloc_dealloc_mismatch disabled for these reruns all 28 matched stdout, stderr and status 1.

ctest --preset default -j24 passed 984 of 994 on first run. Both initialization ownership tests and native_qualification_cache passed in isolation after removing CPLUS_INCLUDE_PATH for their toolchain probes. The other seven failures reproduced against the baseline under the same configuration. These were compiler_style, compiler_stable_hash_native, compiler_json_native, compiler_app_namespace_native, generator_parity, runtime_family_contract and scalar_contract. Comparing style findings without path prefixes and line numbers showed no additions.
