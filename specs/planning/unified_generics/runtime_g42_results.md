# G4.2 managed field delivery

Doc Status: planning

Baseline `82cfa74a8`. The [probe](../../../experiments/runtime_feasibility/README.md#g42-managed-delivery)
compares two installed provider generations on dev002. The production library
bindings for split and CSV remain unchanged.

## Checkpoint after G4.2.2

The existing argument materialization already supplies a guarded independent
string for a by-value parameter. Preparation checks for a sole use in a final
top-level identity construct into a compact buffer field. The record's shared
signature requests optional transfer permission alongside its ordinary range
layout. Callers supply that layout again for qualified private owned text and
null otherwise. Forwarding preserves the binder. This changes the physical
argument list of newly published append methods. Match metadata and archive
and rebuild clients when switching publications. The old interface still
binds without the extra argument. The six-word layout and buffer size stay
unchanged.

Both backends check space and construct before publishing the count. The
nonthrowing range move leaves a live source for ordinary caller cleanup.
Absent or different evidence retains the copy and its exception behavior.
This does not grant source Movable or make an ordinary named argument
consumable. The transfer permission applies only to the independently
acquired input. Previously published functions and other providers keep
their existing copy semantics.

For 4,096 bytes and 129 fields, the unchanged owned-slice producer went
from 264 to 136 construction allocations and 129 to zero SDK copy calls.
Including traversal it went from 392 to 264 allocations. The unchanged
view-based CSV loop went from 1,280 to 640 construction copies. Its named
scratch still had to be acquired at the call site.
On the isolated CSV build arm, this change alone took C++ from 37.63 to
41.11 µs and LLVM from 33.97 to 33.83 µs. A move of an inline string can
cost as much as a copy. The algorithm change matters for this corpus.

## Complete operation

Medians in microseconds on core 6, one warmup and 12 rotating rounds,
ordinary release driver. Native baselines traverse by reference. Authored
code uses ordinary by-value foreach. The pair measures the end-to-end
difference including that semantic cost.

| Workload | Production C++ | Handwritten C++ | G4.1 C++ | G4.1 LLVM | G4.2 C++ | G4.2 LLVM |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Split 4,096 bytes | 6.87 | 6.60 | 20.46 | 15.25 | 12.94 | 11.84 |
| CSV 2,303 bytes | 23.37 | 19.98 | 52.18 | 45.45 | 43.06 | 40.40 |

Split compares the preferred owned-slice G4.1 producer with G4.2 owned
slices. The older byte-push variant took 53.41 and 30.01. The G4.2 explicit
range and move alternative took 15.53 and 15.26 with 264 requests for
22,032 bytes versus 20,240 for slices. Keep slices for contiguous output.
At zero length C++ went from 55 to 57 ns versus byte push. Small changes
of that magnitude are inconclusive.

## Separate construction and traversal experiment

These are separate binaries with count-only, one-pass and eight-pass
observations. Construction includes destruction. Traversal estimates use
the difference between eight and one passes divided by seven. The two
timings need not add to the ordinary driver total. Allocation counters
interpose ordinary operator new. Copies count SDK copy construction calls,
including inline strings. Moves, assignments and replacements are separate.

| G4.2 stage | C++ µs | LLVM µs | Requests | Requested bytes | SDK copies |
| --- | ---: | ---: | ---: | ---: | ---: |
| Split build | 8.75 | 8.69 | 136 | 16,144 | 0 |
| Split traversal | 3.90 | 2.71 | 128 | 4,096 | 129 |
| CSV build | 28.01 | 29.75 | 10 | 48,864 | 0 |
| CSV traversal | 14.72 | 6.51 | 0 | 0 | 640 |

The CSV fixture uses short inline values. Ordinary allocations stay at
10 even though construction copies disappear. G4.2 uses slices for
contiguous fields and moves the scratch after appending disjoint ranges.
The 129 and 640 final transfers still move a live argument into a slot.
Constructing directly in a fresh slot and proving safe traversal borrowing
remain separate work. The single-record CSV corpus covers quotes, doubled
quotes and empty fields. It is not complete public CSV compatibility.

## Verification

The installed SDK gate passed all four provider/client pairings, including
unchanged builds, layout edits, sanitizer runs, same-vector growth and
retention of a named input. Each archive supplies 22 shared methods and
three private helpers with zero concrete provider methods. The separate
user forwarding fixture still has four concrete bodies. The 1/4/8 layout
sweep generated zero typed hooks. ASan and UBSan covered the field
fixtures, bounds failures, injected slice failure and native lifetime
checks for absent, mismatched and matching transfer permission. Input LLVM
uses opt-in ASan instrumentation. This is focused validation.

The separate source and installed library gate passed both instrumented
providers, all four client pairings and incremental withdrawal of transfer
permission when a second use is introduced. Reverting that edit restored
the original publication pin. The existing uint64 physical layout gap remains.
