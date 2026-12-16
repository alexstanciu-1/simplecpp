# Goal E — direct async result delivery

Doc Status: planning

Compared with `f1ce0d5df` on dev002. [Changed cases](goal_e.tsv) · [Async contract](../../../async_await.md) · [Carrier contract](../../../carrier_slice.md) · [Grouped tests](../../../../compiler/tests/compiler_capabilities/async_delivery.phs)

## Eight slices

1. **Unique delivery audit.** A direct synchronous call already produced a fresh owner. An awaited call fell through the named-owner transfer check, before lowering. Both a typed and an inferred destination reproduced the problem. A named local still requires a move. A fresh await transfers once.
2. **Contract.** Direct await and blocking consumption have the same value contract. Failure of the producer leaves an existing destination intact. A returned error alternative is a completed value. Discard, failed delivery and replacement of a pending return must release acquired ownership.
3. **Eligibility.** Reuse the canonical task capability and inline layout checks. Optional records and structured results delegate to their payload, rechecking eligibility even when a binding has been cached. Reference results, task variables, async method declarations and standalone array results remain outside this contract.
4. **Preparation.** Both forms already use [async_producer](../../../../compiler/04_analyze/prepare/prepare.php). Keep one binding and the ordinary destination conversion. Remove the synchronous-only result restriction and accept a fresh awaited owner at the existing transfer check.
5. **Shared lowering.** [Signatures](../../../../compiler/05_backend/lowering/scalars.php) choose a private output slot for non-word deliveries. Both consumers use the same [call path](../../../../compiler/05_backend/lowering/calls.php). A suspension resumes its parent. A blocking call drives the scheduler. A consumer reads the slot only after successful completion.
6. **Emission.** C++ passes the slot by reference and LLVM passes a pointer. The existing word promise and scheduler carry completion and failure. This changes private producer signatures. Regenerate callers with producers. The public native runtime ABI is unchanged. The excluded collection and boxed transports retain separate handling.
7. **Lifetime and tests.** A suspending finalizer can replace a pending record return. Guard completed authored destructors until transfer to the next destination. The initial focused probe printed `D7DFD` on both backends, missing the abandoned return. Both now print `D7DDFD`. The [provider](../../../../compiler/tests/compiler_capabilities/async_delivery_provider.phs) and consumer exercise successful and interrupted finalization, discarded owners, failed replacement, whole alternatives, single consumption, shared identity, weak observation and nullable records. The PHP consumer also reads nullable integers from C++, JS and Python producers. Separate local native harnesses destroyed unstarted generated unique tasks on both backends. Neither producer ran or populated its slot. This does not test cancellation of running work.
8. **Replay.** The [numeric expectations](../phs-conformance-matrix/build_expected.py) now reflect Goal D for 22 power and remainder cases. The previous historical comparison files remain intact.

## Horizontal replay

Use the [original reproduction commands](README.md#reproduction) with separate output directories. Compare writes with Goal D and the other unchanged pre-D sweeps with Goal C. The ledger records changed rows only. Cross-family and standalone programs overlap. Their counts cannot be added to compute unique coverage.

| Sweep | Before | Current evidence |
| --- | --- | --- |
| 1,679 PHS cases | 1,162 expected rejections, 482 emission checks, 35 runtime witnesses | 1,140 expected rejections (1 parse, 1 symbols, 1,138 preparation), 504 emission checks, 35 dual native witnesses |
| 12 owner declarations | 12 matched | Four emit, one rejected at parsing and seven at preparation as expected |
| 146 cross-family cases | 102 native, 39 preparation stops, five LLVM stops | 108 dual native, 33 intended rejections and five exploratory preparation stops |
| 46 standalone cases | 27 dual native, 11 LLVM stops, six shared async stops, two other stops | 44 dual native, two other stops |
| 624 writes | 624 dual native | All 78 per destination unchanged, including exit status and both output streams |
| Four separate I/O controls | Two native, two early stops | Unchanged with I/O enabled, including the disabled-module control and unsupported handle presence test |

All 17 blocked standalone async programs now pass. The six overlapping cross-family additions print 7 on both backends. The standalone Python sample checks exit status. The permanent mixed-source fixture additionally observes the Python payload. The 22 numeric changes correct admission and emission expectations only. The 504 emission checks have no individual runtime oracle in this sweep.

The remaining standalone stops are `numeric.off` and `enum.record`. Cross-family preparation still defers writable inline and value-class references, enum ordering, namespace-global text mutation and generator cleanup across yield. These need independent contract reviews. No sampled program failed after preparation. This replay excludes user generics, vectors, hashes, mixed and dynamic.

## Measurements

| Area | Added | Changed | Removed |
| --- | ---: | ---: | ---: |
| Handwritten compiler including native support | 83 | 36 | 70 |
| Tests and registration | 122 | 5 | 0 |
| Contracts, docs and progress | 31 | 2 | 0 |
| Matrix builder, expectations and hashes | 6 | 25 | 0 |

Counts pair replacement lines within zero-context hunks and exclude this report, its ledger and unrelated files. Handwritten compiler code grew by 13 lines. Across changed compiler PHP, `if` fell from 1,253 to 1,252 and `elseif` from 107 to 106. `match` stayed at 51 and `instanceof` rose from 667 to 670. These are syntax counts, excluding ternaries and individual match arms. There were no compiler generator or generated dispatch changes. The main simplification is removal of the second async result allowlist and custom C++ owner and record promise wrappers. The pending-return guards add real lifetime handling.

On dev002 the default build and `ctest --preset default -j24` passed 949/974 against 948/973 before, with the same 25 failing test names. All 23 capability tests passed. After adding the final two rejection assertions the grouped async fixture passed in 2.04 seconds in isolation. The resident static-value test still compares incremental and cold output. The style checker reports the same 303 diagnostics by file and message. The full suite remains red.
