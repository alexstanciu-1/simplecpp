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

After adding the two fresh LLVM tests and sharing switch-clause traversal, the opt-in C++ suite reached 1,210 passes out of 1,219, with the same nine failing test names observed on current C++. Unmigrated C++ operations still use the existing emitter. Billing-small has not passed on fresh LLVM.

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

## Remaining acceptance work

1. Share selection and sequencing for additional writes, calls, branches and cleanup using prepared operands directly. Keep each backend responsible for its representation.
2. Compare scalar widths, conversions, globals, nullable values, record fields and collection element operations against executable C++ cases, including exceptional cleanup and edits.
3. Exercise the whole 50 KB quote project first, then the 200 KB, 800 KB and 3.2 MB projects with their semantic oracles. Exercise the real billing fixture on fresh LLVM, including runtime module dependencies.
4. Record cold and warm phases, object rebuild sets after resident and restarted edits, and repeated execution and allocation measurements. Require explicit errors for unsupported constructs during migration.
