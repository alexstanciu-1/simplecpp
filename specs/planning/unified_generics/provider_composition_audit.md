# Physical providers and composed calls

Doc Status: planning

Audit of `df4d3473c`. Specialization remains the default. No implementation or new source permissions proposed for immediate rollout.

## Isolating two causes

Thirty local probes used unified preparation, lowering and both emitters. For each binding, compare a direct leaf to an otherwise identical relay returning the leaf call. Count the route for the outermost call. Each cell gives direct / relay. S is a one-int struct and C is an ordinary shared class. These are emission observations, with no runtime timing or execution.

| T in const vector<T>& | count(a) | a[0] | return a |
|---|---|---|---|
| int | shared / concrete | shared / concrete | shared / shared |
| S | shared / concrete | concrete / concrete | concrete / concrete |
| C | shared / concrete | shared / concrete | concrete / concrete |
| uint32 | shared / concrete | shared / concrete | concrete / concrete |
| vector<int> | shared / concrete | shared / concrete | shared / shared |

Every probe emitted. The five count wrappers specialize even though their leaves consume no element descriptor. The nine concrete free-function instances across the [older composed fixture](coverage.md#goal-4-observations) have distinct causes. Four are identity and nullable identity lookup/store bindings. Five are forwarding instances. The Index method is separate.

## Where the decisions diverge

1. [Binding](../../../compiler/04_analyze/prepare/generics.php#L159) recursively substitutes collection arguments. The ordinary vector check also demands transfer and replacement together and excludes inline records. Header-only calls already avoid those requirements. Table policy and whole-table copy both depend on the closed collection layout list.
2. [Physical layouts](../../../compiler/types/definition.php#L357) distinguish six vector storage families. The whole-value provider recognizes three shapes. [Sequence storage](../../../compiler/05_backend/native/sequence.hpp) already owns copy and destruction. Qualify its retained layout and child lifetime independently of the separate native wrappers. A bounded scratch slot does not establish a record's actual array stride. Verify the projection to an independent result, including managed fields, before relaxing the record check.
3. [Body summary](../../../compiler/04_analyze/prepare/element_contract.php#L135) models direct ordinary calls through one element binder. [Graph closure](../../../compiler/04_analyze/prepare/shared_generics.php#L636) maps ordinary edges through the result binder and tracks one mapping per declaration in a traversal. Older forwarding carries positional substitutions with a limited physical contract. A callee name alone cannot describe two differently bound calls in one caller. Keep the executable canonical and represent substitutions on each call.
4. [Projection selection](../../../compiler/04_analyze/prepare/shared_generics.php#L520) already separates header, table, element, key and retained slot operations. [Concrete hash lowering](../../../compiler/05_backend/lowering/hashes.php) already recognizes identity storage. Preserve allocation identity, null handling, key retention and order. Membership alone should not require an independent value copy.
5. [Method publication](../../../compiler/04_analyze/prepare/generics.php#L751) handles receiver substitution separately. Reuse shared free functions from methods first. Sharing method bodies requires a receiver and field projection contract.

## Proposed checkpoints

1. Record requirements by operation and place. Resolve the same facts for direct and forwarded calls, retaining concrete fallback and recording the first missing provider. Compare header-only, read-only and replacement requirements.
2. Carry ordered binder substitutions, fixed arguments and composed children on call edges. Reuse the current worklist, worker restrictions, visibility and incremental invalidation. Test a callee used twice with different substitutions, reordered binders, mixed caller order, recursion and same-cost edits. Bound shape-expanding recursion.
3. Qualify sequence copies, record reads and retained stores, then identity-key policy using the same requirement checks. Preserve independent snapshots, rollback, final release and alias behavior. Keep unpublished combinations separate. Verify all four matrices, paired probes, grouped sanitizers, implementation counts and performance before a default decision.

Generic receiver sharing, publication expansion and opaque performance tuning need separate review.
