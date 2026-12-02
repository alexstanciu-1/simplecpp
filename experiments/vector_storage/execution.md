# Execution-speed study on dev002

Run `taskset -c 6 python3 -B investigate.py` in this directory. The harness
builds temporary variants with Ubuntu Clang 18.1.3, -O2 and the system C++
library, without LTO. It warms each binary once and shuffles execution order
each round. Every run verifies its checksum. Times are medians, in nanoseconds
per element. Loop bodies in the cursor and counted-fill trials are pure and
nonthrowing, the destination is private and the elements are trivial.

| Variant | Scan | Reserved append + scan | Growing append + scan | Copy + scan | 320 models, grow + scan, 16 records/model | 320 models, grow + scan, 2048 records/model |
|---|---:|---:|---:|---:|---:|---:|
| std::vector | .108 | .312 | 1.659 | 2.023 | 6.924 | 4.216 |
| Shared baseline | .148 | .797 | 2.162 | 2.063 | 8.725 | 8.639 |
| Save old size for a single append | .151 | .831 | 2.155 | 2.063 | 8.610 | 8.634 |
| Counted fill after reserve | .152 | .236 | 2.160 | 2.053 | — | — |
| Loop-local cursor with append_copy on growth | .147 | .571 | 1.909 | 2.059 | 8.616 | 8.417 |
| Ordinary allocation for normal alignment | .106 | .765 | 2.123 | 2.030 | 8.023 | 8.660 |
| Loop-local cursor, reserve before constructing fresh value | .147 | .570 | 1.883 | 2.162 | 7.141 | 4.281 |

The first four workloads use a 4,096-element integer vector and eleven rounds.
The last two execute all 320 distinct model functions in one process, using
two-word records and seven rounds. They time allocation, append, scan and
destruction together. The counted-fill change applies only to reserved append.

Disassembly of the integer scan shows two unaligned SIMD loads and two packed
integer adds per four elements for both original implementations. Switching
the shared allocation path brought its scan timing close to std::vector.
These measurements do not identify a particular alignment, cache or allocator
mechanism behind that difference.

In the original shared append loop Clang spills the source, reloads size,
capacity and the buffer, and increments size in memory. In subtotal0 for the
two-word record it writes two words to the stack then reloads them together
for the destination store. The general growth call needs an addressable
source that remains valid if it aliases the vector. The std::vector fast
path keeps a cursor in a register and writes the two fields directly.
Caching cursor state alone still leaves the temporary. Growing first for a
provably fresh value produces direct register-to-buffer stores and closes
most of the measured gap. The linked .text sections for the 320-model
binaries were 166,887 bytes (std), 115,915 (shared), 121,067 (cursor) and
138,427 (fresh). Section sizes exclude descriptors, unwind data and headers.

A compiler trial would need to prove a fresh non-aliasing source, preserve RHS
effects and handle exceptional exits. Delaying size publication across iterations
also requires that intermediate size cannot be observed. Retain the general
append for aliased values and test owning elements independently.
