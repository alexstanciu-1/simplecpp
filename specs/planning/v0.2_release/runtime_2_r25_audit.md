# R2-5 managed elements and string buffers

Doc Status: planning

Baseline `4217ee8f0` on codex/runtime-migration. Discussion proposal only. [R2-4 evidence](runtime_2_r24_results.md) · [Buffer contract](../../buffer_storage.md) · [Canonical text](../../authored_libraries.md#runtime-2-canonical-string-qualification).

## What reaches the emitter

Focused local probes used the isolated R2-4 stage with the legacy runtime, reference renderer and unrelated working edits excluded. No target permission was changed in the checkout.

| Input | First boundary |
|---|---|
| Heap byte owner, grow to three | Executed and returned capacity three |
| Empty string buffer, count only | Lowering requests general-buffer-elements |
| Inline string buffer with two slots and wide counters, append and read | Same service gate |
| Struct with a string buffer field, without performing any element operation | Storage requests element:string |
| Integer buffer, grow only | Same broad local gate as string |

In a disposable copy only, advertising the two missing roles exposed the next failure at LLVM buffer_type. The owner keys were string, wide_in2x56_string and i64. This is diagnostic evidence only. A 56-byte owner contains two 24-byte inline slots plus tag and alignment. The element contract stays identical across owner policies.

A trace of construction, replacement, growing overlapping self-copy, read and clear already contained sequence initialization, capacity, spare and index checks, collection leaves, lowered_buffer_range, checked slot selection, a string transfer and cleanup edges. The physical inputs and source order exist before emission. No second expression recognizer or new generic compiler is warranted.

## Reuse and gaps

- [Element lowering](../../../compiler/05_backend/lowering/element_collections.php#L183) and [storage requirements](../../../compiler/05_backend/lowering/requirements.php#L79) must agree for locals, fields, nested layouts and signatures. Qualify an exact physical element and its dependencies even without a standalone string expression. The separate working-tree change to requirements.php illustrates recursion but is outside the baseline. Do not enable all general elements or infer lifetime from a size.
- [Slot facts](../../../compiler/05_backend/lowering/structured.php#L9), [element projection](../../../compiler/05_backend/lowering/elements.php#L7), [owner policy](../../../compiler/types/sequence_header.php#L22) and the validated R2-4 text package supply dimensions. Project geometry and lifetime separately from legacy C++ names. Keep the owner descriptor-free. Resolve operations statically for known elements. Avoid a new public ABI or per-value function table.
- [Dense LLVM operations](../../../compiler/05_backend/emit_llvm_2/buffers.php#L9) currently use geometry 1/1, allocate counts as bytes, select with byte offsets, copy a byte per append, free only the outer block and publish a shortened count without retiring elements. Update every address and capacity calculation, including append windows. Preserve the byte path and restrict byte comparison to bytes. Reject unsupported fast paths before emission.
- [Transfers](../../../compiler/05_backend/emit_llvm_2/buffers.php#L147) already implement an owned byte-backed string snapshot and consuming move. Use these for one string slot, distinguish fresh from live destinations and propagate tagged failures. An outer buffer copy needs independent elements. Growth can transfer ownership of address-independent string representations without duplicating payloads. Retire each old slot once. Prove relocation separately from trivial copy. Never use raw owner duplication for an independent string copy.
- [Reference LLVM](../../../compiler/05_backend/emit_llvm/sequences.php#L167) selects direct trivial ranges but delegates managed operations to native helpers. The [previous string descriptor](../../../runtime_next/string/string_element.inc) instantiates a C++ template. Use its behavior and the [range implementation](../../../runtime/src/sequence/authored_string.inc#L241) as references. Leave the C++ layout table, native bridge, exception unwinding and retained owner behind.
- [R2-4 storage](../../../runtime_2/string/storage.phs) preserves the [previous authored algorithms](../../../runtime_next/string/src/storage.phs), including geometric growth, logical length, suffix transfer including the terminator and common-prefix comparison. R2-4 measured standalone throughput only. Performance parity needs a matched reference workload.

## Proposed goal with two checkpoints

1. **Physical qualification.** Bind byte and canonical string through common element facts. Validate package presence, stride, alignment, count limits and dependency invalidation. Test local, field-only and signature-only demand, both counter widths, inline and heap. Reject unqualified elements and missing providers. **Checkpoint 1** requires consistent diagnostics and safe empty owners without a legacy dependency.
2. **Single values and lifetime.** Grow, construct, read independent snapshots, replace with acquisition before commit, truncate, clear, reset, owner copy/move, fields, calls and indirect returns. Verify self-aliasing, inline spill, cancellation and nested cleanup. **Checkpoint 2** requires injected failures preserving the old destination, balanced ownership and unchanged byte behavior.
3. **Atomic ranges.** Preserve operand evaluation and validation order. Construct fresh tails in place. Stage only overwritten live values, with bounded scratch. On growth acquire incoming values before moving unaffected elements and publishing the new header. Undo only completed acquisitions on failure. Exercise both overlap directions, exact self-copy, zero length with growth and failure at every allocation. Separate reserve remains observable.
4. **Qualification.** Run focused WSL probes during development. Finish on dev002 with source and installed libraries, clean/warm/edit/recovery, sanitizers, allocation faults, object/import inspection, optimized IR and assembly, timings, image size and implementation counts. Compare identical operations and payload distributions against the previous provider separately. No reference objects enter Runtime 2 builds.

Mine the [previous rollback fixture](../../../runtime_next/bootstrap/tests/range_failure.hpp) and [measurements](rt_r32_results.md). For three spilled strings copied to index one in the same owner the reference acquired three payloads and used one additional allocation when growing. Two overwritten slots fit its 64-byte scratch. Check old address, live count, capacity, values and allocation balance at each failure. Count only the operation under test. Include inline strings, byte regressions and relocation without payload allocation.

## Decisions for review

Use statically resolved element operations now, with the same physical facts available to future descriptor arguments. Keep generic forwarding and arbitrary records separate. Match the R2-3 operation set for both byte and string where meaningful. Defer erase, compact, repeated construction, sparse storage, general views and collection algorithms. Keep all new code independent of C++ and record any measured optimization deficit separately.
