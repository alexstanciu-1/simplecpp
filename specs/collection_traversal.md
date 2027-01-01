# Native collection traversal

Doc Status: normative
Scope: v0.2 runtime/generator primitives. The [compiler foreach slice](../compiler/docs/foreach.md) consumes this protocol.

## Protocol

Vector, typed hash, mixed and dynamic share generated `iteration_limit()` and
`iteration_next(position, limit, outputs...)` methods. The publication plan records
these as compiler-internal traversal bindings, not source-visible methods.
Public headers expose concrete signatures, with no templates or storage details.

The caller evaluates the source once, keeps its wrapper/containing owner alive,
captures its physical extent, and starts an int64 position at zero:

```cpp
auto limit = values.iteration_limit();
scpp::int64 position = 0, value = 0;
while (values.iteration_next(position, limit, value)) {
    // Body may mutate values; no storage reference survives this boundary.
}
```

There is no cursor object, registered observer, retained table owner or snapshot.
Every advance reloads current storage and checks its current extent. Vector indexes
are physical positions; hashes skip deletion holes. Hash compaction is not added.
The original limit never grows. Each successful step copies the selected element
(and key when requested) before publishing outputs. Copy/allocation failures throw
normally. Supported element moves are nonthrowing. Negative position/limit throws
`std::out_of_range("iteration_bounds")`.

Value-only overloads avoid key materialization. Vector keys are int64; typed hash
keys retain their declared type. Typed hashes also publish iteration_next_key,
which copies only the selected key and commits the cursor after publication.
An internal iteration_current_value operation copies from the slot immediately before
that committed position. The caller must prove the same wrapper and selected entry
remain valid between advance and read. Native bounds and live-slot checks remain in
place. The read exposes no table pointer or reference.
Mixed/dynamic keyed overloads return int64
`key_index` plus string `key_text`: -1 denotes text; nonnegative denotes an integer
key. Integer keys clear key_text. This follows their existing normalized key domain
and does not make dynamic depend on mixed. Text keys preserve all bytes, including
NUL. The compiler will own materialization of a source-language key binding.

The provider binding `traversal_value_exact_key` uses the traversed value type
as the indexed write destination. The traversed key type supplies the native entry
key type. Preparation requires that exact type and reports a mismatch at the key
expression using the provider’s diagnostic prefix. Lowering uses the same type
for the identity conversion. The `indexed_store` recipe selects the mutable member
taking the exact key and value types. A vector store rejects an out-of-range position.
A hash store inserts a missing key or replaces its existing value. During writable
foreach, preparation uses that missing-key policy to guard separate stores through
the iterated local or an alias. A potentially inserting store is guarded even when
the written key already exists. A bounds-checked replacement keeps its ordinary checks.
The `indexed_read` recipe selects the checked member that returns a value copy.
A missing position or key raises the ordinary provider error. PHP hash `??`
uses its separate `coalescing_lookup` member to distinguish a miss from a present zero.
`coalescing_lookup.source_index` grants the PHP indexed `??` binding.
`indexed_probes.source_index` independently grants indexed `isset`. The ordinary
and regex probe recipes select their headers and supported payloads. Application
hashes use the ordinary payload rules and generate a probe for the concrete type.
Withdrawing either grant preserves checked reads and the other binding.

The hash recipe pairs source helper names with native members for three lookup roles.
`key_presence` tests whether the key exists. `copied_lookup` returns a published
nullable copy, preserving a present zero. `shared_lookup` returns an optional
handle to the same object for required shared class values. A miss leaves the
collection intact. Each helper borrows the receiver and checks the exact key type.

The optional `index_paths` list grants two independent operations. `nested_store`
requires a checked slot on each collection in a writable path. `conditional_store`
requires an entry-presence probe on the receiving collection for PHP `??=`.
A nested conditional store needs both. Ordinary indexed stores and the writable
foreach insertion guard follow `indexed_store` independently of these grants.

A provider's `source_methods` grants access to members present in the specialization's
native method plan, including inherited members. Each grant declares ordered parameter
roles (`key`, `value`, `count`), result, receiver mutation and any required adaptation.
Generation validates the signature and preserves native argument borrowing and optional
capacity. Withdrawing a grant hides the member from source calls and published aliases.
Internal runtime operations retain access to the native member.

The `cardinality` recipe names two read-only, zero-argument members. Count
returns the provider's count type and emptiness returns a boolean.
`append_value` selects a mutating overload taking the exact stored value.
Vector append returns void. Hash append requires an `int64` key and returns
the assigned key. The same restriction controls native member generation
and admission of an unkeyed store on published and application-defined hashes.

## Ownership and mutation

Cursor and output slots must be distinct caller-owned variables, not element
references. The source wrapper must remain alive through each call and body.
A shared owner containing a field must be retained by the caller; an unowned field
address does not extend lifetime. The primitive borrows the wrapper, not its table.
Boxed value output may alias the source wrapper: selection is staged before the
source is replaced, with no subsequent access to its old storage.

Mixed retains normal COW and dynamic retains shared table identity. Traversal adds
no table owner, so it does not itself cause a mixed detach. Current packed versus
associative mode is checked on every boxed advance. Replacing a boxed source with
scalar/null throws `boxed_expected_container`, even after the old limit is reached.
Valid empty typed/boxed containers simply return false.

Across source flavors, traversal of an unmodified typed hash visits live entries in key insertion order. This applies to key-only, value-only and paired traversal. Replacing a value keeps its position. Erasing a key and inserting it again places it last.

Mutation during traversal has no stable visitation promise: entries may shift, disappear, change or
be replaced. Bounds and hole checks prevent invalid slot access; no old entry
sequence is preserved. Independent loops have independent integer positions.
This value traversal protocol excludes concurrent mutation and escaping element
references. These methods do not make arbitrary dangling native references safe.

## Fixed arrays

By-value traversal evaluates the receiver once and visits its logical extent in index order. Each iteration copies the current byte or the entire selected inline row before running the body. Changes to the copied row are independent. Writes to a later source element are visible when traversal reaches it. An empty dimension runs zero iterations. A requested positional key is an int64 index. A fresh row binding counts toward the ordinary inline frame limit. Writable element bindings remain restricted to their existing collection types.

## PHP writable vector and hash foreach

In a synchronous body, `foreach ($items as &$item)` and
`foreach ($items as $key => &$item)` accept a named writable local or parameter of typed vector or hash type.
Writes through a mutable reference parameter update the caller’s collection;
writes through a by-value parameter update the callee’s copy. An owned variadic pack (such as `int ...$items`) follows
the vector rule, including when the caller unpacks a vector. An empty pack runs
zero iterations. Read-only references and read-only packs are ineligible.
The element name is fresh and scoped to the loop. Each iteration
selects one vector index or live hash entry. Changing the optional key variable leaves the selection intact.

A synchronous writable loop may also select a direct vector or hash field of a
named shared owner, as in `foreach ($session->rows as &$row)`. Check field write
access and retain that owner once through loop exit. This form requires proof that
the entire body preserves the selected storage, including operations through
other handles. Scalar and text writes to the selected slot or its inline fields
can qualify. Independent scalar locals may accumulate values from the loop,
including inside conditional branches. Check their conversions and cleanup
under the same rule as the element mutation.
Reject unproved helper calls, closure calls, owner replacement and
structural changes through any alias. These stricter checks apply to field roots
even where a named collection below permits a call or capture. Break, return
and exception unwinding release the retained owner after the last slot use.

Reading the element reads the current slot. Assignments and supported compound
updates replace it immediately. Reads through another name for the collection see
the completed write, including before a break, return or exception. A by-value
capture takes the current element value. Shared handles retain object identity.
For an inline record, assignment, compound assignment and prefix or postfix
updates write through the selected slot, including along nested inline fields
such as `$point->meta->n++`. Ordinary field access, setter visibility, readonly,
conversion and [update result rules](expression_evaluation.md#assignment-and-update-results)
apply at the same points as for a local record. Earlier value copies retain
their contents.

A live inline record may receive a direct synchronous method call. Its exact
inline scalar or text field may also supply a scoped reference argument to a
direct synchronous source function when the reference representation matches.
Both forms require a proven callee, stable arguments and defaults, and a
non-reference result. The binding must still identify the active iteration.
Neither a capture nor a value copy supplies that identity. Callers observe
writes in place, including when a later operation throws. No copy-back occurs.

The collection must keep its size, order and storage throughout the loop. Preparation
rejects append, removal, resize, reserve, reset, replacement and mutable reference
calls on the collection or a lexical alias. A closure with a mutable capture of that
storage cannot be invoked during the loop. By-value and read-only helper calls
remain eligible. A direct synchronous source free function with a value or void result
may take the selected element by exact-type mutable or read-only reference when
its declared parameter supports that mode. The borrow lasts through that invocation.
A read-only parameter observes replacement or mutation through a second parameter
bound to the same slot. Writes remain visible if the helper throws. The same collection protections
apply during argument evaluation and callback re-entry. Indirect
calls, local aliases and segment grants cannot borrow the selected element.
A method receiver has only the scoped permission described above. Ordinary indexed writes to existing
vector slots remain visible through the loop binding.

An inferred local PHP closure inside the loop may capture the selected slot with
`use (&$point)`. Creation binds the current slot once. Direct calls of that
local during the iteration read and write the live element under the same access
rules as the loop body. The borrow ends with its lexical scope, including on
continue, break, return or exception. A nested inferred local closure may recapture that binding by reference. It binds
the reference held by its enclosing closure, including after the visible loop key
changes. Each borrowing closure may be called within its lexical scope or passed as a
named local to a direct synchronous callback-view consumer. Storing or returning
either closure is rejected. Nested by-value
recapture of a borrowed binding remains deferred.

A consumer takes a required view by value, for example
`function applyTwice(callback_view<void> $op):void {$op();$op();}`. Its body
may invoke its parameter directly or forward it to another direct synchronous
consumer. A consumer may also declare a required by-value bool before the view,
as in `applyIf(bool $enabled, callback_view<void> $op)`. An `if` or `elseif`
condition must read that parameter directly. Every branch, including `else`,
obeys the same body rules. A consumer forwarding to a two-parameter consumer
passes its own flag and view in their declared slots. Forwarding passes the
existing pointer and invocation function. Preparation checks each consumer in its
defining file and rejects storage, scheduling and
suspension. The caller supplies an inferred local closure with the exact nullary
void signature. Its possible writes are checked as for a direct invocation,
including when the caller supplies a false flag.
The view passes a pointer to the existing closure and a typed invocation function
for the duration of the synchronous call. Each invocation observes the live slot,
and a throw unwinds through the consumer with earlier writes visible.

For a borrowed source, the loop also protects other mutable reference parameters
and by-reference lexical captures of the same canonical collection type. Distinct
names may refer to the same caller slot. Reads through these names observe writes
immediately. Structural mutation resumes after the loop. A by-value parameter
remains independent. A lexical closure with a mutable capture of a protected
slot cannot be invoked during the loop. Typed callback forwarding requires a
capture-free target, and owned callable storage excludes borrowed environments.
Passing a protected slot as a mutable argument to either form is rejected.

A writable hash loop visits live keys in insertion order, including after erasure
and reinsertion. Write through the element binding to replace the selected value.
Preparation rejects separate indexed writes through the hash or an alias, even
when the written key exists. Keyed assignment could otherwise insert a new entry.

## Typed map and filter

The general API exposes six synchronous helpers. C++ can use the general API by
default. Other flavors select it with the project setting `"general_api": true`.

| Operation | Vector input | Typed hash input |
| --- | --- | --- |
| `collection_map(source, op)` | Dense `vector<U>` | `hash<U,K>` with original keys |
| `collection_filter(source, predicate)` | Dense `vector<T>` | `hash<T,K>` with original keys |
| `sequence_map`, `sequence_filter` | Same vector operations | Unsupported |
| `keyed_map`, `keyed_filter` | Unsupported | Same hash operations |

Providers declare their general transform domain and supported operations in
metadata. Each sequence or keyed form also admits its corresponding collection
helper. A collection-only provider admits the collection form alone.
The input provider recipe names the mapped result family and specifies whether to
carry the source key type. Preparation specializes that family with the callback
return type. The output provider recipe selects append or keyed insertion. General
filters build a fresh result of the input type. Its builder appends survivors
for a dense sequence or inserts them under the observed key for a keyed table.
All four filter forms use the same runtime entry loop. PHP `array_filter`
selects a key-preserving subset builder even for a dense source. The vector recipe
selects a hash specialized with the traversed value and position types. The hash
recipe selects its own specialization. All four map
forms likewise share one map loop.

T is the input value type, K the hash key type and U the map callback's result.
The result must be an available runtime or application collection specialization.
For table-valued `mixed` and `dynamic`, the two `collection_*` helpers preserve
the input family and the actual keys in encounter order. Map requires a same-family
callback result. Filter requires bool. Empty input yields a fresh empty table of
the same family. A scalar or null input raises the existing boxed traversal error
before any callback invocation. Copies of nested values follow ordinary mixed
copy-on-write and dynamic shared identity. Fixed-array transforms remain deferred.

Both arguments are evaluated once under ordinary call rules. The helper borrows
the live input and keeps its selected owner alive through traversal. The foreach
bounds and mutation rules above apply. The callback receives one visited value
by value, runs once for each visited entry, and may have ordinary synchronous
side effects. A map stores its returned value. A filter requires a boolean and
keeps the original visited value on success. Hash output retains insertion order
and exact keys. Each result has fresh outer storage.

Named functions, static method references, compatible closures and typed callable
values can supply the callback. The signature requires one exact, required value
parameter and a non-void value result. Inline lambdas can obtain their input type
from the collection and their filter result type from context. An inline map lambda
needs a declared result. Traversal of an empty input returns a typed empty output
without invoking the callable. An absent owned callable fails on invocation under
the ordinary callable rules. An exception propagates and discards the partial result.

## Verification

`tests/collection_iteration.cpp` exercises all concrete vector/hash specializations,
both boxed families, growth, holes, shifting, clear, replacement, moves, nested
positions, packed-to-associative transitions, COW/shared identity, receiver/output
aliasing, embedded NUL keys and retained wrapper lifetime. Run the entire runtime
and this fixture with AddressSanitizer, UndefinedBehaviorSanitizer and leak detection
when changing the protocol. Instrumenting only the fixture would miss storage bugs.

Validation on 2026-11-18: the mutation fixture passed with the whole runtime built
under Clang AddressSanitizer/UndefinedBehaviorSanitizer and leak detection. The
sanitized build used libstdc++; the installed libc++ reported an alloc/dealloc
mismatch in the pre-existing qualification probe's exception path. No sanitizer
category was disabled for the final fixture run. Leak detection required execution
outside the tracing sandbox. Normal runtime/publication checks used libc++.

Reproduce the instrumented build with a separate CMake/Ninja build directory,
`CMAKE_CXX_FLAGS=-fsanitize=address,undefined -fno-omit-frame-pointer -g0`,
`CMAKE_CXX_FLAGS_RELEASE=-O1 -DNDEBUG`, and target `collection_iteration_test`.
Run it with `ASAN_OPTIONS=detect_leaks=1 UBSAN_OPTIONS=halt_on_error=1`.

A focused four-family public-header consumer, compiled three times with Clang
O2/g0 and linked with mold against the prebuilt runtime, measured median native
wall 159.042 ms: compile wall 88.102 ms, frontend 31.613 ms, LLVM backend 15.006 ms,
link wall 68.691 ms. Medians are independent, so components need not sum exactly.
This is a native protocol fixture, not a compiler foreach or traversal-throughput
benchmark; there is no PHP compilation stage in these measurements.

## Construction-aware application outputs

Application-defined element traversal does not require default construction of an element.
The generated concrete output slot starts empty. Advancement selects and copies the value
(and requested key) before publishing the output and committing position. A throwing copy
leaves the previous output, key and position unchanged. No element-storage pointer escapes
the advance call. Exhaustion leaves outputs unchanged. Existing bounds, holes, mutation
and receiver-lifetime rules apply equally to reference outputs and construction-aware slots.
A by-value loop owns one published output. Selecting the first element starts its lifetime.
Further advances assign that same output. Internal staging and cursor moves introduce
no authored destructor calls. Break, return, throw, exhaustion and cursor close destroy
the active output once, using its current fields. An empty traversal has no output to destroy.
Stored collection elements retain their own lifetimes.

## Python indexed reads

A provider admits Python subscripting with `python_index_read`. It supplies key
validation, the result type, and the checked read. Vector and typed hash publish
this contract. Positional worker segments bind it directly and hash segments
reject indexed keys during validation. Boxed providers publish the
`python_index_read_snapshot` variant to keep the selected receiver alive by value
across an awaited key. The default string byte accessor stays limited to its
existing flavors. Indexed writes have their own admission rules.

## PHP array helpers

`array_map(callback, source)` visits each entry of one source in encounter order and calls the callback once per entry.
The provider selects the result builder from the callback return type. Vectors and
one-dimensional fixed byte arrays build a dense vector of mapped values. Typed hashes
preserve their key type and keys, including sparse integers. Boxed tables build a fresh
table of the same family and require that family as the callback result. Preparation
rejects a missing builder before code generation. A throwing callback discards the
partial result.

`array_filter(source, predicate)` retains matching entries in
encounter order. The source supplies an entry cursor and an associated result type.
The result builder creates an empty collection and inserts each retained value at
its original key. Vectors and one-dimensional fixed byte arrays use the positional
result family from metadata. For example, filtering `[10,20,30]` for `30` produces
one entry at key `2`. The default fixed-byte-array result is `hash<byte,int>`.
Typed hashes, mixed and dynamic use their own keyed result builders. Preparation
requires an available builder for the element type. Omitting the predicate uses the published scalar condition of each
element, including the false string `"0"`. Boxed tables require a callback.
The callback contracts are the same as for the general transforms above.

`in_array(needle, source[, strict])` uses the receiver’s published value cursor and
stops at its first match. This slice admits a comparable scalar needle of the
exact element type. Both flag values use the element's published equality. All
supplied operands, including a computed flag, evaluate once. Typed vectors, typed hashes and one-dimensional fixed byte arrays qualify. An indexed row can supply the byte array. Fixed arrays use their logical extent for both count and traversal, including extent zero. Boxed traversal supplies boxed values, which do not meet this helper’s exact scalar equality requirement.

## Position indexes for completed ID batches

PHP and Simple C++ support a synchronous local position index. The vector provider
declares eligible key widths in its recipe. The standard provider accepts
`int64`, `int32` and `uint32`. The two 32-bit types require the numeric module.

```php
$ids vector<int> = [42, 7, 19];
$byId = index_positions($ids, index_strategy::hash);
$position = $byId->find(7);  // nullable<int>, present with position 1
```

The position indexes the original batch and any parallel row vector. Position zero
is a hit. A miss returns an empty nullable. The lookup ID has the vector's element
type. All key values are usable, including negative signed IDs and UINT32_MAX.
Construction rejects duplicate IDs with `duplicate_index_id` and leaves the input intact.

The caller chooses a strategy at the construction site.

- `index_strategy::hash` builds buckets containing positions. Equality reads the ID
  at the candidate position in the original vector. Construction requires an owned
  vector local or by-value parameter. Scope the index around lookups. Preparation
  checks that the original ID buffer remains stable and rejects unproven aliases.
- `index_strategy::direct` builds an independent table with one 32-bit position
  per integer from the minimum ID through the maximum. Its optional third argument
  bounds table bytes. The default is 64 MiB. An empty table fits a zero budget.
  A negative or insufficient budget raises `index_direct_budget_exceeded` before
  table allocation. Overwriting the source vector later leaves the mapping intact.

Both forms initialize a local that can be observed through `->find` within its
scope. Callers can branch on their own density and memory policy. Indexing the ID
vector leaves the separate row vector and its objects in the caller's ownership.

## Weak hashes

`weak_hash<T,K>` stores weak handles to application records using the ordinary
hash storage and key policy. Assign a slot with `$cache[$key] = weak($owner)`.
`hash_contains` observes liveness without retaining the owner. `count` and
`empty` scan physical slots without deleting entries. By-value foreach locks
each target on arrival, skips expired targets and yields a strong handle in
insertion order. Later targets can expire during the loop.
Key-only traversal, such as JavaScript `for (key in cache)` or Python
`for key in cache`, checks liveness on arrival and yields the key without
retaining the target or removing the entry.

Use `$cache->lock($key)` for reads. It returns an optional owner and erases
an expired hit using the same lookup. `$cache->prune_expired()` removes all
expired entries and returns the number removed. Both require writable access.
There are no destruction notifications. Unvisited expired entries can retain
keys and control blocks until cleanup.

An ordinary `hash<weak<T>,K>` counts and traverses stored slots even after
expiration.

## Weak object keys

`weak_key_map<V,K>` compares shared application class and interface keys by
owner identity, including across interface views. An uninitialized local declaration,
an empty local literal and a defaulted field start empty. The first insertion
allocates the table.

`put` snapshots its arguments once in written order and inserts or replaces the
value. `remove` immediately retires a key. `has` distinguishes a stored default
from a miss. A missing `get` leaves the map unchanged and returns the following
value.

| Value transport | Missing result |
| --- | --- |
| Boolean | `false` |
| Signed 64-bit integer (`int`) | `0` |
| String | `""` |
| Required shared application class or interface | `null` |
| Copyable inline Element product | A fresh default value |

Products require a supported physical layout and DefaultConstructible.
The default uses declared field initializers or a public zero-parameter
constructor, invoked only on a miss. Deferred fields and authored destruction
are outside this product transport. Strings and products have value semantics.
Mutating a source, a lookup result or a foreach copy leaves the stored value
unchanged. Shared members retain their ordinary shared identity.

Reads and insertions opportunistically inspect other slots and release values
whose keys have expired. An idle map can retain those values until the next
operation, an explicit `prune_expired()`, or destruction. A strong path from
a value back to its key keeps that key alive. By-value foreach snapshots weak
keys in insertion order and reads the current value for each surviving key.

### Shared standard collection providers

For value traversal evaluate the source once and retain the selected owner
or temporary. Bound visits by the initial extent and recheck the current
live extent at each step. Dense deletion may shift later positions. Key-only
traversal need not copy a value. Deliver requested bindings through ordinary
typed initialization or assignment and clean up on every control-flow edge.

### Private read-only delivery

Ordinary by-value iteration retains independent value semantics and requires
copy permission even when optimized. After preparing the body, the compiler
may observe a checked initialized slot for one visit when the provider
guarantees equivalent observation, the binding is fresh and identity typed,
and no reachable effect can change or invalidate the observed value, expose
its identity, consume it or retain the borrow. A const input alone does not
exclude mutable aliases. The owner stays live through the last observation.
End the borrow on all exits without destroying the slot. Preserve key
delivery, bounds failures, evaluation order and the live extent checks.

Unknown effects or insufficient evidence keep ordinary owned delivery.
This proof grants no source reference, mutation or new admission. It is
independent of writable traversal. An implementation-only allocation for
an elided copy may disappear under the copy construction contract.

Writable traversal requires a validated scoped projection and structural
mutation exclusion for the whole loop. Bind the actual slot for each body.
Completed writes are observable immediately through aliases and survive
exceptional exit. Never defer changes to a write-back at iteration end.
Apply the same protection during argument evaluation and callback re-entry.
The existing source restrictions on borrowing, transforms and suspension apply.
