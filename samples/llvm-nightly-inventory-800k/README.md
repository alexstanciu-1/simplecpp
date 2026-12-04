# Stage 3 — Multi-night inventory and reservations

The CLI books every night in a half-open date range. Day zero is Friday. Inventory tracks both offered nights and available rooms, so an unoffered night and a sold-out night yield different decisions. Prices and cancellation fees are integer cents.

## Booking and amendment

The executable with no arguments exercises a four-night calendar with availability `[1, 1, 1, 0]`. Each row shows the state after the request.

| Request | Outcome | Free rooms Fri / Sat / Sun / Mon |
|---|---|---|
| Book Fri–Sat | Confirm R1 | 0 / 0 / 1 / 0 |
| Book Sat–Sun separately | Sold out on Sat | 0 / 0 / 1 / 0 |
| Move R1 to Sat–Sun | Keep Sat, release Fri, acquire Sun | 1 / 0 / 0 / 0 |
| Extend R1 through Mon | Sold out on Mon, R1 retains Sat–Sun at 19,000 | 1 / 0 / 0 / 0 |
| Cancel R1 twice | First refunds 17,500 after a 1,500 fee. Second has no effect. | 1 / 1 / 1 / 0 |

`booking.phs` looks up the old stay and checks all requested nights before transferring stock. `reconciliation.phs` walks the live ledger to check available plus occupied against published capacity. `settlement.phs` applies cancellation terms to the stored booking amount. `pricing.phs` calls nightly, weekly, and package implementations through one interface. The LLVM dispatch increment supports direct implementations with required integer value parameters and an integer result.

`quote airport_business` quotes a seven-night stay. `quote unknown` reports an unoffered property. `batch` uses one negotiated contract throughout. Each of its 200 cycles books two overlapping stays, moves one, reconciles, cancels both under different terms, and reconciles again. The baseline ends with 400 bookings, 200 amendments, 400 cancellations, zero active bookings and four rooms free on Friday. Retained and refunded amounts are 300,000 and 21,900,000 cents respectively.

## Source and verification

The full manifest contains 800,169 bytes across 457 Simple C++ units. Of those, 444 property contracts account for 738,243 bytes and the dispatch catalog accounts for 46,169 bytes. Each property calculates allotment, rates, service fees and minimum stays, then publishes nightly stock. The checkpoints grow the number of these contract units while retaining the same booking flow. Their dependency shape represents a wide provider catalog with a shared application core.

Run from the repository root with the Clang/libc++ runtime built in `build/clang`. The two-backend suite uses the same layout facts and runtime archive. Run the cross-checkpoint matrix on dev002.

```sh
python3 samples/llvm-nightly-inventory-800k/tests/collection_checks.py --php php8.5 --sanitize
python3 samples/llvm-nightly-inventory-800k/tests/scenario.py --php php8.5
python3 samples/llvm-nightly-inventory-800k/tests/incremental.py --php php8.5 --output /tmp/stage3.json
```

The collection fixture checks independent field copies, mutation through a shared instance, single receiver and key evaluation, a missing-key update, and traversal with removal, insertion, break, continue and early return. The sanitizer option instruments the LLVM fixture and record bridge.

The incremental suite builds an isolated manifest for each size and mode. At every successful revision it compares every emitted module or generated C++ source and header with fresh lowering, then checks the executable against expected status and exact output. The interface edit first invalidates implementations and then the checkout call. During both failures, the suite compares the primary diagnostic with fresh preparation and checks the published files, executable digest and last successful program behavior.

Wall time covers publication through native build, including driver overhead. Native compile is the elapsed span of parallel object jobs. Validation and the timed transaction batch run outside the build timer. A cold build starts with empty compiler outputs and an already built runtime. The restart tests launch a new PHP compiler against the preceding published state. Native C++ dependencies come from Clang depfiles consumed by Ninja.

## Measurements on dev002

PHP 8.5 and Clang 18, development build flags, parallel native compilation. Each build cell is one observation. The batch measurement is the median of five executable launches, including process startup. A second cold build per backend and additional timing fields are in [the full measurements](tests/dev002-results.json).

| Source bytes | Units | Bodies | Resident cold LLVM / C++ (ms) | Layout edit LLVM / C++ objects | Batch LLVM / C++ (ms) |
|---:|---:|---:|---:|---:|---:|
| 200,384 | 117 | 553 | 711 / 941 | 1 / 114 | 24.6 / 6.6 |
| 401,640 | 231 | 1,123 | 1340 / 1595 | 1 / 228 | 25.9 / 8.2 |
| 800,169 | 457 | 2,253 | 2556 / 3040 | 1 / 454 | 25.5 / 7.5 |

### Edits at 800,169 bytes

Each successful non-empty edit links once in each backend and mode. The table counts only native objects compiled. Both diagnostic rows retain the last successful executable.

| Revision | Objects LLVM / C++ (both modes) | Resident LLVM / C++ (ms) | Restart LLVM / C++ (ms) |
|---|---:|---:|---:|
| No source change | 0 / 0 | 158 / 48 | 219 / 107 |
| Weekly price body | 1 / 1 | 303 / 203 | 1377 / 1801 |
| Cancellation penalty body | 1 / 1 | 312 / 401 | 1349 / 1989 |
| NightlyStock field | 1 / 454 | 842 / 1991 | 1861 / 2901 |
| Interface gains a parameter | 0 / 0 | 53 / 36 | 1011 / 1001 |
| Implementations repaired, caller stale | 0 / 0 | 33 / 16 | 1369 / 1343 |
| Caller repaired | 4 / 7 | 320 / 413 | 1830 / 1964 |
| Five related source edits | 5 / 5 | 319 / 422 | 1305 / 1963 |

At 800 KB the cold resident LLVM publisher took 1,549 ms, including 190 ms emitting IR. Native object compilation took 745 ms and linking took 137 ms. The C++ publisher took 1,690 ms, Clang compiled for 1,198 ms and the link took 144 ms. The C++ harness reports publication as a whole.

Changing one cancellation penalty prepared the six bodies in the settlement unit plus two consumer bodies in the resident compiler. It rendered three units. Only settlement changed on disk. LLVM compiled the one object in 23 ms and C++ in 203 ms. After restart LLVM prepared the six settlement bodies, compiled the one object in 28 ms, and spent 1,055 ms in the publisher.

The layout edit prepared 2,245 of 2,253 bodies and rendered 454 units resident. Only the LLVM model module changed. After restart LLVM prepared all 2,253 bodies and again compiled one object. C++ changed one generated header and compiled its 454 dependent translation units. Object reuse and the time spent deciding what to emit are separate costs here.

The 800 KB batch took 25.5 ms on LLVM and 7.5 ms on C++. Both finished with the same verified ledger and settlement totals. This times the entire executable workload, including startup, allocation, record copies, traversal, and policy calls. It does not isolate a cost for dynamic dispatch.

### Five-file edit of approximately 30 lines per file

Run the following on dev002 to apply [the feature patch](tests/five-file-edit.patch) to an isolated copy of the full baseline. The patch changes bodies in contract terms, inventory, pricing, settlement and reconciliation. It leaves function signatures and top-level comments intact. Its diff contains 130 added and 22 deleted lines. Replacements contribute one line on each side.

```sh
python3 samples/llvm-nightly-inventory-800k/tests/incremental.py --php php8.5 --size 800000 --large-edit --output /tmp/stage3-feature.json
```

The feature introduces a direct-channel service fee, reserves capacity for operations, adds a booking charge and adjusts the late-cancellation penalty. The revised reconciliation checks overnight holdings against the calendar. The test verifies both native builds against expected output and compares each generated file with fresh lowering. The batch ends with three rooms free on Friday, 315,000 cents retained and 21,962,000 cents refunded. [Resident and restart measurements](tests/dev002-five-file-edit.json)

### Optimized build with six native jobs

On dev002, three independent runs at `-O2` and `-j6` gave median resident cold-build times of 4.715 s for LLVM and 5.699 s for C++. The five-file body edit took 358 ms and 462 ms respectively. After compiler restart the same edit took 1.336 s and 2.045 s. Every edited build compiled exactly five objects and linked once.

```sh
python3 samples/llvm-nightly-inventory-800k/tests/incremental.py --php php8.5 --size 800000 --large-edit --optimization 2 --jobs 6 --output /tmp/stage3-o2-j6.json
```

[Measured runs and phase profile](tests/dev002-o2-j6.json). In the separate resident profile, scan and parse cover the shared PHP frontend. The C++ frontend-to-bitcode pass disables LLVM optimization passes; the bitcode-to-object pass runs at `-O2`. These two timed commands serialize bitcode to disk. The ordinary build uses one Clang invocation per object. Clang trace totals sum elapsed spans across parallel jobs.
