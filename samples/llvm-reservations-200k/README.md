# Stage 2 hotel reservation CLI

Run a booking session against one supplier and room category. With no arguments the CLI quotes a two-night Harbor stay in cents, books its last room, rejects a second booking, extends the stay by a night, cancels and rebooks. The final line reports remaining inventory. Each invocation starts with the published stock. With arguments, the CLI executes commands in order. Change and cancel apply to the most recently booked active confirmation. Invoice lists the quote's charges in billing order.

From the repository root, with the Clang runtime and native layout facts built, run

```sh
work=$(mktemp -d)
php compiler/main.php llvm project samples/llvm-reservations-200k build/clang/native-layout/facts.json "$work/ir"
python3 compiler/tools/llvm/native_build.py "$work/ir" "$work/native" build/clang/libscpp_runtime.a
"$work/native/program"
"$work/native/program" harbor harbor-double quote book book change cancel book
"$work/native/program" airport_inn single invoice
```

The default session prints

```text
quote 19850
booked R1
sold out
changed 29650
refund 29400
booked R2
available 0
```

## Source and dependencies

The full manifest selects 201,267 source bytes across 85 units. Harbor and 77 other suppliers publish room inventories. Most of the growth comes from room definitions with their own allocation, nightly price, service charge, discount threshold and cancellation policy. Four package schedules bill linen service, breakfast, cleaning and transfers differently. The size measures this catalog-heavy workload.

The catalog selects a supplier's room vector. The desk searches it by value, retains the selected stay and price breakdown in a reservation, and indexes booked records by confirmation code. Amendments read a copy, calculate a new booked price, and write it back. Inventory methods operate on the same instance. A flexible cancellation uses the invoice total and a deposit cancellation refunds accommodation. The invoice function returns a typed vector of charges. [Booking desk](desk.phs) · [Inventory and refunds](inventory.phs) · [Package schedules](tariff.phs) · [Invoice](invoice.phs)

## Reproducing the checks

Run the scale matrix on dev002 from the repository root. The test copies manifest-selected sources into temporary projects, retaining whole suppliers in manifest order until the requested size is reached. It rebuilds the catalog for that selection. The C++ oracle compiles and runs at each size. Each successful LLVM revision must match all freshly generated modules byte for byte and pass the same exit-status, stdout, stderr and final-inventory assertions as an independently built fresh LLVM executable. A failed method-signature edit must preserve the published IR checkpoint, native checkpoint and runnable booking session.

```sh
python3 samples/llvm-reservations-200k/tests/checkpoints.py --php php8.5 --output /tmp/reservation-results.json
python3 samples/llvm-reservations-200k/tests/nested_edits.py --php php8.5 --sanitize
```

The focused fixture exercises nested by-value copies across files, vector and hash copy/read/write semantics, embedded-NUL string keys, checked lookup failures, integer-backed enum comparisons and switch, and loop exits through continue, break and return with heap-backed string temporaries. The sanitizer variant instruments the record bridges and links the application with AddressSanitizer and UndefinedBehaviorSanitizer, with leak detection enabled. It links libc++ statically so the sanitizer can intercept allocation and deallocation of checked-lookup exception messages. All six instrumented revisions passed on dev002, including their expected failure paths. [Fixture](tests/nested/main.phs) · [Test driver](tests/nested_edits.py)

## Reading the dev002 measurements

The measured host was x86-64 dev002 with 32 available CPUs, PHP 8.5.12, Clang 18.1.3 and Python 3.12.3. Each row represents one build. The wall clock includes PHP execution, state checks, object verification and executable publication. A restart row includes starting a new PHP process. The C++ oracle and repeated fresh LLVM comparisons run outside the timed interval. The results are single observations on this host. [Machine-readable measurements](tests/dev002-results.json)

- **Frontend** covers input discovery, checkpoint checks, parsing and incremental work selection before body preparation.
- **Prepare** measures semantic preparation. **Emit** measures in-memory LLVM IR rendering. The emitted count includes modules whose IR bytes proved identical.
- **Compile** measures elapsed time across the parallel dirty-object jobs. **Link** measures the native link invocation. Objects are selected by module content and toolchain identity.
- **Peak RSS** samples summed resident memory for live child processes during the build. Shared pages can be counted in more than one process, and short peaks between samples can be missed. **Fan-out** counts source units watching a given symbol and reports the maximum.

### Checkpoint results

| Source bytes | Units | Bodies | Max symbol fan-out | Cold wall, ms | Cold peak RSS, MiB | Rate edit resident, ms | Rate edit after restart, ms |
|---:|---:|---:|---:|---:|---:|---:|---:|
| 50,343 | 25 | 30 | 21 | 324 | 972 | 157 | 281 |
| 100,682 | 45 | 50 | 41 | 437 | 1635 | 156 | 317 |
| 201,267 | 85 | 90 | 81 | 645 | 1934 | 173 | 413 |

At full size, the private rate edit changes the two-night quote from 19,850 to 20,050 cents and the three-night amended total from 29,650 to 29,950. Both modes prepare the Harbor body, emit its module, compile its object and link once.

| Full-size edit | Objects | Bodies prepared resident / restart | Wall resident / restart, ms |
|---|---:|---:|---:|
| No change | 0 | 0 / 0 | 79 / 157 |
| Supplier rate | 1 | 1 / 1 | 173 / 413 |
| Refund method body | 1 | 5 / 3 | 180 / 407 |
| Nested stay layout | 1 | 88 / 90 | 270 / 511 |
| Repaired public method call | 2 | 4 / 90 | 180 / 506 |
| Embedded deposit-policy value | 79 | 88 / 90 | 419 / 647 |

The layout edit changes one object even though preparation visits almost the entire application. The enum edit reaches the supplier factories, the Harbor factory and the refund method provider that embed the changed deposit-policy value. The checkpoint stores the nominal case and its embedded integer for each emitting unit.
