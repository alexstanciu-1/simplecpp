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

On dev002 the focused collection-field check passed in 1.39 s. The Stage 3 scenario, including its eight supplier quotes, passed using middleware C++ and the default LLVM reference. Fresh LLVM now passes the inventory unit and stops at converting a newly constructed WeeklyRate to the RatePolicy interface in main. Full fresh Stage 3 results remain pending.

## Remaining acceptance work

1. Share selection and sequencing for additional writes, calls, branches and cleanup using prepared operands directly. Keep each backend responsible for its representation.
2. Compare scalar widths, conversions, globals, nullable values, record fields and collection element operations against executable C++ cases, including exceptional cleanup and edits.
3. Exercise the whole 50 KB quote project first, then the 200 KB, 800 KB and 3.2 MB projects with their semantic oracles. Exercise the real billing fixture on fresh LLVM, including runtime module dependencies.
4. Record cold and warm phases, object rebuild sets after resident and restarted edits, and repeated execution and allocation measurements. Require explicit errors for unsupported constructs during migration.
