# Architecture and invariants

Doc Status: planning

A generic function is an ordinary function whose physical facts may come from its caller. The implementation must be expressible before its first concrete caller. The build may still defer emitting unused bodies.

## Ownership of decisions

| Owner | Decision |
|---|---|
| Preparation | Bind symbolic types, check capabilities, conversions, argument modes, assignment and lifetime. Validate unused declarations. Publish a stable callable contract. |
| Concrete binding | Substitute canonical types and verify publication, visibility and executable providers. Select a supported implementation without changing source admission. |
| Lowering | Map each place to its physical representation. Resolve immutable facts from constants or descriptor arguments. Use ordinary calls, expressions, control flow and cleanup edges. |
| C++ and LLVM | Emit the same lowered operations with target-specific loads, stores, lifetime operations and native adapters. |
| Optimization | Expose small bodies, propagate constants and elide unused private arguments when every affected boundary agrees. Preserve a callable stable form. |

## Stable logical convention

An omitted constraint means Element. Explicit requirements replace that default. Resolve implications once. Integer includes HashKey and hence Element, alongside the other promises in the [contract](../../metaprogramming_contract.md#generic-capability-composition). A weaker explicit constraint such as Copyable must remain usable without requiring all of Element.

Pass immutable descriptor arguments in binder declaration order before ordinary arguments. The binder and its declared requirements determine the logical contract. Forward a stronger promise to a weaker one through a compatible view. Keep unrelated binders distinct even when both bind to the same concrete type. A borrowed address alone needs no layout lookup. An optimized omission must never leave an opaque caller guessing the callee's parameter list.

| Physical fact | Required distinction |
|---|---|
| Layout | Object size, alignment and any independently qualified slot stride |
| Lifetime | Copy into inactive storage, consuming nonthrowing relocation, nonthrowing destruction, replacement of a live destination |
| Integer domain | Width, signedness and bounds. Ordinary arithmetic instructions implement the operators. |
| Composition | Ordered child descriptors, including hash value before key, plus the provider of the composed object itself |

These are logical responsibilities. Keep binary packing, inlining of fields and shared operation tables open to measurement. No descriptor allocation per call or per value. Intern immutable constants by representation and operation identity. Equal dimensions alone never establish equal lifetime semantics. Distinguish an unavailable operation from a proven trivial operation.

## Canonical storage

Use the canonical physical object for address-based parameters, locals and results. A uint16 occupies two bytes there. An integer calculation can use an eight-byte word. Widen on load with the correct signedness and restore or check the result at the point required by the expression. Preserve floating bit patterns and boolean width. Ordinary scalar calling conventions may use normalized words at explicit boundaries.

The caller supplies independent aligned by-value inputs, borrowed addresses and inactive result storage. Construct a result exactly once and activate it only on success. Preserve source order and snapshot before an invalidating mutation. Register cleanup after acquisition and unwind only live objects in reverse order. Retain proven scratch bounds and use fallback for unsupported layouts.

Keep the existing 24-byte vector and [retained runtime layout](../../../runtime/src/sequence/shared_vector_storage.hpp). Its range move leaves moved-from objects alive. Consuming relocation ends the source lifetime. Keep shift, assignment and fresh construction distinct. Do not equate physical slot access with the ability to own an independent value.

## Migration and publication

Reuse [symbolic binders and direct calls](../../../compiler/04_analyze/prepare/generics.php), [ordinary statement lowering](../../../compiler/05_backend/lowering/function.php) and the [cleanup planner](../../../compiler/05_backend/lowering/cleanup.php). Replace body-pattern recognition, statement bypasses and parallel emitter control flow progressively. Keep target-specific physical operations small.

A body-only edit within the same promises preserves the logical convention. Rebuild the owner and any consumers of changed optimizer-visible bodies. Track physical provider, child order, delivery and route changes separately. Publish immutable summaries between owners. Preserve worker validation across every reachable call, finite recursion rules and retirement after the last live demand. Verify clean versus incremental builds including error recovery.
