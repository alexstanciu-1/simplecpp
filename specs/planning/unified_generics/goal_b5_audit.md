# B5 audit — buffer growth, range transfer and managed replacement

Doc Status: planning

Baseline [B4](goal_b4_results.md) at `fea571ec8`. [Storage contract](../../buffer_storage.md) · [Roadmap](runtime_roadmap.md). This is a source review using existing dev002 observations. All proposals below await agreement.

## What the three costs have in common

The decision depends on live destination coverage, whether growth is required, and the physical provider. Element identity is already established in preparation. No new type family, generic constraint, descriptor field or buffer header is needed for the proposed experiments.

| Boundary | Existing evidence and reuse | Gap |
|---|---|---|
| Preparation | [Buffer signatures](../../../compiler/types/vector.php), scoped exact borrow in [prepare.php](../../../compiler/04_analyze/prepare/prepare.php), [generic operations](../../../compiler/04_analyze/prepare/element_contract.php) and peer fields | A combined operation needs a precisely defined capacity argument and failure contract. Existing explicit growth must remain observable. |
| Lowering | [buffer_operation](../../../compiler/05_backend/lowering/element_collections.php) captures owners and ordered operands. One lowered range carries the layout. | Reserve uses separate capacity and reserve leaves. ByteText calls an authored reserve method and branches before transfer. Adjacent instruction matching would miss it. |
| Compact | [Allocation, growth and single replacement](../../../compiler/05_backend/native/compact_buffer.hpp) use exact byte requests, aligned new/delete, full-prefix relocation and 64 bytes of bounded local single-slot staging. | Growth and whole-owner copy both touch all live elements. Whole-owner assignment has different size and capacity semantics from range overwrite. |
| Retained | [Storage implementation](../../../runtime/src/sequence/shared_vector_storage_impl.hpp) already acquires aliased append and resize inputs before relocation. Its relocation uses 64-byte constant blocks up to 1 MiB for disjoint trivial data. [Allocation](../../../runtime/src/sequence/vector_buffer.hpp) also tracks alignment. | relocate_to moves the entire prefix and releases it. Partial replacement requires preserving just the survivors. Keep allocation paired with the right owner and preserve each error convention. |
| Range | [Native range](../../../compiler/05_backend/native/buffer_range.hpp) shares validation, overlap-safe trivial copy, fresh managed copy and staged overwrite. [LLVM](../../../compiler/05_backend/emit_llvm/sequences.php) emits compact trivial ranges directly. | Managed overwrite allocates scratch for every incoming element. A native-only change to trivial copies would miss direct LLVM. Avoid making every operation pay for a cold path. |
| Replacement | Single compact writes acquire before commit. Retained concrete writes use sequence set and shared retained writes use descriptor replacement. | Share acquisition, rollback and relocation where contracts agree. Assignment may have different effects from destroy and reconstruct. Keep a single slot fast and preserve reference semantics. |

## B5.1 — separate distance from growth

B4's 4,096-byte append copies 4,097 bytes including the zero. The timing loop clears and reuses capacity 64 times with one allocation. Only the first pass grows. Copy plus self-append instead allocates twice per pass and includes a whole-owner copy. Neither isolates growth. The independent probe measured about 979 ns at offset 16 and 40 ns at 32 for 4,097 disjoint bytes. The allocator wrapper changed every ordinary allocation request of exactly 4,097 bytes in that executable. It did not establish a portable padding policy or explain every workload.

Extend [distance](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/range_distance.cpp) and [trace](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/range_trace.cpp) to record actual addresses modulo page and cache-line sizes for both allocation variants, source before/after destination, hot and rotating owners, both copy directions, mixed sizes around allocator and page boundaries, and aligned allocation. Separate reserved append, forced growth, whole copy, self-append and partial overwrite. Compare standard memmove, memcpy only for proven disjoint ranges, the retained block strategy and allocation rounding as controls. Count requested and peak live bytes, padding and extra calls independently of timing. Do not copy overlapping ranges with the disjoint block routine. Prefer a measured transfer improvement over permanent padding. Keep plain memmove as the control and fallback.

## B5.2 — reduce managed staging without growing

For old live L, validated destination position D and count N, let R = min(N, L − D). Only R elements replace live objects. The final live count is max(L, D + N).

- R = 0 already copies directly with provider rollback. Keep the zero-count validation and exact owner behavior.
- For R positive, acquire the first R into aligned scratch. Copy the remaining N − R directly to the fresh tail while the old live range is intact. On second-copy failure the provider unwinds that call's prefix and the caller destroys the staged R. On success destroy exactly R overwritten objects, relocate the staged values, end moved-from lifetimes according to the provider and publish once.
- Example with L = 100, D = 99, N = 1,000 stages one managed element instead of 1,000. Full overwrite still stages N. Qualify split acquisition order, destruction order, and any provider with observable effects before enabling. Never infer bytewise safety from width or Copyable.
- First test the existing bounded local staging convention with aligned heap fallback. Measure stack frames in C++ and LLVM. Consider spare slots beyond the final live end only after proving disjointness and excluding reentrant invalidation. Do not publish scratch or reuse storage inside the input. Preserve the existing conservative path if proof is incomplete.

## B5.3 — prototype growth and transfer together

Compare separate operations with an explicit atomic operation in an experiment first. A possible name is `grow_and_copy_from(minCapacity, destinationIndex, source, sourceIndex, count)`. Keep growth policy in authored code. A possible contract evaluates all operands once, checks the range and capacity limit before allocation, then ensures at least max(minCapacity, destinationIndex + count). Zero count still validates and honors the explicit minimum. Failure leaves the owner unchanged after operand effects. Discuss argument order, diagnostics and the new atomic guarantee before publication.

When capacity suffices, use B4 transfer. On growth, allocate once and copy the incoming range into final slots while the old owner remains live, including self-copy. Only after successful acquisition relocate unchanged prefix and suffix, destroy overwritten and moved-from objects exactly once, release the old allocation and publish. Never relocate the source before acquiring it. Preserve alignment, avoid empty-pointer arithmetic and prove callback ordering and nonthrowing commit. Test ownership handles, nested retained buffers, throwing copies and over-aligned records. No extra descriptor inside a buffer.

For ordinary append, no old payload is overwritten. For whole ByteText self-append only the old terminator is overwritten. The two payload copies still have to appear in the final storage. The stronger case is managed overwrite with growth, where final slots can replace scratch and avoid relocation of discarded values. Partial text append also needs a spare terminator slot. Keep that policy in ByteText.

An explicit reserve followed by a failing copy leaves the larger capacity visible. A fused atomic operation would not. Later arguments can also mutate either owner. Do not silently rewrite such calls, recognize authored method bodies, or require a new optimization pass. If the experiment earns publication, extend ordinary binding and the existing lowered range with optional growth evidence. Preserve direct compact trivial transfer when capacity is sufficient and share cold physical helpers.

## B5.4 — decide using evidence

Replay B4's two layouts, 28-family matrix, generic permutations and peer projections, incremental edits, sanitizer runs and compilation checks on dev002. Compare both emitters and handwritten controls with identical inputs. Count shared bodies and adapters, allocation volume, callback counts, optimized IR, stack, binary size and compile time. Inject allocation failures and copy failures before, at and after the staging boundary. Check old and new capacity observations separately, all overlap directions, untouched suffix, zero count, maximum arithmetic, final release and aliasing after argument effects.

Adopt only measured changes with unchanged B4 semantics. Review the atomic method separately before adding source surface. Defer global allocator changes, production string migration, new nesting permissions, six unrelated transport fallbacks and general optimizer fusion.
