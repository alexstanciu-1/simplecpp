# Booking checkpoints 1 and 2

Doc Status: planning

Date: 2026-12-05

## Decision

Keep the native plain-record representation in fresh LLVM. It matches Clang closely on this bounded test. llvm_try1 remains the default. Next test an owned invoice with visible destruction on normal and exceptional paths while keeping the quote and change request trivial. No claim of parity for Stage 4, arbitrary aggregates or external ABIs.

## What the test proves

[Source fixture](../../tests/on_demand/llvm_patterns/02_bookings/fixture.py) and [permanent regression](../../compiler/tests/llvm_fresh_booking.py). Each of 30,000 iterations reserves the last room, checks rejection and inventory, updates quantity, retries a stale update, checks the original and resulting values, accumulates the revised total, cancels and checks availability. Any incorrect transition exits the loop early with a failure code. The price sequence varies with a runtime seed. A separate Python oracle uses modular arithmetic for each row. Seed 17 totals 48,552,821. The application verifies original and edited totals. The meter also checks the full 64-bit result.

## Layout and visibility

[Layout](../../compiler/05_backend/llvm/layout.php), [plan](../../compiler/05_backend/llvm/plan.php), [IR](../../compiler/05_backend/llvm/module.php). Plain structures contain naturally aligned i64 fields, with absent or literal integer defaults. Methods, owners, non-integer fields and record reference parameters are outside this slice. Record operands carry layout and distinguish an aggregate value from its address. The private convention on dev002 transports one and two words as LLVM aggregates and larger values via byval and a separate sret destination. Clang spells small arguments as individual integers. There is no claim of general C++ ABI interoperability.

A final named indirect argument can use its own address because byval copies at the call and no later argument can change the snapshot. Earlier indirect operands retain explicit staging. A fresh indirect result initializing a local uses that local's storage. Assignment into an existing object still snapshots its RHS. In the optimized split caller, lines 55–56 use the same address for the result and next argument. The other two slots hold inventory and a deliberately modified independent copy. One-file optimization eliminates all calls and slots inside bookings. The seed-dependent pricing loop remains. LLVM may fold the inventory checks when it can prove their outcomes.

[Publication](../../compiler/05_backend/llvm_shared/project.php) persists embedded nominal layouts by unit and consults changed symbol contracts before rendering. Only booking and rules embed the three layouts. main consumes the integer result. The ordinary dependency and preparation machinery remains in use. Unchanged module bytes retain their objects.

## Method and results

dev002, x86-64, Clang 18, -O2, no LTO, up to eight compile jobs, prebuilt runtime. Identical Simple C++ source per representation across all backends. The native harness links the cold application objects, wraps main and calls the exported booking function directly. Five rounds per seed for seven seeds, shuffled across 12 binaries on logical CPU 16. Each process warms up, then times repeated batches with a monotonic clock. Medians exclude startup, compilation and warmup. A separate binary counts glibc malloc, calloc and realloc requests during one warmed batch. Requested bytes are cumulative, not peak live space. This probe does not count custom pools or direct mappings.

IR counts cover the optimized bookings body, excluding LLVM intrinsics and callees. For try1 the body runs inside a runtime frame. Its alloca count excludes frame-owned storage. These are static sites, not dynamic call counts.

| Case | ms per 30,000 | Heap requests | Requested bytes | Allocas | Calls |
|---|---:|---:|---:|---:|---:|
| scalar-split-fresh | 0.2532 | 0 | 0 | 1 | 8 |
| scalar-split-llvm_try1 | 7.9383 | 120,004 | 2,880,240 | 1 | 85 |
| scalar-split-clang | 0.2538 | 0 | 0 | 1 | 8 |
| scalar-unity-fresh | 0.0291 | 0 | 0 | 0 | 0 |
| scalar-unity-llvm_try1 | 7.6610 | 120,004 | 2,880,240 | 8 | 84 |
| scalar-unity-clang | 0.0277 | 0 | 0 | 0 | 0 |
| record-split-fresh | 0.3427 | 0 | 0 | 3 | 8 |
| record-split-llvm_try1 | 28.2513 | 974,956 | 87,838,928 | 1 | 124 |
| record-split-clang | 0.3532 | 0 | 0 | 3 | 8 |
| record-unity-fresh | 0.0285 | 0 | 0 | 0 | 0 |
| record-unity-llvm_try1 | 27.5444 | 974,956 | 87,838,928 | 9 | 124 |
| record-unity-clang | 0.0278 | 0 | 0 | 0 | 0 |

A separate interleaved comparison of the initial, final-argument and return-destination versions used 49 random seeds and 40 batches per observation. Cross-file record medians were 0.4962, 0.4013 and 0.3423 ms versus 0.3445 ms through Clang. The two copy changes reduced elapsed time by 31%. The final difference from Clang is too small to treat as an advantage.

## Incremental and correctness checks

The benchmark records 60 builds. All three modes rebuilt only rules on the private price edit, resident and restarted. Adding a leading field to Quote changes its size from 16 to 24 bytes and its calling convention. Fresh and Clang rebuilt booking and rules, while try1 rebuilt rules alone. All reused main. No-op resident and restarted runs compiled nothing and skipped linking. During the scalar revert try1 compiled two objects belonging to rules as it split that unit. The report distinguishes source units and actual object counts. The C++ driver also builds an entry adapter cold.

During initial testing the resident C++ fixture driver missed an equal-length revert within one timestamp second. The benchmark uses the existing source_edit helper to advance edited file timestamps. These rebuild results apply to detected edits. We did not modify the C++ change detector.

The extended regression reorders two same-sized fields and verifies restarted recovery. Four syntax flavors call a common provider, mutate a three-word by-value input, check the original, recover after an invalid consumer edit and match cold IR. The dev002 default suite passed 1,204/1,213 with the same nine failing names as the preceding baseline. The final expanded booking regression passed in 1.24 s by default and 6.85 s with the additional cases.

## Reproduction and source trail

[Evidence](../../tests/on_demand/llvm_patterns/02_bookings/evidence/) includes plans, before/after IR, intermediate callers, build reports and all timings. [Clang argument classification and emission](clang_quantity_study.md), [Rust transport](rust_quantity_study.md) and [synthesis](quantity_lowering_synthesis.md) link to the pinned sources.

```sh
ctest --preset default -R compiler_llvm_fresh_booking
SCPP_BOOKING_MATRIX=1 ctest --preset default -R compiler_llvm_fresh_booking
q=tests/on_demand/llvm_patterns/02_bookings
python3 -B "$q/run.py" /tmp/bookings-new
python3 -B "$q/report.py" /tmp/bookings-new/evidence
```

compare.py accepts directories from three runs for interleaved comparison. To reproduce intermediate versions, disable local destination reuse in Llvm_Control::block for the middle version and additionally disable the final named byval argument shortcut for the first version.
