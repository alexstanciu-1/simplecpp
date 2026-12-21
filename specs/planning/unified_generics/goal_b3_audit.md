# B3 audit — an authored string without inline storage

Doc Status: planning

Baseline `8a76c5e05`. [Roadmap](runtime_roadmap.md) · [B2 decision](goal_b2_results.md#decision-before-b3) · [Buffer contract](../../buffer_storage.md) · [String indexing](../../index_operator.md#string-byte-reads-in-v02)

The original Goal B also numbered its internal composition stage B3. That stage is complete. This proposal follows the later B2 decision to qualify byte storage before Goal C changes the published string. No production change is proposed here.

## What exists

- [Buffer methods](../../../compiler/types/vector.php#L55) provide eight operations. [Lowering](../../../compiler/05_backend/lowering/element_collections.php#L155) already sequences receiver and arguments, checks live slots and capacity and lowers through ordinary collection operations. The compact mode is opt-in. The [native owner](../../../compiler/05_backend/native/compact_buffer.hpp#L8) has 16 bytes with two 32-bit counters, copies the live prefix and empties a moved-from owner. Growth preserves the old allocation on allocation failure. Whole-buffer copy allocates new storage. It cannot append into an existing tail.
- [B2.7](goal_b27_results.md) qualifies direct byte conversion and bounded synchronous scratch. Its scalar benchmark uses local owners. Record fields are addressable and need a separate benchmark. The generic permutations already cover individual field projections. No generic transport extension is required for a byte field.
- [Publication](../../../tools/api_generator/php/render_sequences.php#L191) still generates a [24-byte tagged string](../../../tools/api_generator/templates/strings/string_methods_declaration.cpp.tpl), 22 inline payload bytes and a [private long representation](../../../tools/api_generator/templates/strings/string_storage.cpp.tpl). [Native append and clear](../../../tools/api_generator/templates/strings/string_methods_definition.cpp.tpl#L12) implement the existing policy. A [checked view](../../../tools/api_generator/templates/strings/checked_byte_view.cpp.tpl) borrows a pointer and size. It does not own the bytes. A new owner alone cannot guarantee address stability, pinning or ABI compatibility.
- Focused temporary PHP-flavor probes reached C++ and LLVM emission for a private byte field with methods, record copy, record return, a method growing its receiver while reading the same record as a const argument, named string reads, writable string indexing and aliased buffer parameters. These were emission checks only. The existing reference rule rejected a projected field or literal as a free-function reference argument. A whole named record argument works. No `append_range` method exists. An explicit byte-to-string cast emits numeric formatting, so it cannot transfer raw bytes.

## Suggested invariant and risks

Use one private compact byte buffer. Zero live bytes means empty and permits an allocation-free default, moved-from or cleared state. A nonempty string has exactly payload length plus one live bytes, with a final zero. Never scan for the first zero. No separate length field. Keep payload capacity distinct from physical capacity. A future native bridge must supply a valid empty terminator without constructing a dangling pointer.

Maximum prototype payload is 4,294,967,294 bytes on the measured target. Validate the incoming length against remaining headroom before addition, reserve or doubling. Clamp growth to the physical limit. Published native string counts use a signed 64-bit interface. Do not silently adopt the smaller limit for published strings.

For append, snapshot the original source length and offsets before mutating, reserve first and reacquire storage by owner after growth. Self-append reads only the original payload, excluding the old terminator. All fallible validation and acquisition must finish before changing the old terminator. Empty append is a no-op. Test growth and spare capacity separately. A failed operation must preserve the observable string. Buffer access errors are catchable buffer exceptions. Published string indexing throws `sequence_index_out_of_range` and excludes the terminator. Test the prototype with its own explicitly documented bounds behavior, and require exact error compatibility before integration.

## Proposed stages for discussion

1. Author an isolated ordinary record, using existing operations only. Qualify construction, byte read and replacement, single-byte append, reserve, truncate, clear, value copy, move, return and destruction. Use existing strings for input and independent byte checks outside timing.
2. Add scalar range append and self-append using the original length. Verify embedded zeros, byte 255, invalid ranges, failed growth, overlapping sources, copied owners, repeated reuse and exceptional cleanup. Compare to native zero-inline storage and published strings separately around 0, 1, 21, 22, 23 and larger sizes.
3. Inspect optimized IR and assembly. If scalar range transfer remains expensive, review one checked, same-layout range operation for physically trivial elements. Validate source bounds and spare destination capacity, handle overlap and publish the live count once. Keep growth, termination and string algorithms with the caller. A tail-only append requires explicit handling of the previous terminator. No raw address, unchecked count setter, or type-specific compiler string algorithm.
4. Verify both backends, sanitizers, incremental recovery, allocation counts, sizes and timing. Separate bridge overhead from algorithm cost. Review native borrowed access, failure mapping, maximum length and short-string policy before Goal C.

Keep production defaults, metadata, native ABI, managed range operations, nested buffers and the remaining six transport fallbacks outside this pilot. Any new intrinsic or change in source permissions requires a separate decision.
