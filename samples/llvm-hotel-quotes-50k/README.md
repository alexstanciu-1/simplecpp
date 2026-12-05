# Stage 1 hotel quote CLI

The application prices a stay across three suppliers and produces one quote sheet in cents. Its manifest selects 56,707 bytes of Simple C++ across 27 PHP-flavor files. Suppliers A and B each search 48 properties across eight areas, multiply the best nightly rate by the length of stay, add the shared booking fee and apply the membership tariff. C sells a flat nightly rate.

## Running the sample

From the repository root, build the filesystem-enabled runtime and the application. Use a fresh output directory for this one-shot build.

```sh
cmake --preset default -DSCPP_ENABLE_FILESYSTEM=ON
cmake --build --preset default --target scpp_filesystem
work=$(mktemp -d)
php compiler/main.php llvm project samples/llvm-hotel-quotes-50k build/clang/native-layout/facts.json "$work/ir"
clang++ -w -stdlib=libc++ "$work"/ir/*.ll build/clang/libscpp_filesystem.a build/clang/libscpp_runtime.a -o "$work/quotes"
cd "$work"
./quotes discounted
mkdir requests
printf '%s\n' weekend > requests/booking-018
./quotes
cat reports/booking-018
```

With no request directory, the CLI accepts one rate plan. The default `standard` prints 12000, 9000 and 8000 cents on separate lines labeled A, B and C. The `discounted` plan prints 11500, 8500 and 8000. The two-night `weekend` plan prints 24330, 18650 and 16000. Unknown plans exit with status 2.

With a `requests/` directory, each regular file holds one plan name. The CLI trims whitespace and writes a report with the same filename into a newly created staging directory. A successful batch renames that directory to `reports/`. A failed batch removes its own staged files and directory. Existing reports or staging directories cause exit status 1. Input files are retained. Run each batch in its own working directory.

## Dependencies and lowering

Airport, Garden and the other 14 locations are instances of the same `Area` struct. Each area's source unit defines six `Hotel` values. An area supplies its seasonal supplements, and each hotel supplies its base nightly rate, seasonal premiums and length-of-stay discounts. One pricing function applies these rules and keeps the first hotel on a tie. [Domain types and pricing](hotel.phs) · [Airport inventory](airport.phs) · [Garden inventory](garden.phs)

Factories return `Area` and `Hotel` by value. For each supplier, the search starts with an empty `shared<HotelOffer>`. Each area takes the current offer and returns the winning handle. A cheaper hotel creates a new offer containing its hotel name, area and nightly price. Other candidates return the current handle. The catalog collects supplier totals on one `QuoteSheet`, and the formatter uses it for both terminal and file output. [Supplier A](provider_a.phs) · [Booking types](booking.phs) · [Catalog](catalog.phs) · [Report](report.phs)

LLVM supports property-only structs and required classes with int and string instance fields, literal defaults, and integer statics with literal initializers. A struct copy owns its fields. A class copy shares the instance. The declaring LLVM unit defines construction and field accessors, so field offsets stay local to it. Filesystem bindings call the published runtime implementation and preserve byte strings, failure results and directory listing order. The focused probe also exercises mutable static storage, file replacement, rename, copy, deletion and a three-byte round trip containing NUL. [Record lowering](../../compiler/05_backend/llvm_try1/records.php) · [Focused probe](../../compiler/tests/llvm_record_filesystem.py)

The source graph has 67 directed cross-unit dependencies when both type references and value references count once per caller/provider pair. Main depends on arguments, booking, catalog and report. Report depends on booking. Catalog depends on booking and the three suppliers. A and B each depend on booking, hotel, fees, tariff and eight area units. C depends only on booking. Each area uses the hotel and booking units. The shared hotel pricing rule reads the stay from booking.

## Resident rebuilds on dev002

| Edit | Prepared bodies | Objects compiled | Links |
| --- | ---: | --- | ---: |
| Cold | 137 | All 27 | 1 |
| Unchanged | 0 | None | 0 |
| Membership discount body | 1 | tariff | 1 |
| Tariff whitespace | 1 | None | 0 |
| Supplier C price | 1 | provider_c | 1 |
| Booking fee constant | 2 | provider_a, provider_b | 1 |
| Garden Terrace seasonal premium, then restore | 8 per edit | garden | 1 per edit |
| Insert a string field before existing Stay fields | 23 | booking | 1 |
| Add a required tariff parameter | Diagnostic in both callers | None | 0 |
| Repair both calls | 2 | provider_a, provider_b, tariff | 1 |

The driver compares IR digests with actual Ninja object and link actions. It runs single quotes and batch success, rollback and existing-output cases. It also checks the previous executable after the invalid signature, compares every repaired module against fresh LLVM output, and executes the C++ backend against the same expected results. A separate watcher verifies an atomic save and a rescan after an in-place edit with a preserved modification time. [Measured revisions](dev002.json) · [Edit driver](../../compiler/tests/llvm_quote_edits.py)

Run the full matrix on dev002 from the repository root with `python3 compiler/tests/llvm_quote_edits.py samples/llvm-hotel-quotes-50k`. The smaller Stage 1 fixture retains the focused hash and ownership exercises. [Small fixture](../../compiler/examples/llvm/stage_1_quotes)

## Permanent incremental acceptance suite

Run the complete matrix on dev002, from the repository root with the filesystem-enabled native runtime built.

```sh
XDEBUG_MODE=off python3 -B samples/llvm-hotel-quotes-50k/tests/incremental.py
```

With `SCPP_ON_DEMAND_TESTS=ON`, CTest registers the same suite as `compiler_llvm_hotel_incremental_full`. The runner edits private copies of the 27-unit application. It runs the existing watch, tariff, layout, signature, batch-output and C++ parity checks, then repeats the sample's edit and recovery scenarios with one resident compiler and with a fresh process for every request. It checks every successful IR map and every module byte against a fresh output directory, asserts the actual native object/link work and executes the result. Negative cases verify the previous executable, IR bytes and successful checkpoints. Use `--mode resident` or `--mode restart` to isolate either half. [Acceptance suite](tests/incremental.py)

The build report gives added, changed and removed file, declaration and body IDs relative to the most recent successful IR generation. Declaration and body IDs include their owning unit, so moving a declaration produces a removal and an addition. A function's signature and implementation have separate hashes. A failed parse or semantic check returns diagnostics and leaves the successful baseline available for repair.

The output directory's `llvm-state.json` contains a version, integrity checksum, generation ID, build context, source digests and flavors, symbol and body inventories, logical symbol subscriptions and the current IR digests. The build context includes entry selection, module identities and visibility, PHP/compiler recipes and target facts. Both the resident and one-shot compiler use this format. On restart, identical inputs and intact IR can be reused before parsing. For body edits the compiler prepares the affected units. Contract changes can invalidate additional units through saved symbol watches. Changes to source membership, record layout or lookup context conservatively reconstruct the semantic graph. Partial preparation leaves the remaining bodies deferred until they are needed.

For a resumable native build, use the same persistent IR and native directories on subsequent runs.

```sh
php compiler/main.php llvm project samples/llvm-hotel-quotes-50k build/clang/native-layout/facts.json "$work/ir"
python3 compiler/tools/llvm/native_build.py "$work/ir" "$work/native" build/clang/libscpp_filesystem.a build/clang/libscpp_runtime.a
"$work/native/program" weekend
```

The native driver uses the current module map as its link input list. Its separate `native-state.json` records object action keys and digests, the ordered link action and executable digest. Missing or damaged products are repaired. Compilation and linking stage their outputs before publication. The two checkpoints distinguish a successful IR generation from a successfully linked executable. Compiler and native publishers use output-directory locks. A restarted build checks artifact contents before accepting a checkpoint. The driver targets the Linux Clang setup used by the sample with explicitly supplied static archives. System libraries come from the installed toolchain. [Native driver](../../compiler/tools/llvm/native_build.py)

The December 3, 2026 dev002 CTest run passed in 28.5 seconds, including the watcher and C++ parity checks, 36 verified successful revisions in each execution mode, and the expected-failure scenarios. The following counts are from that run.

| Change | Bodies prepared, resident / restarted | Objects compiled | Links |
| --- | ---: | ---: | ---: |
| Identical inputs | 0 / 0 | 0 | 0 |
| Same-size supplier body edit with restored mtime | 1 / 1 | 1 | 1 |
| Shared booking fee | 2 / 4 | 2 | 1 |
| Insert a field in Stay | 23 / 137 | 1 | 1 |
| Remove an unused source unit | 0 / 137 | 0 | 1 |
| Change linked archive inputs | 0 / 0 | 0 | 1 |

A restarted compiler currently spends more time on semantic preparation for structural edits. The native object and link decisions in these cases matched the resident build.
