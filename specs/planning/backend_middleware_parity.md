# Middleware parity checks

Doc Status: planning

Use the current C++ output as the language and application reference. Track observable parity separately from how much prepared code both experimental emitters traverse through middleware. Keep the two opt-in selectors and distinct native cache identities throughout migration.

## Cross-backend coverage

| Prepared operation | Shared responsibility | Evidence |
| --- | --- | --- |
| Direct method with a replaceable owner | Pin and check the receiver before arguments, evaluate named arguments in written order, supply omitted defaults and invoke in formal order | `middleware_receiver.py`, `llvm_fresh_ownership.py`. Changing a provider default changes the observed result from C453 to C457 across restart. |
| Conditional arms | Visit test, body and closing edge in source order. The backend owns emitted scopes and exception regions | C++ regression suite including suspending expressions, fresh LLVM booking and flow tests |
| Heap-backed binary string | Fresh LLVM uses a native string slot, distinct construction and explicit cleanup on unwind | `llvm_fresh_strings.py` checks snapshot, mutation by reference, self-append, call failure, exact output and object reuse |
| Integer and enum control flow | Fresh LLVM covers for, do-while, short-circuit conditions and constant-backed switch targets | `llvm_fresh_flow.py` checks loop transfer, enum dispatch, snapshot before mutation and a restarted no-op |

## Billing-small on dev002

Build the 233-unit application with each C++ selector using [the runner](../../tests/on_demand/llvm_patterns/middleware_billing.py). It runs every executable and compares the output to the application oracle. Five selected business units each have ten throw statements reformatted over twenty lines. This measures a body edit with stable behavior. Times are one paired observation at -O2 with eight jobs and no shared PCH. See [the raw object lists, link counts and timings](../../tests/on_demand/llvm_patterns/middleware_billing_dev002.json).

| Build | Current C++ | Middleware C++ | Objects each |
| --- | ---: | ---: | ---: |
| Cold | 13.391 s | 13.397 s | 233 |
| Resident edit | 1.458 s | 1.412 s | 5 |
| Resident revert | 1.425 s | 1.433 s | 5 |
| Same edit after restart | 3.023 s | 3.015 s | 5 |
| No change | 149 ms | 143 ms | 0 |

After adding the collection regression and migrating bounded by-value vector traversal, the opt-in C++ suite reached 1,211 passes out of 1,220, with the same nine failing test names observed on current C++. Unmigrated C++ operations still use the existing emitter. Billing-small has not passed on fresh LLVM.

## Execution on the 30,000-booking oracle

Each path passed the checksum and allocation tests. Medians in milliseconds for the whole loop on dev002, -O2. [Raw observations](../../tests/on_demand/llvm_patterns/02_bookings/middleware/parity-execution.json).

| Invoice lifetime and unit layout | Current C++ | Middleware C++ | Fresh LLVM |
| --- | ---: | ---: | ---: |
| Reused, split | 0.3733 | 0.3739 | 0.3609 |
| Created per booking, split | 0.6489 | 0.6431 | 0.6338 |
| Reused, single unit | 0.0324 | 0.0324 | 0.0321 |
| Created per booking, single unit | 0.0279 | 0.0279 | 0.0283 |

A split unit requested one allocation for the reuse case and 30,000 for the per-booking case on all three paths. Each fresh LLVM allocation requested 40 bytes. Each C++ allocation requested 24. All three builds eliminated allocations in the single-unit per-booking loop.

## String fields in records

Stage 1 initially stopped on the string field in `Area`. Fresh LLVM now stores native strings inline, copies each initialized member in declaration order, and cleans up completed copies in reverse order on unwind. A record with string fields travels by address across calls. Its return destination receives the moved fields. The cross-file regression returns an offer containing an embedded NUL, mutates an independent parameter copy, assigns to a heap-owned record, overwrites a record and reads back both string fields. A provider-only body edit after restart rebuilds one object. Stage 1 next reaches the local `vector<string>` in argument processing.

The integer flow regression edits a constant and verifies that the provider embedding its value is the only object recompiled. Changing the backed enum case after restart recompiles both units embedding the value, then a no-op rebuilds zero objects.

## Full Stage 1 checkpoint on dev002

Fresh LLVM passed the permanent 27-unit quote application matrix, including 36 successful revisions in each resident and restarted run, rejected edits, damaged cache recovery, and comparison of every incremental module with a clean build. The quote driver also verified the CLI plans, filesystem reports, rollback, the retained executable after a bad signature and the C++ application against the same oracle. [Revision observations](../../tests/on_demand/llvm_patterns/middleware_stage1_dev002.json).

| Edit | Prepared resident / restart | Native objects in either mode |
| --- | ---: | ---: |
| Supplier body, same size and timestamp | 1 / 1 | 1 |
| Shared fee constant | 2 / 137 | 2 |
| Insert a string field into Stay | 23 / 137 | 22 |
| Warm no-op | 0 / 0 | 0 |

The fresh backend embeds the concrete Stay layout in by-value signatures, projections and copies. The 22 objects are the declaring unit and its concrete consumers. Legacy LLVM's accessor-based representation recompiles one object on that edit. This difference remains relevant when choosing a development ABI.

Native string and integer vectors now pass through calls and returns, use checked writes and reads, and preserve independent element copies. CLI argument transport and the false-sentinel results of filesystem calls use the native runtime publication. The 200 KB application next needs application-record vectors and hashes, bounded iteration and their lifetime rules.

## Stage 2 reservations

Fresh LLVM and middleware C++ passed the booking, sell-out, amendment, refund, rebooking, invoice and missing-room oracles. All 48 checkpoint revisions passed at 50, 100 and 200 KB resident and after restart. Each successful incremental build was checked against a clean IR generation and a fresh executable. The final manifest contained 201,267 source bytes and 85 units. [Timing and object evidence](../../tests/on_demand/llvm_patterns/middleware_stage2_dev002.json).

| Edit at 201 KB | Objects | Resident | Restart |
| --- | ---: | ---: | ---: |
| Cold | 85 | 724 ms | 710 ms |
| Unchanged | 0 | 97 ms | 174 ms |
| Supplier private rate | 1 | 223 ms | 471 ms |
| Shared refund method body | 1 | 226 ms | 494 ms |
| Nested Stay layout | 6 | 392 ms | 619 ms |
| Repair signature and caller | 2 | 244 ms | 618 ms |
| Cancellation policy case value | 79 | 512 ms | 727 ms |

These are single observations with the checkpoint runner's development flags. It starts a native driver per transaction. A rejected signature edit preserved both published state files and the previous executable in both modes.

Application record vectors reuse the runtime's contiguous vector storage. Record hashes use its associative slots and lookup index. Type descriptors describe how to copy, relocate and destroy the inline record at an element slot. Bounded vector iteration shares one source selection, output binding and advance sequence with middleware C++. An ASan/UBSan run initially diagnosed an incompatible function pointer for string-key rehashing. The callback now takes the exact erased pointer type of the runtime descriptor. The rerun covered all 85 application IR units and both private native bridges and passed the default booking scenario with leak detection. The prebuilt runtime archive was reused. [Sanitizer runner](../../tests/on_demand/llvm_patterns/middleware_sanitize.py).

## Stage 3 collection fields

Fresh LLVM can now initialize, copy, move and destroy embedded native vectors. A cross-file itinerary test appends to a by-value copy and verifies both original and returned string vectors. A second test inserts a room into a class-owned record hash, checks membership, reads the record, removes its key and checks absence. Both cases run in the focused vector suite on dev002. Field writes retain the selected owner through the operation. Record hash lookup and removal share one collision probe.

The inventory calendar now uses the runtime's published integer-keyed hash. An indexed increment or decrement selects one checked slot. The cross-file regression deletes the first physical entry and verifies that bounded iteration still reaches both remaining entries. A missing-key update preserves earlier output, exits with status 1 and reports the runtime error. Record-hash traversal also checks that appending during iteration respects the initial physical limit and editing a by-value output leaves the entry intact. Both native and record hashes use the shared middleware iteration sequence.

## Stage 3 executable and rebuilds on dev002

A converted interface value carries its owning pointer and a borrowed immutable method table. The implementing class publishes that table in its own unit. The caller retains the selected receiver through argument evaluation, checks its presence and calls the selected slot. Other concrete class allocations keep their original layout. Cross-file tests dispatch two methods on two implementations, replace the receiver during argument evaluation and exercise unwinding. The five-file and regular 800,169-byte matrices include resident and restarted runs. Every successful revision matches fresh output. Incompatible interface edits preserve the previous executable.

| Stage 3 at -O2, eight workers | Fresh LLVM | Middleware C++ |
| --- | ---: | ---: |
| Cold application, resident | 4.132 s | 4.797 s |
| Five body edits, resident | 420 ms, 5 objects | 443 ms, 5 objects |
| Five body edits after restart | 1.368 s, 5 objects | 2.062 s, 5 objects |
| Supplier body, resident | 358 ms, 1 object | 205 ms, 1 object |
| Insert a NightlyStock field | 451 objects | 454 objects |
| Repair the interface signature and its consumers | 4 objects | 7 objects |

The real five-file patch, applied independently to the clean baseline, rebuilt five objects and linked once in each backend and mode. Before the lookup optimization it took 434/451 ms resident and 1.427/2.047 s restarted (LLVM/C++). These are single compile observations. [Full matrix](../../tests/on_demand/llvm_patterns/middleware_stage3_dev002.json) and [independent patch](../../tests/on_demand/llvm_patterns/middleware_stage3_five_dev002.json).

Four hot lookup sites copied an entire record hash to evaluate a string key made from an integer local. Formatting this built-in value cannot replace the collection. Borrowing its storage removed both copy sites in pricing and one each in inventory and reconciliation. In alternating dev002 runs the batch median fell from 10.398 to 2.751 ms (21 observations per executable, identical bytes). On the full checkpoint matrix the fresh and C++ resident batch medians were 3.18 and 2.89 ms. Measurements include process startup. [Paired lookup experiment](../../tests/on_demand/llvm_patterns/middleware_stage3_key_dev002.json).

The separate collection scenario passes by-value snapshots, receiver/key single evaluation and bounded traversal with mutation on both backends. Its sanitized fresh LLVM run instruments application modules and both fresh bridges, reuses the runtime archive, and checks that a failed increment left the native hash unchanged.

## First full Stage 4 execution

Fresh LLVM and middleware C++ passed the Stage 4 executable oracle for startup, 30,000 booking cycles and the full 937-operator annual audit. Eleven randomized-order measured runs at -O2 gave 21.075/13.162 ms for booking cycles, 2.384/2.032 ms for the audit and 0.962/0.942 ms for startup (fresh LLVM/middleware C++). The cycle test exercises application hashes, record vectors and checked invoice changes. [Raw observations](../../tests/on_demand/llvm_patterns/middleware_stage4_execution_dev002.json).

The complete 3,205,624-byte build and edit matrix passed all 28 cases across both modes and backends. Fresh LLVM built 988 cold objects; C++ built 989. Both rebuilt one supplier object for a private change, five for five supplier edits, zero for a no-op, and two for signature repair. They preserved the executable after rejection. A five-supplier resident edit took 599 ms fresh and 492 ms middleware C++; after restart it took 826 ms and 10.19 s. The LLVM restarted runner can project body-only preparation, while the C++ test runner pays its full publication cost for this case. [Rebuilds and phase observations](../../tests/on_demand/llvm_patterns/middleware_stage4_dev002.json).

A separate three-way -O2 comparison now exercises both C++ paths and fresh LLVM on the same project. Fresh LLVM can borrow the record vector when the key is a scalar field of a local inline record. Twenty-one measured rounds gave 13.086 ms current C++, 13.228 ms middleware C++, and 17.122 ms fresh LLVM for the 30,000 cycles. Audit times were 2.082/2.073/2.395 ms respectively. The 31% fresh execution gap against current C++ remains open. [Three-way observations](../../tests/on_demand/llvm_patterns/middleware_stage4_three_way_dev002.json).

On dev002 the nested layout edit rebuilt six objects in each backend, both resident and after restart. Editing the invoice report rebuilt one in each backend. Changing the invoice item layout rebuilt four fresh LLVM objects and five middleware C++ objects in both modes. Every subsequent no-op skipped compiling and linking. [Layout observations](../../tests/on_demand/llvm_patterns/middleware_stage4_layout_dev002.json) and [invoice observations](../../tests/on_demand/llvm_patterns/middleware_stage4_invoice_dev002.json).

Fresh LLVM emits the AccountContact CSV writer. The nullable regression covers integer, boolean and string values, a borrowed vector of application owners, and a provider edit followed by a no-op. All ten fresh backend tests passed on dev002 with plan verification. New root-exception throws now use the native language exception, preserve the construction site, and unwind registered live values. On dev002 a heap-backed binary message kept its NUL byte, destructors ran in order D2/D1/D3 through caller and callee, and editing the message after restart rebuilt the provider alone. Strict comparisons of two nullable values use the same prepared equality recipe as current C++. The native two-word exception value now survives copying, field replacement and cross-unit returns. A separate dev002 case throws the saved copy, checks the original binary message, and moves the constructor down one line on disk. After restart only the provider recompiled and the observed line changed from 3 to 4. The exception case completes in 1.63 seconds in isolation. On the full middleware C++ suite 1,215 of 1,224 tests passed, with the same nine known baseline failures.

The next billing probe passes the nullable float field and its CSV formatter, reaching the uint32 ByteCount field in StoredFile.phs at line 70. Fresh LLVM carries float64 parameters and results as double, uses aligned floating slots for reference arguments and fields, and calls the existing checked float division helper. The nullable regression verifies fractional values, a struct copy, a reference mutation, formatting and three revisions on dev002, including a provider-only rebuild and a no-op. All twelve focused fresh tests passed after splitting the cleanup-loop import into its own executable check (0.96 seconds in isolation, 2.57 seconds for the remaining ownership cases). Whole-application LLVM execution remains pending.

## Remaining acceptance work

1. Share selection and sequencing for additional writes, calls, branches and cleanup using prepared operands directly. Keep each backend responsible for its representation.
2. Compare scalar widths, conversions, globals, nullable values, record fields and collection element operations against executable C++ cases, including exceptional cleanup and edits.
3. Exercise the whole 50 KB quote project first, then the 200 KB, 800 KB and 3.2 MB projects with their semantic oracles. Exercise the real billing fixture on fresh LLVM, including runtime module dependencies.
4. Record cold and warm phases, object rebuild sets after resident and restarted edits, and repeated execution and allocation measurements. Require explicit errors for unsupported constructs during migration.
