# R2-13 · Order-independent collection relays and optimizer visibility

Doc Status: planning

[Audit](runtime_2_r213_audit.md) · [R2-12 reference](runtime_2_r212_results.md) · [Grouped tests](../../../runtime_2/factory_checks.py)

## Decisions

1. Observe private owners and prospective copy slots during ordinary preparation. Keep the symbolic binding on the local call edge until graph resolution. A caller no longer reads its callee's incomplete body summary while preparing an expression.
2. Visit descendants before their callers using the existing graph walk. Settle substitutions on the generation's cloned edges in source order. A plain eligible relay can use the existing record projection, including the same snapshot qualification as local construction. Freeze binder positions and release the edge's binding reference before publication. Lowering reads the published plan. No second AST traversal or new descriptor ABI.
3. **Checkpoint one passed.** Replayed the six audit arrangements with visibility enabled and disabled. All produced 7ok with zero concrete generic definitions. Also checked deeper forwarding, record methods, reordered and repeated arguments, 48-byte payloads and private copies. A relay with two intermediate locals exposed a missing scratch charge during development. Recording the prospective local slots fixed it. Provider deletion diagnosed the missing generic, and restoration matched a clean build across three emitted units.
4. For Runtime 2 owner chains, replace the four-definition stop with the existing unit cost budget of 64 plus 32 for records. Charge unique definitions once, including prepared scratch places. If a descendant exceeds the budget, keep an ordinary linked call. Budget forced expansion separately for repeated concrete requests and each occurrence along a path. Apply attributes to selected caller and callee pairs in the consuming unit. Retain the callable definition. These costs estimate growth in operations and slots, not exact machine stack usage.

## Checkpoint two on dev002

Four installations from the isolated R2-12 baseline at `000b6b1a2`. The settled variant includes the order fix alone. The partial experiment stops before SDK leaves on owner paths. The complete candidate includes eligible leaves. All four use the same split source, with the helper unit defining wrap and pick and the main unit defining relay and measure. In this file arrangement even the baseline shares all five definitions. No compilation or instrumentation during the timing loop.

| Input | Baseline ns | Settled ns | Partial ns | Complete ns | Caller stack partial / complete |
|---|---:|---:|---:|---:|---:|
| Integer | 48.17 | 48.14 | 27.07 | 13.34 | 136 / 72 |
| Heap string | 140.95 | 140.83 | 127.16 | 117.60 | 328 / 296 |
| Nested vector | 152.68 | 152.50 | 127.72 | 128.17 | 264 / 264 |
| Wide record | 287.68 | 285.68 | 269.91 | 263.33 | 600 / 568 |

The partial integer caller retained append and at. The complete caller retained malloc and free. Nested already had visible SDK operations via ordinary use. Complete visibility increased the wide binary from 27,368 to 31,464 bytes compared with partial. Prefer full exposure within budget and keep a linked boundary for longer paths. Preserve existing recursion restrictions.

## Reproduction

Run the [staged installation](../../../runtime_2/README.md) with PHP 8.5 and Clang 18.1.3. Use direct LLVM at -O1, no LTO, PCH, debug or runtime archive. One build at a time, system linker, fresh caches then warm object reuse. Pin measurements to dev002 CPU 11. Alternate revisions, one warm-up and 21 measured processes per variant. Each process runs 100,000 iterations including process startup. Record executable file bytes, Clang -fstack-usage for fn_measure, and separate linker-wrapped application malloc counts. These are per-function frames, excluding callees. Out-of-line descriptor-sized temporaries cost additional dynamic stack.

Use the [audit example](runtime_2_r213_audit.md) with the existing WRAP from factory_checks.py. Each loop obtains $x from relay and sums the index, strlen of a 26-byte string, item two of [1,2,3], or field a of a 48-byte record containing that string and three integers. Expected checksums are 4999950000, 2600000, 300000 and 600000. For controls use measure_vector.py with --factories and the R2-12 additional loops.

## Integrated verification and final measurements

The isolated dev002 Runtime 2 runner recorded 273 builds, 228 executions and 32 expected rejections. Split project probes execute separately. The run covered 156 sanitizer executables and the dependency check across 429 object/archive paths. ASan and leak checks cover the linked programs. Linking the UBSan runtime does not instrument arbitrary handwritten IR. Injected failures, managed rollback, clean versus restored IR, and warm object reuse passed. No application C++ translation units.

Final paired medians and bytes, R2-12 → R2-13. Each split workload owns five shared implementations, has zero concrete generic bodies and exposes four optimizer copies in the candidate. Baseline had zero visible copies except two for nested. The owned definitions include the SDK operations.

| Input | ns/iteration | Caller frame | Executable | size text | Emitted IR | malloc calls, both |
|---|---:|---:|---:|---:|---:|---:|
| Integer | 47.93 → 13.26 | 72 → 72 | 17,104 → 16,728 | 6,411 → 5,129 | 34,705 → 45,112 | 100,000 |
| Heap string | 140.32 → 116.31 | 136 → 296 | 27,368 → 26,976 | 11,798 → 12,318 | 89,970 → 100,375 | 700,001 |
| Nested vector | 151.35 → 127.49 | 120 → 264 | 21,200 → 21,200 | 7,275 → 8,715 | 53,451 → 57,449 | 800,002 |
| Wide record | 286.96 → 265.04 | 376 → 568 | 27,368 → 31,464 | 13,390 → 15,478 | 94,472 → 104,888 | 800,001 |

Optimized measure no longer calls relay in any case. Integer lost both allocas. Wide went from six to nine allocas and two to twenty indirect call sites in the caller as work moved into it. These are static sites, not executed call counts. The retained out-of-line relay frame increased from 72 to 152 bytes plus dynamic storage. Neither frame measurement establishes peak stack depth.

| Split cold sample, ms | Qualification | LLVM object | Link + publish | Native | Overall including run |
|---|---:|---:|---:|---:|---:|
| Integer | 190 → 200 | 82 → 87 | 28 → 28 | 300 → 316 | 434 → 452 |
| Heap string | 187 → 198 | 157 → 186 | 27 → 28 | 373 → 413 | 517 → 558 |
| Nested vector | 190 → 198 | 92 → 120 | 27 → 28 | 311 → 346 | 459 → 494 |
| Wide record | 189 → 194 | 165 → 204 | 27 → 28 | 382 → 427 | 542 → 586 |

Cold samples are individual observations from separate builds. Direct IR bypasses the C++ frontend. Across eight ordinary factory controls, median qualification, object generation, link and native wall were 197.9 / 128.5 / 28.8 / 355.2 ms before and 195.8 / 126.3 / 27.9 / 352.8 ms after. Overall cold / warm medians were 486.2 / 248.1 → 485.0 / 248.3 ms. Maximum reported cold RSS was 88,576 → 88,320 KiB. All eight retained identical executable sizes, IR lengths and allocation counts. Direct pick improved from 41.68 to 13.00 ns. Protected delivery and wide factory controls measured 34.04 → 34.22 and 119.29 → 119.22 ns.

## Boundaries and implementation

The 18-hop test retained 23 shared definitions with 15 visible copies and a linked boundary. Neither it nor the 24-site fan-out forced expansion. The recursion control and existing 124-field limit fixture each retain one concrete body. The 123-field fixture still shares. Future cost tuning should consider managed caller stack and text growth together. No source permission, descriptor ABI or toolchain default changed.

[Lowering](../../../compiler/05_backend/lowering/elements.php) reads settled temporary binders. [Preparation](../../../compiler/04_analyze/prepare/shared_generics.php) charges expansion separately.

```php
$this->binders = record_projection::body_binders($fn) + ($plan->record?->temporaries ?? []);
$cost += $plan->visibility_cost(true);
```
