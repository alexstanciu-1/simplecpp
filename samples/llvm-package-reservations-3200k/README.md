# Stage 4 — Rail and hotel package reservations

The runnable project is in [app](app/module.json). It sells one rail seat and one hotel room together. A failed request for either resource leaves the other available. A duplicate confirmation cannot consume inventory twice. Cancellation refunds the stored quote even after the caller changes its copy, restores both resources, and releases the confirmation code. The no-argument scenario finishes with a successful rebooking.

The `audit` command visits every supplier, month and ticket product and prints the annual sum for each supplier. The full catalog contains 44,976 fares. A checkout calls package pricing, the regional directory, a supplier, and a product schedule. A regional directory covers up to 24 concessions. Hotel pricing is shared. Each supplier can change its fares independently. This is a generated tariff workload with repeated code shapes and distinct prices. It exercises a wide catalog with a short cross-file dependency chain.

| Checkpoint | Selected Simple C++ bytes | Suppliers | Source units |
|---|---:|---:|---:|
| 800 KB | 803,294 | 234 | 255 |
| 1.6 MB | 1,602,934 | 468 | 499 |
| 3.2 MB | 3,205,624 | 937 | 988 |

Source size counts only files selected by the application manifest, including comments. Each checkpoint contains the full booking, cancellation and audit workflow. The materializer writes projects into empty directories. The full checkpoint reproduces the supplied application byte-for-byte.

## Invoice dependencies

The `invoice` command books a real package, issues an invoice from the confirmed booking, changes the rail quantity and prints a projection of the invoice. The write requires the expected quantity to match. Replaying the same change is rejected. Cancellation refunds the stored booking price even after the billed quantity changes.

OpenM3's invoice application brings an item model, item edits, write planning and selectors together across files. Here [invoice_items.phs](app/invoice_items.phs) consumes booking data and constructs a typed line collection. [invoice_write.phs](app/invoice_write.phs) validates and applies a quantity change, and [invoice_report.phs](app/invoice_report.phs) reads descriptions, quantities and extended prices from that same collection. Both depend on [invoice_model.phs](app/invoice_model.phs). [invoice_checkout.phs](app/invoice_checkout.phs) composes those operations. This is an in-memory analogue of the model relationships and write/read paths.

For the full-size incremental comparison, run `tests/incremental.py` with `--invoice-edits --bytes 3200000 --jobs 8 --output /tmp/stage4-invoice.json`. The two edits change the total label in the report, then insert a leading field in the shared item model. The suite checks exact CLI output and compares post-layout lowering against a fresh build.

On dev002 at O2 with eight jobs, the report edit rebuilt one object on each backend. Inserting a leading field on the invoice item rebuilt one LLVM model object and five C++ objects (the five invoice units). Both resident and restarted builds produced those exact sets. Resident LLVM / C++ wall times were 634 / 529 ms for the report edit and 629 / 570 ms for the layout edit. The corresponding restart times were 8.46 / 11.03 s and 10.82 / 10.84 s. Each figure is one observation. [Invoice rebuild measurements](tests/dev002-invoice.json.gz)

## Run the full application

From the repository root with the prebuilt runtime available, publish LLVM IR, link the executable, then run the demonstration or audit the tariffs.

```sh
work=$(mktemp -d)
php8.5 -d memory_limit=-1 compiler/main.php llvm project \
    samples/llvm-package-reservations-3200k/app build/clang/native-layout/facts.json "$work/ir"
python3 compiler/tools/llvm/native_build.py "$work/ir" "$work/native" \
    build/clang/libscpp_runtime.a --compile-flag=-O2 --jobs 8
"$work/native/program"
"$work/native/program" audit
"$work/native/program" invoice
```

## Validation

From the repository root, with the Clang runtime and layout facts built in `build/clang`, run the scale matrix on dev002.

```sh
python3 samples/llvm-package-reservations-3200k/tests/incremental.py \
    --jobs 8 --output /tmp/stage4-results.json
```

For a focused functional run use `--bytes 16000 --backend llvm --mode resident`. To materialize a smaller standalone project, run `python3 samples/llvm-package-reservations-3200k/materialize.py /tmp/package-desk --bytes 800000`.

At each size, each backend runs once with a live PHP compiler and once with a new PHP process per revision. The source-unit LLVM builder invokes Clang on changed IR. Ninja uses Clang depfiles for C++. Compilation uses O2, at most eight native jobs, the default system linker and an existing runtime archive. Wall times include compiler publication, driver work, native compilation and linking. Runtime assertions, fresh-lowering comparisons and fixture creation run outside the timer.

| Revision | Expected behavior |
|---|---|
| Cold | Build an executable from empty compiler and object outputs. |
| No change | Reuse every object and executable. |
| One private fare | Change the January advance fare for operator zero and rebuild one supplier. |
| Five suppliers | Replace 15 fare lines in each of five units, equivalent to 15 removed and 15 added per file. Rebuild those five objects. |
| Shared hotel pricing | Change the nightly charge and rebuild its provider. |
| Incompatible signature | Add a required parameter in the provider and leave the caller stale. Verify the diagnostic, previous emitted artifacts, executable digest and last successful behavior. |
| Repair | Supply the new parameter at the call site and use it in the provider. Compare every emitted file with fresh lowering and check the new package amount. |

Each successful revision checks exact stdout, stderr and exit status for the booking scenario, the complete catalog audit and invalid CLI usage. Python computes the expected price independently of the generated files. The audit checks one sum per supplier. The test assigns distinct filesystem modification times to each edit so the results measure compilation after a source change has been observed. It does not test watcher delivery within a single timestamp tick.

Run the separate full-size layout test with `--layout-only --bytes 3200000`. It inserts a leading field into PackageQuote, which is embedded in SoldPackage. The tariff rules take and return integers. Their native objects and those of their regional catalogs must remain reusable.

The default CTest `compiler_llvm_package_reservations_smoke` builds and executes a five-supplier checkpoint. The full size/edit matrix remains on demand. A second default test, `compiler_llvm_record_filesystem`, covers prefix and postfix integer updates and mutation visible through a second reference.

## Original Stage 4 measurements before the invoice patch

One timed observation per checkpoint, backend and mode. Each cell below shows LLVM / C++ wall time in milliseconds. These runs use the standard on-disk native build drivers with eight jobs and O2.

| Selected bytes | Resident cold | Resident private fare | Resident five suppliers | Restart five suppliers |
|---:|---:|---:|---:|---:|
| 800,723 | 3,260 / 3,157 | 288 / 150 | 294 / 168 | 1,281 / 1,742 |
| 1,600,363 | 6,930 / 6,554 | 377 / 206 | 392 / 220 | 2,937 / 3,888 |
| 3,203,053 | 16,201 / 16,357 | 613 / 404 | 720 / 507 | 8,139 / 10,675 |

For the 3.2 MB five-file edit, both backends compiled exactly five objects and linked once in both modes. Resident LLVM publication took 283 ms, native compilation 47 ms, linking 204 ms and the full build 720 ms. C++ publication took 278 ms, native compilation 58 ms, linking 152 ms and the build 507 ms. The remainder includes host, cache and build-driver overhead. After restart publication alone took 7.71 s for LLVM and 10.45 s for C++. An unchanged restart skipped native work in both cases.

The invalid signature at full size was diagnosed in 244 ms by resident LLVM and 141 ms by resident C++. Both kept the prior executable. Repair rebuilt exactly the hotel provider and the pricing caller in all tested modes and sizes.

The nested layout edit rebuilt one LLVM object (model) and four C++ objects (model, pricing, booking and main), in both modes. All 937 supplier objects survived the edit. Resident edit-to-executable time was 630 ms for LLVM and 578 ms for C++. After restart it was 10.89 s and 11.01 s. The next unchanged build performed zero object compilations and zero links in every case.

[All 96 measured revisions, object paths, phase timings and recovery diagnostics](tests/dev002-results.json.gz)

The clean dev002 default-preset build succeeded. With PHP 8.5 on PATH, 748 of 763 default tests passed. The 15 failures also reproduced serially with the pre-Stage-4 LLVM emitter in the same checkout. They covered generator/publication contracts, launcher, ownership, byte views, style, qualification and templates. The Stage 4 smoke test passed, and the focused LLVM record/update regression passed separately.

## Resident LLVM build

With the LLVM 18 development libraries installed on x86-64 Linux, the default CMake build supplies a native worker beside the runtime archive. Start a session from the repository root with the following command. Each `build` line reads the current project, publishes verified IR, compiles changed objects, and links when needed. A `rescan` line also discards resident validation hints. Send `stop` to close the session. The last executable is in the native output directory.

```sh
work=$(mktemp -d)
python3 compiler/tools/llvm/native_build.py "$work/ir" "$work/native" \
    build/clang/libscpp_runtime.a --resident --project samples/llvm-package-reservations-3200k/app \
    --facts build/clang/native-layout/facts.json --php php8.5 --clang clang++-18 \
    --compile-flag=-O2 --jobs 8
```

Each worker keeps LLVM and its target machine loaded and uses a fresh LLVM context for each module. Objects remain reusable after the process exits. The supported native configurations are the host target at `-O0` and `-O2`. Other compile flags use the Clang driver. `--clang-only` selects that driver explicitly. `--whole-units` retains one object per source unit.

A cold build emits one object per unit. The second consecutive body-only edit to the same eligible function in a unit splits it from its siblings. Both parts compile on promotion, which removes any old inlined copy from the sibling object. Later edits to the promoted body reuse the sibling object if its IR digest matches. The initial implementation admits simple function-only modules. Module data, unfamiliar linkage and cross-part references to private definitions retain the whole unit. After a restart an unchanged partition can be recovered from disk. An edited partition without resident edit history returns to whole-unit code generation.

On a restarted body edit, the frontend can read saved declarations for byte-identical PHP-flavor files containing free functions with explicit integer signatures. Changes requiring their bodies, changed public contracts, and diagnostics trigger full-source validation. Source membership, flags, compiler identity and emitted content still participate in reuse.

### Stage 4 timings on dev002

Medians of three runs, LLVM 18, `-O2 -j8`, 3,205,624 source bytes and 988 units. Each cold run starts with empty IR, object and executable directories and a prebuilt runtime. Wall time starts before launching a cold or restarted compiler and ends when the executable is published. Application execution was measured separately. The five-file edit changes fifteen fare statements per supplier, thirty diff lines per file. The layout edit inserts a leading integer field in the shared invoice item.

| Build or edit | Previous wall | New wall | Frontend | Prepare | Emit IR | LLVM objects | Link | Objects built |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| Cold | 16,372 ms | 12,196 ms | 7,210 ms | 1,813 ms | 523 ms | 1,950 ms | 181 ms | 988 |
| No change | 360 ms | 245 ms | 51 ms | 109 ms | <1 ms | 0 | 0 | 0 |
| First fare edit | 639 ms | 461 ms | 33 ms | 115 ms | <1 ms | 16 ms | 179 ms | 1 |
| Second edit, split | 701 ms | 521 ms | 31 ms | 185 ms | <1 ms | 14 ms | 180 ms | 2 |
| Third edit, function only | 615 ms | 445 ms | 32 ms | 113 ms | <1 ms | 5 ms | 184 ms | 1 |
| Five suppliers | 723 ms | 549 ms | 42 ms | 194 ms | 2 ms | 23 ms | 176 ms | 5 |
| Shared item layout | 677 ms | 514 ms | 30 ms | 194 ms | 1 ms | 4 ms | 178 ms | 1 |
| Edit after restart | 8,120 ms | 905 ms | 292 ms | 22 ms | <1 ms | 30 ms | 181 ms | 1 |

Phase medians are independent. Wall time also includes driver startup, filesystem discovery, checkpoint validation and publication. Frontend includes loading and inventory work. Object time spans the first native compilation start to the last finish, including overlaps. The signature error returned a diagnostic in 140 ms and preserved the previous invoice and annual audit output. Correcting its caller took 519 ms and compiled two objects.

A separate fresh-equivalence run used the existing Stage 4 invoice suite with its one-shot native driver. The report edit and shared item layout edit each rebuilt one model or report object as expected in resident and restarted builds. After the layout edit, all emitted modules matched a clean build and the booking, invoice, audit and invalid-command checks passed. The restarted layout edit took 10.22 s end to end in that run. Structural changes still need full frontend validation, so the 905 ms body-edit figure applies specifically to eligible restarts.

In the rotating three-way comparison, the revised emitter and resident driver took 4.73 s of cold object compilation with Clang and 1.99 s with LLVM workers compiling whole units. For the third fare edit the native phase took 16.2 ms with whole-unit workers and 6.8 ms with function splitting. Five independent supplier edits needed five objects in both modes. The full audit after a cold build fell from 76.2 ms to 16.8 ms. The short invoice command took about 1.3–1.4 ms including process startup. All measurements checked the invoice bytes and all 937 annual supplier totals.

Clang can fuse IR generation and backend work inside one invocation. Rust groups IR into codegen units that LLVM can compile in parallel. Our workers reuse LLVM across successive builds and our compiler chooses when the object boundary should follow an edited function. The Rust comparison covers architecture. [Clang toolchain](https://clang.llvm.org/docs/Toolchain.html) · [Rust code generation](https://rustc-dev-guide.rust-lang.org/backend/codegen.html)

For the five-function supplier `operator_0`, the direct LLVM emitter reduced its unoptimized module from 42,325 to 21,402 bytes. Integer literal returns and signed integer comparisons in conditions now use native IR values. Under LLVM 18's default O2 optimization pipeline the old module still had 291 call instructions and the revised module had 135. Clang 18 compiling the generated C++ for the same supplier at O2 emitted five definitions with zero call instructions. Frame management and the public/private function wrappers still give LLVM different input in our backend.

Run the repeatable edit sequence on dev002 from the repository root. The baseline mode needs a checkout of the preceding compiler. The other modes run with the current compiler. The archived trials include three baseline runs, the rotated comparisons and three final runs with the preset-built worker. [Raw phase measurements](tests/dev002-native-performance.json.gz)

```sh
python3 samples/llvm-package-reservations-3200k/tests/native_performance.py \
    --build build/clang --mode adaptive --jobs 8 --output /tmp/stage4-adaptive.json
```

## LLVM execution and ownership layout

Run `python3 tests/execution.py /tmp/stage4-execution --jobs 8` from this
sample directory on dev002 with the runtime built. The harness copies the
full project into a new directory and adds two benchmark-only CLI branches.
One exits after argument parsing. The other performs 30,000 booking cycles
in one process, updating an invoice quantity and cancelling each booking.
It verifies the accumulated price, line value and final inventory. The audit
checks every one of the 937 annual supplier totals independently.

Clang 18.1.3, -O2, eight compile jobs, filesystem-enabled runtime. The
table shows median process milliseconds across nine measured executions per
case and backend, after one warm-up, with randomized execution order.
Startup is measured separately and is included in both scenario times.

| Workload | Previous LLVM | Updated LLVM | Time saved | Clang C++ |
| --- | ---: | ---: | ---: | ---: |
| 30,000 booking cycles | 140.427 | 112.514 | 19.9% | 11.184 |
| Full supplier audit | 22.371 | 19.937 | 10.9% | 2.362 |
| Startup | 1.159 | 1.161 | within noise | 1.130 |

Three changes were tested separately. The following times come from
successive paired runs and have independent baselines.

| Increment | Booking before → after, ms | Reason |
| --- | ---: | --- |
| Read a collection field on a named owner with a stable key | 142.36 → 139.23 | The model accessor still checks the owner. Effectful keys and writes keep their receiver pin. |
| Keep the original frame slot for a newly constructed record local | 136.08 → 130.43 | The constructor publishes the parent first. Release nested construction temporaries above it and keep the parent at its original address. |
| Eight stable 32-byte value slots in the private runtime frame | 129.02 → 110.20 | Small values can use frame storage. Oversized, over-aligned and overflow values use the heap. All values share the existing reverse-order cleanup. |

In invoice_from_booking the body went from six class-owner copy calls to
three. The two desk reads and the fresh invoice local account for the
difference. The two append pins, assignment pin and checked field accessors
remain. The return bridge still copies the result to the caller before
destroying the callee frame. Transferring frame-owned results gave mixed
timings (109.26 → 109.77 ms in the direct pair) and was deferred.
Four 24-byte slots took 120.64 ms against 110.39 ms for eight 32-byte
slots in the same multi-arm trial. Eight slots increase stack usage in
each framed call; deeply recursive workloads were outside this benchmark.

Separate untimed interposed malloc/calloc/realloc counts during booking
fell from 7,110,077 to 4,080,060. C++ made 60,036 requests. The audit
counts were 387,016, 252,065 and 2, respectively. These count process-wide
allocation requests, including startup. Remaining allocation and frame
bookkeeping costs warrant profiling.

The full unmodified sample selected 3,205,624 bytes and 988 units. The usual
five-file edit compiled five objects and linked once in both process modes.
One paired build sequence gave 700 → 717 ms resident and 853 → 861 ms
after restart. The layout edit compiled one object and preserved all 937
supplier objects. The updated build took 567 ms resident and 10.08 s after
restart for that edit. No-ops compiled zero objects and skipped linking.
Broken signatures preserved the last executable. Repair and layout changes
matched fresh IR.

The generated application ABI remains compatible. Relinking 988 original
application objects against the updated archive compiled zero objects and
produced identical booking, invoice, audit and invalid-command results. The
next build also skipped linking. The runtime itself is rebuilt because its
private C++ frame layout changed. Application IR uses opaque frame pointers,
the emitter fingerprint tracks lowering changes, and archive content
participates in the link key. The cache format remains at version 1.

[Raw execution timings and rebuild results](tests/dev002-execution.json.gz)
