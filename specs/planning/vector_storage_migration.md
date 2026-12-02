# Migrate concrete vectors to shared native storage

Doc Status: planning

## Default implementation and measured outcome

The production metadata now selects shared storage for every vector provider.
Published and application vectors use one recipe, including nested collections,
result builders and MT access. The old one-pointer generator and its selection
switch have been retired. Published names, source admission and ownership
rules are preserved. Rebuild all native consumers of vectors together.
The representation contract is in [the vector specification](../vector_slice.md).

Final dev002 comparison, Clang -O2 with libc++ and mold, 320 distinct model
types, one application translation unit. Each function starts with two distinct
elements and performs 2,048 checked self-appends. Seven interleaved executions
checked every function's result. The application compile measure excludes
linking and the separate runtime build. Build timings are single clean builds.

| Metric | Previous Simple C++ | Shared Simple C++ | Handwritten std::vector |
|---|---:|---:|---:|
| Runtime, ns/append | 4.712 | 2.055 | 1.769 |
| Runtime min–max, ns/append | 4.626–4.789 | 1.985–2.132 | 1.728–1.911 |
| PHP parse / prepare / lower, ms | 102.0 / 46.9 / 79.3 | 101.8 / 47.4 / 68.1 | — |
| Application compile, s | 19.16 | 15.91 | 22.40 |
| Clang frontend / backend, s | 13.60 / 5.40 | 13.18 / 2.57 | 9.93 / 12.31 |
| Link, s | 0.033 | 0.029 | 0.031 |
| Generated application C++ bytes | 6,871,876 | 4,984,755 | 82,738 |
| Peak compiler RSS, KiB | 1,214,916 | 1,195,088 | 868,304 |
| Linked machine code, bytes | 412,971 | 157,940 | 209,149 |
| Executable, bytes | 981,080 | 284,480 | 371,992 |

With one model the shared vector took 1.47 ns/append versus 4.70 for the
previous provider. For the growing 16,384- and 65,536-append cases, the
shared implementation took 15.78 and 17.21 ns/append versus 18.97 and
20.58. These cases motivated using constant-sized blocks in trivial
relocations up to 1 MiB. Larger copies continue to use memcpy. The process
uses ordinary glibc settings. On 128 heap-owning strings, the combined
append, deep copy, move, clear and destruction timings overlapped across
variants. In the final memory benchmark run, medians were 118.3 ns/element
shared, 119.2 previous and 118.4 std::vector.

Four independent source units using the same sixteen model types built in
1.71 s shared versus 1.83 s previous using four native jobs. The unchanged
retained build prepared zero functions, emitted zero sources and rebuilt zero
objects in both configurations. Adding a field to one element rebuilt five
objects and preserved the result. The growth in the memory footprint of empty
models is quantified in the heap table below.

The original ten-layout carrier harness also tested varying source indices.
Across 320 types, growing and pre-reserved compact writers took 1.176 and
0.772 ns/append. The previous explicit cursor took 1.402 and 0.749, and
std::vector took 1.344 and 0.832. The compact writer keeps slow growth shared.
These synthetic timings are a separate workload from the production figures.

Use experiments/vector_storage/production.py --libcxx for the production
comparison, multi_unit.py for incremental builds, and model_memory.py for heap
and owned string results. Set SCPP_VECTOR_BASELINE to a pre-migration checkout
to include the historical generated provider. The default compiler does not
need the baseline to build a project or run its regression tests.

Final verification on dev002 passed all 747 default tests and both focused
on-demand runs (21/21 and 24/24). The generated vector ownership and cursor
checks also passed with ASan and UBSan. The retained native build rebuilt
the runtime and dependent objects and performed no work on the next build.

## Decision and evidence

Use one compiled storage implementation, ordinary allocation up to default
alignment and aligned allocation above it. Use a loop-local cursor for proven
private append loops. Keep type-specific lifetime operations and the public
source vector type. The current native benchmark measures 320 types in one
translation unit. The selected candidate took 3.23–3.24 s to compile versus
9.16–9.20 s for std::vector. These timings exclude the runtime build and link.
The production baseline for adoption is today's generated Simple C++ vector.
See the [controlled measurements](../../experiments/vector_storage/carriers/README.md)
and [current vector contract](../vector_slice.md).

## Approved layout and execution goal

The execution goal started on 2026-12-02. Use the 24-byte layout on the
tested 64-bit target: data pointer, element descriptor pointer, uint32 size
and uint32 capacity. Keep the published signed count type. Check cardinality
and native byte limits before narrowing or allocating; reject overflow with
vector_too_large. Preserve thread-confined ownership and the ordinary/over-aligned
allocation split. The inline layout changes model offsets and requires a
coordinated native rebuild. Prior 32-byte timings remain historical controls.

## 1. Prove the runtime interface in the existing trial

Replace the benchmark's emitted cursor algorithm with calls to a small internal
writer. Lower one acquisition per eligible loop and one typed append per source
append. Keep snapshotting, checked growth, relocation, cursor refresh and
publication in runtime code. Make tiny operations visible to Clang. Compile
slow paths once. Reuse implementations by element layout when their semantics
agree. Count generated helpers and inspect the caller assembly to detect
per-model duplication. A short generated call is a source-size property;
inlining can still enlarge the binary.

Run three matched inputs on dev002: the compact writer, the existing explicit
cursor winner and std::vector. Test growth and pre-reserved capacity, the
borrowed-previous-element workload and varying checked source indices. Compare
320-model execution, generated bytes, linked text, compilation and linking.
Test the proven initial count and successful-append count independently. Treat
any remaining fraction of a nanosecond as an open measurement. Record medians
and dispersion across interleaved runs and separate clean builds.

## 2. Establish the representation and ownership contract

Map every published and application-generated vector operation to the existing
provider recipe. Reuse the public concrete type names, admission, headers,
flavor rules and method signatures. Keep shared storage private. Compare the approved 24-byte field with the current one-pointer field. Measure empty-vector fields,
containing model size and allocations in populated models. For the layout change, version the affected native artifacts and require coordinated rebuilding
of runtime and consumers; include this in incremental cache identities.

Define a canonical element descriptor across translation units. Trivial elements
can share byte operations; sharing a width alone does not establish type
compatibility. Nontrivial elements require the actual typed construction,
copy/move, destruction and suffix-shift behavior. Test strings, nested vectors,
application strong and weak handles with distinct control/view pointers, and
move-only transfers wherever currently admitted. Preserve over-alignment,
checked size arithmetic, copy rollback, moved-from reuse and self-assignment.
Test allocation and element-copy failure under sanitizers.

## 3. Replace storage behind the ordinary vector API

Start with an opt-in build selecting the new representation consistently for
the runtime and generated application types. Migrate ordinary operations first:
empty construction, checked reads and writes, append, reserve, removal, clear,
copy and move. Extend to the published capacity, initialization, comparison and
cast surfaces, collection result builders, native traversal, writable foreach,
MT segments and joins. Verify public header isolation and relocated publications.
For existing JSON and collection consumers compare emitted demands and results.

Use the current representation as a differential oracle. Verify exact diagnostics
and effects, including appending a borrowed element across growth, a throwing
conversion, nested writes when the RHS replaces a child, and preserved handle
identity. Replay a changed element layout and an unchanged incremental rebuild.

## 4. Enable compact compiler lowering

Use prepared collection capability and element facts to choose ordinary append
or a private cursor. Begin with trivial elements, a direct local destination and
a source loop whose effects and exits are understood. A cursor must see its
own current size and live elements during checked indexed borrows. Preserve
single evaluation of the index and snapshot the selected value before possible
relocation. Publish the constructed count before a growth operation that can
throw and on scope exit. Test normal exit, break, return and exceptions.
Use ordinary append for loops with escaping aliases, observable size through
another name, reentrant callbacks or suspension until explicitly supported.
No whole-program proof is needed. Compare ordinary and optimized lowering for
the same PHP, C++ and JS cases; retain behavior in other supported flavors.

## 5. Switch the default and retire duplicated implementations

On dev002 run the focused old/new differential tests, the default suite and the
affected on-demand collection, ownership, incremental and MT tests. Benchmark
the production-generated candidate against today's compiler and std::vector:
one hot type; 320 distinct types; multiple translation units with repeated model
types; empty and populated ownership-heavy records. Measure preparation and
lowering, Clang frontend, LLVM optimization/code generation, link, executable
size, runtime throughput and memory footprint. Include clean and incremental
builds. Verify the compact source shape, ownership semantics and build/runtime
tradeoffs before the default switch. Document the ABI/rebuild decision and
update the normative vector contract. Once the new default passes, remove the
superseded generated storage bodies and temporary selection switch. Retain the
correctness cases and the reproducible performance comparison.

## Preparation run, 2026-12-02

**Status.** The explicit-cursor experiment and its 320-type controls have
native measurements. The compact writer, production representation,
compiler integration and default switch remain open. The local configured
build passed `ctest --test-dir build/clang -R '^vector_consumer$'` (1/1);
this exercises an existing binary. Capture a clean production baseline on
dev002 at the integration revision before measuring migration effects.

| Owner inspected | Finding | Action during execution |
|---|---|---|
| [Allocation primitives](../../runtime/src/sequence/vector_buffer.hpp) | Production already pairs ordinary new/delete at default alignment and aligned new/delete above it. Growth starts at four slots when representable. The benchmark starts at one. Production overflow reports vector_too_large. | Reuse the production primitives and exception text. Measure actual available capacity before forcing a borrowed append across reallocation. Keep the 320-model fixture for continuity and compare against a real generated production build separately. |
| [Vector provider recipe](../../tools/api_generator/templates/collections/vector.concrete.json) and [storage fragment](../../tools/api_generator/templates/collections/vector_storage.cpp.tpl) | The recipe already declares copy construction, nonthrowing move construction/assignment and destruction. It binds ordinary append, checked slots, iteration and MT. | Route the physical storage through the recipe. Preserve source admission and emitted public operations. A native unique-owner experiment by itself does not grant move-only elements to an existing vector provider. |
| [Runtime generator](../../tools/api_generator/php/render_sequences.php) and [application header template](../../tools/api_generator/templates/collections/vector_application.cpp.tpl) | Published vectors instantiate concrete fragments into the runtime; application types instantiate their bodies in headers. Regex modes and captures also call renderVectors. | Exercise both publication paths plus regex consumers, multi-unit descriptor identity and reduced/relocated publication. Update generator inputs as the source of truth. |
| [Destination append](../../tools/api_generator/templates/collections/vector_destination_append.cpp.tpl) and [MT access](../../tools/api_generator/templates/collections/vector_mt_definition.cpp.tpl) | Both reach into storage directly. Destination append already constructs into spare storage; MT exposes a typed contiguous pointer. | Migrate both direct users alongside the storage field change. Verify argument evaluation and cleanup on failed construction, and borrowed segment lifetime through join. |
| [Append trial](../../experiments/vector_storage/emitter.patch) and [scale harness](../../experiments/vector_storage/carriers/scale.py) | The trial recognizes fresh and borrowed expressions. The timed loop-local cursor exists in the native harness. | Deliver an authored-source fixture whose emitted loop acquires a compact writer once and calls it per operation. Inspect generated source, disassembly and size. |

**Execution order.** First snapshot production and synchronize the integration
base with ongoing provider work. Keep the trial and planning files available
in the execution checkout. Prove the compact writer on the existing benchmark
and then from authored source. Compare the old one-pointer and approved 24-byte layouts
on empty-heavy and populated models before changing public headers. Continue
through stages 2–5 with one reference implementation for differential tests.
The first compatibility checks are vector_consumer, vector_publication,
application vector/signature native tests, nested writes, regex vectors, MT
segments and generator parity. The final validation remains the production
suite and the affected on-demand matrices on dev002.

**Historical question from preparation (superseded by the approved layout above).** May the migration change the native vector layout
if the memory and execution results justify it and consumers rebuild together?
If the existing binary ABI must remain supported, plan for the one-pointer
facade and verify old native consumers against the replacement runtime.
Keeping one pointer alone does not establish binary compatibility.

## Execution log — first native candidate

Added a private, independently compiled 24-byte candidate and a scoped trivial
append writer under runtime/src/sequence. The current generator still emits the
existing vectors. The candidate reuses the production allocation, alignment,
capacity-growth and deallocation primitives. An explicit uint32 count limit
is checked before allocation. The signed source API and resize admission still
require generator integration.

Local and dev002 ASan/UBSan runs passed for the candidate, including over-aligned
owners, aliased append, throwing copy rollback, checked reserve of 2^32 and
publishing completed elements when a cursor exits on an invalid index.

First pinned dev002 320-model comparison, -O2, synthetic generated native code:

| Variant | App compile seconds | .text bytes | Median ns/borrowed append |
|---|---:|---:|---:|
| std::vector | 8.90 | 167,772 | 1.991 |
| Previous explicit cursor, ordinary allocator | 3.13 | 146,474 | 2.043 |
| Compact 24-byte writer | 2.37 | 106,357 | 3.515 |
| Compact writer, forced inline | 3.16 | 149,941 | 3.069 |

Reproduce from experiments/vector_storage/carriers with
`taskset -c 6 python3 -B scale.py --writer ../../../runtime/src/sequence`.
The original candidate and the new writer differ in cursor code, count width
and initial growth. Next isolate those factors, including the cold carrier call
and native-width cursor arithmetic. Stage 1 remains open.

The follow-up keeps a native-width count in the temporary loop cursor and
passes a snapshot of the borrowed element by value to a separate growth
helper. The persistent storage still occupies 24 bytes. In the 320-model
dev002 run the compact writer measured 1.949 ns per borrowed append, 3.02 s
of application compilation and 140,805 linked text bytes. The same run
measured 1.937 ns, 8.91 s and 167,772 bytes for std::vector. Treat the
0.6% timing difference as a single-run observation.

The PHP-flavor trial emitted one cursor around the borrowed append loop.
On dev002 all five lowerings returned the same final value after 2,048
self-appends. The evaluation-order trace and out-of-bounds diagnostic also
matched the baseline. Production generator integration, cross-unit lifetime
and ABI checks, and comparisons with the production vector remain open.

The main runtime archive now includes the shared storage source. The private
element descriptor factory implements the existing vector element lifetime
requirements and gives the same C++ type a canonical inline descriptor across
translation units. The cross-unit regression creates a vector of heap-owning
strings in one unit, copies and moves it in another, resizes using a fill from
the vector itself across reallocation, shrinks and compacts it, and rejects
assignment between distinct scalar types. Standalone Clang ASan/UBSan builds
passed locally (leak detection disabled under sandbox tracing) and on dev002
(with leak detection enabled). The production generators still emit the
one-pointer representation at this checkpoint.

## Opt-in production generator and preparation

With vector storage set to `shared_buffer` in a copy of runtime metadata, the
ordinary generator publishes the shared layout for runtime and application
vectors. Both consume the same source-language contracts. The new recipe
selects native operations for lifecycle, capacity, initialization, iteration
and destination append. The ordinary compiler prepares a lexical writer for
an eligible checked self-append while loop. The fallback handles effectful
index expressions. The default metadata still selects `concrete_buffer`.

Run `python3 -B tests/vector_storage/generated.py --sanitize` on dev002
with PHP 8.5. This generated both publications, checked the 24-byte published
ABI, and executed PHP-flavor loops over published integers and application
records with one cursor per loop. An index computed by a function used the
ordinary path and gave the same result. Clang ASan/UBSan passed all cases.
The default published vector header matched the checkout's generated header
byte for byte. The default aggregate runtime source also contains an unrelated
content_sha256 addition from the working tree. These checks cover focused
cases; the production performance matrix and coordinated rebuild remain open.

## Production measurements and coordinated native rebuild

On dev002 the ordinary PHP-flavor frontend emitted 320 distinct data structs,
one two-field (16-byte) element per vector type, two different seeds, and 2,048
checked borrowed appends per function. Seven interleaved runtime samples on
CPU 6 verified every checksum. Each compiler timing is one clean application
translation unit with Clang -O2 and time tracing; the runtime and timing driver
were compiled separately. The standard library control uses equivalent
handwritten C++ and checked reads. All three used the host default standard
library for this comparison.

| 320 models | Current generated | Shared generated | std::vector |
|---|---:|---:|---:|
| ns per append, median | 4.777 | 2.085 | 8.281 |
| ns per append, min–max | 4.641–4.817 | 2.005–2.123 | 8.234–8.661 |
| Generated application C++ bytes | 6,871,876 | 4,853,135 | 82,738 |
| Application compile s | 24.88 | 19.98 | 10.44 |
| Clang frontend / backend s | 19.21 / 5.47 | 17.18 / 2.60 | 4.09 / 6.26 |
| Link s | 0.032 | 0.027 | 0.027 |
| Peak Clang RSS MiB | 1289 | 1303 | 391 |
| Linked .text bytes | 407,787 | 157,796 | 162,798 |
| ELF bytes | 975,720 | 284,088 | 240,424 |

The first integrated candidate had taken 8.89 ns per append at 320 models.
For a single type, ending just before the last growth took 4.39 ns; crossing
it took 8.31 ns. Pre-reserving capacity took 0.84 ns. All variants had about
0.007 minor faults per vector. Disabling glibc trimming had little effect.
Raising glibc's rep-movsb threshold in an isolated diagnostic run changed
the unmodified candidate from 8.31 to 1.31 ns and std::vector from 8.50 to
1.51 ns. The production candidate now copies trivial relocations of up to
32 KiB using constant 64-byte chunks and a safe tail; larger transfers use
the library. No process-wide allocator or libc tuning is needed. Common
application storage support is emitted once in the publication.

In a separate glibc heap measurement, 8,192 records held four independent
vector fields each. Populated fields contained four heap-owning strings of
the same runtime string type across all three variants. Values below are live
heap and mmap bytes above baseline, including allocator rounding.

| Populated records | Current bytes / allocations | Shared bytes / allocations | std::vector bytes / allocations |
|---|---:|---:|---:|
| None | 266,240 / 1 | 790,528 / 1 | 790,528 / 1 |
| One in eight | 2,691,072 / 40,961 | 3,084,288 / 36,865 | 3,084,352 / 45,057 |
| All | 19,664,896 / 327,681 | 19,140,608 / 294,913 | 19,140,672 / 360,449 |

The model field footprint increases from 32 to 96 bytes for four vectors.
For sparse models, fewer allocations can still mean higher resident heap
usage. Here fully populated models saved one allocation per vector.

The retained native ABI test republishes the runtime through PublishRuntime.cmake.
After switching from 8 to 24 bytes, Ninja recompiled the generated runtime
and two model consumers, rebuilt the archive and relinked. The unrelated unit
kept its object. The next unchanged publication rebuilt nothing. Both layouts
returned the correct vector element and adjacent model field across compilation
units. The archive now gets the shared implementation from the generated
runtime source, including standalone publications.

Reproduce with experiments/vector_storage/production.py, model_memory.py,
and tests/vector_storage/abi.py using PHP 8.5. The final validation and default promotion are recorded at the top of this
plan. Production speed figures apply to the specified workload.
