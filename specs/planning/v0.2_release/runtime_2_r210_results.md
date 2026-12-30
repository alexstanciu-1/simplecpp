# R2-10 · Shared collection factories and managed return delivery

Doc Status: planning

[Audit](runtime_2_r210_audit.md) · [Contract](../../buffer_storage.md#runtime-2-collection-factory-delivery) · [Grouped fixtures](../../../runtime_2/factory_checks.py)

## Implementation and evidence

The baseline is R2-9 at `2226727d2`. Both staged installations exclude unrelated working-tree edits. The opt-in source package and production default are unchanged.

1. **Checkpoint one passed.** Shared record construction now accepts the existing initializer projection as a qualified compact-owner descriptor. LLVM 2 uses the descriptor stride for empty initialization and consuming delivery. It projects lowered member offsets and restores the source to empty. The private ABI still has the initializer position. No per-type initialization function or native record move is needed. The explicit empty form worked across integer and string calls, nested vectors, records and methods.
2. **Checkpoint two passed.** Free factories reuse scoped canonical application substitution from methods. Default, explicit empty and forwarded owners share the same physical requirements. Reordered arguments, three levels of forwarding, exact handles and independent nested storage passed. Inspection exposed a 32-byte argument acquisition into a 24-byte temporary even though the old smoke output looked correct. Snapshot demand now propagates through the record call graph. The over-width fixture safely selects typed delivery. The current compact result is 16 bytes.
3. **Managed delivery passed.** Prepared literal append calls run on a guarded owner. A fresh call can construct into an inactive slot. A borrowed parameter is copied, and an independently owned successful factory temporary can transfer into an existing destination. The old destination survives failed construction. Returning through finally still takes the ordinary typed route. Clearing the source in finally preserved the chosen result. Failing in finally released the pending result and preserved the old destination.
4. **Dev002 verification passed.** 240 build requests, 205 executions, 31 expected rejections, 141 distinct sanitizer executables, 345 object/archive paths, 173 regular program files. The staged runner checked libc-only dynamic dependencies and absence of C++ application inputs. Twelve additional injected application allocation failures covered borrowed copies, repeated literal elements and intermediate factory locals. Generated IR was instrumented for ASan with leak detection and linked with the undefined behavior sanitizer. The latter does not add full source-level UBSan coverage to handwritten IR. Incremental factory body changes matched clean LLVM output and a no-op rebuild skipped relinking. PHP syntax and whitespace checks passed. The repository style check still reports 18 unrelated findings.

## Sharing

A temporary trace of signature creation and binding registration in disposable local compiler copies counted five private wrap declarations in R2-9. Its combined five-type fixture emitted five bodies but Clang rejected a pointer passed as i64. R2-10 registered five lightweight wrap bindings, created no private wrap declarations and emitted one wrap body. The two reordered calls registered two relay bindings and created no private make or relay declarations. The oversized control produced one private declaration. Counts below cover all units of each fixture, including authored vector operations.

| Fixture | Owned shared | Visible copies | Physical constants | Concrete bodies |
|---|---:|---:|---:|---:|
| Five substitutions, default or explicit empty, each | 5 | 4 | 9 | 0 |
| Generic record methods | 5 | 3 | 2 | 0 |
| Reordered two binders | 4 | 2 | 4 | 0 |
| Three forwarding levels | 5 | 2 | 3 | 0 |
| Borrowed relay | 5 | 3 | 3 | 0 |
| Literal byte, bool and float | 3 | 2 | 5 | 0 |
| Wide snapshot | 2 | 2 | 3 | 1 |
| Pending return through finally | 3 | 3 | 1 | 1 |
| Failure in finally | 2 | 2 | 2 | 1 |

All 13 primary factory fixtures had zero concrete generic bodies. The last three rows are deliberate fallback controls. No generated initializer adapters in these fixtures. An independent probe of a generic function immediately indexing a factory result still produced a concrete consumer and shared producer.

## Performance

Dev002, CPU 11, Clang 18.1.3, -O1, no debug, LTO, PCH or runtime archive, GNU ld 2.42. One build at a time, fresh private caches and one warm no-op rebuild per program. Direct LLVM input bypasses the C++ frontend. Native timings include qualification, planning, IR reading and optimization/code generation, linking and publication. Cold and warm builds are single observations. Each revision ran separately with one warm-up and eleven alternating fresh/assignment process samples, including startup. Each sample built 100,000 one-element vectors and read their element. Inline and heap strings hold 22 and 23 bytes. Nested inputs contain three integers. Untimed relinking with malloc counting verified identical output. Each row lists R2-9 then R2-10.

| Factory | Median ns | malloc calls | Cold ms | Warm ms | Cold KiB RSS | IR bytes | Executable bytes |
|---|---:|---:|---:|---:|---:|---:|---:|
| word-fresh | 12.44 / 42.83 | 100000 / 100000 | 423.1 / 427.7 | 247.5 / 251.2 | 86784 / 87552 | 35698 / 42190 | 16672 / 16992 |
| word-assign | 14.98 / 43.04 | 100001 / 100000 | 418.7 / 429.3 | 245.0 / 251.9 | 87040 / 87552 | 37773 / 43526 | 16672 / 16992 |
| inline-fresh | 46.72 / 69.36 | 100000 / 100000 | 507.4 / 526.9 | 248.8 / 251.9 | 87808 / 88064 | 91639 / 97603 | 26920 / 27128 |
| inline-assign | 63.91 / 69.06 | 200000 / 100000 | 522.1 / 527.2 | 244.2 / 245.7 | 88320 / 88576 | 94081 / 98992 | 26920 / 27128 |
| heap-fresh | 79.15 / 102.96 | 500001 / 500001 | 498.6 / 539.3 | 248.9 / 247.9 | 87808 / 88320 | 91642 / 97606 | 26920 / 27128 |
| heap-assign | 106.97 / 103.4 | 700001 / 500001 | 520.6 / 511.6 | 250.4 / 246.1 | 88320 / 88320 | 94084 / 98995 | 26920 / 27128 |
| nested-fresh | 80.03 / 103.56 | 500002 / 500002 | 447.9 / 449.0 | 247.8 / 248.5 | 87808 / 88064 | 56092 / 56682 | 21328 / 21264 |
| nested-assign | 107.54 / 103.21 | 700002 / 500002 | 447.4 / 461.0 | 250.0 / 254.3 | 88064 / 88064 | 60729 / 58900 | 21328 / 21264 |

| Cold native phases in ms | R2-9 qualification / objects / link and publish / total | R2-10 same phases |
|---|---|---|
| word-fresh | 201.7 / 56.3 / 28.4 / 287.4 | 196.2 / 73.1 / 29.3 / 299.5 |
| word-assign | 199.7 / 59.6 / 28.3 / 288.6 | 198.0 / 73.2 / 28.0 / 300.1 |
| inline-fresh | 199.1 / 146.4 / 27.5 / 374.0 | 203.2 / 161.8 / 28.3 / 394.3 |
| inline-assign | 200.7 / 161.1 / 27.7 / 390.5 | 199.7 / 165.8 / 27.9 / 394.3 |
| heap-fresh | 191.6 / 148.8 / 29.8 / 371.1 | 196.7 / 157.3 / 27.6 / 382.6 |
| heap-assign | 198.8 / 163.5 / 28.1 / 391.3 | 193.2 / 162.6 / 27.5 / 384.3 |
| nested-fresh | 196.7 / 86.7 / 28.8 / 313.1 | 199.0 / 91.2 / 30.3 / 321.4 |
| nested-assign | 195.2 / 91.2 / 27.6 / 314.9 | 207.1 / 92.7 / 28.9 / 329.6 |

The fresh integer case regressed by 3.44× with unchanged allocations. Optimized R2-9 assembly inlined the concrete integer factory. R2-10 retained fn_g.wrap with indirect lifetime calls, memcpy and memset. The measured caller alone has zero indirect calls, so inspect its callee too. This is evidence for an optimization investigation, not attribution of the entire gap to a single instruction. Replacement eliminated two allocations per heap or nested iteration. Fresh managed results remain slower.

Same-session R2-9 and R2-10 reserved append/read vector controls in ns per element were 4.51 / 4.51 for integer, 36.72 / 36.96 for inline string, 82.65 / 81.82 for heap string and 89.54 / 89.26 for nested. The nested control's optimized assembly matched byte for byte. The earlier R2-9 report recorded 148.02 on another run, so no speedup is inferred from that historical number.

Review optimizer visibility of compact owner geometry, redundant private snapshots, duplicate initializer and result descriptor arguments, and copy/drop calls separately. Keep the existing defaults. Arbitrary scratch, protected shared exits, hash publication, installed ABI expansion and general applied-record sharing beyond collections remain separate work.

## Follow-up · Integer factory inlining audit

A focused local Clang 18.1.3 probe used the word-fresh fixture with ten iterations and the staged R2-10 compiler. The factory definition and caller are in the same LLVM unit. At `-O1 -Rpass-missed=inline`, Clang estimated a cost of 460 against 225. Applying `inlinehint` only to the factory in a disposable copy raised the threshold to 325. Both retained the call. A diagnostic `alwaysinline` copy eliminated the call and left only direct malloc/free calls in the caller. All three linked programs printed 45. The linked text sizes from GNU size were 6,220 / 6,220 / 4,394 bytes respectively. These are single-fixture code generation observations. No timing or general size improvement is inferred.

The eight physical arguments at this call site include three references to one integer descriptor and two to one owner descriptor. The shared body takes two 24-byte scratch slots, copies the input before append, transfers the owner through a runtime width and drops the emptied source. Investigate proven projection equivalence, fixed owner geometry and redundant temporary work first. Preserve separate bindings when descriptors can differ and retain cleanup on failure. Compare against diagnostic inlining on dev002 across managed and multi-caller controls before choosing an inlining policy.
