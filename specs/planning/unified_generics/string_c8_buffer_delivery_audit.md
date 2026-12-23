# C8 — Buffer delivery before C8D

Doc Status: planning

Audit at f1c073315. [Measurements](string_c8e_results.md) · [Buffer contract](../../buffer_storage.md) · [Movable](../../metaprogramming_contract.md#L282). Discussion only.

## Evidence

In [fill](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/append_bench.phs) the owner grows, constructs n bytes, then assigns through a writable reference. The benchmark counts two allocations above 23 live bytes. The second allocation constructs an independent snapshot. Only the snapshot transfers to the receiver. The reserve, loop and allocator are independent of this decision.

A focused local O2 probe emitted C++ and LLVM with compact buffers and unified generics. The local support archive lacked inline helper symbols, so the probe compiled the current inline_buffer.cpp alongside it. Each producer reserves 4096 slots and appends one byte. A caller binds the result to a fresh local and reads capacity. The assignment case first binds a plain returned owner and then moves through an output reference.

| Delivery | C++ capacity | LLVM capacity |
|---|---:|---:|
| return $b | 4096 | 4096 |
| return move($b) | 4096 | 23 |
| $out = move($b) | 23 | 23 |

A single live byte fits inline in the copy. The mismatch can affect a subsequent checked construct_next. Capacity following a copy is unspecified. The contract does not explicitly settle destination capacity on move. Recommend preserving reserved capacity for explicit buffer transfers. Avoid strengthening ordinary copy guarantees.

## Where the decision is lost

- [Preparation](../../../compiler/04_analyze/prepare/prepare.php#L2282) checks availability, ownership, borrowing and repetition and records consumption. [moved_source](../../../compiler/05_backend/lowering/expressions.php#L18) already exposes the prepared operand. Resolving a reference alone loses the distinction between move and ordinary read.
- [Assignment](../../../compiler/05_backend/lowering/function.php#L805) requests a [snapshot](../../../compiler/05_backend/lowering/sequences.php#L851) before a move assignment. Local initialization already adopts fresh direct returns in owned_sequence_value. Explicit local moves, explicit by-value arguments and assignment from a fresh call all emitted copies in the focused probe. [Calls](../../../compiler/05_backend/lowering/calls.php#L906) need an owned slot at argument evaluation time. Passing the source address directly can expose it to later arguments.
- [Returns](../../../compiler/05_backend/lowering/returns.php#L166) recognize a top-level named local as transferable. An explicit move has a different AST shape. C++ returns the same named local in both probes. LLVM chooses replace for the plain return and assign for the explicit one. Preserve cleanup ordering on nested exits and distinguish borrowed storage from owned value parameters.
- [Field delivery](../../../compiler/05_backend/lowering/owners.php#L185) already has a separate private-use proof. Keep field receiver selection and lifetime protection. Review [record construction](../../../compiler/05_backend/lowering/records.php#L242), conditional arms, suspended calls and descriptor-backed arguments before sharing any direct-source path. These are inspection findings, not measured failures.
- Existing [compact replacement](../../../compiler/05_backend/native/compact_buffer.hpp#L150) and [inline take and replace](../../../compiler/05_backend/native/inline_buffer.hpp#L86) already transfer heap ownership, relocate inline values, empty the source and guard self-replacement. A source may be unavailable to user code while its physical slot remains cleanup-safe. No new allocator, buffer intrinsic or ABI is indicated.

## Proposed work

1. Settle explicit move capacity and add executable regression tests. Cover a short promoted prefix, a full heap prefix, inline, empty and prepopulated destinations.
2. Share one lowering decision across ordinary sequence consumers. Distinguish borrowed snapshot, explicit consumed owner and fresh owned result. Separately select construction or replacement. Retain the original RHS acquisition and commit order.
3. Apply to assignment, initialization, by-value arguments and returns. Stage into an independently guarded empty owner when required. Reuse an already owned call result once. Avoid a general change to sequence_snapshot, which also serves indexed reads and independent copies.
4. Check field and generic delivery, exceptional and nested exits, later-argument failure, managed destruction and ordinary copy independence. Verify both widths with and without inline storage, sanitizer and incremental matrices and C8E counters on dev002. Target one allocation for fill beyond 23 bytes, zero additional allocations for an explicit heap move, and unchanged snapshots where ownership is retained. Version the benchmark expectations for the reference and candidate independently.
