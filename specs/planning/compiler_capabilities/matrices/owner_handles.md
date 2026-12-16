# Shared, weak, and unique owner handles

Doc Status: planning

Reviewed through `f5a103e79`. Scope includes explicit `shared<T>`, `weak<T>`,
`unique<T>`, and ordinary required and optional class and interface handles.
The [source ownership contract](../../../type_use_modifiers.md), [native ownership
contract](../../../ownership_slice.md), and [reference safety contract](../../../native_reference_safety.md)
own the rules. Start with active PHS cases and record C++, JS, and Python support
per operation. Verify every admitted backend independently.

| Handle | Whole-value operations | Payload access |
|---|---|---|
| Shared, including class and interface handles | Retain, replace, test applicable presence or identity, make an observer, and form an admitted typed view. | Checked access. Retention protects the allocation while a payload view is in use. |
| Weak | Copy, replace, clear, test whether the slot is empty where published, and lock. Distinguish an empty slot from an expired observer. | Explicit lock yields a strong handle or an empty result. |
| Unique | Construct, transfer with `move`, and test applicable presence. A named source becomes empty on a successful transfer, subject to the self-transfer rule. | Checked access. A borrow depends on the selected owner remaining valid. |

## Coverage matrix

**Verified** marks the behavior checked in the grouped capability fixtures.
The findings and source decisions record the limits of each verified path.

| Area | Capability to trace | Evidence and remaining work |
|---|---|---|
| 1. Types | Formation and canonical identity | **Verified for admitted spellings.** A base-profile mixed-flavor fixture covers PHS relative and rooted spellings, PHS, C++ and JS imports, and a Python signature naming a root-namespace payload. PHS construction without a written owner type infers the shared owner of the constructed struct. Grouped rejections cover a raw root lookup of a file-local alias, distinct same-layout payload identities, redundant shared class spelling, unique class ownership, nested or nullable handles, wrong arity and a missing payload. Directly qualified type arguments in C++, JS and Python remain a parser boundary. [Grouped formation](../../../../compiler/tests/compiler_capabilities/owner_formation.phs) · [Formation diagnostics](../../../../compiler/tests/compiler_capabilities/run.py#L112) |
| 1. Types | Runtime and compiler representation | **Traced.** The runtime generator publishes concrete specializations for registered native records using probed smart-pointer layouts. Application declarations resolve to canonical payload-specific handles. Prepared application operations use control-pointer slots, with the selected retain, drop or move policy and a concrete payload layout. Native exception storage has its own transport. The opt-in metadata publication for consumer C++ records has its own concrete layouts and const-pointee variants. Its native factory and borrow surface supplies no source declaration grant for an application owner parameter. [Native generator policy](../../../ownership_slice.md#owners-and-publication) · [Application resolution](../../../../compiler/types/resolution.php#L225) · [Application owner storage](../../../../compiler/05_backend/native/owner_support.hpp) |
| 2. Operators | Presence, identity and ordering | **Verified** for the grouped ordinary and strict comparisons, strong-handle conditions and presence probes, shared class/interface identity, and weak emptiness versus expiration. Preparation records presence or allocation identity before lowering. PHS, C++, JS and Python probes agreed on unique temporary condition cleanup and on rejecting shared and unique ordering during preparation. [Grouped comparisons](../../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs) |
| 2. Operators | Lazy selection and payload operators | **Verified** for the grouped C++ and LLVM shared view joins, nullsafe reads and weak ternary upcast. Exact-type weak results now use the same selected-arm stores as shared results in match. Existing fixtures cover unique ternary, Elvis and coalescing, including selected moves and failed replacement. Payload arithmetic, bitwise, text, indexing and updates follow the payload capability after an admitted projection. [Owner ternaries](../../../../compiler/tests/fixtures/lowered_ir/owner_ternaries/main.phs) · [Unique fallback](../../../../compiler/tests/fixtures/lowered_ir/unique_fallbacks/main.phs) |
| 3. Casts and conversions | Identity, empty and required boundaries | **Verified for existing ownership boundaries.** Grouped tests cover typed locals, assignment, arguments, returns, field defaults, selection and invariant references. Known null rejects in preparation at a required boundary. An optional value checks presence before publishing a replacement, entering a callee or returning. Optional shared and weak defaults, explicit weak-field reset, and unique move from a named slot each follow their own admission rules. [Required locals](../../../../compiler/tests/compiler_capabilities/required_owner_initialization.phs) · [Field boundaries](../../../../compiler/tests/compiler_capabilities/managed_field_writes.phs) · [Argument and return boundaries](../../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs) A lazy join of optional derived and required base values also has grouped evidence at a required assignment and return. |
| 3. Casts and conversions | Views, narrowing and cross-family conversions | **Verified for the admitted nominal conversions.** Both backends verify shared identity through base and interface views, checked narrowing, weak upcast and expiration, consuming unique upcasts, readonly union fields and union dispatch, and guarded intersection arguments. Same-type and upward checks require presence alone. Checked casts preserve the destination on absence or mismatch. The formation fixture checks qualification and import boundaries. Conversions involving `value`, nullable payload carriers, `result*`, boxing, or cross-owner transfer have separate contract decisions. [Grouped views](../../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs) · [Weak upcasts](../../../../compiler/tests/fixtures/lowered_ir/weak_upcasts/main.phs) · [Unique upcasts](../../../../compiler/tests/fixtures/lowered_ir/unique_upcasts/main.phs) |
| 4. Calls | Explicit by-value arguments and by-value returns from direct synchronous calls | **Verified** for shared, weak, unique, and ordinary shared class handles. The grouped fixture checks named written order, checked conversions, unique transfer, cleanup when later evaluation throws, and return values through a finalizer. [Grouped calls](../../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs) |
| 4. Calls | Binding modes and other targets | **Verified for admitted callable targets and modes.** Named callbacks and stored callables use ordinary owner storage for arguments and results. Grouped tests cover weak returns, unique transfers, exact reference return aliases and staged cleanup. Authored constructors borrow exact shared, weak and unique parameter slots through inline and heap construction and parent forwarding. Local closures copy shared and weak handles and preserve the original slot for lexical borrows. Returned owned callables retain their weak captures until reset. A generic copy and typed callback preserve the original shared or weak identity. Instance and static callable fields preserve the selected callable across later argument effects. Same-origin reference returns preserve the original slot, and preparation rejects escaping local storage. The separate native concrete-record publication uses trusted build inputs and supplies no application-owner argument conversion. [Named callback contract](../../../compiler_entry_v0_2.md#named-callbacks) · [Closure and capture fixture](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs) · [Dispatch fixture](../../../../compiler/tests/fixtures/lowered_ir/dispatch/api.phs) |
| 5. Storage, access, and lifetime | Local initialization and replacement | **Verified** for the grouped local and writable-reference cases. A failed checked assignment preserves the previous slot. Unique moves empty the source, and weak observation releases temporary strong sources at full-expression exit. Self-copy through aliases and unique self-transfer through both a local and aliased reference parameters preserve ownership. [Grouped local writes](../../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs#L134) |
| 5. Storage, access, and lifetime | Instance-field places | **Verified for direct fields.** Grouped C++ and LLVM tests cover plain shared and weak writes, explicit shared null defaults, implicit weak defaults, live and expired weak reset, and both reference modes on admitted shared receivers. The writable borrow retains its original receiver through a later argument rebinding the holder and releases it before the catch. Preparation rejects external private-set reset, writable readonly borrows, and reference presence adaptation. Computed and indexed receivers retain their separate admission rules. [Field reads](../../../../compiler/tests/compiler_capabilities/record_field_reads.phs) · [Direct field fixture](../../../../compiler/tests/compiler_capabilities/managed_field_writes.phs) · [Weak field unset](../../../../compiler/tests/weak_field_unset.py) |
| 5. Storage, access, and lifetime | Construction, publication and failure rollback | **Verified for the grouped construction strategies.** Grouped tests cover fieldless, scalar and text structs with authored constructors and destructors, concrete inherited structs, composed owners with authored constructors, and a class hierarchy that publishes weak `$this`. They check old-slot preservation, exact completed-subobject cleanup, and pending, live and failed observers. The grouped cases also cover implicit construction of composed shared and unique owners, shared keyed initialization, and an inline copy of the same managed layout. [Grouped construction test](../../../../compiler/tests/compiler_capabilities/owner_construction.phs) |
| 5. Storage, access, and lifetime | Global, static and collection storage | **Verified for admitted owner storage and traversal.** Grouped indexed tests cover shared and weak views, failed required-owner writes, weak expiration and lazy coalescing stores. The optional PHP class static slot retains until cleared. Empty shared, weak and unique qualifiers select static members by declared type. A computed qualifier completes before an owner-valued static write and its projected read uses the static slot address. A populated static slot also releases on process exit. Namespace owner initializers and collection-specific extensions have the dispositions recorded below. [Grouped indexed writes](../../../../compiler/tests/compiler_capabilities/owner_collection_storage.phs) · [Static storage and qualification](../../../static_members_v0_2.md#qualification-and-calls) · [Weak collections](../../../collection_traversal.md#weak-hashes) |
| 5. Storage, access, and lifetime | Cleanup, lifetime and borrow validity | **Verified for admitted lifetimes and borrows.** Grouped traces check last-strong destruction, completed nested and base cleanup, retirement before handlers, early release of computed owner temporaries and call-scoped receiver pins. Sanitizer runs cover final weak release in those cases. A weak observer can keep the control block after the payload is gone. Broader borrows and selected-arm temporary lifetime are listed under source decisions below. Application struct handles are thread-confined. The separately generated native smart-pointer wrappers permit distinct handles across threads under standard ownership guarantees. Mutation of a shared slot or mutable payload requires external synchronization under that native contract, and cycles have no automatic collection. [Grouped construction and unwind](../../../../compiler/tests/compiler_capabilities/owner_construction.phs#L335) · [Receiver pins](../../../../compiler/tests/compiler_capabilities/managed_field_writes.phs#L205) · [Ownership and states](../../../ownership_slice.md#public-api-and-states) |
| 6. Control structures | Branching, selection and traversal | **Verified** for the grouped type/presence tests and ordinary shared or weak collection traversal. Writable PHS loops bind the selected slot for both vectors and ordinary hashes. Tests cover empty traversal, key reassignment, references, lexical capture, parameter copies, and writes visible after a throw. Preparation still forbids changing storage while a slot is borrowed. Live-only weak maps use their own by-value traversal. [Traversal contract](../../../collection_traversal.md#php-writable-vector-and-hash-foreach) · [Grouped iteration cases](../../../../compiler/tests/compiler_capabilities/owner_collection_storage.phs) |
| 6. Control structures | Exits, suspension and concurrency | **Verified for admitted exits and suspension.** Grouped tests cover return, break and continue through `finally`, and owner release before a catch or rethrow reaches the next handler. The generator fixture checks strong and weak outputs and defaults, definite assignment of required shared locals, and shared, weak and unique frame-slot lifetimes through suspension, completion, abandonment and a throwing replacement. Both backends keep shared, weak and unique arguments through a direct await with a scalar result. In an awaited finalizer, protected owners have already been cleaned up, and enclosing shared and unique locals remain alive until the pending return or exception exits. Joined-worker scalar inputs and isolated elements exclude owner handles under the existing contract. Scalar field reads in generators use the ordinary checked projection for named and computed owner receivers. Admitted numeric compounds and updates, string append, and string field values use the same prepared field operations as ordinary functions. Plain field assignment and weak field reset in the producer still reject during preparation. Projected string keys, keyed weak values, owner arguments to direct synchronous calls, and owner presence and identity now have grouped cross-backend evidence. Generator instance calls, weak emptiness, nullsafe calls and explicit type tests now use ordinary lowering. Packed captures combine shared, weak and unique owners with int64, bool and string arguments in parameter order, using ordinary default binding. Source task values and cancellation remain outside the direct-await contract. LLVM shared task-result transport has a separate design boundary. [Grouped cleanup](../../../../compiler/tests/compiler_capabilities/owner_construction.phs) · [Generator capture fixture](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs) · [Async argument fixture](../../../../compiler/tests/compiler_capabilities/managed_field_writes.phs) |
| 7. Declarations and binding | Symbols, constraints and publication | **Verified for admitted declarations and binding.** Type resolution checks canonical aliases and rejects malformed owner declarations. Generic `Copyable` admits shared and weak and rejects unique. Virtual and interface slots accept safe presence variance for by-value objects. An ancestor deletion still retains one old syntax root through a dirty body whose preparation was stopped by the declaration error. The grouped cases cover shared and unique allocation through implicit descendant destruction, trait lifecycle visibility, private keyed constructor access, and a private allocation destructor rejected inside its factory. Native concrete-record providers follow their separate publication contract. [Variance preparation](../../../../compiler/04_analyze/prepare/methods.php#L170) · [Grouped runtime fixture](../../../../compiler/tests/compiler_capabilities/owner_construction.phs) |

### Generator owner slot verification

- Numeric capture coverage includes signed and unsigned widths through
  32 bits and binary64. The grouped fixture checks signed extension, the
  maximum uint32 value, typed keys and values, compound updates, writable
  reference calls into frame slots, default arguments and release of the
  captured owner at completion or when checked compound write-back throws
  during resume. A C++-flavor producer and PHS caller
  transferred a suspended frame and observed the same updated key and final
  owner release in both backends. PHS, C++, JS and Python entry units matched
  fresh C++ artifacts and diagnostics after a producer default edit,
  deletion and restoration. All 20 focused dev002 tests passed. The grouped
  fixture passed in 3.14 and 3.23 seconds in isolation, and passed under
  AddressSanitizer, UndefinedBehaviorSanitizer and leak detection with the
  SDK setting below. The default run passed 944 of 969 tests with the same
  25 failing test names as the preceding run.
  The generated numeric provider supplies eligibility. The parser retains
  the written key and value, and preparation resolves each binding and
  yield conversion. Publication assigns capture storage to the resolved
  function. Resume helpers use those bindings and conversions, and both
  emitters borrow the same initialized frame slots. [Numeric provider](../../../../compiler/generated/types/registry.php#L186) · [Parsing](../../../../compiler/03_parse/parser.php#L1413) · [Preparation](../../../../compiler/04_analyze/prepare/prepare.php#L235) · [Publication](../../../../compiler/05_backend/lowering/publication.php#L116) · [Resume bindings](../../../../compiler/05_backend/lowering/generators.php#L449)
- Mixed string and boolean captures use ordinary argument binding and publish
  their frame after all arguments succeed. The grouped fixture checks string
  ownership across caller mutation, a default string and boolean, a false
  capture that skips owner access, and cleanup when a later argument throws.
  A cross-unit capture probe edited the producer's owner and boolean default,
  deleted the provider, and restored it. PHS, C++, JS and Python entry units
  matched fresh diagnostics and C++ artifacts. A separate C++-flavor producer
  and PHS caller transferred a suspended frame, resumed with the next string
  key and observed one owner release on both backends. On dev002 the mixed
  fixture passed in 2.92 seconds in isolation, all 16 focused tests passed,
  and the fixture passed under AddressSanitizer, UndefinedBehaviorSanitizer
  and leak detection with the SDK setting below. The scalar and structured
  no-artifact tests now use a floating iterator output as their rejected
  input. Both passed and the default run matched the previous 25 failing
  test names, with 944 of 969 passing.
- With packed owner captures and defaults included, the isolated lifetime
  fixture passed on dev002 in 3.01 seconds and in 2.92 seconds on an isolated
  rerun. All 16 focused owner, generator, dispatch, string and scalar field
  tests passed.
  The grouped fixture passed on C++ and LLVM with AddressSanitizer,
  UndefinedBehaviorSanitizer and leak detection. The dev002 SDK requires
  `ASAN_OPTIONS=detect_leaks=1:alloc_dealloc_mismatch=0` for its independently
  reproduced `std::runtime_error` allocator mismatch.
- The dev002 default run completed 944 of 969 tests successfully. Its 25
  failures match the preceding owner-receiver run.
- A required frame assignment from an expired lock terminated with
  `ownership_empty_access` on both backends. The previous owner was destroyed on
  frame close after the first observed value, with stdout `8D` on both runs.
- A mixed-unit scratch probe executed C++- and JS-flavor producers from a PHS
  caller. Both backends passed compound updates, increment or decrement, and
  string field yields through shared owner captures.
  A second mixed-unit probe used a C++-flavor producer yielding a keyed weak
  observer and a JS-flavor producer calling a PHS shared-owner reader. Both
  ran on C++ and LLVM using projected string keys and owner conditions.
- Retained C++ emission for PHS producers using `lock`, owner calls, checked
  field reads and writes, and projected string keys matched fresh output after
  a payload edit and restoration from a deleted provider. The receiver probe
  also exercised polymorphic type tests, checked casts, virtual dispatch and
  nullsafe calls through a virtual-method provider edit and recovery.
  A packed-capture probe exercised named owners and an omitted int64 default
  after provider edits, deletion and restoration. A split-unit native probe
  advanced a cursor from a C++-flavor producer inside a PHS helper, transferred
  it back to the caller, resumed it and observed one final shared-owner release
  on each backend. PHS, C++, JS and Python entry
  units matched fresh diagnostics on deletion and kept the last successful
  artifacts. The early declaration error still temporarily retained one syntax
  root through dirty preparation state.
- A mixed-unit scratch probe passed C++ and LLVM. A PHS caller passed a shared
  struct through a C++-flavor signature, a weak observer through a JS-flavor
  signature and a transferred unique owner through a Python-flavor signature
  for a checked field read. Writing the PHS spelling `move(p)` in a Python
  body produced an unknown-function diagnostic. The successful probe transfers
  in the PHS caller, so it only establishes Python signature and field access.

## Boundaries for this pass

- Each owner kind keeps its own presence, transfer and payload-access contract.
  The shared lowering pieces handle acquisition, checked conversion, store and
  cleanup where the prepared behavior agrees.
- Unique-valued instance fields require a move-only aggregate contract.
  A unique receiver accessing an admitted field is already a separate case.
- Track interactions with `value`, nullable payload carriers, and `result*`
  in the [cross-family ledger](../cross_family_ledger.md). Review `mixed` and
  `dynamic` in their own pass. Keep class-wide coverage with the class audit.

## Audit findings

The focused dev002 run passed **15 of 15** registered tests. It included
inherited cleanup, weak constructor observation, weak and unique upcasts,
unique calls and fallback, shared dispatch, same-origin method reference
returns, weak field reset, owner hashes, and the three grouped capability
fixtures. The [test registration](../../../../CMakeLists.txt) specifies each
fixture's backend coverage. Separate local probes exercised cases that the
registered run did not distinguish.

| Case | Observed behavior | Disposition |
|---|---|---|
| Plain nonpolymorphic struct with a throwing constructor | A failed replacement preserves the previous `shared<T>` or `unique<T>` value on C++ and LLVM. A class control case with an authored destructor also preserves the old value and destroys it exactly once at exit. | Keep these as controls for the construction slice. |
| The same struct with an authored constructor and destructor | Preparation admitted typed construction, then both backend commands failed in shared lowering at `new`. The destructor model armed post-construction cleanup only for classes and polymorphic records. | Fixed by using the effective constructor to select the cleanup hook. Both emitters arm the authored destructor after successful construction, including fieldless structs. [Destructor model](../../../../compiler/05_backend/lowering/cleanup.php#L29) · [Construction lowering](../../../../compiler/05_backend/lowering/methods.php#L102) · [Destruction contract](../../../destructors_v0_2.md#ownership-and-ordering) |
| Composed struct with an authored constructor, a completed inline member, and direct shared and weak fields | The previous destructor and layout checks rejected the struct. | Fixed for the tested structure. An authored constructor selects the existing ordered subobject cleanup when the layout needs it. Shared and unique replacement both clean up completed members in reverse declaration order, then preserve the previous owner. [Layout selection](../../../../compiler/05_backend/lowering/declarations.php#L482) |
| Nonpolymorphic derived struct with an authored destructor | Destructor publication rejected the derived struct even when its existing layout supported ordered base cleanup. | Fixed for concrete shared and unique allocations. The grouped fixture checks inherited construction, base-only cleanup after an explicit child constructor throws, and child-then-base cleanup on success. [Destructor model](../../../../compiler/05_backend/lowering/cleanup.php#L25) · [Grouped construction](../../../../compiler/tests/compiler_capabilities/owner_construction.phs) |
| Fieldless destructor whose body calls an ordinary function | Simple literal output used a receiver-free thunk, but other valid bodies failed during lowering rather than receiving an empty concrete payload. | Fixed. Publication supplies the record layout. The selected ordinary method body still receives the payload and uses the nonthrowing destructor boundary. Simple receiver-free cleanup can remain compact. [Destructor lowering](../../../../compiler/05_backend/lowering/cleanup.php#L38) |
| Implicit construction of a composed owning struct | Preparation admitted `new Aggregate()` in both owner contexts, then shared lowering rejected an inline member with authored cleanup. A default allocation could also arm the outer destructor before its constructor work succeeded. | Fixed for the tested shared and unique layouts. Heap construction tracks completed members and arms the outer destructor after success. Failed replacement preserves the previous allocation. Inline copies retain their lexical cleanup. Shared keyed initialization uses the same arming step after copying its staged members. [Heap construction](../../../../compiler/05_backend/lowering/owners.php) · [Grouped construction test](../../../../compiler/tests/compiler_capabilities/owner_construction.phs) |
| Several independently managed nested branches | Preparation accepted two inline fields whose nested leaf records own resources and declare destructors. Shared lowering rejected the outer layout. | Fixed for branches whose authored subobjects own the backing fields. The cleanup planner recurses to the resource owners. Grouped C++ and LLVM tests cover inline copies, failed shared and unique replacement, and release of the right branch's strong field before the left destructor runs. [Cleanup plan](../../../../compiler/05_backend/lowering/declarations.php) · [Construction test](../../../../compiler/tests/compiler_capabilities/owner_construction.phs) |
| Native fields beside authored child cleanup | A directly owned string or handle beside an authored child previously reached preparation and failed in shared lowering when allocating the outer record. | Fixed for the tested implicit shared, unique and inline layouts. Heap payloads use completion slots. Inline default construction and memberwise copies use per-field resets when native release must interleave with authored destruction. The grouped fixture observes a shared field releasing its last owner before the earlier child destructor runs, and checks inline unwind and checked heap replacement. Field-derived inline keyed construction now publishes the record after successful staging. The rollback test preserves an existing destination when an omitted field throws. The [keyed collection pass](../cross_family_ledger.md#keyed-storage-of-inline-records-with-authored-cleanup) owns the remaining hash value callback. [Destructor ordering](../../../destructors_v0_2.md#ownership-and-ordering) · [Grouped construction test](../../../../compiler/tests/compiler_capabilities/owner_construction.phs) |
| Weak `$this` captured during base construction | C++ and LLVM observe an empty lock during the base and derived constructors, a live lock after success, and expiration after failure. The failed replacement leaves the prior owner bound. | Verified in the grouped construction fixture. [Ownership contract](../../../ownership_slice.md#public-api-and-states) · [Publication test](../../../../compiler/tests/compiler_capabilities/owner_construction.phs#L370) |
| Destruction access for unique storage | Empty `unique<T>` storage and signatures could accept an authored or trait-provided non-public destructor. An actual runtime-owned allocation already checked public access. | Fixed during written handle resolution using the same cleanup-access check as allocation, before canonical unique storage is returned. The grouped fixture rejects a private destructor for an empty local and a protected trait destructor for a signature. [Resolution](../../../../compiler/types/resolution.php#L226) · [Cleanup contract](../../../destructors_v0_2.md#destruction-access) |
| Exact-type weak match results | Preparation accepted a match whose value arms had one weak type, while both emitters stopped in shared lowering. | Fixed by routing weak results through the existing selected-arm store. The grouped fixture checks ordered boolean conditions, default selection, a throwing fallback and preservation of an expired observer in the destination. [Match result contract](../../../match_v0_2.md#ordered-boolean-conditions) · [Owner selection lowering](../../../../compiler/05_backend/lowering/owners.php#L437) · [Grouped weak match](../../../../compiler/tests/compiler_capabilities/owner_formation.phs#L84) |
| Expression-qualified static owner assignment and projection | The owner assignment staged its RHS before the qualifier. A failing qualifier allowed RHS effects. LLVM also spelled the address of a static slot as a local SSA operand when a field was projected directly through it. | Fixed. Preparation selects the destination before RHS evaluation. Shared lowering completes the qualifier and releases its temporary before staging the new owner. LLVM formats the checked slot address through its common operand path. The grouped test checks qualifier and RHS failure, old-slot preservation, and direct field projection. [Static qualification contract](../../../static_members_v0_2.md#expression-qualified-properties-and-constants--2026-10-07) · [Preparation](../../../../compiler/04_analyze/prepare/prepare.php#L324) · [Lowering](../../../../compiler/05_backend/lowering/owners.php#L260) · [LLVM emission](../../../../compiler/05_backend/emit_llvm/function.php#L256) · [Grouped tests](../../../../compiler/tests/compiler_capabilities/owner_construction.phs#L448) |
| Constructor and cleanup access with composed or inherited lifecycle | A private trait constructor can be called from its consumer's factory. A protected base destructor can be invoked during child cleanup, and a shared view can keep that child alive. | Verified on C++ and LLVM. Failed shared and unique replacement runs only the trait record's completed member cleanup. In the inheritance case, failed construction destroys the completed base and preserves the previous shared view. Successful final release destroys the child and base in order and expires the weak observer. [Grouped trait construction](../../../../compiler/tests/compiler_capabilities/owner_construction.phs#L539) · [Grouped inherited cleanup](../../../../compiler/tests/compiler_capabilities/owner_construction.phs#L566) |
| Shared result from an async free function | The direct-await probe emits C++. LLVM rejects `shared` at task-result emission. The async contract describes ownership and presence for class-handle results. | Confirmed backend gap. Scope a separate LLVM transport goal after agreeing on delivery, abandonment, and unwind tests. [LLVM emitter](../../../../compiler/05_backend/emit_llvm/unit.php#L137) · [Async contract](../../../async_await.md#v02-direct-call-contract) |
| Calling an ordinary method directly on `unique<T>` | The tested call is rejected in preparation. The unique-upcast contract leaves unique receiver lifetime outside that slice. | Source decision before adding methods. Preserve checked field access on unique receivers. [Unique transfer contract](../../../inheritance_v0_2.md#unique-derivedbase-transfers) |
| `factory()->ownerField = new T()` | The tested owner-valued field assignment is rejected in preparation. The computed-receiver write amendment explicitly covers scalar fields. | Source decision before extending the accepted destination forms. The already-admitted suspending write remains covered. [Writable property preparation](../../../../compiler/04_analyze/prepare/prepare.php#L1613) · [Evaluation contract](../../../expression_evaluation.md#php-scalar-field-stores-through-selected-shared-owners) |
| Readonly union fields and keyed weak views | Preparation accepted a readonly closed-union field and a weak upcast in a field-derived keyed initializer. Both backend commands previously failed in shared lowering. | Fixed. The closed union uses the existing shared slot and call representation. Keyed construction acquires the prepared shared or weak view before storing it. The grouped test covers union forwarding, both guarded arms, intersection proof invalidation, identity and observer expiration. [Shared representation](../../../../compiler/05_backend/lowering/declarations.php) · [Keyed arguments](../../../../compiler/05_backend/lowering/records.php) |
| Required local declared before assignment | A bare required class or interface declaration previously rejected in preparation even when an unconditional assignment preceded every read. | Fixed for ordinary local storage. Preparation tracks possibly empty slots across branching, loop and switch exits, and protected regions. The shared slot is initialized empty and only sees a language-level read after a successful assignment. The Python flavor still requires an initializer for annotated locals. [Required locals](../../../type_use_modifiers.md#required-locals) · [Grouped tests](../../../../compiler/tests/compiler_capabilities/required_owner_initialization.phs) |
| Required local declared before assignment in a generator | Preparation verifies definite assignment inside the producer. Previously, lowering could only activate a slot from an already supplied shared owner. | Fixed on C++ and LLVM. The declaration activates an empty frame slot. A write acquires and checks its source before replacing the slot, and only the declaration advances cleanup depth. Grouped tests cover completion, a paused frame, throwing construction and failed required conversion. [Generator local lowering](../../../../compiler/05_backend/lowering/generators.php) |
| Weak and unique locals across suspension | Preparation admitted weak observation and unique construction or explicit transfer into producer locals. Shared lowering formerly rejected those declarations on both backends. | Fixed for named sources, explicit unique moves, zero-argument construction, weak observation and weak copies. Frame close and lexical exits use the selected slot release policy. Grouped tests check live, expired and empty weak values, unique moves from a capture and a local, replacement, abandonment and unwinding. [Generator fixture](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs) |
| Computed owner sources in a producer | A direct call returning `unique<S>` and `lock($watch)` feeding an inferred local reached lowering and previously failed on both backends. | Fixed for the tested owner expressions over supported frame slots. A synchronous helper borrows those slots and uses ordinary call, ownership and conversion lowering. The frame publishes only a successful result. Tests cover a capture and a local weak observer, a computed yielded owner, a named call that moves a capture before a later argument throws, and reassignment of owner captures. [Grouped fixture](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L452) |
| Projecting a scalar field directly from an owner in a producer | `yield lock($watch)->n;` previously reached scalar lowering and failed in both backends. Named-owner yields used a separate field-load path. | Fixed for integer, bool and byte fields in supported word contexts. Both backends borrow the existing frame bindings and run the ordinary prepared field projection. The grouped fixture checks release of a temporary unique owner before suspension, left-value preservation across a later call with a writable reference, and failure after observer expiration. [Grouped field projection](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L526) |
| Projecting an owning field to yield | A producer yields a present or absent shared field from a captured object. | Both backends use the existing owner-expression helper and publish the selected value through the ordinary output slot. The grouped fixture checks that the consumer keeps the object alive after it clears the field and the temporary cursor is destroyed on break. It also checks expiry after the consumer releases its copy, and completion after yielding absence. [Grouped generator output](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L1134) |
| Numeric compounds and updates on an owner field in a producer | The generator preparation accepts these existing field operations. Both backends previously stopped while lowering the statements. | Fixed. The resume state borrows existing frame slots into the ordinary field worker. Grouped tests cover every admitted integer compound operator, width-preserving byte arithmetic, float multiplication, prefix/postfix snapshots, and a for-header update through continue. A shared RHS rebind still writes to the original owner. Empty-owner failure skips the RHS, and throwing RHS effects survive without write-back. Unsafe unique RHS transfers still reject in preparation. [Grouped field writes](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L579) |
| Plain assignment and weak field reset in a producer | `$record->n = 8` and `unset($owner->watch)` parse and reject at the current generator statement allowlist in preparation. | Admission decision before implementation. The grouped test retains the plain assignment diagnostic. Ordinary functions have their existing assignment and reset paths. |
| String field append and value projection in a producer | `yield $record->text` and compound string assignment go through preparation. String field yields previously failed in both emitters' shared lowering. | Fixed. The helper uses ordinary string append and store rules, preserving the old receiver and string through RHS effects. A string projection takes an initialized destination slot and copies the field while its owner is alive. Tests exercise locals and yielded values, including a temporary unique owner. [Grouped string field operations](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L665) |
| Projected string keys in a producer | `yield $owner->key => $owner->n` previously stopped in shared lowering. | Fixed. Literal keys, frame strings and projected fields use the same string store as yielded values. The grouped fixture checks that a value call cannot change the already copied key, an expired observer fails before value evaluation, a discarded key still evaluates, and a literal-key provider compiles in its own unit. [Grouped keyed outputs](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L731) |
| Weak values in a keyed producer | Preparation accepted a weak output with an explicit integer or string key. Publication had an output-kind check disallowing both keys for weak values. | Fixed. Key storage is independent of observer output storage. Both backends verify a live weak value with a projected string key and an expired nonempty value with an integer key. [Grouped keyed observers](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L748) |
| Synchronous calls with owner parameters from a producer | An ordinary direct call taking a writable owner reference or a by-value owner reached the scalar-only cursor binder and failed in both backends. | Fixed using ordinary signature binding in the resumable computation. The grouped fixture checks the original reference slot, omitted scalar defaults, and destruction of a unique argument moved before a later named argument throws. [Grouped keyed producer calls](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L731) |
| Owner comparisons and conditions in a producer | Prepared owner presence and identity comparisons and direct shared-owner truth reached generator lowering and failed. | Fixed. A resumable condition uses ordinary prepared identity, presence and short-circuit evaluation. Tests cover a local bool snapshot, live identity, emptiness after reset, and both skipped lazy RHS cases. [Grouped owner branches](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L798) |
| Owner-receiver calls and checked type tests in a producer | Shared class methods, observer `is_empty()` and polymorphic `instanceof` previously stopped in both backends after preparation. | Fixed. The resume-state helper borrows frame slots and uses ordinary method, interface and checked-object lowering. Grouped tests preserve a derived receiver across argument rebinding, dispatch through an interface, distinguish an empty observer from an expired one, and produce string keys and values from methods. [Grouped receiver operations](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L843) |
| Nullsafe receiver calls in a producer | Preparation admits a discarded nullsafe call and scalar coalescing of a nullsafe result. Cursor lowering did not execute either route. | Fixed. The ordinary present-branch worker skips arguments and the call on absence. The grouped fixture checks present execution, skipped arguments, scalar fallback and the ordinary checked empty-receiver failure. [Grouped nullsafe calls](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L868) |
| Implicit narrowing and composite captures in a producer | A direct polymorphic test executes, but using a derived-only field through the tested binding still rejects. Preparation excludes producers from implicit guard narrowing. It also rejects union and intersection captures as nonordinary parameter contexts. | Preserve those preparation boundaries. The verified explicit checked cast after `instanceof` gives a typed owner that can survive successive yields. [Guard selection](../../../../compiler/04_analyze/prepare/prepare.php#L1099) |
| More than one owner capture or an omitted trailing default | A producer taking more than one owner reached publication and failed. A leading owner followed by an omitted int64 default previously failed at caller lowering. | Fixed for lists of owner handles and int64. Ordinary call binding stages arguments and defaults before frame allocation. The stage releases a moved unique owner if a later argument throws. After allocation, the frame takes staged owners into slots indexed by parameter and releases them after frame locals in reverse parameter order. Grouped tests cover completion or abandonment, mutation of captures, and a frame closed before first advance. [Capture lowering](../../../../compiler/05_backend/lowering/generators.php) · [Grouped tests](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L940) |
| Mixed owner captures with a string or bool parameter | Preparation admitted both types in producer signatures with an owner. The packed capture path previously stopped in publication. | Fixed on C++ and LLVM. Strings move from guarded call arguments to the frame's initialized storage and are dropped on close. Boolean captures use normalized word storage. The grouped fixture checks by-value independence, resume, defaults, and argument failure. [Grouped tests](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L1011) |
| Owner capture with another numeric parameter | PHS signatures combining an owner with a narrow integer or binary64 passed preparation and previously stopped in publication. | Fixed on C++ and LLVM for the published numeric scalar family. Narrow integers retain the ordinary normalized word representation. Binary64 slots retain the exact bits and designate addressable storage for native and reference calls. Resumed operations consume the ordinary prepared comparison, conversion, update and call rules. [Grouped numeric captures](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L1065) |
| Source task abandonment with owner arguments | Binding a task to a local reaches preparation and rejects with `Async call requires await`. | The source contract permits direct await or the blocking bridge and defers task variables and cancellation. The existing scalar-result tests cover owner argument cleanup on completion and failure. Native owner-result task transport remains a separate slice. [Async contract](../../../async_await.md#v02-direct-call-contract) |
| Unique iterator output | A producer declaring `Iterator<unique<S>>` with `yield move($owner)` reaches publication and is rejected on both backends. A direct foreach consumer separately rejects an implicit copy of its named unique element. | Clarify output transfer and consumer binding together before broadening publication. This does not affect a unique owner held by the producer across scalar yields. |
| Named stored adapter returning an owner | The LLVM adapter acquired a returned weak observer, retained it again for the caller and omitted cleanup for the temporary. LeakSanitizer reported the observer's control allocation. | Fixed. The adapter uses a cleanup region around the staged call result, so the existing owner return edge releases the temporary. The grouped fixture checks the emitted LLVM release and observes the same weak value through C++ and LLVM. [Adapter lowering](../../../../compiler/05_backend/lowering/callables.php) |
| Weak null defaults | The written contract allows null defaults for copyable handles. Preparation previously rejected `weak<T> $watch = null`. | Fixed by using copyability and the destination's empty-state policy. Omission constructs an empty weak slot. PHS, C++, JS and Python probes execute on both backends. PHS, C++ and JS use `lock()` to observe absence. Python uses `is_empty()`; the free `lock()` spelling was unavailable in the tested Python program. [Default preparation](../../../../compiler/04_analyze/prepare/functions.php#L505) · [Owner defaults contract](../../../type_use_modifiers.md#owning-and-observing-handles) |
| An omitted owner argument that the callee reassigns | A direct call created an empty argument slot without a cleanup guard. A local closure with a weak null default attempted to evaluate the owner conversion as a scalar constant. | Fixed. The local signature records the prepared empty-owner default, and direct and closure calls materialize it with the ordinary owner guard. The destructor runs before the next caller statement even when the argument slot began empty. [Grouped default test](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs) · [Default argument lowering](../../../../compiler/05_backend/lowering/calls.php#L891) |
| Fresh object defaults on local PHP callables | Preparation accepted a concrete `new T()` default on a local block closure or arrow. Both emitters previously failed when the caller omitted that argument. | Fixed by using the declared lambda parameter and the ordinary shared argument lowering. Omission constructs a fresh object after supplied arguments. A supplied object skips construction. A throwing default cleans up the earlier staged unique argument before the handler, and never enters the closure. [Call contract](../../../compiler_entry_v0_2.md#trailing-parameter-defaults) · [Grouped tests](../../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs#L299) |
| Owner comparison | Condition lowering previously inspected the source type pair for presence and shared identity. | Preparation selects the operand for presence or selects allocation identity. Lowering still dispatches the native exception storage separately from ordinary owner slots. The grouped fixture compares class and interface views as well as distinct, equal-valued allocations. [Comparison lowering](../../../../compiler/05_backend/lowering/selection.php#L193) |
| Strong-handle conditions and presence probes | The written contract admits `isset` for shared and unique handles and gives conditions and negation the same presence meaning. Preparation previously rejected both `isset` cases and unique conditions. | Fixed on C++ and LLVM. Shared and unique implement the presence capability. Conditions, `isset`, and null comparisons borrow lvalue slots and guard produced owners. Weak conditions and probes still reject, along with strong-handle `empty`. Indexed probes use the existing entry-lookup path. [Presence contract](../../../count_empty_isset_contract.md#v02-ownership-handle-admission) · [Capability](../../../../compiler/types/struct.php#L981) · [Observation lowering](../../../../compiler/05_backend/lowering/owners.php#L342) · [Grouped tests](../../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs#L272) |
| Weak full ternary with an admitted view | Inference rejected `weak<Derived>` and `weak<Base>` as different results. Full ternary already permits same-family weak upcasts. | Fixed by using the existing supplied-type join and attaching each prepared arm conversion. A successful lock, an empty observer and an expired observer remain distinct. The PHS return context keeps its declared destination conversion. [Selection contract](../../../conditional_expression_matrix.md#v02-shared-handle-joins) · [Ternary preparation](../../../../compiler/04_analyze/prepare/prepare.php#L2000) |
| Observation and locking of computed handles | Preparation admitted nullsafe, ternary and coalescing shared inputs to `weak()`, and a selected weak input to `lock()`. Lowering attempted to resolve these values as slots. A field reached through a temporary receiver could also keep that receiver past the observing expression. | Fixed by borrowing stable slots and staging produced handles in the ordinary cleanup region. Grouped C++ and LLVM tests distinguish empty and expired observers, check a temporary receiver's release, and lock a temporary observation while its strong operand is alive. [Observer contract](../../../type_use_modifiers.md#owning-and-observing-handles) · [Operand transport](../../../../compiler/05_backend/lowering/owners.php#L335) · [Grouped tests](../../../../compiler/tests/compiler_capabilities/managed_field_writes.phs#L250) |
| Indexed replacement with a shared view | A derived-to-base required view in an integer-keyed hash and a nullable view in a string-keyed hash passed preparation, then hit a narrower lowering allowlist than hash literals or vectors. | Fixed by sharing the owner-slot conversion check and staging hook across keyed and positional storage and instance fields. Presence failure leaves the existing entry in place. [Hash write](../../../../compiler/05_backend/lowering/hashes.php#L909) · [Upcast contract](../../../inheritance_v0_2.md#shared-derivedbase-upcasts) |
| Writable traversal of ordinary owner collections | Preparation granted a lexical writable element. Lowering rejected shared and weak vectors and ordinary weak-valued hashes; C++ also needed to project the handle from a shared-valued identity hash entry. | Fixed by reusing the checked positional slot and keyed entry binding. The ordinary weak hash adapter takes the address of the stored observer pointer. It does not lock or skip expired values. [Sequence lowering](../../../../compiler/05_backend/lowering/sequences.php#L329) · [Weak hash adapter](../../../../compiler/05_backend/emit_llvm/native/hashes.cpp#L609) |
| Named callbacks with weak or unique components | Preparation accepted ordinary handle signatures. Signature lowering rejected weak and unique inputs or results before either emitter ran. | Fixed. Named callbacks use the same ABI kind and passing modes as direct calls. The grouped fixture checks weak observation, unique transfer, exact reference returns, and cleanup when a later argument throws. Closure-frame signatures retain their existing scope. [Callback lowering](../../../../compiler/05_backend/lowering/callables.php#L18) |
| Copyable local and owned captures, and borrowed local captures | The parser records explicit PHP block captures and the local collector records implicit arrow captures. Preparation resolves each capture to its enclosing slot and applies copyability and original access mode. Lowering previously rejected a local by-value shared or weak handle, a lexical unique borrow, and a weak field in an owned callable environment. | Fixed using ordinary owner snapshots and slots. A readonly borrow stays a view. An escaping weak capture uses the same environment field cleanup as an ordinary weak record field. Both emitters preserve repeated invocation, snapshot identity, expiration, and release. [Closure contract](../../../compiler_entry_v0_2.md#owned-callables-in-locals-functions-methods-and-properties) · [Capture preparation](../../../../compiler/04_analyze/prepare/prepare.php#L3589) · [Capture lowering](../../../../compiler/05_backend/lowering/callables.php#L148) |
| Owner components in owned callable signatures | Preparation admitted an owned arrow with `function<bool(weak<Item>)>` and an ordinary named shared-input function adapted to `function<int(shared<Item>)>`. Shared lowering rejected them at signature selection and in the named erasure adapter. | Fixed. Concrete closures and named adapters use the ordinary synchronous owner ABI. A caller stages arguments and preserves same-origin references. Named adapters forward the same slots and release an acquired result after handing the returned value to the caller. [Signature lowering](../../../../compiler/05_backend/lowering/callables.php#L18) · [Named erasure adapter](../../../../compiler/05_backend/lowering/callables.php#L212) |
| Presence variance at a virtual or interface method | Two storage types with the same payload could pass between ordinary calls, but override preparation rejected any presence difference. | Fixed. Preparation uses the existing directional shared-view test. A required source can feed an optional destination. An optional source cannot feed a required destination through dispatch adaptation. References stay invariant. Both emitters preserve allocation identity when calling through a base or interface view. [Presence contract](../../../type_use_modifiers.md#required-and-optional-objects) · [Compatibility check](../../../../compiler/04_analyze/prepare/methods.php#L170) |
| Single owner argument to a generator | Function preparation admits an ordinary by-value argument, but cursor publication previously rejected weak and unique captures. The single shared capture path omitted the prepared argument conversion. | Fixed. The lowered cursor records the existing owner slot and release kind. Caller lowering applies the prepared conversion before opening the frame. Both emitters transfer the acquired slot into the frame and use its release policy at close. [Generator contract](../../../generators_v0_2.md#bounded-v02-contract) · [Publication](../../../../compiler/05_backend/lowering/publication.php#L128) · [Cursor lowering](../../../../compiler/05_backend/lowering/generators.php#L725) |
| Leading owner and trailing integer captures | C++ could place one shared owner and trailing integers in separate storage. LLVM rejected that frame, and publication rejected weak and unique as its leading argument. | Fixed. Packed frames use parameter-indexed slots for owners and int64. Both emitters stage arguments in written order. If a later expression fails, the guard destroys the staged move. If an earlier expression fails, the source slot stays bound. [Caller lowering](../../../../compiler/05_backend/lowering/generators.php#L754) · [LLVM cursor open](../../../../compiler/05_backend/emit_llvm/function.php#L157) |
| Static and namespace storage | An optional class static field initialized with null emits on both backends. The namespace-global literal resolver does not resolve the tested optional class or weak payload spelling. Parsing rejects `new` as a namespace-global initializer. | Keep type-owned static evidence. Admission of empty owner globals and general constructor initializers needs a separate scope decision with publication and teardown coverage. [Literal resolver](../../../../compiler/04_analyze/prepare/literals.php#L67) · [Global contract](../../../namespaces_v0_2.md#explicit-globals) |

Minimal form of the original construction regression:

```php
struct Item {
    public int $n;
    public function __construct(int $n) { $this->n = $n; }
    public function __destruct() { echo $this->n; }
}
$item unique<Item> = new Item(7);
```

The measured failing fixture also tries a throwing replacement after the
successful construction. Its expected output proves that the failed object's
destructor body never runs and the old object's destructor runs once.

## Settled-contract goal progress

- Construction rollback, prepared owner/null comparison, and copyable owner
  defaults have grouped C++ and LLVM regression coverage.
  [Construction test](../../../../compiler/tests/compiler_capabilities/owner_construction.phs) · [Call and presence test](../../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs)
- A wider dev002 selection passed 24 owner-related tests, including methods,
  reference returns, weak and unique upcasts, weak hash and weak-key map behavior,
  and ownership in `foreach` type guards. Incremental constructor edits,
  provider deletion, and fresh-equivalent recovery passed for PHS, C++, JS,
  and Python callers.
- The default dev002 suite passed 943 of 968 tests with the same 25 failures
  as the pre-goal baseline. The construction rollback fixture passed on both
  backends with AddressSanitizer and leak detection on dev002. The grouped
  capture and generator fixture ran both backends in 1.94 seconds in the
  focused run with the construction and formation fixture.
  It also passed with AddressSanitizer and leak detection after disabling the
  allocator-mismatch check. The dev002 libc++ SDK reproduced that mismatch in
  a standalone C++ program that threw and caught `std::runtime_error`.
- Direct `switch` and subject-form `match` require constant-label dispatch.
  An owner guard belongs in a condition, such as a PHP `match (true)` arm.
  Owner access through a typed payload still follows the payload's own operation
  rules. [Switch preparation](../../../../compiler/04_analyze/prepare/prepare.php#L672) · [Match preparation](../../../../compiler/04_analyze/prepare/prepare.php#L2214)
- Incremental re-preparation changed an owner identity comparison to a presence
  test and recovered after provider deletion for PHS, C++, JS, and Python
  callers. Changing a weak alternative's ancestry to an unrelated base
  rejected preparation, retained the emitted bundle, and recovered to fresh
  output after the ancestry was restored.
- Named callback provider edits, deletion and fresh-equivalent recovery
  passed for PHS, C++, JS and Python callers. The checked replay included a
  direct call in the same body because the retention inspector rejects an
  empty watcher bucket for a body containing only an indirect call. That
  inspector condition also reproduces with an existing shared callback.
- The static case checks that a stored optional class owner survives until
  clearing and that an expression-qualified unique temporary is destroyed
  before the first argument runs. The latter runs through the same declared
  type selection as lexical and empty-handle qualifiers.
- A provider edit from shared to weak re-prepared a dependent closure capture.
  An edit from shared to unique re-published a generator's captured parameter
  and re-prepared its caller. Provider deletion matched the fresh diagnostic
  and kept the published output. Restoring each provider reproduced the fresh
  C++ output byte for byte with PHS, C++, JS, and Python entry units. Explicit
  block captures in these probes are written in PHS. The generator test repeated
  the edit with a trailing integer capture. A separate two-unit C++ and LLVM
  probe moved that cursor to a consumer and observed the output `95D`, with the
  destructor running after both results.
- The indexed fixture passed in 1.87 seconds in isolation on dev002 after its
  LLVM runner bundled the native hash and vector helpers into one test
  translation unit. Separate compilation previously took 3.12 seconds in
  isolation. Thirteen related tests passed in the same dev002 run.
- A named function bound to a stored owner callable was edited, deleted, and
  restored from a separate unit. Preparation, diagnostics, and recovered C++
  output matched a fresh build for PHS, C++, JS, and Python entry units.
- Changing an inherited signature from a presence-adapted slot to an exact
  slot also recovered to fresh output. Deleting its base declaration raised
  the expected diagnostic and preserved the published bundle. A dirty
  dependent body's previous local type held the retired base declaration
  until recovery. The same retention reproduces in an exact-slot control,
  where presence adaptation is never used. The existing failure-cleanup
  policy keeps dirty preparation facts until the body can be prepared again.
  [Failure cleanup](../../../../compiler/docs/failure_cleanup.md)
- The indexed and local owner tests include weak expiration after self-copy
  and self-transfer through two reference parameters aliasing the same
  unique slot. Both backends preserve the original allocation and the distinct
  empty and expired states. [Grouped owner writes](../../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs)
- A provider edit changed the value written by a borrowed foreach element,
  an incompatible return type and provider deletion matched fresh diagnostics,
  and restoration produced byte-identical fresh C++ output. The PHS loop was
  called through PHS, C++, JS, and Python entry units.
- Editing and deleting a cross-unit cleanup function used by a fieldless
  destructor matched fresh builds and diagnostics. Restoring it recovered
  byte-identical fresh C++ output through PHS, C++, JS, and Python entry units.
- In the inherited-construction dev002 run, the construction, indexed/traversal,
  and managed field/async fixtures passed in 1.82, 2.00, and 1.84 seconds in
  isolation.
  The three fixtures also passed AddressSanitizer and leak detection using the
  allocator-check setting described above.
- Removing a nested inline member's destructor changed the dependent owner's
  completion layout. Preparation and C++ output matched fresh builds after
  editing and restoring the provider for PHS, C++, JS, and Python entry units.
  Deleting the provider preserved the published output and produced the fresh
  diagnostic. The retention inspector still found the old declaration through
  a dirty dependent body until restoration.
- The dev002 construction, boxed record decoder, and embedded and sibling
  LLVM record hash tests passed after the decoder kept completion slots out
  of the source schema and both C++ record emitters handled the internal fields.
  The default suite passed 943 of 968 with the same 25 failures as the previous
  run. The grouped fixture also checks nested rollback for both owner modes.
  This fixture passed in 1.97 seconds in isolation, then passed AddressSanitizer,
  UndefinedBehaviorSanitizer, and leak detection with the allocator-check
  setting described above.
- An edit adding a field to the shared provider for both nested branches changed
  the dependent layout. The resident and fresh outputs matched through the edit
  and restoration for PHS, C++, JS, and Python entry units. Provider deletion
  preserved the last published output and produced the same diagnostic as a fresh
  build. The inspector still reported the known retired root until recovery.
- The nested sibling patch kept the dev002 default suite at 943 of 968 with
  the same 25 failures. The final grouped fixture, including the last-owner
  release ordering assertions, passed in 1.91 seconds in isolation and passed
  AddressSanitizer, UndefinedBehaviorSanitizer, and leak detection with the
  allocator-check setting described above.
- An edit to the authored leaf of a mixed native and authored layout changed
  the dependent C++ output. Edits and restoration matched fresh output for
  PHS, C++, JS, and Python entry units. Provider deletion matched the fresh
  diagnostic and preserved the published output, with the same retained
  dirty declaration root until recovery.
- An implicit outer record with the mixed layout crossed a synchronous by-value
  result and parameter on C++ and LLVM. Both preserved the field value and
  ran four leaf destructors across the two completed snapshots. A separate
  shared keyed construction probe ran three leaf destructors for its staged
  value and two copied children on both backends.
- Inline keyed staging uses the same declaration order for copied and defaulted
  fields. On success the temporary scope releases the argument snapshots and
  leaves the destination live. On failure it releases completed subobjects and
  keeps the previous assignment destination. The grouped fixture checks both
  paths on C++ and LLVM. A direct keyed return and by-value consumer verified
  the explicit field and the default field on both backends. Changing, deleting,
  and restoring a keyed field's provider through PHS, C++, JS, and Python entry
  units matched the fresh output and diagnostic checks, including preservation
  of the previous publication on failure. The known dirty declaration root
  remained until recovery.
- The final mixed-layout dev002 suite passed 943 of 968 with the same 25
  failures. The grouped construction fixture passed in 2.01 seconds in
  isolation, then passed AddressSanitizer, UndefinedBehaviorSanitizer and
  leak detection with the allocator-check setting described above.
- The keyed staging dev002 run passed 943 of 968 with the same 25 failures.
  The grouped construction fixture passed in 1.97 seconds in isolation and
  passed AddressSanitizer, UndefinedBehaviorSanitizer and leak detection with
  the allocator-check setting described above.
- An edit to the payload provider of a borrowed owner field matched fresh
  C++ output through PHS, C++, JS, and Python callers. Deletion produced the
  fresh diagnostic and preserved the published output. Restoration matched
  fresh output. The known dirty declaration root persisted until recovery.
- Direct writable borrows through inline and unique receivers reject in
  preparation under the current whole-field borrow rule. A weak field without
  a written initializer starts empty. A written `= null` on a weak field
  rejects in preparation. The documented allowance for weak parameter defaults
  is a separate context.
- The direct field fixture passed in 2.51 seconds in isolation on dev002, and
  passed AddressSanitizer, UndefinedBehaviorSanitizer and leak detection with
  the allocator-check setting described above. The existing scoped field borrow
  and weak field reset tests passed. The dev002 default suite passed 943 of 968
  with the same 25 failures.
- An edit to a declared union arm's field default matched fresh C++ output
  through PHS, C++, JS, and Python callers that read a readonly union field
  and lock an upcast weak observer. Deletion matched the fresh diagnostic and
  preserved the published output, and restoration matched fresh output. The
  existing retired-root limitation was observed on deletion. The
  interface-bearing probe also found that the retention inspector attempts to
  read a body from abstract interface declarations; the provider replay used
  concrete class arms. The grouped runtime fixture includes interface dispatch
  on C++ and LLVM.
- All six existing view, dispatch and selection checks passed on dev002. The
  grouped view fixture passed AddressSanitizer, UndefinedBehaviorSanitizer and
  leak detection with the allocator-check setting described above. After adding
  intersection dispatch, the isolated run took 3.10 seconds. Combining the
  three independent diagnostics into one preparation run reduced it to 2.78
  seconds. The default suite passed 943 of 968 with the same 25 failures.
- Required-local probes executed on both backends from PHS, C++, and JS authored
  declarations. The Python parser still requires an initializer on annotated
  locals. Python entry units can call a PHS function with the new flow. Editing
  its cross-unit provider from a required to an optional result, deleting it,
  and restoring it matched fresh C++ output and diagnostics for all four entry
  flavors. The deleted provider left the prior output published.
- The dev002 default suite passed 944 of 969 after registration of the grouped
  required-local fixture, with the same 25 failures. The new fixture checks
  first-assignment failure, branch and switch joins, lazy edges, loop transfers,
  catch and finally entry, and alias, reference and capture admission. The
  final fixture passed in 1.68 seconds in isolation, then passed AddressSanitizer,
  UndefinedBehaviorSanitizer and leak detection with the allocator-check setting
  described above.
- Instance and static callable fields now have a permanent grouped witness for
  shared inputs, consumed unique inputs and weak results. The callable snapshot
  survives field replacement during a later argument. The absent nullsafe
  callable evaluates its unique argument before reporting failure and releases
  the argument on unwind. A cross-unit field rename, deletion and restoration
  matched fresh C++ output and diagnostics for all four entry flavors.

### PHS case evidence

These are executable witnesses for the affected rules in the
[PHS capability index](../phs-conformance-matrix/capabilities.tsv). They
exercise the stated partitions and both emitters. The expected-stage TSVs
remain the source-contract reference. [Twelve supplemental PHS probes](../phs-conformance-matrix/owner-source-cases.tsv) now pin the first failing stage and diagnostic, or successful C++ and LLVM emission, for C07.nominal-view, S04.named-data, S07.weak-state and S08.finally-cleanup. The [dev002 replay](../phs-conformance-matrix/evidence/owner-source-current.jsonl) complements the grouped runtime cases below.

| Matrix rules | Admitted evidence and rejected boundary |
|---|---|
| T07, T09, S07, D03 | Cross-unit aliases resolve to the original nominal owner types. Grouped declaration tests cover invalid nesting, arity and missing payloads, directional presence variance, and the generic `Copyable` gate. [Formation and variance](../../../../compiler/tests/compiler_capabilities/owner_construction.phs) · [Generic and callable evidence](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs) |
| T07, T09, D03 | The parser retains imported aliases separately from written owner payload names. File-local type lookup maps an alias to the existing nominal key, and preparation watches that key and selects the record-owned shared, weak or unique type. No runtime module grant is needed for an authored application payload. Both emitters preserve allocation identity across a C++ shared signature and a JS weak signature. A Python signature consumes the bare root-namespace unique payload. Rooted PHS lookup bypasses the alias, and equal field layouts cannot satisfy an exact owner reference. A field rename in an imported payload, provider deletion and restoration matched fresh diagnostics and C++ artifacts with all four entry flavors. Direct qualification within type arguments is parsed only in PHS. [Type syntax](../../../../compiler/03_parse/parser.php#L1445) · [Alias lookup](../../../../compiler/03_parse/structures/source.php#L397) · [Stable nominal dependency](../../../../compiler/types/resolution.php#L295) · [Grouped formation](../../../../compiler/tests/compiler_capabilities/owner_formation.phs) |
| T07, S08.finally-cleanup, D03 | The parsed unique type reference retains its nominal payload. Common resolution watches that payload and checks its composed destructor before publishing the canonical unique type. Shared-view cleanup stays with the concrete allocation and reaches the ordinary destructor worker in both emitters. Editing a cross-unit trait destructor from public to private, deleting it and restoring it matched fresh diagnostics and recovered C++ artifacts with all four entry flavors. Written unique signatures in each flavor also agreed on admission for both backends. [Type syntax](../../../../compiler/03_parse/parser.php#L1445) · [Type and symbol resolution](../../../../compiler/types/resolution.php#L226) · [Preparation and layout cleanup check](../../../../compiler/types/struct.php#L846) · [Grouped tests](../../../../compiler/tests/compiler_capabilities/owner_construction.phs#L539) |
| T07, S04.named-data, S08.finally-cleanup, D03 | An implicit child destructor admits shared and unique ownership even when its base destructor is protected. A qualified checked cast reached that same shared allocation through a weak observer on both emitters. A private keyed constructor is available inside its own factory; a call from outside that scope rejects. A source factory still needs public destruction access for an allocation. Changing a protected base destructor to private in a separate source, deleting the provider and restoring it matched fresh diagnostics and C++ artifacts with all four entry flavors. [Destruction access](../../../destructors_v0_2.md#destruction-access) · [Base access preparation](../../../../compiler/types/struct.php#L289) · [Grouped visibility](../../../../compiler/tests/compiler_capabilities/owner_formation.phs#L14) |
| O06, C07.nominal-view, S05 | Parsing retains the operand and qualified target of the type check. Preparation resolves the canonical shared view and watches both ancestry chains. Lowering uses the prepared relationship to choose a presence check or a runtime identity lookup. A type test borrows an existing slot or guards a produced operand through the check. A cast stages its owner and transfers it only after the check succeeds. Grouped C++ and LLVM tests cover static slots, upward success, absent and mismatched failure, destination preservation and destructor order. LLVM IR verification confirms presence uses a direct pointer comparison for tests, and only the dynamic cast carries a target identity. Changing a cross-unit cast operand from optional base to optional derived, deleting the provider and restoring it matched fresh diagnostics and C++ artifacts with all four entry flavors. [Preparation](../../../../compiler/04_analyze/prepare/object_access.php#L10) · [Lowering](../../../../compiler/05_backend/lowering/object_access.php#L107) · [Grouped casts](../../../../compiler/tests/compiler_capabilities/owner_formation.phs#L14) |
| O06, C07.nominal-view | Shared identity survives class, interface and intersection views. Explicit casts use prepared runtime identities. Separate PHS probes reject an unrelated typed assignment and a derived slot passed by mutable reference to a base parameter in preparation for both backends. [Grouped identity witness](../../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs#L155) |
| C07.nominal-view, F05, S06–S08 | One slot supplies a narrowed by-value argument and an exact writable base reference in the same call. Preparation binds both from the declared shared slot, consumes the narrowed fact for the value, and invalidates the proof after binding the writable reference. Both emitters snapshot the value before the call. Clearing the source slot inside the callee leaves the selected object available through the value argument, and release at return expires the observer. Preparation rejects derived-only access after the call or implicit narrowing when a writable alias already exists. Changing the callee from a value parameter to a writable reference, deleting the provider and restoring it matched fresh diagnostics and C++ artifacts with all four entry flavors. [Guard selection](../../../../compiler/04_analyze/prepare/prepare.php#L1102) · [Reference invalidation](../../../../compiler/04_analyze/prepare/prepare.php#L3156) · [Grouped guarded call](../../../../compiler/tests/compiler_capabilities/owner_formation.phs#L58) |
| O06, S05, S07.weak-state | Match retains written condition and result order. Preparation requires the exact canonical weak type in each value arm. Lowering writes only the selected observer and uses the ordinary weak retain/release path in both emitters. Editing a cross-unit weak result to a different payload, deleting the provider and restoring it matched fresh diagnostics and C++ artifacts with all four entry flavors. [Match contract](../../../match_v0_2.md#ordered-boolean-conditions) · [Selection preparation](../../../../compiler/04_analyze/prepare/prepare.php#L2201) · [Selected-arm lowering](../../../../compiler/05_backend/lowering/selection.php#L333) · [Grouped weak match](../../../../compiler/tests/compiler_capabilities/owner_formation.phs#L84) |
| C07, S03, S05 | A ternary joining an optional derived owner with a required base produces the optional base. Preparation retains both arm conversions and the required check at the receiving return or assignment. Both emitters evaluate one arm. A selected absent result fails before replacing the current owner, which remains visible from the finalizer. A successful return accepts either the present derived view or the base fallback. Changing a cross-unit return from required to optional, deleting the provider and restoring it matched fresh diagnostics and C++ artifacts with all four entry flavors. [Selection contract](../../../conditional_expression_matrix.md#v02-shared-handle-joins) · [Prepared selection](../../../../compiler/04_analyze/prepare/prepare.php#L2094) · [Checked assignment](../../../../compiler/05_backend/lowering/owners.php#L303) · [Grouped runtime](../../../../compiler/tests/compiler_capabilities/required_owner_initialization.phs#L80) |
| S04.named-data | The parser keeps literal labels and values in written order. The authored data class supplies the public field signature. Preparation binds labels against that signature, watches the record declaration and rejects unknown, duplicate and missing required inputs after parsing and symbol collection. Lowering stages the prepared field arguments before publishing the replacement. Both emitters preserve written evaluation order. A later throwing input releases the earlier staged owner and preserves the old allocation and its field. A successful replacement retires both old allocations. Renaming a required field in another source, deleting the provider and restoring it matched fresh diagnostics and C++ artifacts with all four entry flavors. [Literal syntax](../../../../compiler/03_parse/parser.php#L1869) · [Field signature](../../../../compiler/types/struct.php#L328) · [Preparation](../../../../compiler/04_analyze/prepare/prepare.php#L2061) · [Argument staging](../../../../compiler/05_backend/lowering/records.php#L173) · [Grouped runtime](../../../../compiler/tests/compiler_capabilities/owner_construction.phs#L217) · [Grouped rejections](../../../../compiler/tests/compiler_capabilities/run.py#L150) |
| S03, S06–S08 | Shared and weak copy assignment preserve the same slot through aliases, including an expired weak observer. Unique self-transfer directly and through two reference parameters bound to the same slot preserves the payload. Shared and weak replacement retain the incoming handle before releasing the old one. Unique replacement takes from the source slot before looking at the old destination, which may be that same slot. Releasing the two strong owners then runs each destructor once. [Lowered write](../../../../compiler/05_backend/lowering/owners.php#L398) · [Native slot operations](../../../../compiler/05_backend/native/owner_support.hpp#L117) · [Self-transfer contract](../../../type_use_modifiers.md#owning-and-observing-handles) · [Grouped runtime](../../../../compiler/tests/compiler_capabilities/owner_construction.phs#L243) |
| S03–S05, S07–S09 | Construction and replacement cover partial rollback and weak publication. The grouped slot tests cover failed write-back, view assignment, live/expired weak states, and owner coalescing for vectors and hashes. [Construction](../../../../compiler/tests/compiler_capabilities/owner_construction.phs) · [Indexed storage](../../../../compiler/tests/compiler_capabilities/owner_collection_storage.phs) |
| S05, S06, S08 | Parsing retains the expression qualifier for a static member write. Preparation validates its declared type and records destination order. Lowering completes the qualifier and drops its unique temporary before RHS evaluation, stages the RHS, then commits the owner store. A failure from either side preserves the old owner, and qualifier failure skips the RHS. Both emitters can project a field from the stored owner. A cross-unit static visibility edit, provider deletion and restoration matched fresh diagnostics and C++ artifacts with four entry flavors. [Qualified AST](../../../../compiler/03_parse/structures/common.php#L228) · [Grouped static behavior](../../../../compiler/tests/compiler_capabilities/owner_construction.phs#L448) |
| S08.finally-cleanup, S09 | A type-owned optional shared slot retains its allocation after the function assigning it returns. A separate local expires before the entry resumes, and the static owner expires once at shutdown. The declaring unit emits the owner cleanup guard in C++ or registers the drop in LLVM. The grouped fixture observes both order and exactly-once destruction across units. [C++ static cleanup](../../../../compiler/05_backend/emit_cpp/unit.php#L389) · [LLVM static cleanup](../../../../compiler/05_backend/emit_llvm/unit.php#L358) · [Grouped shutdown test](../../../../compiler/tests/compiler_capabilities/owner_formation.phs#L102) |
| S07.weak-state | An observer acquired in construction locks to the same allocation after publication. Failed replacement preserves that identity and leaves the new observer expired. A copied observer distinguishes liveness from expiration after the last strong release. [Publication](../../../../compiler/tests/compiler_capabilities/owner_construction.phs#L370) · [Observer capture](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L19) |
| S07.weak-state, O06, F05 | The parser retains the weak or lock operand. Preparation selects the canonical observer or shared type for its resolved payload. Lowering observes the selected slot or holds a produced handle through the operation, and both emitters release it through the ordinary cleanup region. A nullsafe call probe skipped arguments on absence, retained the original receiver through argument rebinding, and preserved the old observer after a throwing argument. Changing a cross-unit nullsafe method from a required to an optional result, deleting it and restoring it matched fresh C++ artifacts and diagnostics for all four entry flavors. [Ownership AST and preparation](../../../../compiler/03_parse/structures/structs.php#L628) · [Nullsafe receiver guard](../../../../compiler/05_backend/lowering/methods.php#L12) · [Grouped runtime evidence](../../../../compiler/tests/compiler_capabilities/managed_field_writes.phs#L250) |
| S07, B05.yield-close | The parser retains `isset` as a presence node, with its operand bound in the ordinary local, field or reference-result scope. Preparation uses the strong-handle capability. Lowering preserves lvalue storage identity, evaluates produced owners once and releases them before the next statement. Both backends verify direct calls, field slots, moved and reference-returned unique values, and presence checks on suspended frames. A provider edit, deletion and restoration matched fresh C++ artifacts and diagnostics for all four entry flavors. [Parser](../../../../compiler/03_parse/parser.php#L2632) · [Preparation](../../../../compiler/04_analyze/prepare/prepare.php#L2648) · [Grouped generator checks](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L819) |
| F04, F05, F07, S08 | Instance and static callable fields use the same prepared signature and scoped indirect invocation. Both emitters retain the callable selected before argument evaluation, move the unique argument, and publish the returned weak observer. The nullsafe field call with an absent receiver checks that argument evaluation and cleanup precede exit on invocation failure. [Scoped invocation](../../../../compiler/05_backend/lowering/callables.php#L324) · [Grouped field calls](../../../../compiler/tests/compiler_capabilities/owner_formation.phs#L132) |
| F04, F05, F07, S06 | Synchronous named callbacks use prepared owner value and reference transport, including exact-origin reference returns. Readonly and writable field borrows retain their existing exact-origin rules. [Grouped calls](../../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs) · [Field borrow contract](../../../native_reference_safety.md#explicit-whole-field-borrows) |
| F04, F05, F07, S06, S08 | Local closures and arrows return exact-origin weak, shared and unique slot references. Value reads retain independent handles, writes through aliases replace the original slots, and moving from a unique alias empties the original slot. Preparation rejects a reference to a locally copied handle. For fresh object defaults, the parser retains the construction expression, preparation resolves the constructor and conversion, and both backends consume the same guarded arguments. Editing a cross-unit constructor default, deleting its declaration and restoring it matched fresh C++ artifacts and diagnostics for PHS, C++, JS and Python entry units. [Grouped reference results](../../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs#L326) · [Default preparation](../../../../compiler/04_analyze/prepare/functions.php#L451) · [Argument lowering](../../../../compiler/05_backend/lowering/calls.php#L840) |
| F07, S06 | A direct final method can return the caller's writable unique parameter. A PHS probe moved from that result on both backends and observed the original slot become empty and the payload release once. Changing the method to non-final or returning a receiver field instead of the parameter rejected during preparation. [Method reference-return origin](../../../../compiler/04_analyze/prepare/functions.php#L514) · [Reference safety contract](../../../native_reference_safety.md#same-origin-returns) |
| F05, S06, S08 | A named whole-field borrow retains the selected shared receiver during argument evaluation and the call. Previously a scalar-returning call could retain that receiver into a later argument of the enclosing call. Preparation now records exact field borrows, and lowering releases their receiver pins on the call's return or unwind. Grouped C++ and LLVM tests cover readonly and writable aliases of the same field, a scalar or shared result surviving the borrow, and a later argument throwing before invocation. Changing a cross-unit parameter from readonly reference to value, deleting the provider and restoring it matched fresh diagnostics and C++ artifacts with all four entry flavors. [Reference contract](../../../native_reference_safety.md#explicit-whole-field-borrows) · [Prepared field binding](../../../../compiler/04_analyze/prepare/prepare.php#L3064) · [Call region](../../../../compiler/05_backend/lowering/calls.php#L533) · [Grouped tests](../../../../compiler/tests/compiler_capabilities/managed_field_writes.phs#L205) |
| F05, S06 | The constructor parser rejects writable parameters and retains readonly reference modes in the authored signature. Preparation requires exact named storage. Lowering uses ordinary argument binding for inline construction, private heap allocation and parent forwarding. Both emitters preserve the shared slot across later named-argument rebinding and keep weak and unique slots borrowed. The grouped rejection cases reject a produced unique temporary during preparation and a writable constructor reference during parsing. Editing a cross-unit parameter from readonly to writable, deleting the provider and restoring it matched fresh diagnostics and C++ artifacts with all four entry flavors. [Parser](../../../../compiler/03_parse/structs.php#L360) · [Exact storage binding](../../../../compiler/04_analyze/prepare/prepare.php#L3064) · [Heap argument staging](../../../../compiler/05_backend/lowering/methods.php#L108) · [Grouped constructor borrows](../../../../compiler/tests/compiler_capabilities/owner_construction.phs#L608) |
| C07, F05, S07 | A PHS inherited method returning `$this` as an interface kept the derived allocation alive after the caller cleared its original owner. Both emitters preserved interface identity and observed exactly one destructor and weak expiration when the interface slot left scope. Preparation rejects direct owning `$this` in a destructor and forwarding calls that require an established owner from construction or destruction. [Shared self contract](../../../ownership_slice.md#public-api-and-states) · [Receiver dependency propagation](../../../../compiler/04_analyze/prepare/program.php#L191) |
| B03, B04, S08.finally-cleanup | `finally` runs before lexical cleanup can finish a loop transfer. Unwinding drops the last strong owner before the handler locks its observer. Bare rethrow preserves the original exception after replacing the caught binding. Both backends verify cleanup of completed members after failed construction. [Control transfers and unwinding](../../../../compiler/tests/compiler_capabilities/owner_construction.phs#L386) · [Completed members](../../../../compiler/tests/compiler_capabilities/owner_construction.phs#L335) |
| B03, S06, S07 | Writable vector and ordinary hash traversal preserve exact slot identity through key reassignment, lexical captures, by-reference helpers and exception paths. Weak-valued hashes keep expired entries visible. [Grouped writable traversal](../../../../compiler/tests/compiler_capabilities/owner_collection_storage.phs) |
| B06, S08.finally-cleanup | A protected shared owner releases before its finalizer starts. Enclosing shared and unique locals, and the weak observers used to check their state, remain in the async frame across the finalizer await. Both emitters preserve the pending scalar return or propagate the finalizer exception, and release the enclosing owners before the caller continues. A provider edit from a required to an optional owner result, deletion and restoration matched fresh diagnostics and C++ artifacts with all four entry flavors. [Async finalizer contract](../../../async_await.md#v02-direct-call-contract) · [Grouped finalizer](../../../../compiler/tests/compiler_capabilities/managed_field_writes.phs#L294) |
| B06, S08 | Direct await with a scalar result keeps shared, weak and unique arguments across suspension. A weak observer can remain nonempty after expiration. A consumed unique argument releases its payload on return or before the handler observes a thrown error. [Grouped async arguments](../../../../compiler/tests/compiler_capabilities/managed_field_writes.phs) |
| B05, F04, F05, S08 | Local and stored snapshots preserve shared or weak identity, lexical unique borrows designate the original slot, and preparation rejects unique copies and borrowed environment escape. A single owner argument to a generator uses the prepared conversion and releases the frame on completion or abandonment. Output witnesses distinguish copied strong results and weak expiration. [Grouped capture and generator cases](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs) |
| B05.yield-close, S07.weak-state, S08.finally-cleanup | Shared, weak and unique locals share frame storage and activation. Both backends exercise retained and expired observers, computed lock and call results, unique transfer before and after a yield, lexical exit, close, and exception unwinding. A named weak-returning callback adapter releases its result temporary before returning to the caller. [Grouped coverage](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs) |
| B05.yield-close, S06, S08 | Checked scalar projections observe a borrowed or acquired owner while it is live. A temporary unique owner is released before the next value is delivered, and an expired weak lock fails at the checked projection. Both backends preserve the scalar read before a later call that writes the original slot. [Grouped field projection](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L526) |
| B05.yield-close, S03–S06, S08 | Numeric updates and string append borrow the original frame slot and use the prepared receiver selection. Compound write-back happens after the RHS succeeds, even when it replaces the frame's captured owner. String output copies from a live field into initialized storage. [Grouped field operations](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L579) |
| B05.yield-close, F05, O06, S07 | A projected string key snapshots its field before the value call. A keyed weak result still distinguishes a live owner, expiration and an empty observer. Owner arguments use ordinary binding and cleanup, and a resumable comparison uses the prepared presence or identity strategy. [Grouped keyed and conditional cases](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L731) |
| B05.yield-close, C07, F05, S07–S08 | Instance and interface calls retain the prepared receiver through later arguments. A polymorphic test and explicit cast preserve allocation identity across suspension. Nullsafe calls only evaluate arguments on the present branch. Empty and expired observers remain distinct. [Grouped receiver operations](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L843) |
| B05.yield-close, F05, S07–S08 | A multi-argument cursor captures shared, weak and unique owners, numeric scalars, bool and string using ordinary binding and defaults. The grouped fixture verifies move timing, failure cleanup before opening, string value independence, numeric updates through references, and capture release after suspension or before first advance. [Packed capture fixture](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L940) |
| B05.yield-close, S07.weak-state, S08 | The producer captures the weak inputs as ordinary values. A weak match result uses the same prepared selection and owner output transfer in the resume helper. The consumer distinguishes live, empty and expired outputs. Yielding an optional owner field transfers one share to the consumer, which remains valid after field replacement and early cursor destruction. Renaming a cross-unit projected field, deleting the provider and restoring it matched fresh diagnostics and C++ artifacts with all four entry flavors. [Generator output contract](../../../generators_v0_2.md#bounded-v02-contract) · [Computed owner output](../../../../compiler/05_backend/lowering/generators.php#L412) · [Grouped cases](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs#L1134) |
| B05.yield-close, S07.weak-state | A focused producer probe yielded `weak($owner?->make_item(arg()))`. Both backends skipped the argument and yielded an empty observer for an absent receiver. On the present path they evaluated the argument once and released the produced owner before the consumer observed the expired handle. [Resumed owner evaluation](../../../../compiler/05_backend/lowering/function.php#L101) |

The destructor-access run passed all eight focused tests on dev002. The grouped
construction fixture passed in 2.67 seconds in isolation and passed ASan, UBSan
and leak detection with the SDK setting above. The default suite passed 944 of
969 tests with the same 25 failures as the preceding run.

The callable-default run passed all 12 focused tests on dev002. The final
grouped fixture with same-origin reference results passed in 3.12 seconds and
3.00 seconds on an isolated rerun, and passed ASan, UBSan and leak detection
with the SDK setting above. The default suite again passed 944 of 969 tests
with the same 25 failures.

The strong-presence run passed all 20 focused tests on dev002. Grouping the
independent diagnostic probes reduced the isolated argument fixture from 3.43
to 2.96 seconds. The argument, collection storage and capture fixtures all
passed ASan, UBSan and leak detection with the same SDK setting. The default
run passed 944 of 969 tests with the same 25 failing test names.

The field-borrow run passed all 12 focused dev002 tests. The managed field
fixture passed in 2.52 seconds in isolation and passed ASan, UBSan and leak
detection. The default suite passed 944 of 969 tests with the same 25 failures.

The computed-observer run passed all 20 focused dev002 tests. The managed
field fixture passed in 2.53 seconds in isolation and passed ASan, UBSan and
leak detection. The default suite passed 944 of 969 with the same 25 failures.

The named-data and self-transfer construction fixture passed in 2.83 seconds
on dev002 and passed ASan, UBSan and leak detection with the SDK setting
described above. The default suite passed 944 of 969 with the same 25 failing
test names as the computed-observer run.

The constructor-borrow and required-selection fixtures passed on dev002.
Construction passed in 3.10 seconds in isolation, and required initialization
passed in 1.70 seconds in the paired run. Both passed ASan, UBSan and leak
detection with the same SDK setting. The default suite passed 944 of 969 with
the same 25 failing test names as the named-data and self-transfer run.

The mixed-flavor formation fixture passed in 1.78 seconds in isolation on
dev002. ASan, UBSan and leak detection passed with the same SDK setting. The
default suite passed 945 of 970 after adding the fixture, with the same 25
failing test names.

The expanded visibility fixture and static owner regression passed on dev002
with ASan, UBSan and leak detection using the same SDK setting. All eight
focused checks passed, and the default suite passed 945 of 970 with the same
25 failing test names.

All seven focused checks for the checked-cast change passed on dev002.
The formation fixture took 1.86 seconds in isolation and passed ASan, UBSan
and leak detection with the same SDK setting. The default suite passed
945 of 970 with the same 25 failing test names.

All nine focused checks for weak match and guarded calls passed on dev002.
The formation fixture took 1.93 seconds in isolation and passed ASan, UBSan
and leak detection with the same SDK setting. The default suite passed
945 of 970 with the same 25 failing test names. A focused producer probe also
passed on both backends for yielding a weak match result and for projecting a
present or absent owner-valued field into the consumer.

The grouped generator output and awaited finalizer checks passed on dev002.
The generator fixture took 3.04 seconds in isolation. Both fixtures passed
ASan, UBSan and leak detection with the same SDK setting. The final focused
run passed all six checks, and the default suite passed 945 of 970 with the
same 25 failing test names.

All 12 supplemental PHS probes and the 12 linked runtime fixtures passed on
dev002. The local and dev002 probe output matched byte for byte. The grouped
static shutdown case passed in 1.93 seconds in isolation and passed ASan,
UBSan and leak detection with the same SDK setting. The default suite passed
945 of 970 with the same 25 failing test names.

## Settled-contract closeout

The formation fixture with the stored callable cases passed in 2.01 seconds
on dev002 and passed ASan, UBSan and leak detection with the SDK setting
described above. The four native ownership publication tests passed. The
final default suite passed 945 of 970 with the same 25 failing test names.
The supplemental PHS probes replayed successfully. The archived package
validator still reports the stale scalar-to-string contract anchor.

| Requirement | Evidence |
|---|---|
| Construction rollback and publication | The grouped construction fixture exercises authored, inherited and implicit constructors, managed fields and member completion. Failed shared and unique replacement preserves the previous allocation. Weak observation during class construction remains unpromotable until success and expires after rollback. [Construction fixture](../../../../compiler/tests/compiler_capabilities/owner_construction.phs) |
| Presence, identity, views and lazy selection | Strong presence, weak emptiness, expired observations, allocation identity, checked views and selected-arm ownership run on both backends. Qualified cast failures preserve the old destination, and selected unique moves are covered by the existing fallback fixtures. [Comparisons and views](../../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs) · [Formation and selection](../../../../compiler/tests/compiler_capabilities/owner_formation.phs) · [Unique selection](../../../../compiler/tests/fixtures/lowered_ir/unique_fallbacks/main.phs) |
| Calls, storage and control flow | Grouped tests cover defaults, direct and indirect owner arguments and results, reference origins, replacement, temporary and static lifetime, existing collection places, scope exit and suspension. The task-result transport follow-up and unadmitted forms are listed below. [Callable captures](../../../../compiler/tests/compiler_capabilities/owner_capture_lifetime.phs) · [Fields and async cleanup](../../../../compiler/tests/compiler_capabilities/managed_field_writes.phs) · [Indexed storage](../../../../compiler/tests/compiler_capabilities/owner_collection_storage.phs) |
| Formation, declarations and binding | The mixed-flavor fixture checks canonical imports, visibility and exact reference identity. Incremental replays cover layout and ancestry changes, declaration deletion and fresh-equivalent recovery. The PHS supplement records parser and preparation rejection stages as well as successful emission. [Formation fixture](../../../../compiler/tests/compiler_capabilities/owner_formation.phs) · [Stage probes](../phs-conformance-matrix/evidence/owner-source-current.jsonl) |

## Decisions to discuss before implementation

| Decision | Question to settle |
|---|---|
| Unique-valued fields and other move-only aggregates | Which aggregates become move-only, which operations consume them, and how should a partial aggregate move clean up on failure? Existing unique field reads refer to the receiver, so they do not establish this contract. |
| Unique method receivers and broader borrows | Which receiver origins allow a call, and how is the selected unique payload kept valid if a later argument can move or rebind the owner? Broader whole-field borrows and reference returns need equally explicit lifetime rules. |
| Computed owner-valued field destinations | Should the existing PHS scalar rule for factory and indexed receivers also apply to owner-valued fields? If admitted, preserve receiver selection before RHS effects and specify the checked store behavior. |
| Move-only match results | Unique-valued match is currently rejected during preparation even when every arm uses an explicit move. Decide whether to admit exact unique owner results and require each arm to supply an owning value, including how to diagnose named operands. |
| Move-only generator outputs | Publishing unique iterator output requires a decision on transfer to the foreach binding and repeated use of that binding. The producer frame already supports holding a unique owner while yielding a scalar. |
| New conversions and composition | Decide independently whether to add explicit unique-to-shared transfer, consuming extraction from a Result containing a unique payload, or additional view and qualification conversions. Existing upcasts, required-presence checks and weak lock have settled contracts. |
| Weak observer emitted by a selected arm | Both backends currently release a strong temporary created inside a ternary arm when that arm closes. In `lock(test ? weak(new T()) : observer)`, the immediate lock then observes expiration on that arm. Decide whether the arm cleanup remains the boundary or the temporary survives through the enclosing expression. |
| New storage initialization forms | For owner globals, determine which initializers the current syntax admits. Any extension to general constructor expressions needs publication, initialization ordering, failure and teardown rules. Preserve the existing lifetime-based global slot contract. |
| LLVM task results and new suspension/worker support | The shared async result has a source contract and a known backend gap. Agree on the transport and cleanup strategy before a separate implementation goal. New generator/worker ownership or cross-thread grants need an explicit source decision where the current contracts do not admit them. |

## Compiler-stage evidence

| Stage | Evidence and applicable boundary |
|---|---|
| Metadata and generation | The native catalog publishes checked borrow, empty state and weak lock for registered records. Application payload identity, member layout, constructor and destructor hooks come from authored declarations. Native publication and application-runtime lowering have different control representations. [Native catalog](../../../../runtime/metadata/runtime.json#L793) · [Generator policy](../../../../tools/api_generator/php/families.php#L1168) · [Canonical application handles](../../../../compiler/types/resolution.php#L226) |
| Parsing | Common AST nodes retain ordered constructor and call operands, ownership operators, and place or selection syntax. Mixed-flavor signatures and the PHS stage replay distinguish supported source spelling from grammar rejection. Owner identities arise from construction or an existing slot. Scalar literal and constant folding coverage belongs to the payload family. [Mixed-flavor formation](../../../../compiler/tests/compiler_capabilities/owner_formation.phs) · [PHS stages](../phs-conformance-matrix/evidence/owner-source-current.jsonl) |
| Symbols and publication | Handle formation resolves the lexical nominal key and watches the stable entry. Constructors, bases, interfaces and traits publish through their ordinary declaration owners. Field and signature edits, provider deletion and recovery verify the relevant watches. Owner operations use those declarations and publish no extra source symbols. [Nominal watch](../../../../compiler/types/resolution.php#L295) · [Authored layout](../../../../compiler/types/struct.php#L240) · [Incremental evidence](#phs-case-evidence) |
| Semantic preparation | Preparation decides constructor completeness and access, required presence, cast relationships, selection conversions, move admission, reference origins and destination ordering. The grouped rejection cases and source probes distinguish grammar, symbol and type boundaries. [Construction](../../../../compiler/04_analyze/prepare/prepare.php#L4543) · [Cast admission](../../../../compiler/04_analyze/prepare/object_access.php#L10) · [Reference binding](../../../../compiler/04_analyze/prepare/prepare.php#L3069) |
| Lowering | Lowering consumes prepared receiver, conversion and binding facts. The owner slot kind selects retain, move and release. A private construction guard tracks completed subobjects before publication. Branches, callables, awaited statements and producer resume operations preserve the selected slots and cleanup regions. [Owner slot kind](../../../../compiler/05_backend/lowering/declarations.php#L991) · [Owner construction](../../../../compiler/05_backend/lowering/methods.php#L108) · [Scoped invocation](../../../../compiler/05_backend/lowering/callables.php#L324) · [Producer owner slots](../../../../compiler/05_backend/lowering/generators.php#L412) |
| Emission | C++ and LLVM use the same prepared owner operations and concrete layout cleanup. The grouped tests assert results, effects and failure cleanup. PHS source observations record stage outcomes and runtime assertions are linked separately in the [case evidence](#phs-case-evidence). [C++ ownership emission](../../../../compiler/05_backend/emit_cpp/function.php#L239) · [LLVM ownership emission](../../../../compiler/05_backend/emit_llvm/owners.php#L12) |

The [family checklist](../audit_checklist.md#where-to-trace-each-capability)
and the [per-case evidence](#phs-case-evidence) provide the stage and runtime
references used for these dispositions.
