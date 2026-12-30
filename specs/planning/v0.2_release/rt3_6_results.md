# RT3.6 — Builders and repeat

Doc Status: planning

Baseline `73e18266c`. [Contracts](../../authored_libraries.md#authored-builder-storage-and-calls)
first in `4161626e4`. Implementation through `286a46154`. See also
[repetition](../../string_slice.md#repetition) and [RT3.5](rt3_5_results.md).

## Stages and checkpoints

1. One [authored repeat](../../../runtime_next/src/fields/repeat.phs) serves
   PHP, C++ and JS. Removed the literal output shortcut, including the native
   LLVM instruction. Negative counts fail even on empty input. Check the
   quotient bound before construction. Checkpoint 1 passed 80 range scenarios
   across the four publisher and consumer pairings, including exact failures,
   embedded NUL, output and symbol checks.
2. The trusted runtime-fields module supplies [two private records](../../../runtime_next/src/fields/builders.phs).
   Their public types keep ordinary managed value semantics. Both records
   store wide heap-only buffer headers inline. Text occupies 24 bytes and
   parts occupies 32 including its signed length. Both were eight bytes.
   Rebuild providers and clients together. The native reference retains its
   pointer implementation with padding. Do not mix provider storage.
   Checkpoint 2 passed all 20 bindings in each pairing with sanitizers and
   injected failure on the second nested acquisition.
3. Generate builder aliases from the existing operation inventory. Validate
   authorized record identity, layout and parameter modes before binding.
   Stringable uses the installed snapshot export. Take constructs the result
   before clearing. Parts publishes length after insertion. Removed native
   builder algorithms from SDK generation. Kept composed storage operations.
4. Rebuilt and tested both SDKs on dev002. The two suites, profile checks,
   archive inspection and measurements below cover the integrated compiler.

## Publication and verification

| Core SDK inventory | RT3.5 | RT3.6 |
|---|---:|---:|
| Authored runtime-fields exports | 165 | 186 |
| Role associations | 141 | 164 |
| Arity bindings | 197 | 220 |
| Distinct role targets | 160 | 181 |
| Fixed provider entries | 40 | 20 |
| LLVM provider.a bytes | 2,242,064 | 2,219,692 |
| LLVM runtime-fields archive bytes combined | 548,582 | 570,056 |

Both providers defined each of the 186 symbols exactly once. Three repeat
aliases account for one new target. Neither provider archive retained the
native repeat or builder append bodies. Builder actions are separate from
fixed lifecycle operations. The C++ provider and its field archives measured
2,225,464 and 415,844 bytes respectively.

- Core default suite passed 990/990 in 106.51 s. Wide passed 1,052/1,054 in
  129.38 s. Both remaining tests passed together in 7.58 s after restoring
  /usr/sbin to PATH for mariadbd. No source edits between runs. Wide enabled
  numeric, datetime, JSON, regex, filesystem, IO, process, curl and mysqli.
- [Builder clients](../../../compiler/tests/compiler_capabilities/standard_collections/builders.py)
  covered reserve errors, independent copies, fields, nested rollback, recovery,
  six rejected uses, no-op rebuilds and edited versus fresh execution.
  ASan, UBSan and leak checks used instrumented SDKs. Expected host exceptions
  used the existing libc++abi workaround. Installed LLVM clients emitted no C++.
- All four pairs passed the scalar, field, range, formatting, query, stream,
  library client and partial profile groups. Both publishers passed 60
  re-pinned package checks each. Extended independent LLVM verification
  traced 174 builds including one library and ran 173 programs. Generator
  parity passed 17 accepted and 37 rejected cases after refreshing input
  fingerprints. Compiler writing checks passed on 550 files.

## Cost and remaining work

[Benchmark](../../../compiler/tests/compiler_capabilities/standard_collections/builder_cost.py)
on dev002, Clang/libc++ at -O1 on CPU 18. Each program constructs 64 bytes
from four copies of a 16-byte part, 200,000 times. Builders reserve first.
The checksum is 12,800,000. Median ns per operation includes process startup,
one warm run excluded and seven rotating samples. First table uses the saved
RT3.5 LLVM SDK (pin starting 7bb2c728) and its matching compiler against
the new LLVM SDK. Columns identify the consumer.

| Workload | RT3.5 C++ | RT3.6 C++ | RT3.5 LLVM | RT3.6 LLVM |
|---|---:|---:|---:|---:|
| Text append and snapshot | 86.58 | 580.73 | 86.01 | 562.87 |
| Parts append and snapshot | 138.40 | 253.42 | 142.18 | 253.86 |
| Repeat | 69.72 | 101.55 | 68.95 | 92.40 |

The combined executable grew from 737,216 to 875,168 bytes for C++ and
881,256 to 882,072 for LLVM. A separate run covered both providers.

| Workload | Native C++ | Native LLVM | C++ → C++ | C++ → LLVM | LLVM → C++ | LLVM → LLVM |
|---|---:|---:|---:|---:|---:|---:|
| Text | 78.58 | 82.15 | 843.70 | 894.31 | 562.12 | 554.06 |
| Parts | 116.76 | 125.19 | 222.37 | 218.69 | 247.50 | 246.82 |
| Repeat | 72.74 | 72.00 | 89.11 | 79.51 | 97.66 | 89.01 |

Separately relinked C++ consumers with scalar and aligned operator new
counters. Subtracting one common 48-byte allocation per process gave these
linker-visible calls and requested bytes per iteration. Both new providers
agreed. Linker wrapping can miss calls inside shared libc++.

| Workload | RT3.5 | RT3.6 |
|---|---:|---:|
| Text | 2 / 89 | 3 / 202 |
| Parts | 3 / 193 | 3 / 234 |
| Repeat | 1 / 65 | 2 / 138 |

The independent local legacy text trace reproduced 24 + 65 bytes with
linker wrapping. Interposing global operator new also observed 72 bytes
inside libc++ reserve, bringing that local total to three calls and 161
bytes. The trace used staged RT3.3 files matching the RT3.5 builder and
bridge. An independent dev002 rerun confirmed the same 72-byte legacy
reserve request. Both legacy and current text workloads therefore make
three observed scalar allocations, totaling 161 and 202 bytes respectively.
The timings were measured separately without counters.

### Independent dev002 builder experiment

The optimization worktree tested the integrated RT3.6 source in isolation.
Median ns per 64-byte workload, with provider first and consumer second.
Compare arms within this run. Production remains unchanged.

| Arm | C++ → C++ | C++ → LLVM | LLVM → C++ | LLVM → LLVM | Observed requests in bytes |
|---|---:|---:|---:|---:|---|
| Ordinary | 812 | 835 | 563 | 530 | 64 + 46 + 92 |
| Checked bulk append | 662 | 673 | 365 | 346 | 64 + 46 + 92 |
| Fresh snapshot diagnostic | 246 | 254 | 311 | 301 | 64 + 65 |
| Both, diagnostic | 94 | 86 | 108 | 98 | 64 + 65 |

The append arm passes the private buffer by writable reference to a
synchronous authored helper. Existing WritableBytes admission accepts the
named parameter. With only length observed, time fell from 221–286 to
68–83 ns with one 64-byte request throughout. All four installed pairs
passed. Both providers passed injected short, negative-after-write,
overreported and growth allocation failure cases. Review append separately.
Fresh snapshot delivery still needs a reviewed contract for projecting
initialized buffer bytes into a fresh string. The diagnostic demonstrates
the opportunity without granting new source access.

The text builder copies each byte through construct_next and reads it back
through read_initialized and __scpp_push. Parts snapshots copy each part
before concatenating. Repeat appends into a growing string. Investigate
checked bulk transfers between strings and buffers, exact output reservation
and borrowed part reads. Require independent failure, alias and lifetime
proofs before changing these paths. These observations cover one workload.

The compiler still knows two trusted record names and physical shapes.
The installed C++ header supplies storage and special members. Native code
still provides allocation, string and buffer primitives, byte comparison,
decimal conversion, size bounds and exception construction. Boxed number
formatting, parse_str with its form decoder and recursive mixed queries stay
with RT5. The native reference keeps generated algorithms for comparison.
The change does not add a new public intrinsic.

Three workers separated repeat, builder implementation and testing. Integration
owned the ABI, provider binding and verification. No serial throughput control.
Paired lines per zero-context diff hunk through the implementation commit
count as changes. Planning notes are excluded.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler | 104 | 48 | 86 |
| Runtime and generator | 271 | 24 | 7 |
| Tests and fixtures | 441 | 132 | 1 |
| Contracts | 30 | 0 | 0 |
