# RT7 — Ownership policy and physical representation

Doc Status: planning

Baseline [RT6](rt6_results.md), `0622dbffd`. Review before implementing.
The [production ownership contract](../../ownership_slice.md#physical-ownership)
continues to govern. The [four-arm comparison](../runtime_optimizations/o3_weak_pool.md)
remains the adoption gate for a pooled weak representation.

## Evidence and limits

The independent optimization branch tested the authored pool, physical projection
and managed lifecycle at `24404c64b`, `20557da44` and `551a664b1`. Its
`59ad9d52f` census compares one 64-byte managed payload on dev002. Both
emitters agreed with and without sanitizers. Six scalar allocations requested
372 bytes in both RT2B and the warm indexed arm. RT2B retained 72 bytes
until the last weak release. The indexed arm freed the owner on strong
release. Its cold sample requested a seventh allocation of 1,024 bytes.
That reservation for 256 words survives weak release until pool teardown.

For one surviving observer per expired owner in the first pool allocation,
the model compares 80N with 1,024 + 16N bytes including the handles. At
16 expired owners these tie. This illustration excludes live observed owners,
pool headers, other allocations, alignment, allocator rounding and residency.
It gives no throughput or whole-process memory result. An 8-byte payload
instead retains a 16-byte block with RT2B and the corresponding tie is 128.
At fixed occupancy, extra observers make the wider handle more expensive.

The prototype binds named fixture types and callbacks in a temporary compiler,
uses fresh output slots, and supplies physical address projections from a test
binding. Its successful traces do not qualify general ABI transport, populated
replacement, generic descriptor operations, global teardown or a production
runtime service. Reuse its policy and witnesses. Do not copy fixture name
tests or transport addresses as source integers.

The follow-up at `1f20c2a1b` confirmed the first saving at 17 expired
64-byte payloads with one observer each. At `76330453e` the 513-owner
case retained 41,040 bytes for RT2B and 12,304, 16,416 and 14,364 bytes
for O3.1 through O3.3 including handles. At 1,280 owners the figures
were 102,400, 28,672, 30,776 and 25,656 bytes. Occupancy changes the winner.

In the matched runs at `557494fbf`, warm managed lifecycle cost for
RT2B → O3.1 was 159.71 → 159.19 ns in C++ and 166.99 → 171.83 ns in
LLVM. Cold cost rose from 158.29 to 177.21 ns and 170.71 to 191.40 ns.
Live lock and release rose from 3.61 to 4.04 ns and 3.33 to 3.79 ns.
Separate populated replacement checks at `f652cd055` passed on both
backends with sanitizer coverage, including first allocation failure,
saturation and expired self-assignment. O3.1 remains a candidate for
closed groups. Keep RT2B as the default.

## Production integration points

| Area | Reuse | Remaining work |
|---|---|---|
| Preparation and lowering | [Owner operations](../../../compiler/05_backend/lowering/owners.php) distinguish observe, retain, take and lock. [Exact ownership](../../../compiler/05_backend/lowering/exact_ownership.php) certifies connected private slots. | Supply representation evidence per connected group. Unknown escape, unsupported projections or inconsistent disposal evidence retain the established path for the whole group. |
| Allocation and lifetime | RT6 pending blocks, prepared constructors, ranked member retirement, descriptors and release guards | Represent pending, completed and failed publication. Split a one-shot escaping entry from the [ranked rollback loop](../../../compiler/05_backend/lowering/methods.php#L214). Keep caught recovery possible. |
| Reads and writes | [LLVM owner writes](../../../compiler/05_backend/emit_llvm/owners.php#L48) already sequence acquisition before replacement. | Current source pointer loads precede dispatch and both observation and weak copy select retain_weak. Distinguish potentially failing first observation from copying an existing slot. Use position first for expired copy, move, lock and presence. Test populated and same-slot destinations. |
| Collections and records | [Element lifetime operations](../../../compiler/05_backend/native/sequence.hpp#L44), record composition and SDK descriptors | Weak elements currently share pointer stride and raw moves. Qualify typed relocation, shifts, assignment, field offsets, cleanup and nested descriptors. Preserve nonthrowing relocation. |
| Identity and traversal | [Weak table](../../../runtime/src/hash/weak_identity_table.hpp) supports unlink before reentrant teardown, sweep and cursor holds. | [Identity](../../../compiler/05_backend/native/weak_hash.hpp#L129) uses control addresses today. For indexed owners use a held position within its domain. Preserve empty versus expired and stored versus live semantics. Probe get, has and remove without creating a temporary observation. A nonempty owner with no position cannot have a stored identity key. Retain sweep effects. |
| Runtime and SDK | Trusted authored exports, captured lifetime evidence, target layout and SDK pin validation | Establish a bootstrap-safe domain shared by modules, alive through worker and global cleanup. Keep failure reporting independent of ordinary owner construction. Requalify ABI, optimizer imports, cache invalidation and independently compiled views together. |

## Recommended sequence

1. **RT7A — Exact unique.** Extend the existing closed-group proof to eligible unique locals and their factory temporaries. Use one payload allocation with checked access, moves, replacement and distinct rollback and completed cleanup. Keep escaping, polymorphic, imported and erased boundaries unchanged. Compare against production on both backends. O8's pointer-only C++ control is a reference for trivial transport only.
2. **RT7B — Authored policy binding.** Bind the minimum private physical operations through existing preparation and lowering. Reuse RT6 and the current representation while proving policy calls, nonthrowing release, failure propagation and SDK visibility. Avoid a general pointer API or another handwritten ownership algorithm.
3. **RT7C — Reviewed observation representation.** After comparing O3 arms, qualify the selected layout and domain in isolated closed groups. Test first-observation failure with unchanged destination, retained observers, overflow, reentry, address reuse and recovery. No expiry on a caught constructor exception. Expire before the first ranked cleanup on an escaping failure.
4. **RT7D — Composition and publication.** Qualify records, weak tables, cursors, results, collection descriptors, calls, exceptions, dynamic views and cross-module teardown. Reject stale ABI combinations before reuse. Review production promotion separately.

Keep RT2B as the baseline. Verify normal and sanitizer traces, incremental
and clean parity, allocation counts, optimized IR, assembly, code size and
matched execution on dev002. No public raw pointer, worker permission,
source move rule or default changes are authorized by this audit.
