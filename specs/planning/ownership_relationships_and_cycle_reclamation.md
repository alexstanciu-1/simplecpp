# Ownership relationships, lifetime and cycle reclamation

Doc Status: planning

Saved for future design discussion. This proposal adds no implementation work or qualification gate to GC01–GC15. Syntax, defaults, runtime layout and collector choice remain open. The existing [ownership contract](../ownership_slice.md), [type-use rules](../type_use_modifiers.md), [closure semantics](../language/closures.md) and [evaluation rules](../expression_evaluation.md) remain authoritative.

## Design objective

Let programmers describe how objects relate and how long they should live. Keep existing value, unique, borrowed, shared and weak semantics available. Use stronger relationship guarantees to simplify cleanup where possible. Provide a path to automatic reclamation for unrestricted ownership cycles that remain.

Two guarantees need separate reasoning. Every strong acquisition needs exactly one release obligation. A transfer moves that obligation to its new owner. Even perfect accounting can leave obligations waiting on one another forever. For example, an owner that stores a closure capturing itself keeps the closure alive, and the closure keeps the owner alive. Removing the last local handle releases neither field. An escaping copy of that closure may legitimately keep the owner alive, so silently weakening a capture would change behavior.

## Relationship options

The names below describe design choices. No attribute spelling is reserved.

| Relationship | Intended use | Proposed rule |
|---|---|---|
| Containment | Hotel and its address | The part lives within its parent. Specify separately whether copying, moving or extracting it is legal. |
| Heap-unique | Parent and children | Permit at most one incoming owning relationship from managed storage while allowing independent root handles. A second owner needs rejection or an explicit transfer. |
| Heap-weak | Child to parent, address to city | Navigate without extending lifetime. Expiration follows destruction. Removing a city from a repository may require separate logical invalidation. |
| Acyclic | Linked lists, trees and dependency graphs | Reject a store that would close a cycle in the declared relationship set. Define which edges participate. |
| Tagged links | Project members and user projects | Group related properties under one identity and describe membership, liveness and inverse maintenance together. |
| Arena or region | ASTs, compilation snapshots and temporary graphs | Retire a group when its independent owner ends. Check escaping references and release external resources and managed fields. |
| Unrestricted shared | Arbitrary graphs, including owning closures | Retain normal strong ownership and investigate automatic reclamation for unreachable groups. |

Ownership of a collection and ownership of its elements are distinct. Removing a child always ends that membership. The designer must decide whether an external handle keeps the child alive, whether outstanding borrows prevent removal, or whether the operation invalidates checked handles. Distinguish removal from explicit extraction and reparenting.

### Tagged links and external reachability

Consider two projects that both list the same user. The user lists those projects through the same relationship tag. The preferred example keeps the user alive while an independently live project owns a membership. Removing the first membership preserves the second. After the last external path disappears, mutual links alone should not keep the group alive.

Specify which directions retain, whether inverse entries are maintained automatically, what happens to duplicate memberships, and how a failed update rolls back. In particular, decide whether a separately rooted user also keeps its projects alive. Test that a user shared with a second project cannot accidentally retain a removed project through a reverse navigation link.

A tag identifies participating properties. Actual groups depend on runtime connections. A tag alone cannot prove isolation. Two individually acyclic relationship sets can form a cycle through edges of different tags. Include incoming ownership from outside the examined group, including collections, captures, generic fields and external handles.

### Enforced acyclicity

For a single next link, assigning a fresh, unescaped node as the new head can be proven safe. A self-link is a provable violation. For an unknown assignment of B to A.next, check whether following next from B reaches A before publishing the replacement. Retain the old relationship on failure. This check can cost linear time in chain length. Avoid turning repeated prepend operations into quadratic work when freshness suffices.

Heap uniqueness alone permits A owning B and B owning A. Combining uniqueness with acyclicity allows an ancestor check through a single owner link. Multiple outgoing relationship kinds require a proof covering the relevant graph. Apply restrictions to every write path, including aliases, collection methods, conditional stores, generic calls and external adapters. A writable reference must preserve its validation obligations or be prevented from bypassing them. Concurrent checks and commits need coordination.

## Compiler and runtime responsibilities

1. **Prove.** Preparation determines ownership, access, lifetime and escape requirements. Omit checks only where the proof covers all relevant operations. Use the same requirements for concrete and symbolic types.
2. **Enforce.** Reject proven violations of declared constraints. Emit checks for permitted operations with unresolved runtime conditions. Preserve single evaluation, failure behavior, publication before retirement and reentrant observations.
3. **Advise.** Distinguish a possible cycle in the type graph from a demonstrated circular store. Show the ownership path, including implicit captures, and suggest weak navigation or explicit detachment where appropriate. A recursive type alone is insufficient evidence of a leak.
4. **Reclaim.** Lowering schedules acquisition, transfer, rollback and cleanup on normal exits, exceptions, abandoned frames and partial construction. Investigate cycle reclamation for the remaining unrestricted graphs.

Treat owning closure environments as participants in the ordinary lifetime model. Preserve capture-time values and the lifetime of escaped callables. Decide whether copying a callable shares mutable capture state and how callers request weak captures. Keep borrowed environments within their proven lifetimes.

Investigate descriptor operations that enumerate actual strong outgoing references, recursively including inline fields, collection elements and closure captures. Exclude weak links. Account for shared backing storage exactly once. An unknown implementation or foreign handle needs an explicit ownership contract before excluding it from analysis.

## Runtime alternatives to compare

- **Reference counting with trial deletion.** Buffer and deduplicate candidates. On a consistent candidate graph, subtract internal edges from temporary counts. Preserve objects with outside support and everything they reach. Only the remaining unreachable group can be reclaimed. A zero trial count on one object is insufficient.
- **Reference counting with backup tracing.** Periodically trace from all live roots to find unreachable cycles. Compare root enumeration, memory use, pauses and throughput against trial deletion. Restrict traversal only where reachability across excluded objects remains known.
- **Separate root and internal counts.** Classify references by lifetime responsibility. Roots include independently live handles in locals, globals, temporaries and registered external owners. With both counts zero, ordinary release applies. A positive root count proves direct liveness. Zero roots and positive internal ownership require further analysis. Consider candidates after either kind of decrement, including removal of the last outside heap edge. Transfer categories without a transient last release. Measure filtering benefits against counter width, overflow handling, synchronization and metadata costs.

No collector can infer that an application has finished using an object still strongly reachable from a live cache. Such retention needs a separate eviction policy or diagnostic.

Consider synchronous collection at explicit safe points first. Background detection requires a consistent graph view, safe candidate lifetimes and coordination with mutations and weak locking. Define the final validation, destructor thread, timing, ordering, reentrancy and resurrection policy before allowing concurrent reclamation. Atomic counters alone cannot provide these guarantees.

Independently, bound native stack growth during automatic destruction of deep acyclic graphs. Evaluate iterative retirement or a deferred work list while preserving observable destructor order and exactly-once cleanup. A collector for cycles does not solve recursive destruction of a long list.

## Evidence needed before choosing a design

- Compare no-cycle controls, self-capturing and escaping closures, externally rooted cycles, interlinked groups, multiple projects sharing one user, failed reparenting and mutations through aliases.
- Release a million-node acyclic chain without stack overflow. Check destructor counts, order, weak expiry and reentrant writes. Include failure and suspension paths on C++ and LLVM 2.
- Verify that reachable objects survive and eligible unreachable cycles are eventually reclaimed. Distinguish reclamation completeness from the fraction of candidates that yield garbage.
- Measure allocations, object header growth, retain and release traffic, candidates filtered, graph visits, reclaimed bytes, peak memory, total CPU and pause times. Include frequent alias churn and large live graphs. Compare against ordinary reference counting and aim for zero additional cycle bookkeeping on proven acyclic types.

Useful precedents include [PHP trial deletion](https://www.php.net/manual/en/features.gc.collecting-cycles.php), [Nim ARC and ORC](https://nim-lang.org/docs/mm.html), [Nim's trusted acyclic annotation](https://nim-lang.org/docs/manual.html#pragmas-acyclic-pragma) and [concurrent cycle collection research](https://csaws.cs.technion.ac.il/~erez/Papers/CycleCollection.pdf). The proposed enforced constraint would check uncertain writes. A trusted annotation alone leaves that obligation with the programmer.
