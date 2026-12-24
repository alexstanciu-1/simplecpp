# RT2B — Compact shared ownership audit

Doc Status: planning

Baseline `92b8137bb`. Original audit. See [integrated results](rt2b_results.md). The [ownership contract](../../ownership_slice.md)
and [carrier rules](../../type_use_modifiers.md) remain in force.

## What is actually allocated

A focused local LP64 Clang probe against the generated owner_access.hpp
and [owner_support.hpp](../../../compiler/05_backend/native/owner_support.hpp)
measured an 8-byte control pointer, a 16-byte application_control and a
56-byte allocation with alignment 8. The two counts occupy 4 bytes each.
The lifecycle pointer takes 8 more. The five remaining pointers are the
no-argument cleanup, field cleanup, payload, type list and method table.
Payload-bearing allocations separately allocate their bytes. The cleanup-only
form has no separate payload. Do not apply this accounting to all providers.

| Payload bytes, alignment at most 8 | Current requested | Current usable, local allocator | Proposed exact requested | Proposed dynamic requested |
|---:|---:|---:|---:|---:|
| 8 | 64 | 80 | 16 | 24 |
| 32 | 88 | 96 | 40 | 48 |
| 64 | 120 | 128 | 72 | 80 |
| 128 | 184 | 192 | 136 | 144 |

The probe allocated an ordinary byte payload, retained a weak reference,
dropped the strong reference and observed counts 0 and 1 before final
weak release. Usable sizes sum both malloc_usable_size readings before
release and exclude allocator bookkeeping. Proposed sizes are arithmetic,
not allocator measurements. For header H and payload alignment A, request
checked align_up(H,A) + sizeof(T), including any required final padding.
At A = 16 the two proposed offsets coincide. Qualify aligned allocation
and matching deallocation even after the payload lifetime ends.

## Reusable paths and missing evidence

| Area | Existing mechanism | RT2B consequence |
|---|---|---|
| Preparation | Resolved owner storage, record identity, bases, interfaces, field construction and lifetime | Keep source permissions. Determine one representation for all compatible aliases of an allocation. |
| Allocation | [Owner writes](../../../compiler/05_backend/lowering/owners.php), record layouts, [type sets](../../../compiler/05_backend/lowering/object_access.php), construction guards | Supply size, alignment, payload offset, rollback and completed destruction from one physical contract. Preserve checked allocation failure. |
| Counts | [Generated control](../../../tools/api_generator/templates/ownership/application_control.cpp.tpl) already has checked 32-bit increments, count-zero locking and an implicit weak hold | Retain thread confinement, no resurrection and the strong/weak disposal split. Never treat a shorter header as an application_control. |
| Construction | [Method lowering](../../../compiler/05_backend/lowering/methods.php) hides unfinished objects from weak lock. Completion changes the drop hook in both emitters. | Use the factory's cleanup state to distinguish unpublished fields from completed authored destruction. Include leaked weak observers and failed base or derived construction. |
| Final release | [LLVM cleanup](../../../compiler/05_backend/emit_llvm/cleanup.php) selects by owner kind. C++ scope cleanup takes a release callback. | Preserve layout evidence for every release, replacement, temporary, return, generator cleanup and exception edge. Destruction may reenter. Publish the replacement before release. |
| Collection and erased storage | [Sequence operations](../../../compiler/05_backend/native/sequence.hpp) share one layout per handle kind and ignore callback context. Hash keys, cursors and [JSON rollback](../../../compiler/05_backend/native/decoded_record.hpp) also release erased pointers. | Use the existing element_layout context with shared code and per-layout data. Audit every raw callback. Require uniform dynamic representation anywhere the exact contract cannot survive. |
| Dynamic views | identify, lookup, is_type and borrow_model read allocation state. Native model access checks the lifecycle table. | A base or interface may own the final reference. Retain the actual type's evidence, even when the current view knows only the base. Never change identity on upcast. |
| Other controls | [Exceptions](../../../compiler/05_backend/native/errors.hpp) already co-allocate a payload. [Generated handles](../../../tools/api_generator/templates/ownership/application_handles.cpp.tpl) may store both control and adjusted view. Callables, generator storage and unique owners reuse helpers. | Reuse the lifetime separation. Keep distinct providers and unique semantics intact. Do not assume every handle is one pointer outside ordinary lowering. |
| Optimizer and SDK | [Native helpers](../../../compiler/05_backend/emit_llvm/native/owners.cpp) assert embedded offsets. LLVM imports generated fragments. Current library VALUE_ABIS identifies string. | Regenerate and verify indexed IR, keep ordinary helper calls valid, check cache identities and reject incompatible SDK/archive combinations before use. |

## Recommended representation

Use one physical ownership contract. An exact owner carries two counts
followed by aligned payload storage. Its release operation obtains layout
evidence statically or through an existing descriptor argument. A dynamic
owner retains one immutable descriptor pointer after the counts. Share
the descriptor across instances. It supplies payload offset, teardown,
allocation policy, runtime identity and dispatch information as needed.
Prove compatibility with existing lifecycle consumers before reusing the
ops slot. Neither form adds a word to ordinary handle slots.

Choose by canonical ownership domain and observable ABI, never by a
single local use or by the consumers visible in one build. Start with
exact struct owners. Include classes only when all permitted views and
separate compilation preserve the proof. A consumer of a base type
cannot distinguish two formats by inspecting bytes at offset eight.
Avoid tagging, external lookup tables and repacking an escaped object.
Keep existing allocation for unsupported boundaries until qualified.

The last strong release destroys the payload and releases its resources
immediately. A surviving weak handle keeps the co-allocation reserved.
For a 128-byte payload the exact form retains 136 requested bytes instead
of today's 56 after expiry. Measure this with weak-key maps and long-lived
observers. Avoid introducing a size threshold without evidence.

## Proposed single goal

1. **Evidence and ABI.** Update contracts first. Trace all owner operations
   and prove one representation across aliases, erased slots and modules.
   Record baseline allocation counts, final-release traces and weak retention.
   Pin physical compatibility for public boundaries. Checkpoint before
   compact allocation if any release path loses its evidence.
2. **Exact owners.** Implement checked co-allocation, construction rollback,
   completed destruction and final weak disposal in the common support.
   Drive both emitters from the same lowering facts. Checkpoint on ordinary
   and managed records with weak self-observation, alias replacement,
   failed construction, normal exit and unwind.
3. **Composition and dynamic ownership.** Forward evidence through record
   fields, descriptors, generic calls, dense and sparse storage, JSON and
   suspended cleanup. Qualify the single-pointer dynamic descriptor with
   derived destruction, interface calls, casts and foreign controls.
   Document retained representations and their precise causes.
4. **Qualification.** Verify cross-backend installed archives, incompatible
   pins, incremental rebuilds, indexed and ordinary LLVM, C++ and both
   suites on dev002. Run sanitizers separately from tracing. Report offsets,
   allocation calls, requested and usable sizes, peak and expired weak
   retention, throughput, compiler time, IR, binary size and adapter counts.
   Preserve application LLVM independence and current worker rules.

Keep authored reference-count policy migration, automatic escape analysis,
unique compression and collection algorithm changes separate.
