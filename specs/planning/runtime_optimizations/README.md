# Runtime optimization track

Doc Status: planning

Use the [side-chat handoff](handoff.md) to start. The main track owns the
[RT roadmap](../unified_generics/runtime_roadmap.md#component-consolidation),
contracts, ABI, defaults and integration. This track owns measurements, experiments,
regression tests and proposed implementation commits. The initial code baseline
is `6812a4c23`. The two tracks share a planning-only checkpoint after this baseline.
Record the actual baseline SHA for each comparison. Keep one active investigation
at a time unless experiments are independent.

| ID | Status | Investigation and exit evidence |
|---|---|---|
| O1 | First audit | Reproduce LLVM string-key insertion on the [RT2 sparse fixture](../v0.2_release/rt2_results.md). Separate guard, direct replacement, borrowing and code layout. Check integer controls and production ordered hash independently. |
| O2 | Open | Inspect residual ownership allocation and drop calls against [RT2B](../v0.2_release/rt2b_results.md). Compare opaque and visible helpers, final and non-final release, binary size and compile cost. Inlining is optional. |
| O3 | Review first | Measure expired weak retention and compare the candidate layouts below. Coordinate with RT6 and RT7. |
| O4 | Open | Compare authored string with Clang-built std::string. Include inline/heap thresholds, embedded NUL, growth, copying, concatenation and scans. Match semantics and report allocations. Coordinate with RT3. |
| O5 | Open | Measure descriptor forwarding, physical width and optimizer visibility through nested generic calls. Count bodies, adapters and IR growth separately. |
| O6 | Open | Profile compile wall time, peak memory, emitted bytes and optimization work. Separate frontend, native, SDK and incremental costs. |
| O7 | Review first | Compare allocation sizes, rounding, reuse, fragmentation and peak resident memory. Coordinate any allocator or ABI decision with RT6. |
| O8 | Review first | Evaluate pointer-only unique storage with observable payload addresses, moves, exceptional cleanup, final release and erased boundaries. Coordinate with RT7. |

## O3 weak retention

The [current contract](../../ownership_slice.md#physical-ownership) uses one
control pointer per ordinary weak slot. In RT2B an expired weak observer kept
136 requested bytes for a 128-byte inline payload. Final strong release already
destroys owned resources. Measure the retained allocation separately.

The proposed LP64 weak handle has two pointers, one to the owner or payload
and one to stable observation state. It costs 16 bytes per handle, up by eight.
A 32-bit count shared by all weak handles costs four logical bytes **per observed
object** before padding or allocator overhead. With N handles to one object,
8N + 4 is only the proposed incremental bookkeeping before other changes.
The proposed design removes the inline weak count entirely. Prefer allocating
observation state only on first observation. Measure where the owner finds it,
including the cost to owners with no observers. Deduct the removed count only
when calculating net cost, then account for the owner-to-state link, expiry flag,
alignment and allocator rounding. For an exact 24-byte payload aligned to eight,
a four-byte strong count followed by four bytes of padding still requests 32
bytes in total. At four-byte alignment the same payload could request 28 bytes
if no other fields are needed. Check both cases and report actual usable bytes.
A count alone cannot describe
both expiry and the number of surviving observers unless its encoding explicitly
supports both. Check overflow limits and compare an independent liveness field.

Require a proof that every final strong release can invalidate the observation
state before teardown, including destruction by an alias that never created a
weak handle. Check expiry before any use of freed memory. Preserve empty versus
expired identity, locking during construction, rollback, nested destruction,
address reuse, final weak disposal and existing confinement. Include collections
and separately compiled clients. A changed weak slot also affects enclosing
record layouts, descriptors and SDK compatibility.

Compare the current co-allocation, the proposed two pointers, one pointer to
shared state holding a nullable owner address, and separate payload storage.
Use zero, one and many observers, varying inline sizes, weak-key maps and
long-lived caches. Measure live and expired bytes, lock cost, allocations,
peak resident memory and churn. Discuss before implementation. Preserve RT2B
until the representation and ABI are explicitly agreed.

## Coordination and evidence

- Work in the optimization worktree only. Keep experiments isolated from shared
  compiler and runtime files until the scope is agreed. Use distinct build trees,
  SDK publications and disposable directories under /home/alex-ai/tmp/ on dev002.
- Coordinate benchmark windows with the main track. Check machine load before
  measurements. Never run authoritative timings alongside either track's builds,
  suites or benchmarks. Keep the WSL checkout as the source of truth.
- Record baseline and candidate commits, compiler and flags, hardware, allocator,
  inputs, seeds, warmup, sample distribution, checksums and reproduction commands.
  Run sustained work only on dev002. Use both C++ and LLVM. Run sanitizers and
  allocation instrumentation separately from timing. Check optimized IR and assembly.
- Preserve source permissions, evaluation order, lifetime, checked failures,
  insertion order, backend equivalence and ordinary LLVM application independence.
  Validate clean versus incremental builds where emitted code or SDKs change.
  Prefer small permanent correctness tests. Keep generated builds out of Git.
- Post results and commit IDs to the coordinator for review. Keep neutral and
  negative findings. Synchronize only from agreed checkpoints. The coordinator
  reviews the diff and integrates approved commits before release integration.
