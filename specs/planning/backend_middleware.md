# Streaming lowering

Doc Status: planning

Preparation resolves types, inheritance, dispatch, generic substitutions, conversions and admission. The middleware reads prepared nodes directly. It orders selection, argument capture, invocation and lifetime boundaries. Backend operations consume existing nodes or backend handles. A captured receiver denotes the selected allocation until the call completes or unwinds. A borrowed address can be reused only while its provenance is stable. No second AST, shared instruction list or artifact buffer.

C++ owns scopes, RAII, headers and expressions. LLVM owns typed instructions, addresses, calling conventions and unwind edges. Each records the layout, body and ABI facts its output embeds. The driver publishes artifacts and schedules native work. The existing C++ emitter remains an independent reference and llvm_try1 remains the LLVM default.

## Backlog

1. Isolate opt-in selection and cache identity. Share existing publication and surrounding fixture infrastructure. Make migrated operations explicit and reject unsupported forms at that boundary.
2. Walk a store followed by reading the identical scalar field through a stable by-value receiver. Require a side-effect-free RHS and prove no intervening invalidation. Check once and return the stored value.
3. Select and pin a direct instance receiver before argument effects. Release on success and unwind. Verify replacement, empty selection and failure through all three paths.
4. Compare optimized IR, both booking lifetimes, split and single-file execution, allocation counts, incremental edits and emission through link on dev002. Separate architecture from runtime layout changes.
5. Extend shared traversal to other calls, cleanup scopes and construction. Apply prepared base views and typed collection operations without re-resolving inheritance or templates.
6. Compare billing-small, audit remaining independent emission and require full correctness and execution parity before retiring current C++. No automatic default switch.


## First implemented slice

[Shared walker and backend contract](../../compiler/05_backend/middleware/ownership.php), [C++ adapter](../../compiler/05_backend/cpp_via_middleware/ownership.php), [LLVM adapter](../../compiler/05_backend/llvm/expressions.php), [receiver and cache-switch test](../../compiler/tests/middleware_receiver.py).

Select SCPP_CPP_BACKEND=cpp_via_middleware for the experimental C++ operations. Other statements, surrounding functions, expression leaves and artifact publication still use the existing emitter intentionally. Unsupported method-call shapes reaching the migrated invocation boundary fail explicitly. This is a migration slice, not an independent full C++ backend. Select SCPP_LLVM_BACKEND=fresh for LLVM. The reference defaults remain unchanged.

The middleware streams the existing prepared assignment and return nodes. For a stable by-value owner field assigned from a scalar field of another by-value record, it saves the value once, writes once and returns the saved value. For a selected direct call with one scalar argument, the shared sequence is:

```php
$receiver = $backend->capture_owner($call->receiver);
$argument = $backend->read_operand($call->arguments[0]);
return $backend->invoke_selected($method, $receiver, $argument);
```

C++ records dependencies through its normal value emitter, stages the selected owner and checked payload in a lexical scope, and calls the existing free method symbol. LLVM emits a retain and a checked selection, protects the slot on all exception edges, and releases at the consuming expression boundary. Neither backend gives generated artifacts to the walker. Sharing inheritance and generic semantics is future work.

## dev002 results

[Raw rebuilds, allocation counts, execution samples, optimized IR and phase timings](../../tests/on_demand/llvm_patterns/02_bookings/middleware/). Run the ownership booking runner with --owned --middleware. Split and single-unit runs used -O2, no LTO, a prebuilt runtime and up to eight jobs. See the [original protocol](llvm_booking_patterns.md) for the meter and independent oracle. Seven seeds, 35 randomized rounds on a pinned CPU. Times are milliseconds for all 30,000 bookings.

| Invoice and unit arrangement | Current C++ | Middleware C++ | Fresh LLVM |
|---|---:|---:|---:|
| Reuse, split | 0.3739 | 0.3762 | 0.3626 |
| Per cycle, split | 0.6446 | 0.6494 | 0.6333 |
| Reuse, single unit | 0.0330 | 0.0324 | 0.0322 |
| Per cycle, single unit | 0.0280 | 0.0280 | 0.0284 |

The architecture-only pass gave fresh LLVM 0.4243 and 0.8222 ms for the split cases. The final pass independently enabled the inline checked access, count and trivial-allocation operations studied earlier. Emitting separate stores for the trivial control fields let LLVM resolve the lifecycle callbacks in the single-unit loop. All three paths then eliminated the per-cycle allocation there. Split builds made 1 or 30,000 allocations across 30,000 bookings. The private cell still requests 40 bytes per invoice versus 24 on C++. Nontrivial creation still calls the runtime. No object borrowing shortcut or source-ABI change is required. Runtime static assertions guard the private native layout. Inline recipes target the native Linux x86-64 configuration.

Single prepared source unit with a warm LLVM worker, clang++-18, mold, no shared PCH. Eleven measured rounds. Phase medians in milliseconds. C++ frontend and LLVM intervals come from traced single-TU compilations; untraced total comes from separate builds. Residual time includes driver startup, I/O and work outside trace intervals. PHP live heap peak was about 15.2 MiB throughout.

| Per-cycle case | Emit | Clang frontend | LLVM | Link (traced) | Emit through link (untraced) |
|---|---:|---:|---:|---:|---:|
| Current C++ | 1.16 | 11.23 | 23.73 | 27.54 | 83.04 |
| Middleware C++ | 1.21 | 11.24 | 23.58 | 29.21 | 77.61 |
| Fresh LLVM in middleware comparison | 0.70 | — | 13.62 | 28.96 | 46.69 |

Resident and restarted rate changes compiled rules only. Quote layout changes compiled booking and rules. No-op runs compiled zero objects and skipped linking. In the split reuse case the observed resident body edit took 83 ms fresh, 108 ms middleware C++ and 110 ms current C++. The same edit after restart took 356, 182 and 201 ms respectively. These are individual observations, not estimates of a general speedup.

Constructor, failure and full-language coverage remain migration backlog. Production default selection is unchanged.

Verification on dev002 passed the extended fresh tests, verifier and three-way receiver cases. The new C++ regression took 1.75 s in isolation. The default suite passed 1,208 of 1,217, with the same nine failures recorded at the preceding ownership checkpoint. Compiler PHP writing checks passed for 341 files.
