# RT3.7 — Checked bulk append and fresh string construction

Doc Status: planning

Baseline `ba9ea2f3c`, [contract](../../native_abi.md#synchronous-byte-projections)
first in `37019df82`, integration through `a8c3209c5`. See the
[RT3.6 experiment](rt3_6_results.md#independent-dev002-builder-experiment).

## Preparation and lowering

Trusted runtime calls take an owner, start and count together. The
compiler binds the concrete storage policy at the call site. After
evaluating coordinates, it projects the current owner into a byte view,
checks the existing view slice and consumes it immediately. No new
application capability, escaping view, native copy provider or ABI.

- Append uses a named writable buffer and checks available space. Growth
  stays in the [authored builder](../../../runtime_next/src/fields/builders.phs).
  Even a self-copy reads below the old live boundary and writes at or
  above it. The exact copy cannot unwind. Publish once after copying.
- Snapshot borrows the initialized bytes of a private buffer through the
  existing scoped readonly inline record field rule. This avoids copying
  its owner or generalizing arbitrary field arguments. Construct through
  ordinary SDK string storage. Take clears only after snapshot succeeds.

## Checkpoints

1. Both SDKs with append alone passed all four provider and consumer
   combinations. The [grouped fixture](../../../compiler/tests/compiler_capabilities/standard_collections/byte_transfer.py)
   checks self-copy, 32/64-bit counters, inline promotion during a later
   operand, different policies, full storage, empty ranges and invalid
   bounds. Append alone preserved the original snapshot allocations.
2. Both SDKs with fresh construction passed all four combinations with
   ASan, UBSan and leak checks. Cases include high bytes, embedded NUL,
   the 22/23-byte boundary, discarded results, independent ownership,
   failed acquisition and retry. The tests exposed a C++ result declared
   inside an operand scope. The existing string-result slot now outlives
   that scope. A separate injected failure in the installed take operation
   preserves the 613-byte builder and permits a successful retry.

## Integrated evidence on dev002

Core passed 990/990 in 107.87 seconds. Wide passed 1,054/1,054 in
135.96 seconds with numeric, datetime, JSON, regex, filesystem, IO,
process, curl and mysqli. The extended independent LLVM check traced
174 builds and executed 173 programs. Both publications passed 60
re-pinned checks each. Installed builders, ranges and numeric formatting
passed including no-op builds, edits and recovery in the builder and
formatting groups. The existing libc++abi mismatch workaround applied
only to expected host exception runs. Compiler style passed on 551 files.

The [execution benchmark](../../../compiler/tests/compiler_capabilities/standard_collections/builder_cost.py)
used Clang 18 and libc++, ordinary -O2 SDKs, -O1 clients and CPU 18.
Each process reserved space, appended four 16-byte strings and took a
snapshot per iteration. Measured wall time includes launch. Each run
checked the accumulated length of 12,800,000 across 200,000 iterations.
After the suites finished, the three arms and four pairings ran in
shuffled order (seed 37), one warm round and nine measured rounds.
Median nanoseconds per iteration, with provider first.

| Pair | RT3.6 | Append only | Both | Executable size change, bytes |
|---|---:|---:|---:|---:|
| C++ → C++ | 866.83 | 691.17 | 122.82 | +296 |
| C++ → LLVM | 847.36 | 657.08 | 110.52 | +4,392 |
| LLVM → C++ | 587.41 | 359.16 | 119.29 | +80 |
| LLVM → LLVM | 572.93 | 356.19 | 113.87 | +80 |

These are execution measurements for a single workload. No compilation
speed claim is made. The isolated RT3.6 combined diagnostic measured
86–108 ns in a separate run. A matched result-forwarding experiment
would be needed to attribute the difference.

Each SDK still supplies 186 distinct runtime-fields exports, each defined
once, with 164 role associations and 20 fixed provider entries. The
optimized LLVM uses llvm.memcpy and scpp_string_bytes. Both provider
objects reference memcpy and neither retains a per-byte string push.
Builder object sizes went from 24,304 to 25,376 bytes for C++ and
14,056 to 14,416 for LLVM. The exported snapshot path can still stage
and move results. The earlier diagnostic bypassed those ordinary calls.

Separate C++ consumer relinks with an interposed scalar operator new
observed one startup request of 48 bytes and exactly 200,000 repetitions
of 64 + 46 + 92 for both old and append-only SDKs. The integrated path
requested 64 + 65 on both providers. This measures requested bytes,
excluding allocator overhead. No counters were present during timing.

## Boundaries

Keep general mixed-layout managed buffer transfer, zero-copy adoption,
parts-builder borrowing and numeric formatting changes separate. Review
ordinary result forwarding costs before adding specialized lowering.
Three workers independently developed the emitters and coverage against
the same contract. Integration handled preparation, lowering, scope,
builder changes and remote verification. No serial development control.

Paired lines per zero-context diff hunk through the implementation commit,
excluding planning notes.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler | 135 | 20 | 6 |
| Runtime | 8 | 2 | 7 |
| Tests | 239 | 1 | 0 |
| Contracts | 26 | 0 | 0 |
