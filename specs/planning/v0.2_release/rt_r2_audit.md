# RT-R2 — Authored ownership policy

Doc Status: planning

Audit at `25e8c667d` on `codex/runtime-migration`, following [RT-R1](rt_r1_results.md). For discussion before implementation. The [migration roadmap](../unified_generics/runtime_roadmap.md) supersedes the earlier [RT7B](rt7b_audit.md) proposal to put policy in lowering. Preserve [ownership semantics](../../ownership_slice.md), ordinary source permissions and the production provider.

## Where the boundary falls

The compiler already knows **when** a value must be copied, transferred, checked or cleaned up. Simple C++ can decide **what happens to the allocation** at each event. A private role binds an authored implementation to a compiler operation. Its physical inputs are unavailable to application code. The eventual optimizer can eliminate a proven redundant event without recognizing a library function name.

| Event | Existing compiler responsibility | Authored policy |
|---|---|---|
| Construction | Choose layout, guard uninitialized storage, track completed fields, arm full destruction and publish only on success | Initialize counts for the selected ownership state. Preserve the pending construction protocol where applicable. |
| Shared copy or replacement | Capture once, acquire the new owner before replacing, install before retiring the old one | Retain a live owner with checked overflow. Release the old strong reference. |
| Weak creation and copy | Prove observation is permitted and preserve identity | Acquire one weak reference. A copy of an expired observer still keeps the header alive. |
| Lock | Evaluate once and materialize an empty or owning handle | Check strong liveness and retain on success. Never revive zero. |
| Unique move and replacement | Enforce exclusivity and moved state, transfer identity, clear source and retire previous destination | Final release destroys the live payload and disposes storage. No counter operations on direct unique storage. |
| Exceptional exit | Choose fields-only rollback or completed cleanup on each edge | Run the selected lifecycle operation and pair storage release exactly once. |

The most important test is reentrancy. Starting with one strong and one implicit weak reference, add an observer. Final strong release writes zero **before** invoking the destructor. A lock from the destructor fails. The destructor can drop the observer, leaving just the implicit hold. After it returns, release that hold using the **current** weak count. Caching the earlier count leaks the block. Disposing before destruction returns risks a second release. Surviving observers retain the allocation until final weak release. The [indexed pool](../runtime_optimizations/o3_weak_pool.md) changes this lifetime and remains separate.

## Reuse and gaps

* [Owner operations](../../../compiler/05_backend/lowering/owners.php) already separate allocation, retain, take, observe, lock, empty access and completion. [Exact ownership](../../../compiler/05_backend/lowering/exact_ownership.php) proves connected groups before cleanup expansion. Keep owner operations recognizable through this proof. Bind physical calls afterwards, including implicit guards and unwind edges. A policy call inserted too early can itself invalidate the proof.
* [Exact storage](../../../compiler/05_backend/native/exact_owner.hpp) uses one pointer per handle on x86-64. Shared and weak use two 32-bit counters in an eight-byte prefix before payload alignment. Direct unique points at the payload. [General storage](../../../tools/api_generator/templates/ownership/application_control.cpp.tpl) also carries lifecycle evidence in the block, making a 16-byte header on this target. General unique transport can still use a control block. Retain the actual representation through unknown calls, escapes and polymorphism. Never cast between layouts.
* [Pending storage](../../../compiler/05_backend/native/owner_support.hpp) and [allocator metadata](../../../runtime_next/metadata/storage.json) supply checked sizing, alignment and allocation pairing. Preserve construction with unpublished state, matching delete and partial rollback. Extract only the required physical surface into the bootstrap.
* [C++ emission](../../../compiler/05_backend/emit_cpp/function.php) uses native guards and replacement helpers. [LLVM emission](../../../compiler/05_backend/emit_llvm/owners.php) selects exact, direct or general support and already passes lifecycle evidence. [LLVM cleanup](../../../compiler/05_backend/emit_llvm/cleanup.php) must reach the same policy on exceptional exits. Count actual references in objects and link maps. Wrapper source counts alone cannot show policy retirement.
* [Publication](../../../compiler/05_backend/lowering/publication.php) currently selects [scalar validation](../../../compiler/host/bootstrap_sdk.php) from the absence of a string ABI. A string-free package can legitimately require ownership. Validate actual operations against the pinned SDK services, including signatures, layouts, implicit cleanup and every reachable body. Keep scalar-only installations restrictive.
* [RT-R1 publication](../../../runtime_next/bootstrap/publish.php) can build ordinary libraries against an installed core. It does not automatically supply private ownership roles. Build policy against the smaller core first, derive exports from authored source and pin the artifact and its dependencies in the consuming SDK. Enforce trusted access, ABI compatibility and a closed nonthrowing call graph for cleanup. Reject cyclic dependencies, missing roles and stale artifacts. A scalar-only program should extract no ownership object. The native core must have no static dependency on the policy library.

## Local feasibility probes

Five temporary PHP-flavor library inputs per backend using RT-R1's installed scalar pin, general API, -O1, C++ and LLVM. Results agreed. These were preparation and publication checks only.

| Probe | Both backends |
|---|---|
| Export an int transition branching on 4294967295 before increment | Published |
| Export an increment through int by writable reference | Published |
| Export a uint32 writable reference read | Requires runtime-numeric |
| Allocate a local unique record with an int field and read it | Managed storage unavailable |
| Create a local shared record, observe, lock and read the field | Managed storage unavailable |

An int transition can express the arithmetic. An int reference addresses a 64-bit object and cannot alias a 32-bit header member. Importing the numeric module would still leave destruction, borrowing and publication unresolved.

## Minimum physical surface proposed

1. Reuse checked size, alignment, acquisition and matched disposal. Allocation can fail. Disposal cannot unwind.
2. Keep empty tests, slot exchange, source clearing and checked payload projection in ordinary compiler operations. Pass a private scoped control borrow to authored policy. It cannot be copied into storage, returned, captured or accessed after disposal. A weak borrow grants no access to a dead payload.
3. Give this borrow only the available counter projections. Widen unsigned reads to the existing calculation word and range-check stores. Use ordinary comparisons and arithmetic for the policy. Overflow remains an invariant trap. Empty dereference remains a catchable owner error. Expired lock returns empty.
4. Supply typed, nonthrowing destruction and matched disposal evidence. Exact layouts can supply static targets at the call site. Erased owners can use the existing lifecycle table. Keep evidence outside exact allocations. Use existing completed and fields-only paths. No arbitrary function pointer, raw address arithmetic, new public constraint or general atomic API is required.

These are capabilities, not four new public functions. Prefer a single authored policy body per operation over returning numeric action tags that each emitter must interpret. A scalar transition by value is useful as a feasibility check but leaves last-release sequencing in two backends. The private borrow and effect validation are the main new work. If they require a general foreign-pointer language or a second lifetime engine, stop and review the boundary.

## Minimum primitive audit after the LLVM review

**Recommendation.** Keep count algorithms in authored functions. First try ordinary private physical field projections, a trap and two qualified lifecycle operations. Check optimized output before introducing fused operations. No production change or new public syntax is implied.

### Executed policy model

A temporary scalar application ran with the installed RT-R1 compiler, PHP 8.5, Clang at -O1, both C++ and LLVM. Ordinary functions took writable int parameters. A simulated destructor called the lock function again and released an explicit weak reference. Both programs exited zero with stdout `1000100-14294967295` and empty stderr. The individual observations were:

| Step | Result | Strong, weak after step |
|---|---:|---|
| Start with one owner, one observer and implicit hold | — | 1, 2 |
| Lock | 1 | 2, 2 |
| Release one strong | 0 (no final release) | 1, 2 |
| Last strong reaches zero, nested lock | 0 | 0, 2 |
| Nested observer release | 0 (no disposal) | 0, 1 |
| Outer release drops implicit hold | 1 (dispose) | 0, 0 |
| Print final counters | 0, 0 | — |
| Separate increment at maximum | -1 sentinel, unchanged 4294967295 | — |

The sentinel only observed the boundary in the probe. Production overflow must trap. This test demonstrates ordinary control flow and reload across a call. It does not test physical 32-bit access, actual deallocation, descriptor invocation, unwinding or nonthrowing qualification.

### What the policy needs to see

Pass the already selected control address as an opaque, non-owning internal operand, with only the projections authorized for that role. A logical operand need not be a new stored wrapper. No increment on entry, cleanup on return, conversion to integer, storage in another value, suspension or escape. Exclude null in the caller using the existing empty handle semantics. A non-null weak control may be expired. Read the strong count before any payload access.

| Physical operation | Possible LLVM realization | C++ realization |
|---|---|---|
| Read a named count | Qualified field address, load i32, zero extend | Read the actual unsigned field and widen |
| Write a named count | Check range or use a local proof, truncate and store i32 | Same validity rule, unsigned field assignment |
| Fail an invariant | llvm.trap and unreachable | Compiler trap |
| Destroy initialized payload | Direct target or qualified indirect call | Same typed lifecycle target |
| Dispose allocation | Matching deallocator or descriptor call | Same provider and alignment |

Read and write are two operations parameterized by a statically resolved field. Do not select a count by runtime tag. The trap can be subsumed by a trapping checked store. Ordinary narrowing that throws a source exception is unsuitable for cleanup. Only use overflow flags with the corresponding proof. Never reinterpret an int reference as a count. Avoid retaining independent mutable references over a destructor call or promising noalias across reentry.

Destroy leaves the control available for weak release. Dispose consumes the remaining storage obligation and ends access. This distinction also handles [separately allocated payloads](../../../compiler/05_backend/native/owner_support.hpp), where destruction already releases the payload bytes, and exact co-allocation where the block remains intact. A weak-only role has no payload destruction authority. Direct unique needs neither counter. Reuse typed lifecycle evidence at the call boundary without growing handles. During construction, retain existing fields-only cleanup, including restoration of the pending construction guard on unwind. Never run ordinary last-release arithmetic blindly on an unpublished zero count.

### What can stay out of the primitive set

* Ordinary arithmetic, equality, branches and calls express initial counts, overflow checks, retain, lock-if-live, decrement, last release and implicit weak release. No retain, lock, weak or shared-specific LLVM algorithm is required by these decisions.
* Keep source evaluation, empty tests, move and clearing, acquire-before-replace, publication, payload offsets, construction guards and exceptional edges in [existing ownership lowering](../../../compiler/05_backend/lowering/owners.php). Keep checked allocation, paired release and catchable errors as existing services. No user-accessible allocator or arbitrary pointer operations are necessary.
* An arithmetic-only ABI passing count values cannot orchestrate destruction between two count updates without moving sequencing back to the caller. Conversely, arbitrary LLVM strings in metadata would require validating SSA, effects and lifetime. Use a closed set of typed operations and ordinary authored bodies first.
* Private access alone cannot prove lifecycle correctness. Validate authorized operands and cleanup effects, and review trusted policy for legal transitions and exactly-once disposal. If the private operand cannot be represented without general unsafe source features, review before extending the language.

### Visibility and duplication

The [current LLVM index](../../../compiler/05_backend/emit_llvm/owner_fast_paths.json) has 59 entries and 24 bodies. Exact and general strong retain currently have identical instruction sequences. A local Clang -O2 probe of the existing available_externally retain with a non-null input produced a load, comparison, overflow branch, increment and store with no helper call. This is a C++-derived baseline. The scalar policy experiment does not establish parity.

Emit projections directly. Keep one linkable authored implementation per policy role, sharing helpers across representations where the physical contract agrees. Expose small verified bodies selectively using [existing dependency discovery](../../../compiler/05_backend/emit_llvm/owners.php). An available_externally definition still needs a real definition when a call survives. Supplying authored bodies to this index, preserving their dependency closure and invalidating changed imports are open work. Keep final destruction and disposal shareable. Measure code size and calls at normal optimization and with inlining unavailable. Reserve handwritten LLVM functions, forced inlining and fused counter primitives for demonstrated misses. No second ownership algorithm in the C++ backend.

## Proposed stages and acceptance

1. **Service boundary and direct unique.** Update [library](../../authored_libraries.md), [native ABI](../../native_abi.md) and ownership contracts first. Separate pinned services from string ABI, qualify scalar-field records and demonstrate direct unique construction, movement, destruction and matched disposal in the isolated SDK. **Checkpoint 1** verifies unchanged scalar clients, rejection of unqualified layouts, no legacy archive and no counter dependency for direct unique.
2. **Authored strong and weak policy.** Bind private roles through ordinary library publication. Exercise creation, implicit class sharing where proven, alias replacement, empty, live and expired locks, weak copies and overflow. Reuse one policy across payloads.
3. **Lifetime integration.** Route normal, early and exceptional cleanup through the same roles. Test partial construction, authored destruction, nested release, reentrant lock and observer release, alignment and allocation failure. **Checkpoint 2** requires balanced lifetime traces, sanitizer runs and proof of the selected representations. Exercise reentrancy through a test lifecycle target if the necessary source graph escapes exact qualification. Report that distinction.
4. **Installed verification on dev002.** Cross C++ and LLVM producers and consumers, relocate the installation, compare incremental and clean edits to policy and layout, inspect undefined symbols and archive extraction, and count authored implementations and physical adapters separately. Compare compilation, executable size and ownership workloads with RT-R1 scalar controls and RT7A ownership references. Reuse the RT2B, RT6, RT7A and owner construction, capture and collection tests on the standard provider.

**Scope for agreement.** Start with proven closed local groups in the new SDK. Design lifecycle evidence for both representations now. Track escaping returns, erased and polymorphic owners, owner fields, globals, callbacks, collections and suspension separately wherever qualification is incomplete. Diagnose unsupported bootstrap cases explicitly. Preserve the full provider and its existing permissions. Do not claim production ownership replacement until these paths also pass. Defer pool storage, new worker permissions and performance-driven duplication.

## Option B follow-up — physical fields without exposing addresses

**All ownership memory operations examined can be emitted in LLVM.** A reference in trusted source describes access to an existing object. Only the backend needs to compute an address. LLVM cannot infer the applicable contract from a pointer, including which bytes are live, who may modify them, or which allocator must release them. The C++ backend needs equivalent behavior for the same prepared facts.

### Reuse inventory

| Layer | Reuse | Gap or constraint |
|---|---|---|
| Authority | [Native package](../../../compiler/types/native_abi.php) checks SDK identity, units and publication digests. [Synchronous projections](../../native_abi.md#synchronous-byte-projections) already restrict where a borrow is available. | Native package lookup is tied to SDK profiles and calls. The isolated bootstrap needs equivalent pinned grants for private types and roles. No grant through spelling, ordinary import or copied manifest. |
| Layout | [Qualifier](../../../runtime_next/qualify.php) probes size, alignment, member type, offset and width for [foreign records](../../../runtime_next/metadata/mysql.json). | Published record facts currently discard field width. The qualifier requires trivial zero-initialized scratch records. Qualify an existing live prefix separately, retaining signedness, width, offset and guaranteed alignment. Validate each backing representation and target. |
| Preparation | [Field syntax](../../../compiler/03_parse/structures/structs.php) carries selected record, access, borrow and write facts. [Preparation](../../../compiler/04_analyze/prepare/prepare.php) already checks assignment destinations and receivers. | Bind a trusted reference-only declaration to ordinary field lookup. Never admit whole-record construction, default initialization, assignment, boxing, generic storage, address escape, capture or suspension. An ordinary writable reference alone allows too much. |
| Address | [Field places](../../../compiler/05_backend/lowering/field_places.php) already carry an owner and constant byte offset. | [owner_offsets](../../../compiler/types/physical_storage.php) qualifies compact collection records only. Share the projection operation, keeping separate evidence for an existing physical object. Supply a typed place and alignment instead of an erased element address. |
| Access | [LLVM scalar loads and stores](../../../compiler/05_backend/emit_llvm/function.php) widen unsigned narrow words and truncate stores. [C++](../../../compiler/05_backend/emit_cpp/function.php) can address actual typed members. | Validate the store before truncation. Preserve invariant traps and nonthrowing cleanup. Use actual C++ member references or qualified byte copies for live trivial fields. Equal offsets never license casting one unrelated header into another. |
| Lifecycle | [Existing roles](../../../compiler/05_backend/emit_llvm/owners.php) carry static drop or dynamic evidence. | A prefix proves counter access only. Bind separate trusted destruction and disposal authority. Invalidate the operand on disposal. A callback can change the counts, so reload afterwards. |

Do not reuse the [foreign call scratch writer](../../../compiler/05_backend/emit_llvm/native_abi.php) on live controls. Its supported mappings allocate and zero a fresh record and write i64 lengths. Such a write at offset zero would span both 32-bit counters.

### Smallest proposed source surface

Use one private reference-only view with two named fields, strong and weak. Both exact and general controls qualify independently. Use layout metadata for the physical shape and derive source visibility from the trusted role. Keep offsets, addresses, payloads, callback pointers and allocation details inaccessible to the authored counting algorithm. The view is neither an address-bearing record stored in each handle nor a new public ownership type. Direct unique release has no count view.

Possible simplification for the first implementation: expose the physical uint32 fields as nonnegative calculation words on reads and checked, trapping 32-bit stores on writes. This avoids a runtime-numeric dependency. Require explicit agreement on this private projection before implementing. Never pass a projected word by int reference. Compare with exposing the actual uint32 type if the bootstrap can qualify it independently. Do not silently change ordinary field conversion or overflow behavior.

Use direct LLVM field projection for each use. Keep the aligned payload projection, lifecycle lookup and matched disposal inside the backend or qualified provider. Keep the sequencing decisions in authored code. If all count fields are also hidden behind retain, lock and release LLVM functions, the algorithm moves into those functions. That remains technically feasible but duplicates the policy boundary unless both backends consume the same implementation.

Acceptance additions: reject malformed field extent, incompatible alignment or unsignedness, stale metadata and untrusted or escaping references. Check adjacent counter preservation, exact and general headers, expired weak access with no live payload, counter overflow, reentrant reload, and no use after disposal. Inspect emitted IR for correct width, no temporary header or extra indirection, and no synthesized count-operation calls after optimization. Verify incremental invalidation on a changed or removed layout and role.

See the [physical primitives library alternative](rt_r2_primitives_audit.md) for a C++-authored provider that can avoid exposing physical fields to runtime source.
