# Collection access and mutation

Doc Status: normative

## Value iteration

Value iteration visits the elements of the admitted receiver in encounter order. The [traversal contract](collection_traversal.md) defines ownership, mutation and lifetime for each supported receiver. Vectors have dense integer positions. Hashes retain key type, key identity and live insertion order. Removing a key and reinserting it puts the new entry at the end.

Extract a result under the [source result contract](carrier_slice.md#source-result-use)
before using its payload as a `foreach` source. The extracted payload follows
its collection's traversal and ownership rules, including mixed copy-on-write
and dynamic shared mutations.

## PHP flat destructuring assignment

A standalone `[$x, $y] = expression;` reads integer keys 0 and 1. A keyed form such as
`["id" => $id, -1 => $last] = expression;` reads the literal integer or string keys in
written order under the source collection’s ordinary key contract. Use either positional
bindings or keyed bindings throughout. Each destination is a named local or parameter.
The flat form accepts a trailing comma.

Evaluate the indexed collection once. Each reached binding reads one entry, applies
ordinary assignment conversion and publishes its write before the next read. A fresh
local in the enclosing scope infers the entry type. Extra entries are ignored. A repeated
target receives each write. Missing keys, stored nulls and conversion failures follow
ordinary indexed reads and assignments. If a binding fails, earlier writes survive and
later bindings do not execute.

Replacing a destination that aliases the RHS slot still leaves the originally selected
collection available for subsequent reads. Any temporary receiver lives through the
last write or until unwinding. Bindings copy values under their usual ownership rules.
Nested patterns, skipped positions, reference bindings, expression keys and destructuring
inside a foreach header are outside this statement form.

## Indexed compound updates

A value read or presence check never creates an entry. A missing key in
a coalescing read selects its fallback without insertion. A conditional
assignment can initialize the selected entry on a miss when the receiver
permits insertion. A present entry skips the fallback under the applicable
presence rules. Each intermediate lookup follows its own access contract.

Evaluate each reached receiver and key once under the
[evaluation rules](expression_evaluation.md). Retain the selected branch,
receiver and keys through any following operation that needs them. For
example, `($rows[row()][key()] ??= initial())++` uses each key once. A miss
initializes the counter before incrementing it. The postfix value is the
counter immediately before that increment.

An existing-element update checks the selected element and saves its old
value before evaluating the RHS. Revalidate the saved path before replacing
the element after possible interference, including suspension. Use the
saved keys even if their source variables changed. A missing element fails
the checked replacement without reinsertion. Failure before commit leaves
that replacement unapplied and preserves earlier effects. A committed
replacement follows the [snapshot and retirement rules](expression_evaluation.md#assignment-and-update-results).

A retained shared element can supply an object's field even after the
collection replaces its handle. An inline field instead requires proof that
its containing storage survives the operation. Preserve unique-owner
lifetime restrictions as well. A provider can implement an update through
checked read and replacement operations. Those operations grant neither
an escaping reference nor permission to append, remove or reset storage.

For a published mutable vector or hash with narrow integer elements, indexed
`++` and `--` follow the element's scalar rules, including unsigned wrap at
the element width. Numeric compound assignments use the same operator admission,
promotions and checked write-back as an ordinary scalar destination of that
type.

Fixed arrays have a declared extent. Indexing checks bounds. Passing whole collections by reference borrows eligible stable storage. An indexed value does not thereby become a native reference. See [compiler reference coverage](../compiler/docs/collection_references.md), [hash keys](../compiler/docs/hash_keys.md), and [collection presence](count_empty_isset_contract.md).

## Shared-owner hash keys

A shared key retains its allocation. Copies compare by owner identity, including across admitted base/interface views. Different allocations remain distinct even when their fields compare equal. An empty owner is a distinct admissible key. Removing an entry releases its stored key.
