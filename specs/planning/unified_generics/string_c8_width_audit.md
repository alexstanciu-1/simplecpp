# C8 — Wide buffer and inline string layout investigation

Doc Status: planning

Discussion at `d70af7b19`. [C8 audit](string_c8_audit.md) · [Storage ABI](../../runtime_public_headers.md#string-storage-abi) · [Buffer contract](../../buffer_storage.md). No source or ABI change approved here.

## Candidate

Keep the buffer ordinary. Only string knows about inline bytes. On the qualified little-endian LP64 target use two alternatives in one 24-byte, alignment-8 slot.

| Form | Bytes 0–7 | Bytes 8–15 | Bytes 16–23 |
|---|---|---|---|
| Heap | Data pointer | Live slots including NUL | Capacity in slots, at most PTRDIFF_MAX |
| Inline | First eight bytes | Next eight bytes | Six more payload bytes, space for NUL, then 0x80 OR length |

The terminator is always at the logical length. In the inline form byte 23 is the tag and length, and bytes 0–22 are the array. In the heap form the most significant capacity bit is always zero. Read the discriminator through object representation bytes, then access only the active member. Check target byte order, offsets, size and alignment at publication. Do not mask pointers, inspect inactive union members or depend on allocator internals. No extra allocation or capacity masking. A different byte order needs its own qualified mapping.

Empty inline has tag 0x80. Zeroed raw storage is not a constructed string. Check every default, global, field, move, reset and unwind path. Moving or clearing a long string must activate a short empty value after transfer or release. Promotion must finish acquisition, copy and terminator before switching form. Do not pass an inline alternative as a buffer. For mixed short/long operations use a bounded byte view while stable, with the original source kept live through an aliased append. The current record-only operations assume a buffer for both operands and will need an explicit view or staged transfer for short inputs.

## Limits

For a 64-bit counter use at most floor(PTRDIFF_MAX / element stride) live slots on this target, also respecting the signed source count and allocator. A terminated byte buffer can represent at most 9,223,372,036,854,775,806 logical bytes. Current 32-bit limit is 4,294,967,294. Both bounds account for one live zero. The wide limit is one below INT64_MAX. Explicitly decide this boundary before changing the contract. Native allocation limits can be much lower. Use checked subtraction before addition and multiplication. Saturate geometric growth before doubling. Test arithmetic without allocating the maximum.

## Compiler implications

- Keep buffer<T> equivalent to buffer<T,32> for the current counter policy. Qualify buffer<T,64> as a distinct static storage type. The number denotes width in bits, independent of capacity, element layout and descriptor retention. No implicit cross-width reference binding. First use is the descriptor-free byte buffer. Do not imply that 24-byte retained buffers and 24-byte wide buffers are interchangeable.
- Reuse the [integer literal node](../../../compiler/03_parse/structures/types.php#L112) and parser mechanics. [Storage resolution](../../../compiler/types/resolution.php#L30) currently routes extent arguments to fixed arrays, so qualify by family. Cache and substitute by element and width in [type definitions](../../../compiler/types/definition.php#L1246) and [generic preparation](../../../compiler/04_analyze/prepare/generics.php#L178). Limit this parameter to 32 and 64. No general constant-generic engine needed.
- The [native header](../../../compiler/05_backend/native/compact_buffer.hpp) fixes uint32_t live and capacity, and the [range kernels](../../../compiler/05_backend/native/buffer_range.hpp) narrow commits. Share kernels by counter width. Descriptor copy, move and destroy already accept size_t counts. Keep existing retained collection layouts unaffected.
- [LLVM sequence_header](../../../compiler/05_backend/emit_llvm/sequences.php#L37) uses size as identity and computes offsets from size. Change to explicit layout facts before adding another 24-byte form. Propagate offsets, counter width, checked limits, operation bindings and storage identity through both emitters and fingerprints. Revisit private scratch headers and generic forwarding. No runtime width field or per-element dispatch.
- Replace 32-bit limits and narrowing in [authored storage](../../../runtime_next/string/src/storage.phs), [native bridges](../../../runtime_next/string/bridge.inc) and [facade](../../../runtime_next/string/facade.inc). C7's binder assumes a smaller payload than its reservation. The new string owner must manage the whole union. Rebuild dependent archives even though the public size stays 24.

## Local evidence and alternatives

Disposable C++23 model on WSL x86-64, Clang 18.1.3, libc++, O2. Size, alignment and offsets checked statically. Tested all inline lengths 0–22 and synthetic long headers for 23, UINT32_MAX minus one, UINT32_MAX, UINT32_MAX plus one and PTRDIFF_MAX minus one. Normal and ASan/UBSan runs passed with leak detection disabled because the local sandbox uses ptrace. No large allocations, actual string implementation, lifetime proof or timing claim. Optimized tag access was one byte load at offset 23 and a shift. Length used a tag test and either a mask or a live-count load and decrement.

An allocation prefix can retain capacity outside the object, at the cost of another memory dependency and extra allocation rules. An indirect heap header adds indirection and can require another allocation. Pointer tagging couples storage to alignment or address assumptions. Tagging the short form keeps all wide buffer operations ordinary. Revisit alternatives only if zero-initialization requirements, targets or measurements justify them.
