# Dependencies of generated C++ units

Doc Status: planning

## Agreed direction

Generate ordinary C++ whose dependencies follow the operations in each prepared body. LLVM IR is a useful guide to which operations survive lowering. The test of this design is the cost of compiling, rebuilding and running the resulting program.

Preparation resolves source types, generic operations, access, ownership transfers and dispatch. Lowering expresses those decisions with typed fields, direct calls where the target is known, and scopes and temporaries that preserve source lifetimes and ordered effects. Clang owns native layout, alignment, calling conventions and C++ cleanup on normal and exceptional exits. Small handle operations can stay inline when they only depend on the handle representation and measurements support inlining. [Evaluation contract](../expression_evaluation.md) · [Ownership contract](../type_use_modifiers.md)

| Prepared operation | Dependency in the generated C++ unit |
|---|---|
| Forward a product reference to a known function | Product forward declaration and the callee signature |
| Read a product field or embed a product by value | Complete product layout |
| Assign a product vector to a field of the application root | Root layout, complete embedded vector representation and its assignment interface. The element-copy implementation can live in a separate unit. |

## Billing experiment

Use the reflection-disabled OpenM3 billing-small fixture at OpenM3 revision `c77d48a`. In the Simple C++ baseline at `9754cb9b0`, the generated root translation unit reaches 302 generated headers. Its 46 guarded ownership blocks duplicate 207,801 bytes already supplied by included headers. Clang skips the duplicate definitions. Measure frontend work directly to establish the effect of changing publication.

Add a scalar field to Product and verify the new CSV header and row against a fresh build. The exporter reads product fields and should rebuild. A setter that only assigns the vector should remain reusable. Check the entire setter object's other bodies and declarations for an independent layout dependency before attributing a rebuild to the setter. Verify copy behavior and destruction of the assigned vector.

Compare baseline and candidate on dev002 with the same compiler flags and job count. Record changed generated files, native actions, Clang frontend time, end-to-end cold and edit times, and execution time for a workload that exercises the affected operations. Include resident and restarted edits. Storage representation, publication of ownership operations and implementation order remain open for the vector and ownership discussion.

## Lighter C++ backlog

Use the reflection-disabled billing workload at OpenM3 revision `236fde6`. Preserve the thin storage and ownership lowering.

- Emit simple prototype signatures and retain unused-parameter annotations on definitions where needed.
- Read checked vector slots through the typed base and retire the per-element access and view helpers.
- Share the iteration output lifetime implementation across application vectors and hashes.
- Publish each typed owner declaration once. Keep payload completeness requirements at the consuming operation.
- Place namespaced records, owners and record collections in their owning namespace. Group related declarations and definitions and qualify cross-namespace references safely.
- Verify collisions, independent compilation, lifetime, billing output, cold builds and resident/restarted five-file edits. Refresh the folder-preserving Windows export.

### dev002 results for scoped names and typed owner headers

OpenM3 billing-small at `236fde6`, reflection disabled, Clang at `-O2`, Ninja
`-j10`. The control used the earlier readable filenames and thin collection backend.
Three alternating cold/build/edit trials per arm used the normal compiler. A fourth,
separate pair collected Clang traces. Each edit changed ten exception messages in
each of carrier_manifest, contract_calendar, milestone_billing, remittance and
returns (ten deleted lines and twenty added per file). The resident reverse edit
restored the originals. The restart edit reapplied the changes with a fresh compiler
process and the existing native build directory.

| Median wall time | Previous | Scoped |
| --- | ---: | ---: |
| Cold including model generation and native build | 12.02 s | 12.01 s |
| Cold compiler and native build only | 11.83 s | 11.81 s |
| First resident five-file edit | 1,345 ms | 1,335 ms |
| Resident reverse edit | 1,387 ms | 1,395 ms |
| Five-file edit after compiler restart | 2,996 ms | 3,038 ms |
| Resident no-op | 101 ms | 105 ms |

All three edits produced five objects and one link in each trial. The no-op produced
zero objects and zero links. Each binary printed the exact billing success line and
contained the expected set of edited message markers. The first-edit aggregate Clang
frontend time in the separate trace pair went from 2,643 to 2,532 ms across the five
objects. The uninstrumented trials show little change in user-visible latency.

The clean folder-preserving export kept 233 translation units. Their size fell from
7,042,388 to 5,733,973 bytes. Header count rose from 428 to 525 as each of 97 types
gained its own owner header. Total header size fell from 2,598,531 to 2,021,441 bytes.
All 97 owner headers compiled in isolation. The matched export executables were
3,200,792 and 3,132,936 bytes before stripping and both were 2,440,192 bytes after
stripping. Both stripped copies ran the billing workload successfully.

The regression fixture compiles and runs two source namespaces that each define
`Product` and a user type named `owner_Product`. The final default suite passed
754 of 755 checks. The launcher help-text assertion also fails on the control.

### Namespace-local files and class owners on billing-small

The normal build now places a unit with a single source namespace under its
module and namespace. Business-source subdirectories are preserved. In the
billing export the model App includes `"_support/handle_BillingRun.hpp"`.
Within the billing namespace the setter declaration reads
`void method_App_set_BillingRuns(App& scpp_self, vector_BillingRun var_value);`.
The receiver remains explicit. The class component distinguishes methods on
different receivers, and the reserved method prefix avoids collisions with
application symbols. Special dispatch and coroutine entry points retain their ABI.

`owner_BillingRun` is a struct. Its nested allocation holds the payload and
derives from the runtime control block. Ordinary application class allocation
and factory definitions live in the payload translation unit. Its owner header
and class-handle vector header each compile independently. Collection-only callers
can use the handle without including the payload layout. The single-file emitter
and explicitly owned value structs retain inline support.

The project shares a support PCH when at least 32 eligible unsplit units already
need its vector support. Split units keep their private PCH. This is a threshold
for native compilation, independent of where the generator publishes a header.
The preliminary organized build without the shared PCH took about 10.86 s cold.
The final policy was exercised by 150 units in billing-small.

On dev002 the paired normal-build benchmark used the existing billing-small
fixture at 236fde6, Clang C++23 with libc++, -O2, ten jobs, system ld, no debug
flag and the prebuilt runtime archive. Cold runs started with empty generated
output, objects and PCH. The OS cache was warm. Times below are medians of three
pairs. The cold wall includes model generation. First, reverse and restarted edits
each changed roughly 30 lines in each of five business files, rebuilt those five
objects and linked once. No-op runs rebuilt zero objects and skipped the link.

| Operation | Previous wall | New wall | Previous native | New native | Previous link | New link |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Cold | 11.94 s | 8.88 s | — | — | — | — |
| First resident edit | 1,337 ms | 1,118 ms | 1,182 ms | 965 ms | 114 ms | 119 ms |
| Reverse resident edit | 1,366 ms | 1,138 ms | 1,180 ms | 950 ms | 109 ms | 113 ms |
| Restarted edit | 3,006 ms | 2,906 ms | 1,193 ms | 972 ms | 110 ms | 120 ms |
| Resident no-op | 106 ms | 101 ms | 9 ms | 11 ms | 0 ms | 0 ms |

A separate instrumented first edit accumulated 2,496 → 1,300 ms of Clang
frontend work and 1,989 → 1,879 ms of LLVM backend work across the five objects.
These are sums across parallel processes. On the folder-preserving export, adding
a defaulted integer to BillingRun took 3.676 → 2.962 s in separate single runs,
11 → 4 objects. Only BillingRun.cpp, _support/layout_BillingRun.hpp and
billing/cycle_run.cpp changed bytes. BillingRun.cpp, BillingRun.csv.cpp,
billing/cycle_run.cpp and tests/usage_intake.cpp rebuilt, with one link and zero
PCH rebuilds. A separately compiled consumer read the new default 17, billing
output matched, and reversing the edit restored the original generated bytes.

The 233 .cpp files shrank from 5,733,973 to 3,402,671 bytes. The 525 headers
became 454, shrinking from 2,021,441 to 1,181,701 bytes. App.cpp alone shrank
from 116,337 to 20,125 bytes. All 97 owner headers and 93 directly handle-backed
vector headers compiled independently. The default suite passed 754/755 with
the same pre-existing compiler_launcher_native help assertion on the control.

The pinned -O2 microbenchmark used 15 interleaved samples per arm and one
million operations per sample. Escaping allocation and release measured 36.80 →
37.87 ns per operation. Vector append plus checked read and owner release measured
4.81 → 4.60 ns per element. These measurements cover the generated operations;
they do not establish an end-to-end application throughput change. Reproduce the
three experiments with billing.py, billing_layout.py and billing_allocation.py in
experiments/vector_storage/owner_shapes.

## Billing business-unit emission audit

The implementation and verification results for these four items follow below.
Use billing/returns.phs alongside the model App fixture so business function
bodies, callers and public declarations are represented.

1. Emit ordinary free functions in their source namespace. Use local names for
   same-scope types and calls. Verify cross-namespace calls, function references,
   collisions and restarted incremental builds.
2. Group adjacent same-scope declarations and suppress empty namespace blocks.
   The export has 188 adjacent reopenings in .cpp files and 701 in headers.
   Keep includes at global scope and verify independently compiled headers.
3. Select owner, vector and payload-layout includes from the prepared operations.
   Of 28 direct generated-project includes in returns.cpp, 15 are also reachable
   transitively. Check independent compilation and object rebuild sets after a
   payload edit before changing those dependencies.
4. Review the 50 ordered binary-expression wrappers in returns.cpp. Start with
   scalar field versus plain local comparisons. Verify left-to-right observations,
   single evaluation, short-circuiting, throwing conversions and owner lifetimes.

### Default object reuse before the compiler rewrite

Using the normal one-shot build on dev002, each invocation started a fresh PHP
process against the same billing-small generated and native directories. With
the same toolchain, an unchanged build took 0.138 s and a second unchanged build
after a body edit took 0.121 s. All 233 object timestamps, the PCH and the
executable were preserved. Editing one exception message in contract_calendar.phs
took 2.403 s; restoring it took 2.395 s. Both compiled one object, reused the
PCH and linked once. The executable passed after every step. Switching PATH to
select another clang++ caused Ninja to rebuild the native outputs as expected.

### Business-unit emission results

All four audit items are implemented. The folder-preserving export has 233
translation units and 389 headers (previously 454). Generated C++ plus headers
fell from 4,584,372 to 4,452,125 bytes. The namespace audit found zero immediate
reopenings and zero empty blocks. A namespace may still reopen across a global
include. All 97 record headers, 97 owners and 93 handle-backed vectors compiled
individually.

The returns unit fell from 46,758 to 43,252 bytes. All 160 redundant billing
qualifications disappeared. Its 28 direct project includes became 25, removing
the Product, Customer and Party record dependencies. The Invoice header now
contains its layout directly. Two of 50 ordered binary expressions became
direct comparisons. App.cpp fell from 20,125 to 20,063 bytes. The compiled
regression fixture covers two issued_line functions, same-named foreign and
local callees with a foreign argument, a stored function reference, a source
type named fn_issued_line, a mutating right operand, a counted receiver and
left-before-right exceptions. Both source namespace text in exception messages
and executable results were checked. The namespaced private-partition fixture
also verified PCH reuse and exception-line-table isolation.

On dev002 the control was 31a6d792e. Both arms used Clang -O2, libc++, no debug
flag, system ld, ten Ninja jobs and a reused runtime archive. The OS caches
were warm. Medians of three paired runs are in milliseconds except the cold
wall time. Cold includes model generation. Each edit compiled the five edited
business units and linked once.

| Operation | Previous wall | New wall | Previous native | New native | Previous link | New link |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Cold | 8.89 s | 7.95 s | — | — | — | — |
| First resident edit | 1,100 | 1,022 | 947 | 868 | 115 | 119 |
| Reverse resident edit | 1,127 | 1,058 | 948 | 860 | 115 | 115 |
| Edit after restart | 2,787 | 2,774 | 947 | 863 | 116 | 121 |
| Resident no-op | 101 | 102 | 9 | 9 | 0 | 0 |

A separate instrumented full native rebuild accumulated 28.43 → 17.95 s of
Clang frontend work and 25.31 → 25.02 s of LLVM backend work. Native wall time
was 7.136 → 5.964 s with link time 121 → 110 ms. For the traced first edit,
frontend work was 1.318 → 0.840 s, backend 1.897 → 1.888 s, native wall
1.296 → 1.221 s and link 114 → 120 ms. Frontend and backend are sums across
parallel objects. The traced and uninstrumented trials are separate.

A defaulted BillingRun field edit took 2.931 s, compiled BillingRun.cpp,
BillingRun.csv.cpp, billing/cycle_run.cpp and tests/usage_intake.cpp, reused the
PCH and App.cpp, and linked once in 109 ms. The caller probe read 17, billing
ran correctly and reverting restored the original generated bytes. The native
graph held one shared vector-support PCH with 150 consumers. No unit required
private partitions in this export. The normal suite passed 754/755 with the
existing launcher help-text failure. The persistent acceptance audit is
experiments/vector_storage/owner_shapes/billing_business.py.

## Vector and hash runtime boundary on dev002, 2026-12-04

For billing-small at `-O2 -j10`, Ninja recorded 233 application objects, including
150 compiled with the shared vector PCH. We matched `ninja -t commands` to
`ninja -t deps` and included the PCH dependencies for each object that used it.

| Ninja dependency measurement | Previous lowering | Runtime boundary |
| --- | ---: | ---: |
| Distinct libc++ headers across application objects | 250 | 4 |
| Distinct libc++ headers in the PCH | 248 | 4 |
| Objects depending on each of stdexcept, new, type_traits and utility | 160 | 0 |
| Objects depending on cstring | 18 | 0 |

The four remaining libc++ files are the scalar ABI wrappers `stddef.h` (231
objects) and `stdint.h` (232), plus `__config` and `__config_site` (232 each).

Three paired trials alternated the order of the previous and current lowering.
Each cold application build reused the generated Simple C++ model and prebuilt
runtime. Each edit changed ten exception messages per file, with ten lines
removed and twenty added. The restart run reapplied the same edit after a
resident reversal. All times below are median elapsed milliseconds. The native
phase includes the link.

| Build | Previous end-to-end | Current end-to-end | Previous native | Current native | Previous link | Current link |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Cold application | 7,808 | 7,431 | 5,904 | 5,508 | 117 | 111 |
| Resident five-file edit | 1,043 | 1,029 | 871 | 852 | 115 | 111 |
| Resident reversal | 1,012 | 1,008 | 859 | 852 | 107 | 109 |
| Five-file edit after restart | 2,767 | 2,749 | 862 | 842 | 117 | 107 |
| No-op | 101 | 99 | 9 | 7 | 0 | 0 |

Cold compilation improved by 377 ms (4.8%). Resident edit ranges overlapped
at 1.034–1.049 s previously and 1.006–1.051 s with the new boundary.
Every edit compiled exactly the objects for `carrier_manifest.cpp`,
`contract_calendar.cpp`, `milestone_billing.cpp`, `remittance.cpp` and
`returns.cpp`, then linked once. The other 228 objects and the PCH were reused.
Ninja recorded zero actions on the no-op. The linked runtime archive retained
its SHA-256, device, inode, size, mtime and ctime throughout each trial. Every
executable passed the billing workflow and the edit-marker check.

In a separate private hash implementation edit, Ninja rebuilt one runtime
object, updated the archive and relinked billing in 117 ms. All 233 application
objects and the PCH were reused. The dev002 default suite passed 755 of 756
tests with the existing launcher help-text failure. All 33 boxed-publication
cases passed.
