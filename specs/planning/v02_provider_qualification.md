# C08 provider qualification

Doc Status: planning

Start at 4cdd509cd on codex/compiler-stage-skeleton. Target PHS, Runtime 2 and LLVM 2.
Preparation checks source permissions and reports failure at the requesting occurrence.
Lowering qualifies actual providers against committed operation demands. The compiler
must keep valid borrowed uses independent of copy support. No second body pass,
implicit specialization, changed ABI or new Runtime 2 library policy.

## Implementation and verification order

Paths below use P for compiler/04_analyze/prepare, L for compiler/05_backend/lowering,
T for compiler/types and Q for compiler/tests/generic_operations. A owns bindings,
B collection representations and C Element providers. The coordinator integrates
in order, owns policy inventories, differential probes and qualification.

| Step | Files and action | Acceptance |
| --- | --- | --- |
| 1 | compiler/tools/check_stages.py, Q/retirement_inventory.py, this plan. A traces binding, B layouts, C lifetime. | Baseline decision map, byte, authored and unequal-width controls |
| 2 | A moves supply checks from P/generics.php to L/generic_requirements.php, updates L/generic_planning.php and tests | Borrow without copy, demanded copy failure, unchanged signatures |
| 3 | A separates substitution in P/generics.php from signature and provider qualification in L, Q/requirements.php and mixed_providers.php | Free and method calls, binder identity, diagnostics, retained repair |
| 4 | B resolves collection and row requirements in L/generic_requirements.php using actual bound roles and physical storage | Width, receiver order, managed rows and unsupported providers |
| 5 | C separates P/element_provider.php requests from T/physical_storage.php provider evidence and tests physical qualification | Copy, borrow, range, reset, record lifetime and failure |
| 6 | B reconciles collection grants for authored, metadata and hybrid sources in collection contracts and publication tests | Equivalent operations and denied private grants |
| 7 | Coordinator extends Q/shared_collection_contracts.py and compiler/tests/stage_boundaries.py | Ordinary, shared and explicit outputs, LLVM, definitions, edit recovery |
| 8 | Rotate A to Element, B to binding, C to collection review. Update this report and relevant boundary guidance | Independent findings, supported dev002 defaults, shared and storage matrices, policy scans and costs |

Each increment runs focused local checks before commit. Compare the 60 physical
signatures, representative IR and preparation visit counts, retained graph edits,
publication and strict dependencies. Reserve long matrices for dev002 at step 8.
A static signal is an inspection lead. It does not by itself establish coupling.

## C08.1 Inventory physical qualification at the stage boundary

Expanded signal coverage from 83 to 103 preparation sites. Lowering has 50 and LLVM 2 has 43. The new signals cover generic layout, copy and requirement references. P/generics.php::supplies chooses output layouts and assumes binder zero for a record check. Its bind path mixes substitution and feasibility. P/element_provider.php includes physical geometry. These are review targets. The byte, PagedVector and exact 2048-byte controls passed with the common local checks.

## C08.2 Separate binding grants from physical supply checks

Generic_Requirements::supplies now consumes the settled plan and binding without publishing a plan. The four-field Element control qualifies for a live borrow and declines the missing copy provider. The projected writable and exact-frame controls passed with the common checks. The legacy dual-emitter fixture follows the moved API and was linted only.

## C08.3 Bind declarations once and qualify the settled operation demands

Free functions and methods now share bind_application. Twelve duplicate route sites retired. Signature preparation still owns unsupported modes and the callback entry check stays at substitution. Lowering maps passed values, results and demanded projections independently. The same wide input passed by borrow and failed when copied. Five mixed Integer edits matched fresh compilation. Nine new ordered-input, result and managed-row comparisons passed both before and after the change.

## C08.4 Qualify collection roles through mapped inputs and native layouts

Lowering resolves the composed receiver from the physical input map. Row reads check retained stride and element access. Append checks the actual input and independent result transport. Table lifetime resolution uses a published standard projection, key and value capabilities and canonical registration. The metadata test checks seven synthetic plans including unavailable adapters. SDK probes covered nullable lookup, byte transfer and computed replacement. These tests do not promise every synthetic convention is selectable from source.

## C08.5 Separate Element grants from geometry and lifetime evidence

Physical_Storage owns addressability, fixed and managed slots, range alignment, writable products and reset geometry. physical_lifetime distinguishes copy replacement from reset. Both consumers of generic_copy now live with its definition in lowering. Tested independent symbolic grants, managed copy, reset, projected mutation, simultaneous arguments and exact frame fit. The physical restrictions on record shape and exception handles remain explicit.

## C08.6 Validate live element access against both collection publications

Collection_Roles::inline_write requires exact element identity, access and replacement. Intrinsic providers publish the live slot through their write contract. Method providers also need matching owner, field projections and consumer permission. bind_collection replaces both private permission bits together and keeps public adoptions. Withdrawing access while retaining writable iteration now fails, and repair matches fresh preparation. Contract and collection edit checks passed along with authored updates and denied reference access.

## C08.7 Guard provider boundaries and compare ordinary and shared delivery

All nine executions passed with LLVM verification and expected definition counts. The new default case mutates a vector after an unrelated byte argument and checks the caller. The matrix also exercises an independent result binder and a borrowed row with a managed sibling. Stage checks now reject layout, vector adapter and copy classifier decisions in preparation. Using the expanded C08.1 scan, preparation went from 103 to 55 references, lowering stayed at 50 and LLVM 2 stayed at 43. The 48 removed references were in generics.php and element_provider.php.

## C08.8 Independent audits and qualification

A reviewed Element geometry, B reviewed substitution and C reviewed collection
publication. The reviewers worked across ownership boundaries. The coordinator
reproduced the failures and integrated the fixes.

### First divergences and repairs

The first dev002 build passed the 159 supported defaults and 31 supplemental
checks. Its on-demand run passed 55 of 56 matrices. The signatures matrix exposed
a nullable relay failure and a separate managed relay comparison found an extra
destructor. Both failures came from consumers that assumed the presence of a
generic binding implied a particular delivery convention. C08.3 had removed
the earlier signature filter that routed these calls through a private declaration.

| Source case | First wrong decision | Verified correction |
| --- | --- | --- |
| Explicit pick with a string formal and stop() returning never | P/arguments.php required a missing binding before recording the terminal argument | A direct nonvariadic free call stops before conversion regardless of substitution. The later mark and callee body stay silent. |
| Open relay of a fixed ?int from leaf to probe | L/carriers.php bypassed call dispatch and added a hidden result pointer to a function returning an aggregate | Ordinary forwarding uses the selected callee convention. Both int and byte bindings share one body and print 9 followed by 4, separated by a vertical bar. |
| Open relay of a fixed managed Message | L/record_values.php copied the call result through an extra temporary | Forward into the destination and preserve the single D0 after the message. |

The nullable call also explains why LLVM verification alone is insufficient.
Opaque pointer call operands can verify even when caller and callee disagree.
The executable checks include observed output, definition counts and destructor order.

### Selected implementation excerpts

In P/generics.php both method and function substitution use the same entry.

```php
return $binding->bind_application($fn, $symbols, $dependencies);
```

In L/generic_requirements.php only a value input creates this particular
snapshot demand. Results and operation projections add their own demands.

```php
if ($slot < 0 || isset($plan->callbacks[$index]) || $parameters[$index]->mode !== passing_mode::value) continue;
$actuals[$slot] = $binding->parameter_type($index);
```

In L/carriers.php the ordinary call path decides how to write the selected destination.

```php
$this->scoped(fn() => $this->call($source, $place));
```

### Scope and remaining boundaries

- Physical_Storage::reset_headers assumes initialization has qualified every
  header, including the saved hashes and buckets. Its caller checks this first.
- Collection access tests cover mismatched owner, element and projection name,
  plus withdrawal and repair with a retained provider and recollected consumer.
  A separate local probe queried the same applied type after changing only the
  provider grant. Both source and SDK profiles observed withdrawal and repair.
  This does not establish whether an incremental provider-only edit automatically
  schedules an unchanged consumer for revalidation.
- The compact signature selector still has first-binder assumptions. The mapped
  adapter tests exercise physical plans directly. The executable reordered
  receiver case proves one source composition, without implying arbitrary
  permutations select the compact convention.
- Applied callbacks still query adapter availability during substitution. Imported
  generics query supply at the request. Owner settlement still joins the graph
  in preparation. Worker replay and paired LLVM transfer encodings are unchanged.
- The cooperative word-frame pilot is disabled in this SDK. Its suspension
  conditions were left intact. No library implementation, retired emitter or
  native compiler port changes are part of this pass.

### Local evidence on the corrected candidate

The 60 signature controls, visit counts and representative Unit LLVM hashes
matched. Both strict policy checks scanned 529 units and templates. PHP style
passed for all 20 changed PHP files. Thirteen focused Valgrind checks passed,
including both terminal argument positions, both repaired relays, alias and
unwind cases and a cancelled string result. The JSON schema edit fixture and
five executable JSON controls matched the baseline. The negative field case
kept its diagnostic. Retained and fresh builds agreed for 10 result, 7 input
delivery, 11 carrier and 5 mixed Integer edits, plus projection and contract
recovery. Tests use Runtime 2 and LLVM 2. Metadata-only wrapper tests use the
source profile because those native adapters are absent from the staged SDK.

### dev002 verification of the corrected candidate

The clean 4,910-file candidate matched manifest digest
`e9191b77103c7cf8fe857178b742240a0b709fa408a24bdf0d448afed8f61edc`.
The final evidence in this document was appended after staging. PHP 8.5.12
and the default Clang preset built the compiler publication and Runtime 2 SDK.
The supported selection at 24 jobs passed 161/161 defaults in 16.73 seconds
and 31/31 supplemental checks in 1.78 seconds. The new mapped receiver,
terminal argument and forwarded carrier defaults took 1.28, 1.40 and 1.32
seconds respectively. The selection excludes retired runtimes and emitters.

All 56 shared and storage matrices passed in 244.02 seconds. All 18 isolated
reruns passed in 55.07 seconds. Seven existing checks still exceeded three
seconds in isolation. Generic policy took 3.74 seconds. Projection effects,
methods, ensure, generics, loop and roots took 6.54, 6.33, 3.93, 3.69, 4.80
and 4.13 seconds respectively. No checks moved out of the default suite.

Five preparation-only medians were 0.648, 0.652, 0.658, 0.648 and 0.648 ms.
Peak process memory was 21,977,192 bytes. These measurements cover the leaf
and relay fixture.

Line accounting from 4cdd509cd pairs deletions and insertions within each
zero-context hunk. Tests include CMake and documentation includes inventories.

| Area | Added | Changed | Removed |
| --- | ---: | ---: | ---: |
| Compiler and policies | 391 | 49 | 287 |
| Tests | 204 | 5 | 1 |
| Documentation | 253 | 223 | 12 |
