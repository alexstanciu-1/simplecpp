# Ownership cost in the split booking fixture

Doc Status: planning

[Prior measurements](llvm_ownership.md) · [experiment](../../tests/on_demand/llvm_patterns/02_bookings/attribute.py) · [statistics](../../tests/on_demand/llvm_patterns/02_bookings/attribution_stats.py) · [data](../../tests/on_demand/llvm_patterns/02_bookings/owned/attr4.json)

## Method

Use the split output of the ownership matrix on dev002. Compile the private runtime operations to IR with Clang 18 and import only the selected functions as always-inline definitions before the usual LLVM worker optimizes each separate module at -O2. No application function crosses the module boundary. The unchanged original binaries and a fresh rebuild through the experimental pipeline are controls. The compiler, runtime and default backend are unchanged.

The special once variant reuses the first checked payload inside post only. The only intervening write targets a heap field disjoint from the private by-value argument slot. Compact removes the completion flag and destructor callback for this trivial invoice. Padded does the same while requesting 16 unused bytes. Disassembly of the cycle booking objects confirmed that padded and compact differ only in the allocation size immediate. All variants retain the empty-owner failure branch. The timing harness exercises successful bookings and the application’s rejection and stale-update checks. It does not provoke allocation failure or throw an empty-owner exception.

Run from the configured project root after the [booking matrix](llvm_ownership.md). Use fresh directories.

```sh
q=tests/on_demand/llvm_patterns/02_bookings
python3 -B "$q/run.py" /tmp/owned --owned
python3 -B "$q/attribute.py" /tmp/owned /tmp/attribution --placement
python3 -B "$q/attribution_stats.py" /tmp/attribution/raw.json
```

The preliminary fixed-layout runs are attr2 and attr3. The latter adds the once variants. The final attr4 run shifts code placement by 0 to 144 bytes in 16-byte increments using unexecuted padding at link time. Each placement sees all seven seeds on the same pinned CPU. Variant order is randomized each round. Each process warms up and checks the full result of 40 reuse or 24 per-cycle batches of 30,000 bookings. Allocation probes run separately. Every successful batch allocates one or 30,000 invoices as appropriate.

Use the mean of ten placement medians for the sequential comparison. Savings are in nanoseconds per booking. Percentages divide by the contemporaneous rebuilt baseline minus Clang. Intervals are paired 95% bootstrap estimates across placements, conditional on this host and fixture. Changing which operations inline also changes code generation and placement. These results do not isolate the cost of a machine instruction. Sequential effects depend on the order, and standalone effects overlap.


## Findings

[Full contrasts and intervals](../../tests/on_demand/llvm_patterns/02_bookings/owned/attr4.txt) · [optimized single-check provider](../../tests/on_demand/llvm_patterns/02_bookings/owned/post-check_once.txt)

| Sequential change | Reuse saved ns | Per cycle saved ns |
|---|---:|---:|
| Inline required access | 2.42 | 2.84 |
| Then inline retain and drop | 0.47 | 2.47 |
| Then inline allocation and payload lookup | 0.23 | 1.86 |
| Then reuse the checked address in post | 0.00 | 0.24 |

Baseline gaps were 2.62 and 7.13 ns per booking. Original and rebuilt baselines agreed within 0.02 ns. In reuse, creation happens once, so its apparent incremental improvement likely reflects changed loop code or placement. Creation alone gave no reliable reuse improvement. Inlining all helpers with the 40-byte allocation reached 12.41 and 22.39 ns versus Clang at 12.91 and 22.43 ns. Shrinking the request alone saved −0.02 and −0.05 ns. Removing the second provider check after inlining checked access alone saved 0.17 and 0.18 ns. These observations support prioritizing visible checked access and reference counting while keeping the current allocation layout.
