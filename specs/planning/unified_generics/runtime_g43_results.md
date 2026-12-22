# G4.3 read-only traversal

Doc Status: planning

Baseline `8b5c4af3e`. The client compiler changed. The G4.2 installed provider,
native ABI, production split and CSV bindings and both emitters stayed fixed.

## G4.3.1–2 checkpoint

The [traversal contract](../../collection_traversal.md) retains by-value semantics.
String metadata permits eliding its private copy allocation. Preparation checks
the entire prepared body after ordinary binding and conversion. Only a fresh
identity binding over a named local or parameter with validated slot access
qualifies. A const reference alone cannot exclude another writable alias.

The [preparation matrix](../../../compiler/tests/compiler_capabilities/standard_collections/observation.php)
passed with both SDKs. Five loops qualify for borrowed reads, six retain owned
snapshots and one retains writable access. Existing preparation rejects moving
the loop binding. The test preserves that diagnostic.

## G4.3.3–4 delivery and verification

Lowering reuses the checked projection for a single visit. It preserves live
count tests, key delivery, byte bounds failures and exceptional cleanup.
The standard collection and focused borrowing and traversal gates passed on
dev002 for all four C++ and LLVM provider/client pairings with sanitizer checks.
The runtime feasibility checks also passed. The grouped cases exercise alias
clear, same-slot replacement, existing destinations, independent string append,
early exit, stale-proof withdrawal and recovery. Separate incremental
checks for C++, JavaScript and Python syntax verified accessor selection on
both backends after mutation, a failed edit and recovery. Depths 1, 4 and 8 retain zero
typed hooks. The archive has 22 shared methods and three private helpers.
Four existing concrete client forwarding bodies remain.

## Measurements

Dev002 CPU 6, 12 rotating measured rounds after warmup. The [runtime probe](../../../experiments/runtime_feasibility/)
used the G4.2 byte-view path for both clients. Times are median microseconds
per complete workload. Allocation counts agree between backends.

| Input | C++ before → after | LLVM before → after | Handwritten C++ | Production | Allocations before → after |
|---|---:|---:|---:|---:|---:|
| Split 4096 bytes | 12.920 → 9.147 | 11.744 → 8.745 | 6.580 | 6.846 | 264 → 136 |
| Join 4096 bytes | 82.305 → 77.391 | 82.265 → 77.702 | 77.572 | 107.190 | 42 → 26 |
| CSV 2303 bytes | 42.770 → 32.677 | 37.976 → 32.270 | 20.355 | 23.364 | 10 → 10 |

All 16 split, join and CSV input cases improved in median time on each backend.
Allocated bytes fell from 20,240 to 16,144 for split and from 259,479 to
193,927 for join. CSV stayed at 48,864 bytes because its fields fit inline.

A separate instrumented run estimates one traversal from the difference between
eight passes and one, divided by seven. The 129-field split lost all 129 copies
and 128 allocations per traversal. Time fell from 3903 to 489 ns in C++ and
2691 to 237 ns in LLVM. The 640-field CSV lost all 640 copies and remained
allocation-free during traversal. Time fell from 14671 to 2233 ns in C++ and
6505 to 1104 ns in LLVM. These estimates include loop overhead.

Optimized field checksum code lost the by-value accessor and per-item string
destruction. Object symbol sizes fell from 266 to 167 bytes in C++ and 360
to 316 bytes in LLVM. Live size checks and cold checked failure paths remain.
C++ retains text read and size helpers. Split and CSV construction still leave
a gap against handwritten C++. Further work should measure those costs separately.

Unknown calls, mutation through aliases, escaping values, nested loops and
unqualified payloads keep the ordinary owned path. Key borrowing, automatic
borrowing of arbitrary generic values and public reference semantics are outside
this change.
