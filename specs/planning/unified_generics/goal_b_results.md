# Goal B — safe intrinsic buffer storage

Doc Status: planning

[Contract](../../buffer_storage.md) · [Audit](goal_b_audit.md) · [Roadmap](runtime_roadmap.md) · [Reproduction](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/README.md#goal-b)

Goal A at `1621e2b06` is the reference. Measurements use dev002, matching runtime publication, PHP 8.5, Clang 18 and libc++. No string or vector ABI migration was made.

## B1 — identity and lifetime

The canonical child owns the lazy application identity. A buffer uses the existing 24-byte native sequence owner, aligned to eight bytes, with a pointer to immutable element layout, data pointer and two 32-bit counts. Inline capacity is zero. The current LLVM local scratch allocation reserves 32 bytes for this 24-byte value. Nested elements use the real 24-byte stride.

The [two-unit test](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/buffer_lifetime.cpp) constructs a 16-byte header with an externally supplied layout and releases it in another unit given that same layout. This saves eight bytes but needs evidence at final release. The existing nested destruction callback takes only a byte address and count. The ordinary owner destructor and LLVM drop entry also take no extra child argument. Retaining the pointer lets one sequence provider destroy arbitrary children recursively. The smaller header would need a different way to recover the evidence, such as a changed callback ABI or a type-specific thunk. We did not time a second production layout.

The existing nonthrowing move followed by destruction of moved-from elements implements consuming relocation. No second destructive relocate callback runs. The test checks four moves on growth, alignment of a 64-byte-aligned managed element, independent nested ownership, copy failure at all four prefix positions, failed aliased append, self-assignment, failed allocation, moves and zero outstanding elements. A reserved 4,096-word fill made one allocation. That count measures the native storage implementation.

## B2 and B3 — compilation and composition

The type registry knows the unary constructor. Ordinary member preparation binds eight operations, checks reference permissions and uses Element constraints. The dense storage base shares physical operations with existing sequences without exposing vector subscript, append syntax or traversal. No buffer specialization list, imported generic body or new public constraint is required. Guarded scalar LLVM reads, writes and construction access slots directly. Count publication follows construction. Native helpers remain for allocation, destruction, managed transfer and exceptional paths.

The [authored program](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/buffer/main.phs) and [second unit](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/buffer/ops.phs) exercise bounds, caught failures, RHS mutation, self-copy, replacement, independent snapshots, managed records, non-default construction, owner identity and generator capture via a class field. Clearing a parent after reading its child caught an early aliasing bug. Nested reads now own the copy. A second regression involved asking for an unsettled qualifier type on unrelated calls. Dispatch now checks for an actual bound receiver method first.

- 32 sanitizer program runs passed across C++ and LLVM, O0/O2/O3/Os and shared, visible, inline and forced routes. Six rejection cases passed per backend. The test harness instruments emitted LLVM functions for ASan and compiles C++ with ASan and UBSan. Prebuilt archives do not acquire instrumentation by linking.
- 64 incremental comparisons passed across PHP, C++, JS and Python declarations, including changing the child, changing nesting, removing the declaration, recovering and repeating unchanged input. Fresh and resident artifacts agreed.
- The defining unit has **nine shared implementations** for seven functions and two methods on each backend, versus **24** with specialization forced. Four element descriptor identities in the caller cover int, int8, string and sequence. One push and one read body handle all three integer nesting depths. Outer buffers share the sequence descriptor while retaining child layout at runtime.
- Separate probes confirmed `Buffer` remains usable, unsigned 16-bit values retain 65000, ordinary and generic enum insertion agree, and a generic factory declaring a local buffer and returning it runs through a concrete fallback on both backends.

## B4 — dev002 measurements

[Storage medians](goal_b_buffer.csv) use five interleaved builds and 21 timed samples per arm at O2 without LTO. Each sample repeats reserve, construct 4,096 consecutive integers, checked scan, sum and destruction 1,024 times. The independent driver validates the sum. Times are per element for the entire cycle. The old vector supports implicit growth, so use the handwritten sequence as the closer storage comparison.

| Arm | ns/element | PHP wall ms | Native compile + link ms | Optimized IR bytes | Stripped bytes |
|---|---:|---:|---:|---:|---:|
| Goal A vector C++ | 2.898 | 111.95 | 94.70 | 6,099 | 636,888 |
| Goal B buffer C++ | 0.698 | 118.90 | 236.80 | 11,686 | 637,224 |
| Goal A vector LLVM | 3.333 | 117.34 | 116.08 | 3,883 | 649,936 |
| Goal B buffer LLVM | 0.925 | 118.14 | 79.31 | 5,698 | 649,920 |
| Handwritten sequence C++ | 0.694 | — | 230.98 | 11,980 | 637,224 |

C++ is within 1% of the matched native control. LLVM took about 33% longer than native despite having no per-element helper call on the successful scalar path. Both loops retain checks. Initialization, reserve and destruction remain outside them. The new C++ unit costs substantially more to compile than the small vector wrapper. Its emitted source grew from 957 to 8,479 bytes and it includes native sequence and exception support. The handwritten control has similar compile cost. This is a reason to investigate header and failure-path exposure before widening use.

[Existing collection controls](goal_b_controls.csv) compare oldvisible to visible. Median total build time changed from 417.1 to 420.0 ms in C++ and 261.1 to 262.6 ms in LLVM. PHP peak increased by 79,376 and 89,632 bytes respectively. Text and stripped sizes stayed identical. All nine runtime medians on both backends stayed within 1.3%. These are single-host observations.

The 48-suite replay retained 4,278 shared applications out of 4,518, zero unexpected concrete routes or lowering gaps, 32 rejected, 76 unavailable and 132 outside the arity boundary. All 4,472 current-route executions passed including 472 intended failures. The 57 physical groups retained 76 shared bodies for 536 applications versus 646 forced bodies. All 570 physical runs passed including the reference.

Default CTest finished with 978 of 982 passing across the runs. Reruns corrected missing toolchain headers and the three tests requiring an unmodified include environment. Four existing failures remain as in Goal A — 413 style findings, default G1 generator baseline drift, frozen strings artifact drift and a missing scalar baseline key. Frozen baselines were left intact.

Against Goal A the handwritten compiler added 257 lines, changed 50 and removed 12, pairing replacements inside each diff block. The registry template adds one constructor entry. Tests and their runners added 424 lines and changed three. No generated buffer specialization was added.

## Review before C

Direct buffer generator parameters and async capture are outside the currently supported suspension paths. The verified generator retains a class containing a buffer through resume and abandonment. Heap alignment qualification does not expand shared generic scratch limits. A generic factory can still specialize. Managed snapshots can perform extra copies. The 16-byte owner remains an ABI design question. The intrinsic has no sparse holes, pinned views or inline bytes. String length range, trailing zero, short inline storage, borrowing and pins need an explicit design before switching any string implementation.
