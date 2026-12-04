# Stage 4 package reservations

Doc Status: planning

Build a separate rail-and-hotel package CLI at 800 KB, 1.6 MB and 3.2 MB of manifest-selected Simple C++ source. A supplier publishes fares by travel month and ticket product. Regional catalogs route requests to suppliers. Package pricing adds the hotel charge, and the ledger stores the agreed amount for a later cancellation.

| Backlog | Acceptance |
|---|---|
| Model inventory and confirmed packages | Verify sold-out hotel and rail cases, successful booking, duplicate request, full refund, repeat cancellation and rebooking. |
| Lower discarded int64 increments and decrements | Exercise local loop counters and instance fields on aliased inventory. Reuse prepared storage addresses. |
| Implement supplier, regional and package pricing | Exercise nested record data, shared mutable class state, checked hash access, cross-file calls and a bounded two-level catalog. Compute independent expected integer-cent totals across the catalog. |
| Grow the app through all three sizes | Count physical source bytes selected by the emitted manifest. Keep every generated tariff reachable from the CLI. |
| Exercise incremental publication and native reuse | Cold, unchanged, one supplier, five suppliers, shared price body, broken signature and repair. Exercise a live compiler and a fresh process against persisted state, on LLVM and C++. Check the last executable after failure. |
| Measure on dev002 | Use O2 and eight native jobs. Record publication, object compilation, link, total wall time and exact rebuilt units. Compare successful executions with the independent oracle. |

This increment exercises application features built from the current language surface. Changes to production ABI or code generation require evidence from a failing scenario.

The full-size layout check inserts an integer field into the nested package quote. Verify that every independent tariff and regional catalog object survives the edit, compare the emitted output with fresh lowering and check a subsequent no-op.

## Completion evidence

The final manifest selects 3,203,053 bytes across 983 units. All 84 main revision cases and 12 nested-layout cases passed on dev002. The five-file edit rebuilt exactly five objects in each backend and process mode at every checkpoint. The full-size nested layout change preserved all 937 supplier objects. The sample report records the cost of deciding which objects to reuse after restart. [Sample and measurements](../../samples/llvm-package-reservations-3200k/README.md)
