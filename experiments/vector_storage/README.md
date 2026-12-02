# Standalone vector storage experiment

This directory builds with a C++20 compiler. It has no Simple C++ compiler,
runtime generator, model framework or database dependency.

One compiled implementation owns an aligned buffer, size and capacity, and
retains a pointer to an immutable element descriptor. On 64-bit Linux these
four fields occupy 32 bytes per vector, including empty vectors. Today's
generated vector holds a pointer to a separate private storage record.

The header is an internal interface for trusted lowering. The caller supplies
one canonical static descriptor per element type (including across translation
units). Width and alignment describe complete objects. The width supplied to
slot and append_trivial must equal the descriptor width. append_trivial also
requires trivially copyable elements. Slots are short-lived and must be
reacquired after operations that can replace or grow storage. Indexed writes
evaluate the RHS before acquiring the final slot. A source alias passed to
append_copy is valid through copying, even when growth relocates the buffer.

For the trivial descriptor all four callbacks are null. For other types the
descriptor provides the appropriate operations. Copy construction can throw
and must roll back its partial range. Relocation uses nonthrowing move
construction followed by destruction of the source range. Ordered removal uses
nonthrowing move assignment followed by destruction of the old tail.
Move-only admission and the full Simple C++ vector API are outside this first
experiment. No changes to native publication, diagnostics or lowering are
required to run it.

## Reproduce

From this directory on Linux:

```sh
clang++ -std=c++20 -O1 -g -fsanitize=address,undefined test.cpp vector_storage.cpp -o /tmp/storage-check
/tmp/storage-check
python3 compare.py
clang++ -std=c++20 -O2 throughput.cpp -o /tmp/vector-std
clang++ -std=c++20 -O2 -DUSE_STORAGE throughput.cpp vector_storage.cpp -o /tmp/vector-shared
/tmp/vector-std
/tmp/vector-shared
```

compare.py generates 1, 16 and 64 distinct two-field record types, builds each
application three times and verifies the checksum of all model subtotals. It
reports median application translation time (frontend plus optimization and
codegen), separate link time and stripped executable bytes. Both sides use
the same flags and system linker. The shared runtime object is compiled
separately and can be reused. Application compilation includes the respective
implementation header.

throughput.cpp reports nanoseconds per int64 element for scan, reserved append
plus scan, growing append plus scan, and copy plus scan. Each vector has 4096
elements. The scan is included in each workload so that all values escape to a
verified checksum. These are native comparisons against std::vector, independent
of both the production generated vectors and the reflection benchmark.

## dev002 observations

Ubuntu Clang 18.1.3, x86-64, system C++ library, no LTO. The shared runtime
translation took 331 ms (median of three). Size includes the linked runtime.

| Models | App compile ms, std / shared | Link ms, std / shared | Stripped bytes, std / shared |
| ---: | ---: | ---: | ---: |
| 1 | 212 / 49 | 54 / 57 | 14,648 / 14,704 |
| 16 | 566 / 134 | 55 / 61 | 22,840 / 18,800 |
| 64 | 1,743 / 389 | 57 / 59 | 55,608 / 43,376 |

Median nanoseconds per element over five alternating runs:

| Workload | std::vector | Shared storage |
| --- | ---: | ---: |
| Scan | 0.137 | 0.158 |
| Reserved append + scan | 0.369 | 0.792 |
| Growing append + scan | 1.690 | 2.248 |
| Copy + scan | 2.159 | 2.275 |

Shared storage reduced application compile time and binary size at 16 and 64
models. Reserved append is the largest relative throughput gap in this fixture.

## PHP-flavor compiler trial

Run `python3 -B check_trial.py` from this directory with the default runtime
already built. Add `--bench` on dev002. The driver applies emitter.patch to a
temporary backend copy, runs the normal frontend, and passes the settled entry
to a one-shot trial preparation pass. Lowering uses its per-node decisions.
The ordinary compiler entry point and public runtime are independent of this
experiment.

The trial admits directly declared empty local vectors of int64 or flat data
structs with plain int64 fields. It recognizes fresh values built from literals
and independent integer locals, including the compiler's ordinary prepared
named record construction. Lowering obtains a vacant slot, constructs the value
there, then publishes its size. Direct indexed inputs borrow a checked slot for
one append_copy call. For a computed RHS in the supported subset, ordinary
lowering evaluates the owned value first. The driver rejects syntax outside its
test subset. Every successful append publishes its size individually.

append_trial.phs checks reordered fields, a same-vector borrow across growth
and with spare capacity, and an effectful computed input. Native reference and
trial both print KAK and return 23. With an out-of-bounds key both print K,
report sequence_index_out_of_range and exit 1.

On dev002 the emitted append_loop.phs loop built 2,048 two-field records,
read the last id and destroyed the vector. The driver performed 5,000 entry
calls per sample, pinned to CPU 6, with a warmup and eleven shuffled rounds.
Clang -O2, libc++, separate translation units. Median ns per append including
growth and teardown were 3.156 for the ordinary generated vector, 8.506 for
shared append_copy, 8.254 for shared inline append_trivial and 4.396 for
direct construction. This measures a single compiled model. The earlier
320-model cursor timing in execution.md used a different native loop.
