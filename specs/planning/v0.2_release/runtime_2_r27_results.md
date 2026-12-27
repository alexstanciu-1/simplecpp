# R2-7 · Authored vector methods

Doc Status: planning

Baseline [R2-6](runtime_2_r26_results.md) at `afbdafb89`. [Audit](runtime_2_r27_audit.md) · [Authored vector](../../../runtime_2/collections/vector.phs) · [Permanent tests](../../../runtime_2/vector_checks.py) · [Benchmark](../../../runtime_2/measure_vector.py)

## Implementation and checkpoints

1. Fixed integer and boolean inputs consume the existing word and flag instructions. A shared record probe passed for byte and string payloads, including negative and 2³² indexes. The first checkpoint found one shared definition per method.
2. Erase retires the selected slot once and relocates its successors. Compact reuses growth allocation and can restore inline storage. Repeated construction acquires into spare slots, rolls back the private prefix on failure and publishes once. The second checkpoint covered static and projected operations, including managed heap-to-inline restoration and repeated copies from an alias in a disposable trusted probe.
3. The internal configuration accepts `"runtime_sources":["collections"]`. The host attaches the installed source as an ordinary dependency. Runtime authority follows the source object. The renderer consumes a trusted catalog failure through the existing tagged return protocol. Application throws and private repeated construction remain unavailable. A renamed copy of the exact source fails permission checks.
4. All eleven methods use the previous Simple C++ algorithms unchanged. Only the open export modifier was removed. Standard vector binding, open generic archives and full writable traversal remain separate. A basic indexed append, read and read-only foreach smoke test passed.

## Integrated verification

The isolated dev002 installation was staged without unrelated working tree edits. The suite ran in 99.9 seconds with Clang 18 and PHP 8.5. It recorded 181 build attempts, 155 executions, 22 expected rejections, 99 distinct sanitizer fixture executables and 223 inspected object/archive paths. No C++ units were produced. The normal executables required libc only. The suite checks failed allocation during compaction and repeated string acquisition, tagged failure diagnostics through finally, ownership under self-append, copy independence, warm reuse, installed source edits, rejection, recovery, clean IR equivalence and last-use removal.

The combined int, byte, bool, float and string fixture contained 11 owned shared method definitions, 8 available_externally copies, 3 physical descriptor constants and 0 concrete method implementations. The executable contained 11 shared method symbols. The three data providers cover one-byte trivial, eight-byte trivial and managed string storage. The test does not claim that every type has exercised every operation.

## Measurements

CPU 11 on dev002, -O1, no LTO. Reserve once, append N elements, read each by value, accumulate the integer or text length, then destroy storage. N was 1,000,000 for integers and 150,000 for strings. Times include process startup. One warm-up and eleven alternating measurements per pair. Allocation counts came from separate runs relinking the same objects with a malloc counter. Cold and warm builds are single observations in milliseconds. Peak cold RSS is in KiB. IR bytes include every emitted unit, including text support when used.

| Case | ns/element | malloc calls | Cold / warm ms | RSS | IR bytes | Binary bytes |
|---|---:|---:|---:|---:|---:|---:|
| Integer buffer | 3.93 | 1 | 377 / 245 | 86784 | 14414 | 16264 |
| Integer vector | 4.43 | 1 | 402 / 241 | 87040 | 38325 | 16848 |
| 22-byte buffer | 25.66 | 1 | 457 / 243 | 88320 | 69961 | 22448 |
| 22-byte vector | 36.05 | 1 | 489 / 243 | 88320 | 93689 | 27152 |
| 23-byte buffer | 54.19 | 300002 | 446 / 241 | 88320 | 69964 | 22448 |
| 23-byte vector | 82.02 | 450002 | 488 / 241 | 88320 | 93692 | 27152 |

The optimized measure function retained the shared reserve call outside the loop. Append and at were inlined with no indirect calls in that function. The unoptimized vector caller snapshots the by-value string argument before append. The method then copies it into the slot. The heap case performed exactly one additional allocation per element. A follow-up should investigate safe fresh-slot transfer and proven borrowing while preserving aliasing and failure order. Inline strings also cost more despite identical allocation counts. This comparison measures the language layer over direct buffer access, not parity with native containers.

## Review boundary

Keep the runtime source package opt-in. The next integration decision is standard vector binding and the ordinary collection surface, including writable references, traversal, nested storage and unsupported physical elements. Treat performance as separate debt. The existing repository style check still reports 18 findings. PHP syntax and whitespace checks passed.
