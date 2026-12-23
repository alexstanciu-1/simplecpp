# G4 review of authored destruction, relocation and internal storage cleanup

Doc Status: planning

Baseline `7cc3abb07`. This is a source audit and a proposal for discussion.
The production default and source permissions remain unchanged.

## Evidence and scope

The [six-configuration replay](runtime_g4_fixture_runtime.md#full-inventory)
covered 148 projects. 127 passed throughout. The [21 installed
rejections](runtime_g4_fixture_emission.md) occurred in preparation, before
the SDK could demonstrate its lifetime behavior. Twenty first failures
involved direct authored destruction and one involved a nullable payload.
Removing destructor bodies and declarations in disposable fixtures isolated
the gate. It also removed the most important observable behavior.

A scan of the original 21 projects' PHS files found one explicit reserve
after insertion (`sequence_stored_record`), eleven projects calling remove
(all hash fixtures), one calling clear (`sequence_snapshot`) and none calling
resize. These are source occurrences. They cannot establish which runtime
paths executed. No new runtime results are claimed here.

## What already exists

* [Storage facts](../../../compiler/types/definition.php) distinguish direct
  and nested authored destruction. [Record preparation](../../../compiler/types/struct.php)
  also restricts public move, inactive storage and member operations.
  [Element evidence](../../../compiler/04_analyze/prepare/generics.php)
  looks through nullable inline payloads. [Physical qualification](../../../compiler/04_analyze/prepare/element_provider.php)
  independently excludes authored bodies from fixed slots and composed ranges.
  Removing one veto leaves the other gates and cannot establish safe transfer.
* [Native table lowering](../../../compiler/05_backend/lowering/hashes.php)
  records authored subobject paths and strong field paths. The
  [stored record](../../../compiler/05_backend/native/application_hash_core.hpp)
  stages unarmed, arms the entry on movement, disarms the source and releases
  owners even when unarmed. Occupied assignment keeps the entry alive.
  Reuse this distinction without adding a flag to each dense slot.
* [Stored optional](../../../compiler/05_backend/native/stored_optional.hpp)
  guards retirement by presence. Its move into a destination retires a
  previous payload. Iteration instead assigns a present output and retires
  on absence. These operations need separate tests.
* [Record ranges](../../../compiler/05_backend/native/buffer_record.hpp)
  already walk child layouts, transfer buffer owners, roll back completed
  fields and unwind rows in reverse. The current destroy walk only drops
  fields. Reuse typed shell construction and the existing C++ and LLVM
  descriptor emission. Preserve the [ordinary destructor order](../../destructors_v0_2.md)
  including interleaved authored child bodies and member release.
* [Generic publication](../../../compiler/05_backend/native/generic_storage.hpp)
  uses the same range for acquisition and release. Its publish operation
  releases both the old destination and the moved-from temporary. Those
  sites can require different effects.

## Decisions for the common provider

| Event | Required observable behavior |
| --- | --- |
| Independent source copy, return or lexical temporary | Follow ordinary source lifetime, including exceptional exit. |
| Reserve, compact, inline spill, return to inline storage | Preserve each logical value. Release moved-from storage without an extra authored body. |
| Discard an internal snapshot | Release every acquired resource, including possible last strong release. Suppress authored bodies for internal inline copies. |
| Assign an occupied inline record | Preserve the record lifetime. Apply member assignment, including actual retirement where a member contract requires it. |
| Remove, truncate live entries, clear, reset, final release | Retire each removed value once while its fields remain readable. Preserve specified order. |
| Incomplete source construction | Skip the incomplete parent body. Clean completed members under their ordinary contracts. |
| Failed private acquisition | Release the initialized part of private staging only. Preserve the previous destination and operand effects. |

[Compact storage](../../../compiler/05_backend/native/compact_buffer.hpp)
uses the same destroy callback for growth, truncation and staged replacement.
For erase of A in [A, B, C], the composed shift destroys two destinations
and the caller truncates the tail. Attaching an authored callback to every
destroy would run three bodies. Only A ends its logical lifetime. Erasing
the last slot takes no shift and still needs one retirement.

The [SDK vector](../../../runtime_next/src/collections/vector.phs) uses
truncate to unwind a failed resize. The [SDK hash](../../../runtime_next/src/collections/hash.phs)
uses truncate after failed value acquisition and erases parallel columns
before rebuilding its index. Identify the publication boundary explicitly.
A successful prefix of a failed private operation can own resources without
being a published entry. Check observable ordering when an authored body
calls other code. Avoid promising new reentrancy behavior.

## Proposed implementation order

1. Freeze native traces and add separate counters for authored bodies,
   managed acquisitions, releases and live owners. Trace ordinary source
   arguments through provider forwarding, callbacks and return delivery.
   Distinguish real by-value copies from compiler-created transport.
2. Derive a physical relocation proof recursively from existing member
   operations. Require legal copy, nonthrowing movement into fresh storage,
   safe source release, accessible nonthrowing destruction and valid
   replacement. Check shift separately. Keep public move rules independent.
   Keep in-place-only, unsupported layouts, inaccessible bodies and unique
   copies rejected. A scalar-only record with an authored body still needs
   its lifetime provider.
3. Give the common provider distinct logical retirement and storage release
   operations. Select the intent at the operation that knows it. Reuse one
   implementation for ordinary elements where both coincide. Propagate
   private cleanup into nested owned ranges without suppressing final release
   of separately owned shared objects. Keep assignment a separate operation.
   Check the six-word range layout, generic descriptor prefix, emitted
   constants, layout assertions and installed package compatibility together.
   Prefer extending the existing internal contract in place if necessary.
   Rebuild both sides and reject stale packages if the physical ABI changes.
4. Wire growth, failed acquisition, replacement, erase and final cleanup
   before enabling eligible records. Verify nullable transitions, nested
   owners and rollback in both emitters. Reuse one vector and one hash
   algorithm across all qualifying types. Keep production selection unchanged.

Checkpoint after step 2. Require the proof and expected traces before
changing admission. If exposing publication state would require a new
source primitive or a different collection architecture, record the
blocker for discussion first.

## Acceptance

Replay the unchanged 21 and all 148 projects across the two native and
four installed producer/consumer combinations on dev002. Compare exact
output and exception traces. Add first, middle and last erase, reserve and
compact, self-aliasing assignment, nested collection copies, nullable
presence transitions and repeated traversal outputs. Extend
[record range failure injection](../../../compiler/tests/compiler_capabilities/libraries/record_ranges.cpp)
to interrupt each member and row, resize suffix and staged replacement.
Check destructor order, weak expiration and unchanged destinations alongside
sanitizers. Rebuild incrementally after adding, editing and removing a body
across units and compare with clean builds. Count shared implementations,
physical adapters and remaining admission failures separately.
