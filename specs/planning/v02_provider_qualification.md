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
