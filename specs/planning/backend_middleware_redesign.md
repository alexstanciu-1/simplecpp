# Shared lowering behavior for C++ and LLVM

Doc Status: planning
Archived experiment, 2026-12-07. The two-stage Lowered IR plan on v0.2/develop-php supersedes this callback-based design. This branch preserves the implementation and its evidence.

## Decision and scope

Develop in `compiler/05_backend/{middleware,cpp_via_middleware,llvm}` on `dev/llvm`. Keep current C++ as the executable reference and default C++ selector, and `llvm_try1` as the default LLVM selector. Migrate one operation family at a time. Reuse working runtime helpers, ABI machinery, layouts and incremental publication. Keep the source language stable. Change a private ABI only with evidence and invalidate incompatible cached objects.

| Owner | Decision |
|---|---|
| Preparation | Resolve types, methods, inheritance, template instances, conversions, reference admission and symbol dependencies. |
| Middleware | Walk prepared bodies directly. Specify evaluation order, receiver protection, source preservation, result ownership, transfer point and cleanup on every exit. |
| C++ | Choose wrapper, copy/move, lexical scope, destructor, declarations, physical ABI and output files. |
| LLVM | Choose SSA value or storage, ABI, interface representation, calls, cleanup edges and modules. |
| Incremental compiler | Combine semantic dependencies consumed by the walk with physical dependencies actually embedded by each backend. Publish successful changes and retain the last good build on failure. |

Use operation-specific interfaces with opaque backend values. Keep live temporaries, scopes, loop exits and exception handlers local to the function. Allocate small facts or lists where traversal needs them. Preserve direct scalar paths. Each backend owns final output. Avoid copying the prepared tree or requiring C++ to reconstruct source operations from LLVM instructions.

## First contract and design gate

For a checked owning view, evaluate the source once and protect it through the check. A compatible source yields an independent owning view of the same allocation. A live local retains its owner. An owned temporary may transfer its reference **after success**. Empty or incompatible sources raise `invalid_object_cast`; ordinary cleanup still owns the temporary on failure and destroys it exactly once. A presence test only observes. An implicit conversion follows its prepared presence requirement and uses the same source-lifetime distinction. See [object access](../inheritance_v0_2.md#checked-shared-object-access-and-type-tests) and [expression evaluation](../expression_evaluation.md).

Gate: explain source survival, result ownership and both exits by reading middleware alone. Inspect generated C++ and optimized LLVM IR to verify each realization. Keep tested behavior and proven migration coverage as separate columns. A passing test that delegates to the original emitter proves behavior only. Exercise each migrated operation through both opt-in selectors and identify its shared path. No silent fallback.

## Ordered backlog and proof

| Step | Scope | Acceptance on dev002 |
|---|---|---|
| 1 | Define operand, storage, borrowed/owned result and transfer-on-success contracts | Trace a local, temporary and throwing operand on both exits. |
| 2 | Implicit interface views, explicit casts and tests | Local survives, temporary evaluated once, identity preserved, empty/wrong type and destructor order verified. Compare current C++, middleware C++, fresh LLVM and inspect generated code. |
| 3 | Calls, assignment, snapshots and reference binding | Later argument replaces receiver, RHS aliases old value, throwing argument cleans up earlier inputs. |
| 4 | Partial construction, return, vector/hash insertion, reads and write-back | Failure during construction/insertion cleans exactly the initialized values. Copies preserve value semantics. |
| 5 | Conditionals, short circuit, loops, early return, exceptions and finally | Compare effect and destructor traces on every exit. |
| 6 | Inventory and migrate remaining operation families | Track selectors and shared traversal independently. Compare diagnostics, recovery and resident/restarted artifacts with clean builds. |
| 7 | Representative application and performance gates | Billing-small, Stages 1–4 and both 30,000-booking variants. Compare execution, allocation counts, lowering and native phase times, peak PHP memory, edited object sets, links and no-ops. Quantify any execution trade before accepting it. |

Keep implementation checkpoints and commands beside their fixtures. [Earlier parity evidence](backend_middleware_parity.md) is the baseline. Its 174/338 inherited LLVM cases and focused dispatch checks predate the redesign and do not count as migrated paths. Review potential flow improvements after the parity and measurement gates.

## Checked-view checkpoint

The shared walk distinguishes an exact, unprojected local binding from an evaluated owning value. Middleware C++ borrows the former through a const reference and retains only after the checked pointer succeeds. Fresh LLVM passes the local handle directly to the check. It still stages an evaluated owner for exceptional cleanup. On dev002 the six focused behavior tests plus compiler style passed. The reparenting fixture rebuilt only the factory across resident and restarted edits, then compiled zero objects on the no-op. Its failing temporary printed AD once and raised invalid_object_cast. The generated middleware C++ adapter retained on success. In the optimized application IR one cast and two type tests used the same loaded handle. The runtime cast still acquires its own result reference. This checkpoint covers explicit access through the normal expression path; implicit views, conditional guard specializations and explicit temporary transfer still need migration evidence. [Fixture](../../compiler/tests/class_cast_parity.py)

Explicit casts now receive a shared result decision: observe, acquire from a live local, or transfer an evaluated owner on success. Fresh LLVM registers cleanup before the checked invocation and disarms that cleanup only on the successful transfer edge. The native checked helpers take the acquisition decision explicitly (fresh ABI 6). Middleware C++ uses a const-reference adapter for acquisition and its by-value adapter for transfer. On dev002 the permanent class cast fixture verifies both LLVM call modes and exact destruction traces. Current C++, middleware C++ and fresh LLVM passed both ancestry revisions, the restarted revert and the no-op. Memcheck passed all four fresh executions and the invalid-cast failure. The invalid cast printed AD exactly once. Implicit conversions and the conditional guard fast path are still open.

## Implicit interface views and conditional guards

The source-aware C++ conversion entry and fresh LLVM interface conversion now consume the same middleware decision for acquiring from an existing local, transferring an evaluated owner, and requiring presence. A required conversion of an empty factory result printed A once and raised ownership_empty_access. An optional conversion preserved absence. Current C++, middleware C++ and fresh LLVM agreed across the resident edit, restarted revert and no-op. The permanent fixture checks the emitted C++ adapter and both LLVM acquisition flags. Memcheck passed the four successful fresh revisions and the required-empty failure. [Implicit view fixture](../../compiler/tests/weak_interface_parity.py)

Middleware C++ now requests the conditional guard's adjusted pointer through the shared access walk. Its full guarded-union revision fixture passed for PHP, C++ and JS syntax. Fresh LLVM stores a closed class union in its prepared common-base owner and uses the refined occurrence type when passing an arm by value. The full inherited replay on dev002 reached **195/338**, up 21 from 174 with no lost passes. Gains cover guarded branches, readonly fields, direct/static/virtual returns and union pipelines across three flavors. This is a behavior count. The emitted-shape assertions above cover specific migrated operations. Intersection capabilities and generated conversions without source syntax still need coverage.

## Intersection parameters

Fresh LLVM transports an intersection as its prepared base owner and selects the interface view from the concrete allocation when the capability is used. Middleware C++ can acquire from a preserved local or transfer a snapshot when binding or projecting the intersection. Its adapter keeps both C++ pointer views on one control block. The dev002 C++ intersection revision matrix passed across three source flavors. Ten focused LLVM controls passed, including a public signature edit between a union and intersection that rebuilt the caller and provider; removing the required capability preserved the executable. The full inherited replay reached 207/338 from 195/338, with twelve gains and no lost passes. This slice has no new timing comparison. The ownership rules are easier to inspect than before, while prepared occurrence types, stored owner types and interface projections still span several emission sites. [Signature edit](../../compiler/tests/llvm_nominal_edits.py) · [Intersection revisions](../../compiler/tests/intersection_parameters_native.py)

## Calls and field assignments

The selected method-call walk now binds a writable integer field reference in written argument order and keeps its owner alive until the call exits. The cross-file fixture replaces that owner in a later named argument. It observes the updated original field in the destructor, the replacement object's untouched field, and both destructors when the later argument throws. Current C++, middleware C++ and fresh LLVM agree. The LLVM provider edit and restarted revert each rebuilt only the provider. The no-op compiled zero objects. Memcheck passed both paths. [Argument fixture](../../compiler/tests/field_argument_parity.py)

Prepared synchronous PHP scalar stores through a selected shared owner now follow one operation in both experimental backends: select and check the field, convert the RHS, then store. The owner remains live until completion. The generated middleware C++ check distinguishes this path from the previous spelling. An empty factory result printed M and skipped the RHS. The separate ordinary owning-field fixture exercises RHS cleanup if a later target check fails, printing MRD for factory, RHS, and destructor. Both tests passed on dev002, including fresh LLVM Memcheck. The inherited replay reached 208/339 with the new owning-field case. [Assignment fixtures](../../compiler/tests/expression_access_paths.py)

## Partial construction of an application vector

Fresh LLVM now uses the same prepared element/conversion walk as the C++ expression emitter. Each application-vector append finishes before the next element starts. C++ owns the unpublished sequence through lexical lifetime and fresh LLVM registers the partial vector on its unwind stack. On dev002, current C++, middleware C++ and fresh LLVM all produced M1M2D2D1 when the second factory threw after allocating its item. The third factory was skipped. Success read back 123 and destroyed items in reverse order. A resident provider edit and a restarted revert each compiled one LLVM object and linked once. The no-op reused all objects and skipped linking. Fresh LLVM passed Memcheck for failure and all four success revisions. This proves the literal path for application class owners. The inherited nested-literal case still stops at the unsupported hash<vector<int64>,string> local. [Partial-construction fixture](../../compiler/tests/vector_partial_construction.py)
