# R2-3 proposal — allocation and checked dense byte storage

Doc Status: planning

Audit at `64f9d6921`. The [roadmap](../unified_generics/runtime_roadmap.md#direction) leaves the ordering after R2-2 open. This proposal qualifies storage before canonical strings. No production changes.

## Local evidence

In an isolated installation, a shared guard inside a failing protected return printed 75 before division_by_zero. A literal throw was rejected at the source. Default buffer<byte> capacity requested storage:sequence. Wide and inline policies failed preparation because [build storage selection](../../../compiler/host/build_records.php#L76) selects compact storage for the old bootstrap or collections.

In a disposable copy only, selecting the existing compact policy exposed an eager type_vector_string singleton in [runtime binding](../../../compiler/05_backend/lowering/runtime_calls.php#L287). Avoiding that lookup let the following probes reach the next boundary. No provider or executable was fabricated.

| Probe | Next boundary |
|---|---|
| Heap byte owner, default and wide | compact-buffers |
| [Self-growth and read](../../../runtime_next/string/tests/ops.phs) | buffer-ranges, compact-buffers and storage:u8 |
| Inline record field and [copy/move fixture](../../../runtime_next/bootstrap/tests/bytes.phs) | compact-buffers, member initialization and transfer |
| [Existing StringStorage](../../../runtime_next/string/src/storage.phs#L17) | exceptions at the first authored capacity check |

## Reuse and gaps

- Reuse [sequence_header](../../../compiler/types/sequence_header.php), [physical size evidence](../../../compiler/types/physical_storage.php), resolved policy, [operation lowering](../../../compiler/05_backend/lowering/element_collections.php#L183), cleanup edges, tagged returns and the existing target allocation pair. Default 0/32 occupies 16 bytes. Both 0/64 and 23/64 occupy 24. A 23-slot string owner has room for 22 data bytes and one live zero. The empty representation has no live slots.
- Keep layout and operations separate. The reference [LLVM projections](../../../compiler/05_backend/emit_llvm/sequences.php#L115) illustrate inline count, data and capacity. The old external helpers and native unwinding are unavailable. Use LLVM operations for checked access, overlap-safe transfer and small header operations. Use a private qualified C comparison binding if needed. Derive fields and member destruction from common evidence.
- R2-2's indirect return is qualified for a shared handle. Inline record copy, move, delayed output publication, rollback and member cleanup need separate work. The [library host](../../../compiler/host/library.php#L123) still rejects exported records. A scalar export exercising private storage is a sufficient separate compilation witness here.
- The [buffer contract](../../buffer_storage.md) makes invalid access and capacity catchable. R2-2 static diagnostics bypass typed catches. Prefer a minimal owned built-in error carrying a stable diagnostic ID through tag 01. Reserve allocation-independent tag 11 for genuine bootstrap faults. Settle identity, disposal, origin, allocation failure and how future message materialization works before implementation. Continue rejecting unsupported typed handlers explicitly. A temporary diagnostic-only profile would require a separately agreed limitation.

## Proposed gates

1. Select the compact policy for the whole graph. Publish only supported byte operations, reject missing capabilities with source context and verify layout boundaries. Keep other element and sparse storage unsupported.
2. Qualify empty, count, capacity, grow, checked construct/read/replace, truncate, clear, reset and drop. Inject allocation failures before spill and during regrowth. Check rollback and finalizer visibility. **Checkpoint 1.**
3. Qualify local and field ownership, independent copy, capacity-preserving move, borrowing and indirect delivery. Exercise the Bytes fixture, interrupted construction and canceled returns. **Checkpoint 2.**
4. Implement checked compare, copy and combined growth with transfer. Test empty and overlapping ranges, embedded zeros, 0x80/0xff, aliased reallocation, integer limits, failed replacement, source and installed consumers and dependency changes. Run focused local tests then integrated dev002 ASan, leak checks, incremental recovery and import inspection.

Defer canonical string publication, arbitrary managed elements, wide generic forwarding, general typed matching and performance work. Keep growth policy and terminators in authored code.
