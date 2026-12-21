# B2 — external element layout and compiler-managed buffer lifetime

Doc Status: planning

[Audit](goal_b2_audit.md) · [Roadmap](runtime_roadmap.md) · [Reproduction](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/README.md#goal-b2) · [Measurements](goal_b2_buffer.csv)

## B2.1 — representation and evidence

Goal B (`f5eda0a65`) remains the default. Set `SCPP_COMPACT_BUFFER=1` for the whole experimental build. Both cache paths include the policy. Only byte, int and string slots are qualified. Other compact element shapes, including nested buffers, fail during preparation. Production nesting, published strings, vectors and the runtime ABI remain unchanged.

On dev002 the opaque header is a data pointer at offset 0, initialized count at 8 and capacity at 12. Both counts are unsigned 32-bit. Alignment is 8. This takes 16 bytes instead of 24, saving 8 bytes per owner, independent of capacity. LLVM local storage falls from 32 to 16 bytes before optimization. Payload stride is unchanged. No allocation prefix, external registry or per-owner descriptor. Each native layout is six machine words shared by operations. Empty construction allocates nothing. A single reserve and 4,096 integer appends allocate once.

Generic preparation propagates physical layout independently of logical value and slot transfer evidence. In emitted LLVM, grow and reset_prefix receive layout alone ahead of ordinary parameters. The forwarded first-element read passes layout, value and stride evidence through to the callee. Count needs only the header. Concrete calls use static evidence. Physical helpers that need layout take it first.

## B2.2–B2.3 — operations and ownership

The eight methods reuse the existing signatures, checked sequencing and prepared slot decisions. [Native operations](../../../compiler/05_backend/native/compact_buffer.hpp) use the existing range providers. Growth allocates before relocation and destroys moved-from elements. Copy publishes only after acquisition succeeds. Append commits the count after successful construction. C++ binds scope cleanup through a typed owner with no extra data. LLVM passes static layout explicitly at release, including record field cleanup. No escaping owner borrows a descriptor from a caller.

The [grouped program](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/compact/main.phs) covers cross-unit returns, read-only and writable arguments, value copies, generic record methods, fields, constructor failure, exception unwinding, suspended owner release, aliasing and RHS invalidation. The [native control](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/compact_lifetime.cpp) injects acquisition failure at each of four positions, failed aliased append and failed growth. It checks alignment 64, move counts, prior state and zero final live objects. This synthetic provider tests the primitive independently of source eligibility.

## B2.4 — qualification

On dev002 both compact and retained programs passed 32 runs each across C++ and LLVM, O0/O2/O3/Os and visible/shared/inline/forced policies with sanitizer checks. Incremental output matched fresh builds for 72 compact and 64 retained comparisons, including policy switches in the compact test. Two unsupported compact shapes were rejected on each backend. Five additional probes per backend covered empty storage, a source name collision, a const managed reference, a record mixing two compact owners and an ordinary vector, and whole-buffer generic identity.

Both emitters produced 11 shared definitions and one concrete writable forwarding wrapper (`pass_grow`) in the visible fixture versus 22 concrete implementations when forced. The separate whole-buffer identity probe used a concrete binding. The C++ owner template supplies typed lifetime bindings. It does not duplicate the storage algorithms in source.

The default-policy comparison against Goal B covered 48 suites, 4,518 applications, 4,278 shared, 32 rejected, 76 unavailable and 132 outside the arity boundary. Zero unexpected concrete routes or lowering failures. All 4,472 executions passed, including 472 intended failures. The 57 physical groups retained 76 shared bodies for 536 applications versus 646 forced implementations, with 570 passing executions. These are regression controls. Only the focused programs exercise the new representation.

The default preset finished at 978/982 after three passing retries with the inherited C++ include override removed. The same four failures as [Goal B](goal_b_results.md) remain. The style checker reports the same 413 findings after normalizing line numbers. G1 generator parity, frozen strings and the missing scalar baseline key still need independent baseline work. No frozen expectations changed.

## Cost and optimizer visibility

PHP 8.5, Clang 18, libc++, O2 without LTO. Medians of five shuffled builds and 21 shuffled executions per arm pinned to CPU 6. The driver checks sums, runs five warmups and times 1,024 iterations for each scalar workload and 32 for managed strings. Each iteration reserves, fills, scans and drops 4,096 slots. The string workload also copies the whole buffer, clears the original and reads string lengths from the copy. This measures buffers of existing strings, not a new string implementation.

| ns per element | Goal B C++ | B2 C++ | Goal B LLVM | B2 LLVM |
|---|---:|---:|---:|---:|
| Integer | 0.899 | 0.359 | 0.699 | 0.695 |
| Byte computed from index | 1.690 | 1.388 | 3.099 | 3.101 |
| Previously converted byte | 1.198 | 0.244 | 1.165 | 1.170 |
| Managed string | 151.261 | 150.766 | 154.293 | 152.284 |

Optimized compact C++ emits a 16-lane byte store in the preconverted test. The retained C++ and both LLVM arms use scalar stores. LLVM calls grow and drop outside the loop. Its computed-byte loop still invokes a bitwise adapter and checked byte conversion in both representations. Two earlier three-workload builds measured 3.127 → 3.568 and 3.097 → 3.538 ns for that LLVM loop. The second C++ integer comparison measured 0.689 → 0.357 ns. Adding the control changed code placement and timing. The cause of the variation is unresolved. The results support a C++ integer improvement and no reliable LLVM speedup. Do not extrapolate the constant-byte result to arbitrary string operations.

| Build or storage metric | Goal B C++ | B2 C++ | Goal B LLVM | B2 LLVM |
|---|---:|---:|---:|---:|
| PHP wall ms | 117.862 | 120.532 | 122.493 | 119.732 |
| Lower and emit ms | 1.835 | 1.807 | 1.636 | 1.630 |
| Native compile and link ms | 279.303 | 298.505 | 117.310 | 125.719 |
| Emitted operations unit bytes | 12,700 | 17,089 | 19,665 | 19,661 |
| Optimized operations IR bytes | 42,430 | 51,640 | 25,487 | 24,807 |
| Stripped executable bytes | 640,136 | 641,048 | 658,688 | 660,480 |
| Stack bytes, integer / computed byte / ready byte / strings | 40 / 40 / 40 / 168 | 24 / 24 / 24 / 152 | 40 / 72 / 40 / 168 | 24 / 56 / 24 / 136 |

Peak PHP usage grew by 78,920 bytes for C++ and 55,720 for LLVM. Stack is Clang's static per-function report, excluding callees. Native build times include linking against prebuilt libraries. The compiler and native support delta relative to Goal B is 332 lines added, 37 changed and none removed, pairing modified lines within diff blocks. Tests add 402 lines excluding documentation. No metadata or generated branch expansion.

## Decision before B3

Keep the compact experiment opt-in. The next useful target is an isolated zero-inline string with static byte layout. A live terminator would cost one slot. Keep published strings separate until bulk copy and append, aliasing across growth, pinning and borrowing have evidence. For LLVM, examine visibility of checked growth and scalar conversions before changing the instruction set. Keep the existing checks.

Recursive destruction still needs child evidence after a generic call ends. Nested buffers, wider element eligibility, erased whole-owner transfer and shared writable forwarding remain open. The pilot also emits support declarations eagerly in compact LLVM units and includes extra C++ support code. Avoid committing to a production ABI or turning the three pilot providers into a permanent per-type algorithm registry.
