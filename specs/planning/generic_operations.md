# GC14G — Common semantic operations and shared generic compilation

Doc Status: planning

Part of [general operations](general_operations.md). The starting point is the
[E10 checkpoint](expression_composition.md) at 17ba42a02 on codex/general-operations,
descended from db343eb828. Finish the concrete E10, E11 and E12 gates before G01.
Track the symbolic intersections here and verify them before GC15. A recorded
limitation is still open until its corresponding acceptance check passes.

## Agreed decisions

Validate every generic declaration symbolically, including unused declarations
and explicitly specialized ones. Ordinary functions and methods share by default.
The proposed PHS opt-in is `#[Specialize]` on a declaration. It selects a
physical implementation only. A concrete argument cannot add a permission or
change overload selection, promotion, conversion, result, ownership or evaluation
order. Keep optimization independent of semantic validation. Preserve installed
publication strategies and explicitly check their compatibility.

Use the existing expression nodes, prepared destination, operation and conversion
facts. Publish the same operation relationships from generated metadata, authored
declarations, hybrid runtime definitions and constraint guarantees. Collect only
the physical requirements used by prepared operations. Discharge known facts
at binding time and forward unresolved obligations by binder identity. Resolve
dynamic representation through descriptors. A missing shared implementation is
a compiler limitation with a diagnostic at the responsible operation or call.
Never request specialization to recover from it.

## Ordered file and verification plan

Paths are relative to compiler/ except specs/ and tools/api_generator/ at the
repository root. P denotes 04_analyze/prepare, S denotes 03_parse/structures,
L denotes 05_backend/lowering, C denotes 05_backend/emit_cpp and V denotes
05_backend/emit_llvm_2. Grouped PHP file stems use the .php extension.
Each row requires a focused local C++ and Runtime 2 LLVM 2 comparison before
advancing. Verify LLVM IR with opt-18. Inspect route decisions separately
from execution and record failures, affected edits and recovery.

| Phase | Files and responsibility | Acceptance on both backends |
|---|---|---|
| G01 | 01_prepare_inputs/changes, P/{generics,element_contract,shared_generics,program}, S/functions, L/{publication,elements}, C/generics, V/renderer. Add tests/generic_operations/{routes.php,counts.py} and specs/planning/generic_operations_inventory.tsv. | Account for every fallback and concrete creation, including methods, nested calls, disabled sharing and exports. Reproduce assignment-result and constant fallbacks. Count algorithms, bridges and concrete bodies separately. No semantic change or unclassified route. |
| G02 | 02_tokenize/tokens, 03_parse/parser, S/{functions,structs}, 01_prepare_inputs/changes, P/{generics,program}, types/library_generic. Reuse attribute syntax and preserve policy in cache and import identity. | Shared default, opt-in, invalid placement and duplicates, invalid unused body and invalid specialized Element addition even with only int callers. Edit policy and recover. Keep instrumented legacy routes until G11. |
| G03 | tools/api_generator/php/compiler_families.php and templates/core/type_registry.php.tpl, regenerate compiler/generated/types/registry.php. Align types/{definition,conversion,physical_description} and P/{generics,element_provider,collection_roles}. | Reproduce generated output. Compare all active Integer guarantees and qualifying Element providers. Remove one capability at a time across metadata, source and hybrid definitions. Check unchanged concrete behavior. |
| G04 | Add P/semantic_operations. Consolidate types/{definition,conversion}, S/{expressions,common,collections}, P/{destination,literals,generics}. Preserve compact prepared facts. | Compare normalized execution, conversion, write-back, result, destination, effects and lifetime for concrete and substituted symbolic operations. Include independent binders, mixed operand order and invalid programs. |
| G05 | P/{semantic_operations,generics,element_contract}, L/{numeric,physical_binding,physical_resolver,elements}, C/generics, V/{numeric,descriptors}, tests/physical_integer.{php,py}. | Verify arithmetic, equality, ordering, bitwise, shifts, compound forms, both update forms, uniformly defined unary operations, Boolean interpretation, conversion and initialization. Check signedness, width restoration, checked narrowing, zero divisors, shift errors and unchanged failed destinations. Forward constant obligations. Accept 200 for byte and reject it for int8 at binding. |
| G06 | P/{element_provider,element_contract}, types/{physical_description,physical_lifetime}, L/{elements,owners,returns}, C/generics, V/{ownership,managed}. | Check copy, return, assignment snapshots, reference replacement, aliasing and branch selection with scalars, strings, shared owners, inline records and collections. Compare failure and destructor traces. Acquire before publication, retire after it, preserve reentrant writes and never destroy a borrow. |
| G07 | P/{element_contract,destination,shared_generics}, L/{elements,selection,structured,returns}, C/conditions, V/composition. Collect prepared requirements without parent-shape admission. | Compare direct and local forms of assignment and compound results, conditional and match selection, coalescing, writable continuation, calls and casts. Check single evaluation, short circuit, invalidation, cleanup and body counts. |
| G08 | P/{collection_roles,record_projection,generics,element_contract}, L/{element_collections,projection_binding,record_values}, C/generics, V/{buffers,keys}. | Cover vector<T> replacement and increment, hash<V,K> replacement with HashKey, nested records, keyed and dense providers, default-on-miss and lookup contracts, reentry and RHS invalidation. Element alone grants no indexing. |
| G09 | P/{generics,shared_generics,element_contract}, types/{callback,carrier}, L/{calls,callables,methods,runtime_calls}, C/function, V/renderer. | Check concrete and shared edges in both directions, reordered, repeated and independent arguments, recursive groups, methods, local and inline callbacks, captures, symbolic parameters and results. An unresolved explicit callee needs a valid adapter or a precise diagnostic. Never specialize a caller implicitly. |
| G10 | Add P/generic_requirements. Consolidate P/{element_contract,shared_generics,record_projection}, L/{descriptor,projection_binding,physical_binding,physical_resolver}, C/generics, V/descriptors, types/{library_projection,library_generic}. | Bind only needed storage, lifetime, initialization, equality, key, integer and range projections. Verify ordering, forwarders, composed records, missing providers, source and installed interfaces. Inspect LLVM manifest for unintended C++ support. |
| G11 | P/{generics,shared_generics,program}, 01_prepare_inputs/changes, L/publication, compiler/diagnostics, types/library_generic. Remove automatic fallback. | Distinguish invalid source, invalid arguments, range, forwarding, policy, unavailable implementation and absent descriptor. Remove a provider, identify binder, origin and call chain, recover after restoration. Zero implicit specialized bodies. |
| G12 | Review all touched consumers including reference LLVM, native support, tooling and generated code. Audit compiler/{dependencies,incremental,incremental_project,generation_cleanup,symbols} and L/publication. Update specs/{metaprogramming_contract,expression_evaluation,numeric_module,authored_libraries}.md, compiler/docs/{type_dependencies,expression_dependencies}.md and both planning records. | Remove obsolete recognizers, operator lists and route controls. Verify constraint, operation, layout, body, callee, policy and installed-provider changes, deletion, failure and recovery against fresh compilation. Reconcile inventory and remaining exceptions. |

## Test evidence

Reuse physical_integer, physical_symbolic, physical_descriptors, physical_composition,
compiler_capabilities/{unified_composition,unified_collections,composed_generics}
and the expression fixtures. Group new checks under tests/generic_operations/
for capabilities, semantic facts, integers, Elements, expressions, collections,
records, calls, callbacks, descriptors, specialization, diagnostics and incremental
recovery. Compare equivalent concrete, shared and explicitly specialized forms.
Check values, stdout, stderr, status, failure state, side effects, lifetime and
evaluation counts. Five distinct actuals should produce one shared algorithm
or five explicitly requested physical instances, with zero accidental instances.
Inspect prepared and lowered counts and pre-optimization C++ and LLVM definitions.

Use focused local WSL checks only. Reserve complete generated matrices, the
seven regressions, exhaustive dependency audits, preparation and lowering
measurements, code size, descriptor overhead and the default regression suite
on dev002 at 24 jobs for GC15. No intermediate uploads.

## Evidence log

The implementation gates remain open at plan publication.

### G01 inventory and observation

At G01 the [inventory](generic_operations_inventory.tsv) recorded 83 static decisions
and 177 distinct scope, route and reason combinations. See [SG01](v02_shared_operations.md)
for the current scope. The inventory test
checks every emitted reason against a stable scope independently of line
numbers. Static rows include reference emission, imports and cache handling.
The scoped observer reports individual planning attempts. An early decline
can lead to a successful typed bridge, so count final implementations from
published bodies and emitted definitions separately. Nested observation
and exception recovery restored the previous observer.

The eight-function fixture uses int, byte, int16, uint16 and int32. Both
backends returned 8 with empty stderr and five repetitions of
`4:4:7:7:4:20:200:200|`. Pre-optimization counts with shared visibility were:

| Local configuration | Shared algorithms | Typed forwarding definitions | Other concrete definitions |
|---|---:|---:|---:|
| C++ unified | 4 | 0 | 20 |
| Runtime 2 LLVM 2 unified | 3 | 5 | 20 |
| C++ forced concrete | 0 | 0 | 40 |
| Runtime 2 LLVM 2 forced concrete | 0 | 0 | 40 |

Returned assignments and compounds decline at element.value_form. The cast
of 200 declines at element.constant_range and causes a missing callee
summary in forward. The projected relay hits plan.scratch_forwarding.
Typed record signatures for updated and small still bind to shared bodies.
The selected record method loses its summary while a direct field return
shares. Preserve these as migration baselines until each cause is removed.

Eleven focused CTests passed, then all four route, inventory and count tests
passed after registration. Both staged count modes passed with opt-18 and
no C++ support. Both dependency profiles and PHP style passed. This gate
measures existing fallback. G11 must eliminate implicit routes.

### G02 declaration policy

The parser reuses attribute tokens. A bare marker selects physical specialization
and survives method and function rebinding. Shared exports reject the marker.
The policy participates in header reuse, caller invalidation and build identity.
Four explicit route sites bring the inventory to 181 distinct reasons by scope.

All 15 focused CTests passed. C++ and freshly staged LLVM 2 emitted two shared
algorithms and 15 explicitly typed bodies. Five typed forwarders passed distinct
descriptors to the same shared algorithm. Both rejected invalid Element addition
in unused and int-only declarations for functions and methods. Seven incremental
states matched fresh builds including failure, recovery and an unchanged caller.
LLVM verification, both count modes, both dependency profiles and style passed.

G09 still owns physical adapters. For now a shared caller of an explicitly
specialized declaration receives a call-site diagnostic, including closed calls.
G04–G05 must also reconcile concrete instance preparation with symbolic operation
selection. G11 owns retirement of the legacy route switch and implicit fallback.

### G03 provider guarantees

The registry derives same-binder, binder/word and word/binder results and
compound permissions independently. Unary, update and condition permissions
come from validated plans. Integer membership uses the published numeric
domain. Complement now checks its own metadata. A missing direct compound
permission also removes the matching mixed write on that destination.
G05 owns admitting the additional operations in shared lowering.

Both publications reproduced identical registry bytes on regeneration
within each profile. The focused probe matched 651 calculations across
seven providers in each profile, including checked write-back, and verified
that every absent operation lacked a common implementation. Withdrawal tests
covered each provider, directional changes and inactive-provider recovery.
The concrete and shared count baseline stayed unchanged.

A Copyable binder and a collection over it previously passed the fixed-slot
test without Element evidence. Require the lifetime proof before selecting a
slot. Metadata, source and hybrid vectors all passed the same semantic checks
with independent grants and seven lifetime withdrawals. Copy-only forwarding
still emitted two shared algorithms and returned 8 with output `7ok` on both
backends. Eleven targeted physical checks and eight final focused CTests
passed, along with staged LLVM verification, policy, style and dependency scans.

### G04 common preparation

Semantic_Operations now selects direct or promoted calculation, the execution
domain, input conversions and write-back independently of the expression shape.
It checks the same binder/word relationship for scalar conversions. Carrier
projection, copy checks and destination facts stay with their existing owners.
The generator owns the exceptional same-domain promotion. Computed constants
check published operations before applying the existing folding subset.

The facts comparison exposed a difference for strict Integer identity. The
symbolic operation now publishes the predicate and storage-preservation facts
used by concrete providers. Two independent Integer binders remain distinct
even if both actual arguments are byte. The scanner retired two direct word
lookups in type_definition.

Nineteen focused CTests passed. The staged and local preparation probes checked
seven Integer providers and Element lifetimes. Both backends emitted ten shared
algorithms and ten explicit instances with the same concrete effect trace.
Nine range failures per backend preserved the expected preceding effect,
exit status and diagnostic. Both dependency profiles, LLVM verification and
style passed. The G01 fallback baseline still holds. In a separate probe,
a two-binder algorithm shared under projected Runtime 2 and specialized under
the C++ legacy storage profile. Recheck that distinction in G09–G11.

### G05 Integer execution and range obligations

Removed the three arithmetic-only permission lists. Same-binder and
directional mixed calculations consume the generated relationships. Shifts
use the left descriptor's width. Unary operations and updates use the same
width restoration as binary arithmetic. Shared power requests the existing
checked service. The generated registry checks derive strict identity from
provider metadata, so removing that capability also removes its references.
Mixed strict identity remains outside the same-binder promise.

Each backend passed six focused groups with 37 shared definitions, 74 explicit
implementations and matching ordinary controls. All 42 dynamic failures per
backend observed the prior destination and exactly one argument effect.
The reference LLVM shift probe also passed 18 failures. LLVM IR verification,
both dependency profiles, style and all 25 final CTests passed.

The range fixture emitted eight shared algorithms and one explicit instance.
Direct, forwarded and permuted bindings accepted byte and rejected int8 at
the original 200. Seven rejection paths and four incremental edit states
passed. Installed exports requiring unresolved range evidence are diagnosed
until G10 supplies a compatible interface. The inventory retires the
constant-range decline. The G01 unified fixture now emits six shared bodies
on C++ and five shared bodies plus five typed bridges on LLVM 2. Both emit
ten remaining concrete bodies for returned assignment and compound results.

### G06 Element delivery and replacement

Assignment results own the incoming snapshot through retirement. Selection
constructs only the chosen arm. C++ collection results use the same prepared
mutation for vectors and tables. Composed record commits reserve space for
the incoming and displaced records. Compact heap and inline buffers publish
before retiring the old elements.

Each backend passed 45 direct controls and five shared algorithms across nine
types with no concrete generic instances in the values fixture. The replacement
fixture checked seven shared algorithms, aliases, six failing runs and reentry.
The managed record trace changed from D1:22 to D2:92 on compact C++. Heap and
inline buffers both exposed two entries and retained the destructor edits.
The reference LLVM record probe passed too. The projected lifetime witness
passed ASan and UBSan with leak detection disabled under ptrace. All 26 focused
CTests, both dependency profiles, LLVM verification and style passed.

The unified baseline retains five concrete compound-result bodies per backend.
LLVM 2 also has five typed relay bridges. Noncompact C++ still specializes the
managed Box probe. Keep that route visible for G10 and G11.

### G07 Composed results and selected writes

Prepared mutations now contribute requirements through their settled write.
Selection visits the prepared leaves and keeps the selected local provider
through every continuation. Integer compounds, updates and assignments use the
same checked store for value and statement forms. C++ folding counts both
quotient operands so an update feeding division or remainder is evaluated once.

Both backends passed eight direct and local compound pairs including aliases,
casts, calls and 24 failing runs. Seven Element and five Integer selection
algorithms covered match, ternary, selected and chained writes, single
evaluation and 30 failing runs each backend. Nullable word locals passed
144 successful observations and 48 failures each, including present zero,
absent fallback and continued coalescing assignment. All 30 focused CTests,
fresh staged LLVM verification, dependency profiles and compiler style passed.

The unified eight-function fixture now has zero duplicated implementations.
C++ emits eight shared functions. LLVM 2 emits seven shared functions and
five typed relay forwarders. G09 tracks the fixed reference parameter ABI
and relay route. A nullable symbolic payload still needs a published carrier.
These tests use an existing nullable word carrier. G08 owns indexed leaves.

### G08 Indexed operations and record projections

All 34 focused CTests passed. The staged LLVM 2 checks, dependency scans
and compiler style checks passed. Dense indexing shared ten algorithms
against 24 direct controls on C++ and 34 on LLVM 2 (including byte vectors).
Seven more shared algorithms per backend checked growth, removal, narrowing
and owner reentry. Writes save the index, check the selected position before
the RHS and check the current slot again when committing the result.

Keyed access shared nine algorithms against 21 explicit controls and checked
18 failures. A hit preserves falsey values. Nullable payloads still require
a separate presence test and currently use a typed body. Five nested record
algorithms shared against ten explicit controls on each backend. Differing
field widths and symbolic preceding fields still trigger guarded fallback.
G10–G11 must cover these layout and presence demands before closing fallback.

### G09 Calls, forwarding and callback adapters

All 39 focused CTests and ten staged LLVM 2 groups passed, including opt-18
verification, both dependency scans and PHP style. The original eight
algorithms now emit eight shared definitions on both targets with no typed
forwarders or duplicated bodies. The checks separate the local allocation
budget from limits imposed by callees. They also cover the replacement
scratch required by forwarded record owners. The expanded value fixture
has seven shared definitions against 63 direct controls. Reentrant owner
replacement through a relay preserves both the result and destructor write.

Fourteen forwarding bodies cover repeated and permuted arguments, independent
Integer descriptors, writable slots and recursive groups. A changed recursive
mapping is diagnosed even if outer arguments coincide. Twelve shared method
and reference cases match 24 explicit controls. Six callback algorithms
exercise inline and local targets, mutable references, nested calls, byte
results and a second Integer binder. The reference LLVM and C++ shared
callback fixture produced the same trace. An early convention edit shifted
the collection field. The physical symbolic check caught this and the new
facts are now appended after the existing fields.

Typed callback pointers retain the capture-free contract. A local captured
closure can invoke a generic function. Captured local declarations inside
erased bodies, fixed and managed callback results, narrow mutable inputs
and wider reference transports still need G10–G11 qualification or precise
diagnostics. Calls from shared code into explicit specializations, including
closed calls, report the target at the call site until an adapter is available.

### G10 Physical requirements, substitution and installed evidence

Generic_Requirements assembles ordered value and destination projections.
Forwarding consumes that order. Unused free binders no longer impose scratch
requirements. The physical descriptor check caught recursive lowering of a
moved Integer. Resolve the consumed operand before requesting an Integer load.
The paired forwarding fixture now includes moved values and unused wide types.

Eight projected algorithms matched 20 explicit controls with no implicit
instances, including normalized bool and int8 fields and offsets after a
symbolic field. The installed projection checks reject missing or mismatched
ordinals. Keyed lookup distinguishes missing keys, present null, zero and
false using a separate presence operation. Ten shared bodies, 32 explicit
controls and 24 failure paths passed. Legacy installed presence contracts
retain their original domain. Managed nullable text needs a separate lifetime
recipe. Noncompact C++ now uses the full member transfer descriptor for the
managed Box case, including publish-before-retire and destructor reentry.

Two independent source-hidden archives propagated Integer constants through
a reordered binder. Both targets passed valid execution, invalid explicit and
inferred arguments, and a local wrapper diagnostic. A range edit changes the
semantic digest while preserving the physical signature. The installed record
method format still lacks an Integer constraint and retains its diagnostic.

All 42 focused CTests passed. The two-archive C++ case took 3.04 seconds in
isolation. Its default installed diagnostic now takes 0.74 seconds and the full
test runs on demand without --smoke. Eight checks including symbolic incremental
equivalence passed again. Thirteen freshly staged LLVM 2 groups, opt-18, both
dependency scans and compiler style passed. The reference LLVM nullable relay
also ran successfully, and projected member IR passed opt-18 verification.

### G11 — Explicit implementation policy

Shared compilation is the default. Only a source declaration marked
`#[Specialize]` may publish an independent typed body. A record bridge
still forwards to its shared algorithm. Removing the environment switch also
changes the persisted build key. Both legacy settings produced eight shared
algorithms and no implicit source bodies in the count fixture.

Preparation keeps the requesting site and reports the declaration, applied
binders and failed operation. A missing child summary includes the forwarding
chain and failing location. Direct recursion checks run even when an earlier
statement prevented a shared summary. Twelve incremental edits cover policy,
invalid source, unavailable method transport and recovery with fresh output
comparisons. The record layout edit also exercises omitted integer and managed
text initializers. Unsupported conversions and absent initializers still need
their own operation. Both targets emitted ten shared projected bodies and
twenty explicit controls, with no implicit instances.

The fixed SDK key, callback and handle transports now request specialization
explicitly. Fields and both regex publication profiles retained their pins.
The callback checks include borrowed byte, int16 and float and fixed integer
results. LLVM 2 uses the published tagged nullable text layout and existing
range lifetime for keyed presence. The C++ handle layout still lacks that
operation. Managed callback results and local capturing closures inside
shared algorithms remain outside the verified convention.

All 42 focused CTests passed, along with thirteen freshly staged LLVM 2
groups, opt-18, retained and fresh policy edits, the quick authored record
edits, symbolic incremental checks, installed sparse frontend and both
dependency scans. The inventory accounts for 174 observed route reasons.
G12 owns the remaining legacy comparison drivers and consumer review.

### G12 — Consumers, incremental changes and controls

The declaration owner checks that an unmarked function publishes only a bridge to
its own shared algorithm. Methods have the corresponding guard. Typed targets
are named explicitly. A diagnostic uses its reason code to select the category,
so a source file named provider.phs cannot turn a missing operation into a
descriptor failure. The route checker now verifies 82 static scopes as well as
174 observed decisions. Scope identity survives line movement.

The audit followed changed generic headers through Symbol_Publication, removal
of caller watches and requests, shared owner retirement, incremental route and
visibility comparison and lowering publication. Generation cleanup discards
history roots on failure while preserving retry work. The new graph test
compares fresh and resident products through eleven builds. It changes a
same-cost operation, removes an operation, weakens a constraint, breaks and
restores a forwarding edge, deletes the callee and removes the last caller.
It checks retained output on failure and no work on repeat. A separate
source-hidden archive probe changes a forwarded Integer requirement from
7 to 200 and back to 7, with the same int8 application and output directory.
Both C++ and LLVM 2 rejected the middle publication and ran both valid builds.

Current comparison drivers generate marked fixtures in separate directories.
Only legacy-environment negative tests and historical compiler invocations
retain the old switch. The small visibility experiment emitted distinct
shared and marked definitions in C++ and reference LLVM. Fixed word indices
now forward through dense operations. Vector weak reads use the retained
handle operation, including the weak form. The weak snapshot outlived vector
clear and expired after last strong release in both shared and marked builds
on LLVM 2. C++ and reference LLVM passed the focused lifetime probe too.

All 47 focused CTests passed. Keyed and projection tests reran in isolation
in 2.66 and 2.54 seconds. Eleven incremental and dependency checks passed
with overlap. Thirteen staged groups, both edit drivers, LLVM verification,
both scanner profiles and compiler style passed. This is focused evidence.
The extended reference LLVM application needs collection symbols absent
from the local archive. The unified benchmark needs the JSON provider.
The full matrices and sustained measurements belong to GC15.

The dense forwarding witness emitted four shared algorithms or nine explicit
bodies. Compact Entry and nullable text storage, the single-owner record
resize, nested map row delivery, the compact call and the 86-temporary frame
boundary retain negative checks where the shared convention cannot bind.
Their marked controls are separate observations. These limitations are not
evidence of full representation coverage. The complete reference LLVM
application and the full JSON benchmark remain unverified locally.
