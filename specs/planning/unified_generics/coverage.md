# Coverage and evidence

Doc Status: planning

The acceptance matrices describe the targets. The observations below record measured coverage. Keep permanent grouped fixtures in [compiler capability tests](../../../compiler/tests/compiler_capabilities/). Generate large combinations in scratch storage only.

## Goal 6 observations

Default builds use ordinary shared lowering with budgeted caller visibility. `SCPP_SHARED_GENERICS=0` selects the specialized control. Both `1` and `unified` select the default route. `SCPP_GENERIC_VISIBILITY=shared` keeps owner bodies opaque and `inline` requests aggressive visibility within the selection limits. No external runtime ABI changed. Private descriptor arguments changed, so rebuild compiler-generated objects together.

Run [census.php](../../../compiler/tests/compiler_capabilities/unified_collections/census.php) with a fresh scratch directory and `--verify` in a new PHP process for each route. It prepares the eight independent programs, runs lowering, counts each unit's owned algorithms once, checks that their bodies are ordinary scalar functions and lists residual executable bindings. It excludes optimizer copies and concrete signatures that bind to a shared body. The Goal 5 [baseline](rollout_audit.md#measured-baseline) counted plans at preparation.

| Program | Specialized free / methods | Default shared owners | Default concrete free / methods |
|---|---:|---:|---:|
| authored_generic_records | 18 / 9 | 7 | 10 / 0 |
| authored_generics | 8 / 0 | 3 | 0 / 0 |
| shared_generics | 28 / 0 | 8 | 0 / 0 |
| unified_generics | 50 / 1 | 16 | 0 / 1 |
| composed_generics | 24 / 0 | 10 | 0 / 0 |
| shared_vectors | 23 / 0 | 7 | 0 / 0 |
| generic_collections | 20 / 1 | 12 | 0 / 1 |
| unified_collections | 76 / 0 | 31 | 0 / 0 |
| Total | 247 / 11 | 94 | 10 / 2 |

The opt-in Goal 5 census had 72 ordinary, 14 alternate and 32 concrete bodies. The retired operation builder, vector instruction stream and both stream renderers have no production selector. There are 106 owner bodies in the new census versus 258 in the specialized control. Concrete generic record layout, method signature and field types remain available at binding. The projected path presently requires a transparent data result with one immediately returned local and qualified field storage. This is a conservative preparation check. It still recognizes a particular body shape.

### Concrete bodies for review

These are implementation gaps. The following counts are specific to these programs. They do not establish that specialization is necessary.

| Source example | Bodies | Why these still use concrete lowering |
|---|---:|---|
| [apply_value, apply_vector and map_values](../../../compiler/tests/fixtures/lowered_ir/authored_generic_records/generic_calls.phs) | 3 | Calling a callback requires its concrete argument and result convention. Mapping also constructs a typed output vector. |
| [key_matches and swap_binding](../../../compiler/tests/fixtures/lowered_ir/authored_generic_records/generic_calls.phs) | 2 | A by-value input record needs projected field access, including key equality or reordered binders passed into another generic call. |
| [locate_element](../../../compiler/tests/fixtures/lowered_ir/authored_generic_records/selection.phs) | 2 | The vector read must feed a constructor with a different result layout. The forwarding contract still expects an element or a word. |
| [binding_for and forward_payload](../../../compiler/tests/fixtures/lowered_ir/authored_generic_records/selection.phs) | 3 | Two bindings build a local with a string literal and call a method on it. The third forwards through a typed receiver with an independently bound output. |
| [Slot::duplicate](../../../compiler/tests/compiler_capabilities/unified_generics/main.phs) | 1 | A receiver-independent method forwards its own binder to identity. Free-function call graph demand still excludes method owners. |
| [Index::find](../../../compiler/tests/compiler_capabilities/generic_collections/bindings.phs) | 1 | The hash receiver comes from an instance field. The shared table convention currently obtains it from a direct parameter. |

A follow-up should admit methods to the same call graph and generalize the input and result places of ordinary calls. Keep the concrete callback ABI until a callable provider handles all required modes. Do not extend the transparent constructor check into a second evaluator.

### Independent coverage

* All 73 collection probes now use ordinary shared lowering, including the eight formerly using retained operations. All 192 vector probes shared. Of 132 local and snapshot probes, 124 shared and eight lacked vector-of-hash parameter storage. All 30 paired provider probes passed. These matrices overlap.
* The independent 126-case concrete sweep still reported 67 emitted, 44 unpublished, 14 unavailable storage and one unsupported direct weak read. These count availability separately from specialization.
* Additional grouped controls require 35 Integer and 12 vector arithmetic owners. They exercise same-width restoration, checked narrowing, exceptional division and remainder, RHS effects and worker eligibility. The 22-shape transfer matrix includes the unpublished byte vector and concrete operations on managed records and optional text. These cases are separate from the eight-program census.
* Remaining general limits include synchronous fixed signatures, qualified scratch storage, recursion and forwarding constraints, unsupported providers and the visibility budget. A visibility miss calls the shared owner. A failed sharing qualification preserves concrete preparation. Neither changes source permissions.

## Goal 5 observations

The opt-in unified route on dev002 uses the ordinary collection call, loop and store lowering entry points. Preparation records ordered substitutions per bound call and propagates physical requirements through the existing dependency graph. A count needs no element argument, an independent read needs no live replacement, and an indexed write still requires replacement. Qualified physical leaves handle snapshots, commit and release.

| Independent emission probes | Goal 4 shared | Goal 5 shared | Remaining |
|---|---:|---:|---|
| 73 collection operations | 73 | 73 | 65 ordinary and 8 retained shared operations |
| 192 vector operations | 171 | 192 | Specialized control still fails to lower 6 |
| 132 locals and snapshots | 114 | 124 | 8 unavailable vector-of-hash parameter layouts |
| 30 direct and forwarding probes | 13 | 30 | All 15 direct and 15 forwarded cases share |

These overlap. The independent 126-case concrete publication sweep still has 67 emitted, 44 unpublished, 14 unavailable parameter layouts and one unsupported direct weak read. None of those 59 gaps measures a decision to specialize. The [paired probes](../../../compiler/tests/compiler_capabilities/unified_collections/verify.php) compare count, first and whole copy across five elements on both emitters. They check emission and sharing. Runtime assertions live in the grouped programs.

| Grouped free functions | Specialized control | Ordinary shared | Retained shared | Concrete instances under unified |
|---|---:|---:|---:|---:|
| Expanded main without extra.inc | 76 | 28 | 3 | 0 |
| Older composed collection control | 20 | 11 | 1 | 0 |
| Split timing program | 11 | 7 | 0 | 0 |

The three retained algorithms deliver whole tables and direct or forwarded vector copies. The older control retains push and loses nine concrete instances. Generic receiver methods still use existing method compilation and are excluded here. Both visible timing builds expose seven optimizer copies to the caller. Opaque builds expose none. LLVM has six private table policies including owner identity, twelve direct table read, limit and snapshot leaves and a private boolean vector copy operation. These are shared physical operations, counted separately from source algorithms.

The [runtime fixture](../../../compiler/tests/compiler_capabilities/unified_collections/main.phs) covers independent record copies, managed field snapshots, reordered and repeated arguments, identity and null keys, holes, reinsertion and final release observed through a weak handle. Whole-sequence transfer uses the retained layout. Record projection remains limited to proven physical shapes. The eligibility check still recognizes supported expression shapes and member names. One active element role plus an optional key and table does not cover arbitrary unrelated receivers or independent value operations. Keep specialized fallback for unqualified bodies. No source, public layout, ABI or generated source changes.

## Goal 4 observations

The [collection replay](../../../compiler/tests/compiler_capabilities/unified_collections/matrix.php) now emits all 73 cases on both backends in both modes. The opt-in unified route has 65 ordinary bodies and eight uses of retained shared operations across independent probes. The latter cover three append bindings and five whole-table copies. All four previous specializations now share. The expanded runtime fixture checks independent copies of both text-valued tables and the vector-valued table, a two-index read returning a vector, nullable integer write-through and reads, exact compaction, and copying entries using integer and embedded-NUL string keys.

| Matrix, unified policy | Shared | Specialized | Other |
|---|---:|---:|---|
| 73 collection probes | 73 | 0 | All emit |
| 192 vector operations | 171 | 21 | All emit |
| 132 locals and snapshots | 114 | 10 | 8 unavailable vector-of-hash parameter layouts |
| 126 concrete publication probes | — | — | 67 emit, 44 unpublished, 14 unavailable parameter layouts, 1 unsupported direct weak read |

The matrices overlap and measure different properties. The 192 cases retain nine whole-vector copies and four operations each on S, vector of S and vector of class handles (first, indexed read, tally and fill). The 132 cases retain five indexed patterns for each of the scalar and string records. The 126 probes measure concrete availability independently of the sharing policy. The specialized vector control emits 186 of 192 and the previous sharing policy emits 135 shared and 51 specialized. Both still have six lowering failures.

| Grouped free functions | Specialization control | Ordinary shared | Other shared | Concrete instances under unified |
|---|---:|---:|---:|---:|
| Unchanged Goal 3 main | 41 | 19 | 0 | 0 |
| Expanded main without extra.inc | 49 | 21 | 1 | 0 |
| Split timing program | 11 | 7 | 0 | 0 |
| Older composed collection control | 20 | 8 | 1 | 9 |

Count a declaration once regardless of optimizer copies. The expanded main retains whole-table delivery. The composed control specializes four identity or nullable identity lookup/store bindings and five forwarding calls (three via, fetch and size_of_rows). The Index method continues through existing method compilation and is excluded from free-function counts. Consuming a loop key as an index is qualified for the published table providers. Arbitrary key uses and new table publications remain outside this evidence.

**Consolidation.** Header-only vector operations now issue ordinary instructions without loading a slot descriptor. Linear streams contain the complete execution order. Lowering maps their vector operands directly, eliminating statement boundary arrays, an extra syntax walk and a temporary scalar function. Only ordinary visible bodies reread the owning source. A change to the 22nd leaf outside the 21-body budget now re-emits only its owner on both targets. The previous revision also emitted its caller. The stream and ordinary LLVM paths share descriptor drop rendering. The linear stream still shares exceptional release suffixes, while lexical bodies support branching and handlers. Retain the former for slot-only operations, forwarding copies and older sharing configurations.

The production PHP diff against 1978ee44b adds 148 lines and removes 168. Private native files and their source list add 97 lines. No generated sources, public layouts or source permissions changed.


## Goal 3 observations

The [73-case replay](../../../compiler/tests/compiler_capabilities/unified_collections/matrix.php) checks the selected algorithm and completes both emitters. Each case requests one declaration. The [baseline](goal3_audit.md) had 14 shared algorithms, 56 specializations and three lowering failures. All 73 now emit in specialization mode too.

The grouped main requests **41 concrete free-function implementations** with sharing disabled. The previous sharing policy on this checkout uses 33 concrete and five shared implementations. Unified mode uses 18 ordinary shared bodies and one retained remove primitive, with zero concrete instances. The five lookup bindings and five store bindings use one body each. Count private native adapters separately. The grouped caller uses five table policies, one per published table representation. Additional copies exposed for optimization are excluded from the canonical implementation count.

| Unified route | Ordinary shared | Existing shared | Specialized | Failed |
|---|---:|---:|---:|---:|
| Vector | 26 | 6 | 1 | 0 |
| Hash | 35 | 2 | 3 | 0 |

The six vector primitives are isolated append and reserve across three bindings. Two whole-table copies use the existing storage convention. The four specializations are a two-index read with T itself a vector of int, whole copies of the two string-valued tables and whole copy of the vector-valued table. Accessing a value in those tables already shares. Whole-table delivery requires an independent copy provider.

1. Preparation qualifies direct borrowed receivers, same-shape additional receivers, value and key binders, fixed or binder results and void. Ordinary lowering owns loops, branching, nested calls, temporaries and exceptional cleanup. An indexed Integer calculation can have a fixed int result even when the element is narrow.
2. The vector path uses the checked storage operations. Growth takes a snapshot before invalidation. The two-index read checks the row before using the element stride. Writable string and nested vector traversal also work in concrete code.
3. Hash algorithms receive one private operation entry per physical table kind. The provider owns lookup, equality, insertion, ordered iteration and removal. Value iteration takes a snapshot directly. Writable iteration selects a live address and writes through. Native support also covers concrete presence for vector values and writable traversal of string values. Public native layouts and source contracts are unchanged.
4. The [split fixture](../../../compiler/tests/compiler_capabilities/unified_collections/) checks the common main program independently of extra unified-only probes. A throwing copy at either acquisition and a bad second index leave live counts balanced and inputs unchanged. The additional probes exercise bool, uint32, classes and weak observers. The older composed fixture keeps identity keys, nullable identity keys, generic methods and forwarding as controls. Recursive closure is checked without executing an unbounded cycle. A worker calling a helper that borrows indirectly remains rejected.

The 192 vector operations have 155 shared, 36 specialized and one unsupported lowering in unified mode. Writable nullable integer traversal is the remaining failure. Previous sharing gives 135 shared, 50 specialized and seven failures. The 132 local cases give 109 shared, 15 specialized and eight unavailable layouts. The separate 126 concrete publication probes retain 67 emissions, 44 unpublished combinations, 14 unavailable parameter layouts and one weak read failure.

The ordinary route still requires supported physical slots, compatible binder order and direct parameters. Hash keys consumed as loop variables, identity-key policies, arbitrary nested paths, methods and forwarding an entire table through an unrestricted composed call can still require specialization. The native policy supports the four combinations of int and string and the int-keyed vector of int. No new table publication was added. Keep the existing vector primitives and operation streams for their remaining users.

## Goal 2 observations

The [grouped fixture](../../../compiler/tests/compiler_capabilities/unified_generics/) demanded 50 concrete free-function implementations with specialization, 24 concrete plus ten shared under previous sharing, and 16 ordinary shared bodies with no concrete instances under unified sharing. All counts exclude the unchanged method machinery. One unused template lowers independently without publication. A four-node diamond now makes all four declarations visible. Borrowed inputs observe a later mutation, snapshots preserve the earlier value and a throwing argument preserves earlier effects.

| Area | Qualified examples and limits |
|---|---|
| Integer and string | Signed and unsigned narrow borrows, checked intermediate stores, aliasing and staged failure. Integer forwarding may reuse a private address for a read-only operation. |
| Records | Integer enum, one to three basic scalar fields, inline class value, generic Slot and a single owned string member projected through its own provider. Larger and arbitrary managed records still require fallback. |
| Carriers | Shared class, explicit shared and weak, empty and present scalar nullable. Existing unique and whole-result copy restrictions stand. |
| Calls | A method on a generic record calls a shared function. A second binder can supply the result with a different or repeated companion type. The ordinary body currently operates on one selected binder. More general permutations still use existing machinery. |
| Imported | Provider size up to 24 bytes, alignment up to eight, inert default, nonfallible copy and source copy permission. JSON document exercised at runtime. Both targets compiled all ten eligible providers from the full registry and both from the default dev002 registry. The other nine still need separate runtime evidence. |
| Collections | Whole vectors, nested vectors and integer hashes reuse published layouts and ordered children. Collection mutation and HashKey algorithms remain on the existing routes for Goal 3. |

The [132-case matrix](../../../compiler/tests/compiler_capabilities/shared_vectors/locals.php) checks both emitters. Specialized mode has 124 concrete cases. Previous sharing gives 88 shared and 36 concrete. Unified gives 104 shared and 20 concrete. The same eight parameter layouts are unavailable in every mode. The 16 gains span four whole-value operations and four types. This matrix measures emission. The grouped program separately checks runtime results.

Preparation observes statements in the ordinary traversal and still checks their expressions for physical eligibility. A single graph propagates worker and descriptor requirements. The compatibility pre-scan and separate forwarded call formatting are gone. The legacy operation streams and their lifetime emitters still serve vector operations and unsupported ordinary shapes. Keep them until their consumers migrate.

## Goal 1 acceptance matrix

| Area | Representative inputs | Required observation |
|---|---|---|
| Uncalled declaration | Valid function and illegal arithmetic under Element | Validate both before demand. Demonstrate independent lowering of the valid body in a test. Omission from the final executable is allowed. |
| Identity and delivery | Signed and unsigned narrow integers, int, bool, float, owned string | One body, correct physical extent, independent result, no overwrite of neighboring bytes |
| Integer calculation | Every admitted width, signed negatives, unsigned highs, bounds, division and remainder by zero | Preserve T with T versus T with int calculation rules, typed return checks and failure order. Exclude compatibility uint64 from Integer. |
| Generic calls | Nested add_ten calls, Integer to Element, explicit Copyable, repeated calls | Callee and caller both share. Preserve argument order and forward the appropriate capability. |
| Branch and loop | Fixed bool and integer parameters, both branches, zero and repeated iterations | Ordinary control flow, fresh results and exactly-once cleanup on early exit |
| Ownership | Borrowed and by-value string, aliasing, independent local, live replacement | No borrowed drop. Preserve original destination if acquisition fails. Reverse cleanup after partial success. |
| Cross-unit change | Body edit under unchanged promises, changed constraint, removal, invalid edit, recovery | Stable logical signature for body-only edits. Correct invalidation of visible copies and binding changes. Fresh and incremental results agree. |
| Route preservation | Existing specialized and shared vector, Integer and composed call fixtures | No lost supported binding or newly accepted invalid program. Record any residual legacy dependency. |

For each case record semantic admission or expected diagnostic stage, concrete publication, physical qualification, route per declaration and call site, C++ and LLVM emission, execution and cleanup evidence. Distinguish shared ordinary lowering, legacy sharing, specialized fallback, unavailable publication, intentional rejection and unexpected failure. Check generated definitions before optimization as well as optimized callers.

## Goal 1 observations

The [grouped fixture](../../../compiler/tests/compiler_capabilities/unified_generics/) has three source units. Counts exclude optimizer copies and the unused declaration.

| Policy | Specialized implementations | Previous shared bodies | Ordinary shared bodies |
|---|---:|---:|---:|
| Specialized reference | 24 | 0 | 0 |
| Previous sharing | 10 | 4 | 0 |
| Unified | 0 | 0 | 7 |

Preparation checks the uncalled function and rejects undeclared arithmetic even with no caller. The test independently lowers the valid unused body. For every published owner it requires a normal scalar function and one descriptor projection. The concrete program exercises all seven Integer widths, bool, float, owned string, borrowing, copying, replacement, early exits and nested calls. The native harness fails each of four acquisitions, balances ownership and checks adjacent bytes on success and overflow in the second call.

The opt-in route currently covers synchronous single-binder free functions returning T. It supports fixed bool and int value inputs, initialized T locals, replacement, branches, while loops and positional calls forwarding T. Integer uses ordinary word instructions for addition, subtraction and multiplication with int and checks delivery into T. The wider arithmetic suite preserves same-type calculations, division and remainder failures through existing routes. No claim of full Integer migration. Scratch is bounded to 2 KiB with 24-byte slots, aligned to eight bytes.

Collection callers still need the previous convention. Preparation selects it before publication when direct collection bindings or composed forwards need it. Mixed int and vector callers were checked in both orders. The 132-case local and vector matrix kept 88 shared, 36 specialized and eight unavailable parameter layouts. The specialized control had 124 specializations and the same eight unavailable layouts. No new collection providers, public ABI or source permissions.

## Subsequent family matrix

| Family | Goal 2 physical evidence | Goal 3 use |
|---|---|---|
| Inline and managed records, enums | Alignment, member lifetimes, independent copy and replacement | Aliased updates and nested values |
| Shared, weak, unique, nullable, result families | Preserve ownership, state, consumption and explicit constraint restrictions | Exercise only admitted operations and check rejected uses |
| Imported values | Provider evidence, aliasing and thread confinement | Cross-unit ownership and worker rejection |
| Generic records and methods | Ordered substitutions, receiver contracts, composed children | Repeated and reordered calls |
| Vector and hash | Whole-value provider separate from retained slot access, HashKey policy | Nested applications, growth, replacement, erase, iteration and failure |

## Reference observation

At `c64269757` the four uncalled declarations in the [roadmap](roadmap.md) passed a local frontend and emission smoke check with sharing disabled and enabled. Neither run published a shared algorithm for these unused declarations. This establishes source validity only.
