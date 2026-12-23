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

## G4G implementation and review

The baseline above records the state before G4G. The integration candidate
is `87de9da47`. The production provider remains selected by default.

1. Pinned authored bodies and independent lifetime counters before changing
   eligibility. Corrected the two native vector growth expectations after
   confirming that reserve and automatic growth retired relocated rows.
2. Required accessible destruction and recursively qualified physical
   operations. At the checkpoint all 21 projects passed preparation on
   both targets. Eleven projects still stopped in lowering. Public move
   permissions stayed unchanged.
3. Extended the shared range layout in place from six to seven words. A
   provider can release storage separately from retiring a value. The
   ordinary destroy operation is the fallback. Consumers require record
   interface version 2. Rebuild installed packages and consumers together.
   No live bit was added to the dense elements or the buffer header.
4. Used the distinction for relocation, erase, staged replacement, nullable
   payloads, private forwarding, sibling cleanup and iteration. Map values
   retire in insertion order. Lists retain reverse order. A named generic
   local invokes the authored body. Private result transport does not.

### Repeated construction

The [buffer contract](../../buffer_storage.md) defines
`construct_repeated(count, value)`. Count means additional elements.
The runtime host grants the operation to the collection library's vector
source unit. The compiler checks the grant on the lexical source unit.
The operation handles both compact counter widths. Inline storage remains
outside this first version. Application code cannot opt in by declaring
a library or choosing a namespace.

The [SDK vector](../../../runtime_next/src/collections/vector.phs) chooses
the new capacity and passes the difference between requested and live
counts. Checked construction never grows or truncates. It performs a
capacity check by subtraction and checks the final byte extent before
address arithmetic. An aliased source remains in the live prefix. A trivial
byte fill uses memset and wider trivial values use disjoint pattern copies.
Managed copies publish one count after the last acquisition. An exception
releases only the completed private suffix. Prior reserve remains observable.

The [range driver](../../../compiler/tests/compiler_capabilities/libraries/record_ranges.cpp)
exercises the direct helper and the LLVM C boundary, including interruption
at six member positions across three rows, capacity and byte overflow, zero
copies, aliased input, independent last-strong releases, and rollback with
and without the C++ shell initializer. The [grouped application](../../../compiler/tests/compiler_capabilities/standard_collections/authored_repeated.phs)
checks evaluation order, a growing self-fill, managed records and trivial
values. The [eligibility runner](../../../compiler/tests/compiler_capabilities/element_eligibility/run.py)
checks application denial and clean versus incremental builds across
destructor addition, body edits, removal and unchanged replay.

### dev002 measurements

* Generic evidence passed 244 semantic and 16 storage checks.
* Each installed package passed the 50-type matrices. The 200 basic
  cases had 133 successes and 67 expected preparation rejections. The
  300 traversal cases had 198 successes and 102 expected rejections.
  All 30 cases for direct, nested and optional authored destruction
  emitted on both targets. The baseline already accepts callable values
  in lists and maps while denying raw callable buffers. Corrected the
  stale expectation independently of the retirement changes.
* Seven eligibility groups across four SDK pairs passed 28 instrumented
  builds. The grouped lifetime gate passed 16 installed instrumented builds
  plus the native subset. Native record remove and resize still have no
  equivalent production lowering for the installed-only cases.
* Both archives define the same 23 shared collection methods, 11 list
  and 12 map, plus three other generic exports. Across the original 21
  projects each installed pairing had zero concrete collection method
  definitions and zero typed record copy or drop adapters. Counting
  emitted body hooks per compilation unit gave 29 for C++ and 27 for
  LLVM per provider. These connect to authored bodies, independently of
  the common range algorithm.
* Nested Box and Dict checks passed depths 1, 2, 4 and 8 on both targets
  under sanitizers. The record publication driver checked source and
  installed use, incremental rebuild and access denials.

The 148 projects use the [execution inventory](runtime_g4_fixture_runtime.md)
with the 21 additional lifetime projects now included in the oracle runner.
Use a clean SDK publication for each backend and matching sanitized
publications. Compare freshly emitted clients with the matching SDK pins.

### Integrated replay

All 148 projects matched across the two native and four installed
configurations, giving 888 executions. This includes 75 oracles, 70
controls and three service projects. All four installed pairs passed
incremental equivalence for destructor changes and no-op rebuilds.

The final ASan and UBSan replay passed 290 service-free clients per
producer, 580 total, plus 12 service configurations. Of the 580 clients,
112 required the documented libc++abi allocator mismatch workaround on
392 invocations. The runner retried only invocations matching the host
exception allocation diagnostic. The service tests also use the scoped
workaround on expected exception paths. These counts include retries.

The default suite initially passed 1,025 of 1,056 tests. Of the 31
failures, 30 reproduced on 7cc3abb07. The remaining MySQLi status probe
passed in isolation. Three baseline failures also passed in isolation
without the extra CPLUS_INCLUDE_PATH used for the instrumented builds.
This leaves 27 existing failures and no new reproducible failure in this
comparison. Production provider selection is unchanged.

Independent test and relocation work, followed by traversal and sibling
cleanup reviews, exposed ordering cases before the integrated replay.
The coordinator integrated the shared lifetime ABI and ran the final
comparison. There was no serial control run to measure development speedup.
