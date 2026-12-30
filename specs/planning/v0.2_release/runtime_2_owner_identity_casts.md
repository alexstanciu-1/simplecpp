# Runtime 2 owner identity and checked views

Doc Status: planning

## Release witness on a82998edb

The unchanged [carrier_value_arguments.phs](../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs) first fails at line 70, column 11, `$view instanceof SelectionItem`, with `Unavailable runtime service: object-identity`. The two-source reducer independently denies that test and the checked `object_cast`. A related, polymorphic class-only downcast reaches the same gate. A scratch facts-only experiment reaches the missing LLVM 2 `lowered_object_access` operation after that gate.

The frozen reference run exits 0 and prints `NNKNBODKNDHOODMMRMP1IMP2TP0EP0RRCDNEEHWWUTMVBBBM`. The prefix ending at `check_shared_selection()` prints the same trace; the isolated shared function exits 0 with empty stdout. All eight frozen diagnostic arguments match their reference status, trace and error. The reference class-only dynamic test prints `true:false` for two allocations behind the same base type.

| Part of the first denied shared-selection call | Existing Runtime 2 evidence |
| --- | --- |
| Define a concrete subclass and compatible interface view, then pass and return that view by value. Compare its allocation with the concrete owner and with a distinct owner of equal field value. | With a methodless marker interface, the two-source proof passes the alias and distinct-owner checks and the one-call counter. LLVM compares the loaded control addresses. |
| Evaluate ternary selectors in order and choose one arm. Carry present and empty nullable owners, coalesce only when empty, and keep a truthy Elvis operand without evaluating its fallback. | The marker proof passes the same original checks and call counts through line 69. |
| Check dynamic membership, cast back to the concrete class and compare allocation identity. | Both dynamic operations deny independently. A provable upward test already checks presence; the null upward cast fails with `invalid_object_cast` after finally. |
| Read an inherited field with null-safe access, preserving missing versus present numeric payload. | The marker proof with the dynamic line omitted passes this too. |
| Declare an abstract interface member and its implementation. | Removing the dynamic checks exposes a separate `abstract-method` denial. Enabling that role in scratch reaches the renderer's abstract-symbol denial. The first call never invokes `read()`; an explicit call independently reaches unsupported `lowered_interface_lookup`. |

Before this call, the full fixture also requires object-valued callable defaults with ordered effects and cleanup after a failed later acquisition, closure reference results that preserve the selected weak/shared/unique slot, strong presence and temporary retirement, value-argument snapshots across later writes, unique argument transfer, weak expiry, protected returns, result extraction and throw, and owner replacement. Reduced callable-default, closure-reference and ordinary unique-parameter controls already deny `storage:unique`. They remain independent of nominal membership. The later weak selection control passes with a marker interface, including expired and empty distinction; compound views and callback dispatch need their own evidence.

## Keep allocation and class identity separate

A four-source Runtime 2 control allocates the same concrete class in two producer units. It prints `true:true:1` for distinct owners, a returned alias and its call count. Each unit emits its own internal `finish.r_SelectionItem`, and the linked addresses differ. The exact-root error callback currently classifies one closed error family; it supplies no general class ancestry. The legacy backend already consumes prepared [type sets and slot identities](../../../compiler/05_backend/lowering/object_access.php). LLVM 2 can reuse those prepared relationships under a separate owner contract.

The current Linux x86-64 control is 24 bytes at alignment 8. The strong count, weak count, completion flag and callable finish slot start at offsets 0, 4, 8 and 16. A shared or weak slot is one 8-byte control pointer and the payload follows the header.

| Candidate | Compatibility and proof |
| --- | --- |
| Put a pointer to an immutable descriptor in the finish slot, with the finish callback as its first member. | Preserves header size, alignment, payload offset and handle width. Last strong release must dereference the descriptor before calling finish. The descriptor can carry independent nominal identity, ancestry, and a distinct failure-kind classification. Old release code calls the slot directly; a new release would read old code bytes as a descriptor. These conventions need an explicit private ABI boundary. |
| Keep the callable slot and qualify a static mapping from cross-unit owner thunks to nominal descriptors. | Preserves existing release semantics. Needs a nominated, stable thunk and a checked mapping for every qualified producer. The existing per-unit finish functions are unsuitable as canonical type keys; an unmatched legacy thunk provides no ancestry evidence. Multiple lifecycle recipes for one declaration can map to one nominal identity. |
| Prove the exact origin of all reachable allocations in a closed source group. | Needs no per-allocation type descriptor where the proof settles all incoming nominal alternatives and presence. Requires a prepared proof that covers aliases, mutation, and cross-unit calls. Unknown or separately installed producers still need runtime evidence. |

With a descriptor-backed slot, lifetime stays with the finish callback. Nominal tests compare canonical declaration evidence and its prepared transitive base/interface set. A per-unit descriptor may legitimately carry a different local callback for the same nominal type. If type identity uses linked token addresses, names must follow canonical namespace and module ownership, aliases must resolve to the original token, and distinct tokens must remain address-significant after optimization and linking. Qualify equal short names from different namespaces, one type allocated in multiple units, a sibling with the same layout, positive and negative downcasts, interface ancestry edits, and a stale caller built against the old ancestry.

## Fresh qualification for a descriptor slot

- Version the private owner-control meaning in the compiler-owned target facts. The current Runtime 2 ABI includes the full facts digest in the compiler catalog, canonical provider stamp and ordinary package scalar contract. Old or mismatched generations must reject before linking or cache reuse. Republish broadly unless an independent contract proves that neither arguments, returns, nor failure status can carry a control. A scalar or checked-result export can still propagate an owned error.
- Qualify all slot readers and writers together: ordinary allocation, construction rollback, last strong and weak release, root and intrinsic failures, the entry reporter, and typed catch of the currently supported root. Root and intrinsic diagnostics must remain distinct even if both use owned propagation. Include installed ordinary, generic and private-provider archives, imported optimizer bodies and cached objects. Test old producer with new consumer and the reverse, plus clean source-detached and relocated delivery. The current target validator admits Linux x86-64 only; the legacy reference control is a separate ABI.
- Independently built units must agree on descriptor alignment, callback signature and lifetime, member offsets, and canonical type linkage. Verify exactly-once final release across units, expired weak lock, incomplete construction rollback, and retained identity after passing or returning a view. Preserve checked access before argument effects. Keep direct private unique payload pointers on their existing independent route.
- The first bounded nominal slice can stop at declaration-only interface types and membership/cast over qualified source allocations. An actual interface method call needs its own slot-signature, target lookup and receiver-lifetime tests. The full fixture also needs its independent owning argument, reference and callback paths.

The physical slot choice remains a design decision. These probes made no compiler implementation change.
