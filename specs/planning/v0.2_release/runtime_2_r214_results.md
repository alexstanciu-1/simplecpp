# R2-14 · Ordered map methods

Doc Status: planning

[Audit](runtime_2_r214_audit.md) · [Contract](../../hash_slice.md#runtime-2-ordered-source-provider) · [Implementation](../../../runtime_2/collections/hash.phs) · [Tests](../../../runtime_2/hash_checks.py)

## Decisions and checkpoints

1. Publish byte equality and hashing on the canonical string from target metadata. Reuse integer eligibility and the ordinary record projection for HashKey binders. Concrete requests select only demanded physical functions. Forwarded calls pass them by binder position. Equality compares lengths and all bytes, treating a fresh empty owner and a live terminator alone as equal.
2. **Checkpoint one passed locally.** In an isolated trusted unit exercise reordered forwarding, integer and byte operations, inline and heap strings, embedded zeros, zero masks, high bits and invalid group ranges. A user source cannot call the private scan primitive. LLVM 2 checks the full 32-byte initialized range before a single unaligned read. Group masks use header geometry and the prepared stride. Only the installed source interprets lanes as buckets.
3. **Checkpoint two passed locally.** Adapted the reference dense provider by removing its package export marker. The loader attaches both sources to the opt-in package. Check private key and value projections and the adopted roles. The index buffers remain implementation details. Managed insertion failures at five acquisition points left one old entry intact and the new key absent. Two replacement failures preserved the old value. Removal and reinsertion, nested vectors, provider edits and recovery passed. Forcing every integer hash to zero also passed the 500-entry alternating removal check.
4. Production selection and the previous SDK remain unchanged. The target metadata fingerprint changes. Regenerate the private string package when upgrading an existing installation. No C++ support artifact is needed.

[Preparation](../../../compiler/04_analyze/prepare/record_projection.php) and [descriptor selection](../../../compiler/05_backend/emit_llvm_2/descriptors.php) use the existing shared ABI.

```php
if (Generic_Policy::projected_locals() && $type instanceof generic_parameter_type && $type->has_hash_policy()) return true;
if (str_starts_with($id, 'key_hash_') || str_starts_with($id, 'equal_')) return $this->key_operation($id);
```

## Integrated evidence

On dev002 an isolated R2-13 installation with just the R2-14 changes passed 295 build requests, 247 runner-counted executions, 35 expected rejections and the object import check over 567 object/archive paths. 170 sanitizer executables were produced. The runner instruments IR for ASan, enables leak detection and links the UBSan runtime. This does not imply full UBSan instrumentation. An additional sanitizer replay forced identical hash values on all 500 entries. All surviving lookups and order checks passed. The runner compared restored and clean LLVM units, confirmed warm reuse and checked for C++ artifacts and unexpected imports.

| Fixture | Owned shared functions | Optimizer copies | Concrete functions |
|---|---:|---:|---:|
| Reordered keys | 3 | 0 | 0 |
| Growth and removal | 10 | 3 | 0 |
| Six map combinations including a vector value | 14 | 7 | 0 |
| Insertion rollback | 8 | 1 | 0 |
| Replacement rollback | 7 | 0 | 0 |
| Byte-string keys and missing lookup | 8 | 0 | 0 |

The mixed fixture owns eight map methods, three index helpers and three vector methods. Each used declaration has one implementation. These counts exclude private physical helper functions and the application entry. String and integer operations are physical providers and do not depend on the mapped value.

## Measurements

[Driver](../../../runtime_2/measure_hash.py), dev002 CPU 11, Clang 18.1.3, direct LLVM at -O1, one build at a time, system linker, no C++ frontend, PCH, debug, LTO or runtime archive. Each executable ran once to warm up and eleven times in alternating order. Times include process startup, setup, output and teardown, divided by operation count. The comparison of output bytes runs outside the timing interval. Count application malloc calls separately with the vector driver's linker wrapper. No R2-13 map was available for a paired comparison.

| Workload | Median ns/op | malloc per process | Binary bytes | Raw IR bytes | Shared / visible |
|---|---:|---:|---:|---:|---:|
| 50k inserts reserved | 91.38 | 4 | 21,376 | 91,386 | 7 / 1 |
| 50k inserts growing | 151.53 | 52 | 21,376 | 89,780 | 7 / 1 |
| Integer hit | 28.78 | 4 | 21,320 | 87,269 | 6 / 0 |
| Integer miss | 20.76 | 4 | 21,320 | 85,803 | 6 / 0 |
| Existing integer put | 28.00 | 4 | 21,320 | 88,836 | 6 / 0 |
| 4-byte string hit | 61.08 | 4 | 31,624 | 144,732 | 6 / 0 |
| 26-byte string hit | 103.43 | 300,008 | 31,624 | 144,801 | 6 / 0 |
| Remove and reinsert | 53,232.29 | 4 | 25,544 | 121,804 | 8 / 2 |

Integer reads and replacement use 262,144 operations over 4,096 entries. Erase uses 2,048 pairs on that table. Text measures 100,000 hits on one key. Compare only like workloads. These are first baselines for this provider.

| Build ms | Qualification | IR objects | Link + publish | Native wall | Overall cold / warm |
|---|---:|---:|---:|---:|---:|
| Reserved | 194.9 | 112.8 | 29.2 | 337.8 | 490.4 / 244.3 |
| Growth | 196.0 | 113.2 | 27.1 | 337.1 | 492.2 / 239.0 |
| Integer hit | 188.5 | 110.7 | 27.7 | 327.8 | 480.4 / 243.5 |
| Integer miss | 187.4 | 108.3 | 27.9 | 324.6 | 477.0 / 240.0 |
| Replacement | 189.1 | 112.0 | 27.4 | 329.5 | 480.9 / 239.4 |
| Short string | 184.9 | 200.3 | 27.9 | 413.9 | 564.5 / 240.7 |
| Heap string | 188.3 | 200.8 | 27.8 | 417.8 | 568.9 / 240.4 |
| Erase | 186.6 | 129.9 | 27.4 | 344.8 | 498.9 / 241.5 |

## Follow-ups

- Dense ordered erase shifts three arrays and scans index positions. Keep this explicit linear cost for review.
- Heap hits copy the argument at the application call, acquire it again before forwarding from at, then acquire the candidate before equality. Review borrowing under proof before optimizing.
- Package attachment adds a source unit even to vector-only builds. The integer fresh control went from two to three emitted units and 41,918 to 42,641 IR bytes. Consider demand-driven publication later.
- Standard indexed syntax, typed literals, writable traversal, arbitrary nested maps and wider numeric module publication remain outside this qualification. The private physical operation selection still distinguishes integer widths and byte text. Hashing is deterministic and has no collision-resistance guarantee.
