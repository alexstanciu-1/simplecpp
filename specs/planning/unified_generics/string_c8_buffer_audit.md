# C8A–C8D — Inline buffers and concrete string providers

Doc Status: planning

Audit at d70af7b19. This revises the division of responsibilities in the [width investigation](string_c8_width_audit.md). The [production migration checklist](string_c8_audit.md) still applies. No source, ABI or default changes approved by this audit.

## C8A — Identity and layout

Use buffer<T, N, W> with literal inline slot minimum N (default 0) and counter bits W (default 32). Keep the existing zero-inline compact path at 16 bytes with no mode test. Retained sequence storage remains distinct. Start with 32 and 64. Reject negative counts, unrepresentable capacity, overflowing object size or alignment and unsupported widths before emission. Prefer exact N initially. Any additional usable slack affects observable capacity and needs a deterministic rule. Never introduce automatic inlining at N=0.

[Parsing](../../../compiler/03_parse/parser.php) already recognizes literal extents for fixed arrays. Extend only the intrinsic argument grammar. [Resolution](../../../compiler/types/resolution.php), the [single cached application](../../../compiler/types/definition.php#L1245), [member binding](../../../compiler/types/vector.php) and [substitution](../../../compiler/04_analyze/prepare/generics.php#L181) need the normalized policy. Explicit defaults and omitted defaults must intern identically. Same element with two policies needs distinct identities. Preserve exact range operand and writable reference matching. No general constant expressions or public type aliases required.

Compute one physical plan from policy, element layout and target. Include alignment, size, stride, mode encoding, offsets, count width, max slots, empty construction and lifetime operations. Use it for records, nested values, generic projections, C++ and LLVM, SDK qualification, cached interfaces and incremental dependencies. [Current LLVM](../../../compiler/05_backend/emit_llvm/sequences.php#L37) uses size as identity and derives offsets from it. Retained, wide heap-only and inline owners can all be 24 bytes with different meanings. [Physical size](../../../compiler/types/definition.php#L520) also fixes compact storage at 16.

Candidate layouts on little-endian LP64, aligned to eight for bytes. Inline bytes occupy offsets 0–22. Byte 23 stores 0x80 OR initialized count, including any live terminator. Heap mode has a clear high bit there.

| Backing | Heap fields | Owner bytes | Maximum logical bytes with one live NUL |
|---|---|---:|---:|
| buffer<byte,23,32> | Pointer, u32 live, u32 limit, seven spare bytes, explicit mode byte | 24 | 4,294,967,294 |
| buffer<byte,23,64> | Pointer, u64 live, u64 limit with high bit clear | 24 | 9,223,372,036,854,775,806 |
| buffer<byte,0,32> | Pointer, u32 live, u32 limit | 16 | 4,294,967,294 |
| buffer<byte,0,64> | Pointer, u64 live, u64 limit | 24 | 9,223,372,036,854,775,806 |

Limits are representational, subject to allocation. For positive N use a general aligned inline array and explicit live/mode storage when packing is unavailable. The seven-bit count applies only where it fits. The wide packed encoding relies on PTRDIFF_MAX divided by stride. Qualify target byte order and active member access. A 32-bit heap must explicitly initialize the tag, including after promotion. Zeroing is insufficient for the proposed inline empty form. Do not retain pointers into the owner.

## C8B — All eleven intrinsic methods and owner lifetime

Reuse [ordinary prepared calls](../../../compiler/types/vector.php), [operation lowering](../../../compiler/05_backend/lowering/element_collections.php), [native storage](../../../compiler/05_backend/native/compact_buffer.hpp), [range kernels](../../../compiler/05_backend/native/buffer_range.hpp) and [C++ emission](../../../compiler/05_backend/emit_cpp/sequences.php). Keep [evaluation and failure semantics](../../buffer_storage.md). Resolve active data and counts once after argument effects. Separate a transient read from a mode-aware commit to the actual owner.

| Operations | Reuse | Required changes |
|---|---|---|
| capacity, initialized_count | Integer results | Inline capacity and decoded count or correctly widened heap counters |
| grow_to | Checked allocation and nonthrowing relocation | Promote live elements before overwriting inline storage. Free only owned heap data |
| construct_next | Spare check and fresh construction | Address active slot, publish count only after success |
| read_initialized, replace_initialized | Bounds, copy and staged replacement | Reobserve aliases, preserve by-value reads and acquisition order |
| compare_range | Unsigned byte qualification and common length | Select each active address independently after validation, preserve empty-range behavior |
| copy_from | Overlap-safe transfer and managed staging | Publish the correct live count without writing a heap field over inline bytes |
| grow_and_copy_from | Acquire source before relocation, preserve unaffected prefix and suffix | Current growth unconditionally frees old data and takes u32 references. Keep old inline data live through aliased acquisition. Commit once, also for zero-count reserve |
| truncate, clear | Destroy suffix, retain capacity | Update active count. No implicit demotion |

Copy only live values. Move a heap allocation by transfer, relocate live inline elements using proven operations, reset source once. Preserve self-assignment, failed acquisition rollback, alignment and final release. Today header transfer and reset are raw assignments. Never copy a managed inline owner to scratch as an independent owner. Recheck outer record moves and nested buffer relocation. String clear must return to empty inline storage through existing owner replacement or an internal reset, independently of buffer clear.

### Generic composition

Reuse [descriptor projection](../../../compiler/05_backend/lowering/scalar_ir.php), [calls](../../../compiler/05_backend/lowering/calls.php) and [field forwarding](../../../compiler/05_backend/lowering/field_places.php). Element identity alone cannot choose the owner. Carry the policy on the prepared buffer occurrence even if two occurrences share T. Forward a complete owner descriptor when the buffer itself is an Element. An abstract T may have dynamic stride and alignment. Borrowed operations can use caller-supplied storage, while locals, returns, containing records, array strides and escaping owners also require correct storage allocation and lifetime evidence. Avoid per-instance descriptor pointers and per-T algorithm copies. Diagnose unsupported shared publication instead of narrowing an Element promise.

Test same T with different policies, independent two/three-way permutations, methods and fields, by-value arguments and returns, nested managed buffers, alignment, throwing copies and cleanup. Track shared bodies, deliberate concrete SDK exports and concrete fallbacks separately. [B2.7](goal_b27_results.md) recorded six prior transport fallbacks for nullable strings and a large record. Rebaseline these. They do not prove support for a larger inline owner.

## C8C — Optimizer visibility

[LLVM private headers](../../../compiler/05_backend/emit_llvm/control.php) and [scratch allocation](../../../compiler/05_backend/emit_llvm/function.php#L1174) assume an independent compact header. Restrict this optimization to proved compatible layouts. Use the actual inline owner for addressable storage. In both emitters expose small active-data, count, checked slot and commit operations. Keep cold growth and managed rollback shared. Never cache an address across mutation, aliasing calls or exceptional edges.

Focused local Clang 18.1.3 x86-64 -O2 IR probe, standalone C++ model only. Both byte owners were 24 bytes aligned to eight. A known short local with two pushes and a checked read folded to ret i8 66. Unknown-owner reads used a tag load, selects and a bounds branch with i32 or i64 live loads. Opaque count and data declarations retained two calls. The probe used traps, no heap growth or managed lifetime and no SDK. It establishes optimization potential only. It does not show a 32-bit speed advantage.

Measure actual emitted C++ and LLVM with identical visibility first, then compare installed opaque calls against selected visible operations without forced LTO. Include known locals, unknown inputs, loops, 0/1/21/22/23/24, long and mixed lengths, self-append across promotion, clear/reuse and relocation. Inspect optimized IR, assembly, calls, checks, stack, allocations, compile and execution time, object size and incremental equivalence. Run sanitizer and failure injection tests on dev002. Compare zero-inline regression against B2.7/B5 and candidate against C7. Keep final std::string comparison separate.

## C8D — Concrete SDK publication

[StringStorage](../../../runtime_next/string/src/storage.phs) is already a concrete record. [Installed SDK](../../../compiler/host/sdk.php) already publishes ten authored roles and ten non-template bridge operations. Bind a concrete buffer field once when compiling the SDK. No consumer instantiation, descriptor parameter on string exports or new compiler monomorphization engine is necessary. If sharing authored algorithms between widths later, specialize only selected SDK roots at build time or use shared internal calls behind concrete wrappers. Measure before duplicating bodies.

[Provider](../../../runtime_next/string/provider.json), [binder](../../../runtime_next/string/publish.php), SDK profile and archive fingerprints still assume a 16-byte body inside a 24-byte reservation. Update both backends and reject stale mixes. [Bridge](../../../runtime_next/string/bridge.inc) reads raw fields, narrows counts and allocates directly on join. Route literals and joins through active storage, with no short allocation. Preserve nonempty live NUL, empty data access, embedded zeros, release on clear, checked overflow before addition and saturating growth. Requalify all public methods, native helpers, pins, exceptions, callbacks and modules from the production checklist. An unchanged footprint is insufficient for binary compatibility.

Decision before implementation: benchmark both widths privately. Prefer wide canonical string unless the narrower public limit is explicitly accepted and measured gains justify a second type. Reserve long_string, text and long_text as proposals. Their names alone do not define conversions, literal targeting, mixed operations, terminators or ABI roles. No implicit cross-policy reference binding or automatic widening.
