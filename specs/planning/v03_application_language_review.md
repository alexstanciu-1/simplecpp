# PHS application language review for v0.3

Doc Status: planning

Use the [compiler capability plan](v03_compiler_capabilities.md) for
implementation and verification across types. This review records the
application examples and language decisions from the PHS review at
`555d1f4a6c5a` on 2026-12-30. Examples of rejections in the numbered
sections describe that earlier build.

## v0.2 hotfix inventory

Status at `683d06896` on `codex/physical-operations`. The original review
identified thirteen candidates. The [release roadmap](v0.2_release/README.md#beta-priorities)
keeps cooperative async limited in v0.2.

- [PR #249](https://github.com/alexstanciu-1/simplecpp/pull/249) covers
  five candidates within the scopes below. It also adds postfix updates
  on eligible indexed `??=` results and documents strong capture cycles.
  Broader expression forms, hash-backed inline struct writes and additional
  closure shapes remain separate from this evidence.
- [PR #250](https://github.com/alexstanciu-1/simplecpp/pull/250) addresses
  9.5 for the [seven-case replay](v02_diagnostics_hotfix_handoff.md#focused-replay).
  It preserves admission and identifies the source locations of failures.
- The seven cases in section 8 remain [documented SDK limitations](../../runtime_2/README.md#cooperative-async-limitations).
  Missing frame slots remain compiler defects. The original cases below
  are useful regression inputs for v0.3 lowering work.

| Item | Status | Scope | Alternative or verification point |
|---|---|---|---|
| 4.2.A | PR #249 | Update fields on indexed shared objects, including compounds and relation replacement | Select the object into a local first |
| 4.2.B | PR #249 | Update inline struct fields in vectors | Edit a copy and store the whole element back when safe |
| 5.1 | PR #249 | Pass a capture-free local predicate to a shared Item filter | Inline the predicate or use a named function |
| 5.2 | PR #249 | Capture a scalar threshold or shared rule in a synchronous Item filter | Use an explicit loop |
| 5.3 | PR #249 | Call inferred local closures directly with existing capture syntax | Verify repeated writes through a borrowed counter separately |
| 8.3 | SDK limitation | Assign an awaited result directly to a non-nullable string field | Save the receiver before awaiting, then assign |
| 8.4.A.D | SDK limitation | Call a synchronous function with a reference argument and an awaited sibling | Await into a local first for a stable named destination |
| 8.4.B.2 | SDK limitation | Assign an awaited result to a field on an indexed object | Retain the selected object before awaiting |
| 8.4.B.3 | SDK limitation | Support indexed compound updates with an awaited RHS | Preserve the old value and key and recheck the destination |
| 8.4.B.5 | SDK limitation | Clear a vector or hash field with `[]` in an async body | Use a synchronous helper |
| 8.4.C.2 | SDK limitation | Iterate over application objects with an awaited loop body | A bounded indexed loop worked for vectors |
| 8.4.D.7 | SDK limitation | Acquire a file lock directly in an async function | Acquire in a synchronous helper returning the handle |
| 9.5 | PR #250 | Replace internal compiler terminology with actionable source diagnostics | Seven async cases covered by the focused replay |

Separately, escalate confirmed violations of existing contracts, including
incorrect evaluation, corrupt partial updates, lost ownership, repeated
cleanup and thread-affinity violations. These are investigation triggers.

## 1. Ownership at a call boundary

```php
$customer = get_customer($id);
```

The inferred local accepts a fresh return. Separate PHS probes with a class
returning `Customer` and a struct factory returning `unique<Customer>` both
read back ID 42 through Runtime 2 and LLVM 2 in Debug. No syntax change needed.

### 1.2. Named unique owners — open for v0.3

With the unique return above, compare these alternatives.

```php
$next = $customer;
$next = move($customer);
```

The first probe rejected copying the named unique owner. The second transferred
it and read back 42. The [ownership contract](../ownership_slice.md#application-struct-ownership)
requires explicit transfer here. Open question for v0.3 — should a proven
last use of a named unique owner admit implicit transfer? Consider a later
read, a live alias and a finally block observing the original slot.
The [existing last-use plan](v03_bootstrap_implementation_plan.md#25-first-integration-slice--last-use-transfer-of-owned-values)
optimizes an already legal value assignment under observable equivalence.

Use a single-use ticket as the example. Compare inspecting it, handing it
to a consuming function and attempting to use it again. A consuming signature
could determine transfer independently of later reads. Decide separately
whether a moved slot stays readable as empty or requires reinitialization.
Keep explicit `move` in v0.2.

| Reference | What determines the behavior |
|---|---|
| [Rust](https://doc.rust-lang.org/book/ch04-01-what-is-ownership.html) | Passing a non-Copy value by value moves it. A reference borrows it. |
| [Swift](https://docs.swift.org/main/documentation/the-swift-programming-language/declarations/) | A noncopyable input can be borrowed or consumed, with ordinary call syntax for either. |
| [C#](https://learn.microsoft.com/en-us/dotnet/csharp/language-reference/keywords/reference-types) | Class references can alias. [Scoped disposal](https://learn.microsoft.com/en-us/dotnet/csharp/language-reference/statements/using) schedules cleanup independently of other aliases. |

## 2. Conditions

Agreed guidance — use `is_success($r)` for result success, `$value !== null`
for nullable presence, and `$r === false` for a false sentinel with a disjoint
payload. Check empty text and zero in examples. For `result<?int>`, successful
null still passes the success test. [Carrier state](../error_values_and_take.md)

## 3. Consolidate generic and concrete operations in v0.3

```php
function direct(int $x): int { return $x; }
function keep<T>(T $x): T where T: Element { return $x; }
```

Both calls returned 42 in a staged Debug build. LLVM 2 passed the concrete
integer directly and supplied a descriptor, input address and output address
to the shared generic. Follow up with a managed record through local binding,
replacement and return. Compare source behavior, cleanup and diagnostics
across concrete, shared and detached calls. Track any operation that requires
independent semantic decisions in lowering.

### Work sequence

1. Trace the same helper with a concrete type and a type parameter through
   parsing, preparation, lowering and LLVM 2. Compare the prepared operations,
   storage choices and cleanup edges. Include the detached caller's view.
2. Share the rules for initialization, replacement and return wherever the
   source contracts agree. Preparation owns legality and required capabilities.
   Lowering consumes those facts and places acquisition, publication and
   rollback. Keep direct instructions and descriptor calls available for
   their respective layouts. Start with [local initialization](../../compiler/05_backend/lowering/function.php#L1095).
3. Check a scalar, a record with heap text and a shared field, and a nullable
   version of that record. Compare results, identity, destruction order and
   failed replacement with an initialized destination. Include a negative
   case where the body requires copying a move-only value.

Completion criterion — equivalent operations have one source of semantic
decisions and matching observable behavior across supported routes. Document
any remaining route-specific requirements and their ABI or capability reason.
See [generic publication](../authored_libraries.md#generic-publication-strategies).

## 4.1. Identity map lookup and creation

For a PHS `hash<Customer,int>` with required shared values and a stable ID,
the v0.2 [conditional assignment](../conditional_expression_matrix.md)
already supports lazy initialization.

```php
$customers[$id] ??= new Customer($id);
$customer = $customers[$id];
```

For repeated reads, keep the first lookup's result.

```php
$customer = $customers[$id] ?? null;
if ($customer === null) {
    $customer = new Customer($id);
    $customers[$id] = $customer;
}
```

At the baseline, a staged Runtime 2 Debug probe created one Customer for
two requests, preserved identity and exposed mutation through the second
handle. Instrumenting the emitted LLVM definition of
[`runtime_hash_position`](../../runtime_2/collections/hash.phs) counted five
calls for one miss followed by one hit with either `hash_contains` plus
insert and reread or the two-statement `??=` form. Both `?? null` and
`hash_get_or_null` followed by conditional insertion made three calls.
These counts exclude bucket vacancy searches during growth. A separate
`??=` probe evaluated a computed key once per statement. A throwing factory
left the missing key absent and retry succeeded.

The compiler rejects expression-form `??=` and has no `get_or_create` method
on this hash. No v0.2 blocker found for the tested use.

### Agreed v0.3 work

1. Support expression form, starting with
   `$customer = ($customers[$id] ??= new Customer($id));`. Yield the existing
   present value or the successfully stored value after conversion. Preserve
   identity, single evaluation of receiver and key, lazy fallback and the
   statement's failure behavior. Verify missing, stored null, present zero,
   factory failure and retry. Specify result lifetime for each admitted type.
2. Optimize typed hash access to use one key search on a hit and on a miss
   when the saved position remains valid. Verify search counts independently
   of source behavior. A fallback may replace the hash or insert the same key.
   Preserve write-back to the current hash at the saved key. Revalidate or
   search again when mutation or growth can invalidate a position.
3. Support writable results for `??=` when the selected destination permits
   the outer write. Start with `($counts[$key] ??= 0)++;` and
   `($totals[$key] ??= 0) += $amount;`. Preserve the selected destination
   and evaluate each key once. Check an existing zero, an absent entry,
   an invalidated slot during the outer RHS and failure after initialization.
   Define when the initializer commits and which uses may borrow the result.

## 4.2. Nested collection writes

Runtime 2 Debug probes at the baseline confirmed nested vector/hash assignment,
compound update and append. A missing intermediate hash key failed with
`hash_missing_key`. The [conditional fixture](../../compiler/tests/compiler_capabilities/collection_access/conditional.phs)
through its first two assignments produced `IKRIK47` including the final read.
The replacement row retained its sibling and received the write at the saved key.

For `vector<Item>` with class elements, `$items[0]->qty = 5;` worked, but
`$items[0]->qty += 3;` required a local handle. Assigning a nullable relation
through an indexed invoice also required a local handle. Both local updates
were visible through the original collection. For a struct element, direct
field assignment and compound update both rejected. Updating a local copy
required storing the whole element back. See [nested collection writes](../vector_slice.md#nested-collection-writes).

### A and B — v0.3 scope and initial v0.2 coverage

- **A. Indexed shared objects.** Support the same ordinary writable field
  operations as through a named handle, including compounds, increments and
  relation replacement. Retain the selected object across operand effects.
  Verify that replacing the indexed handle during the RHS still directs the
  write to the original object.
- **B. Inline struct elements.** Allow direct field updates such as
  `$items[0]->qty += 3;` to modify the stored element. Preserve independent
  local copies. Specify write-back when the RHS moves or replaces storage.
  Test vector and hash elements, readonly rejection, key evaluation once,
  failure before the store and preservation of sibling fields.

Compare broader cases against the indexed shared-owner and inline vector
coverage in PR #249 before extending the writable paths.

### C. Missing entries on writes — v0.3 direction

For an empty typed hash, Runtime 2 Debug reported `hash_missing_key` for
plain nested assignment and append after evaluating the RHS. Nested `??=`
and `+=` failed before invoking the RHS. Explicit `$groups["A"] ??= [];`
worked for both hash and vector children. Two successive appends preserved
both IDs. When the following append's RHS threw, the initialized group
remained empty.

Use a collection capability to grant default creation for specific missing
entry types and operations. Start with empty hash and vector children of
typed hashes. Allow grouping by append and nested keyed assignment. Never
implicitly construct application objects. Keep vector indices bounds-checked.

```php
$groups[$country][] = $customer;
$prices[$country][$product] = $price;
```

Numeric leaves require explicit initialization. A missing counter is an
error for `++` and `+=`. In v0.2 initialize the parent as well.

```php
$statistics[$country] ??= [];
$statistics[$country][$status] ??= 0;
$statistics[$country][$status]++;
```

In Runtime 2 Debug, two passes yielded 1 then 2. Bare increment with a
missing leaf raised `hash_missing_key`. The planned writable result in
4.1 enables `($statistics[$country][$status] ??= 0)++;` with an explicit
initial value. Keep reads strict and distinguish missing keys from stored null.
Decide how applications that require pre-existing groups express that policy.

Proposed failure rule for a direct write — publish a new path only when
the leaf write succeeds. Verify a throwing RHS, failed allocation and an
RHS that changes the same hash. Preserve independent operand effects and
evaluate each key once. An earlier explicit initialization statement has
already committed and stays observable if the later append fails.

## 4.3. Mutation during traversal

The [traversal contract](../collection_traversal.md#ownership-and-mutation)
bounds value iteration by the initial extent and reads current positions.
Writable iteration protects the selected slot against structural changes.

On the staged baseline in Debug, appending once per visit to `[1,2,3]`
visited 1, 2, 3 and left six elements. Removing index zero on the first
visit produced 1, 3. Removing every visited key from a hash ordered a, b, c
visited a and c and left b. These traces illustrate the risk of skipped
entries. Collecting keys first and then removing them worked.

### Agreed for v0.3

- During ordinary value traversal, removing the current vector or hash
  entry must visit the next surviving entry even if it shifts into the
  vacated position. Verify adjacent removals, first and last removal,
  deleting everything and early exit. Keep writable traversal's protection
  against structural changes. Specify how to handle aliases and additional
  mutations in the same iteration.
- Add `remove_if(predicate)` for bulk conditional removal. Preserve survivor
  order and hash keys. Specify predicate failure behavior, callback mutation
  rules and destruction timing. Test predicate counts and managed values.

### Explore deferred removal

Use `$list->flag_remove()` during traversal and `$list->remove_flagged()`
afterward so callers can combine selection with other work. Compare binding
the current entry implicitly with passing an explicit index or key. Consider
nested loops, duplicate marks, key reuse and early exit. Define who owns
pending marks and what happens on failure. Measure marking and compaction
cost separately. The application can avoid a second loop even when the
collection still needs a compaction pass.

## 5.1. Callback interchangeability — v0.3 scope and initial v0.2 coverage

Staged baseline, Runtime 2 Debug, PHS with `general_api` enabled. For
`collection_filter` on a vector of integers and a vector of shared Item
objects, named function references, inferred inline arrows and explicitly
typed inline arrows all selected 2 and 3 from 0, 2, 3. Both inputs kept
three elements. A typed capture-free arrow assigned to a local worked for
integers. For Item, preparation rejected the same predicate through the
local with a scalar collection diagnostic.

Accept compatible named functions, inline lambdas and local closures under
the same synchronous callback contract. Start with the capture-free Item
filter above. Check equivalent results, invocation order, empty input and
cleanup after a throwing predicate. Diagnose signature or lifetime conflicts
at the callback. PR #249 covers the local predicate example.
Review captured state and escape separately.
See [typed filters](../collection_traversal.md#typed-map-and-filter).

## 5.2. Capturing external variables — v0.3 scope and initial v0.2 coverage

On the staged baseline with the general API, inline and local integer
predicates filtered 0, 2, 3 to 2, 3 using an external minimum of 2. A local
arrow retained 2 after the outer minimum changed to 3. Explicitly borrowing
a visit counter recorded three calls. Capturing a shared Rule by value
failed with an unavailable-closures diagnostic. Borrowing its slot worked.

With shared Item elements, even the inline typed arrow failed when its
literal minimum became an external integer. Preparation reported a scalar
collection requirement. An ordinary foreach with the same test worked.
Support eligible local captures in synchronous, non-escaping callbacks
independently of the collection element type. Apply ordinary copy, borrow
and ownership rules to each capture. Compare inline and local forms with
the equivalent loop, including side effects on failure. PR #249 covers
shared Item predicates using a scalar minimum or a shared Rule.
Keep escaping callbacks a separate decision.

## 5.3. Value and reference capture — option A agreed for v0.3

Allow block-bodied arrows with automatic capture by value and explicit
reference capture. Infer parameter and result types from a compatible
callback context where available.

```php
$kept = collection_filter($items, fn($item) use (&$visits) {
    $visits++;
    return $item->qty >= $minimum;
});
```

Capture the current minimum once. Only the explicit borrow may update the
outer counter. Preserve the existing lifetime and escape restrictions.

The [PHS capture contract](../compiler_entry_v0_2.md#L359) binds a read-only
snapshot for a captured value and borrows the original variable for an
explicit reference. Copying a shared handle retains the same object.

Staged baseline in Debug with the general API enabled. Changing a minimum
from 2 to 3 after creating a local predicate over integers 1, 2, 3 kept
2 and 3 with an arrow or explicit value capture and only 3 with a reference.
A borrowed visit counter recorded three calls. Incrementing a captured
integer by value was rejected during preparation.

Direct local Rule readers saw a field change from 2 to 3 through both
forms. After rebinding the outer variable to a different Rule with value 7,
the value capture still observed 3 and the reference observed 7.
Direct calls to inferred nullary local closures reading one captured
integer or incrementing a borrowed integer reported unavailable closures
in the staged profile. PR #249 extends direct invocation with existing syntax. Verify both snapshot reads and repeated borrowed writes.

## 5.4. Bound instance method references — agreed for v0.3

The staged baseline accepts a qualified static predicate and a synchronous
closure borrowing `&$rule` that calls `$rule->accepts($qty)`. Both selected
2 and 3 from 0, 1, 2, 3 in Release. Direct `$rule->accepts(...)` rejected
as a filter argument and as an inferred or explicitly typed local in Debug.
An arrow capturing the Rule by value hit the separate closure coverage gap.

Support `$rule->accepts(...)` as a callback argument and as an inferred or
typed local. Evaluate and bind the shared receiver once at creation. Preserve
object identity and virtual dispatch, and check method visibility at binding.
Verify that later field changes are visible and reassigning the outer
variable keeps the original target. Cover private methods bound inside the
declaring class. Review stored callback lifetimes in 5.5.

## 5.5. Storing and returning callbacks — v0.3

The [owned callable contract](../compiler_entry_v0_2.md#owned-callables-in-locals-functions-methods-and-properties)
allows a copied environment to escape. On the staged baseline in Debug,
a returned adder kept its integer and a returned reader kept a shared
owner until the caller cleared the callback. Returning a reference to a
captured local through the callback was rejected.

An Owner storing a nullary integer callback capturing that Owner strongly
remained lockable through a weak observer after the factory returned.
Assigning an empty typed callable to the field before return allowed
destruction. A Boolean callback capturing a weak observer allowed the
same destruction. A returned weak predicate reported false after expiry.
Direct field clean syntax and some closure shapes remain unsupported in
this profile, including a constant integer arrow stored in a field.

Plan three additions. Syntax and expiry policy remain open.

- Weak method references. Keep ordinary bound methods strong. For an
  explicit weak binding such as `weak($controller)->save(...)`, lock once
  per invocation and hold the receiver through the call. Test expiry
  before invocation. Consider skipping void calls and requiring an explicit
  fallback for a result.
- Explicit disconnection. Allow clearing a stored handler or removing one
  registration while its owner is alive. Verify repeated disconnection,
  release of captures and safe disconnection during a call. Independently
  copied callbacks retain their own lifetime.
- Cycle diagnostics. Start with a receiver storing its own bound method
  or a closure that strongly captures it. Show the retaining path and
  suggest weak binding or explicit disconnection. A destructor cannot
  break a cycle that prevents its own invocation.

### Cyclic object graphs — invoice ownership and v0.3 investigation

On the staged Debug baseline, an Invoice stored an Item in a vector.
After the factory returned only a weak Invoice observer, a strong Item
link back to the Invoice kept it lockable. A weak link or clearing the
strong link before return allowed both destructors to run. The same
observer results held with data classes tested without destructors.

For the OpenM3 example, the caller keeps the Invoice alive while using
its Items. If InvoiceItem exposes an Invoice object link, use a weak
back-reference. Returning just the item does not keep its parent alive.
The current sample stores InvoiceId.

In v0.3, investigate whether the callable lifetime dependency idea
extends to this example. Compare an item used within the owner's lifetime
with an escaping item, copies, removal and reparenting. Verify both
navigation while the owner lives and reclamation after the last owner
leaves scope. No automatic retention on escape has been agreed.

## 6. Evaluation order — v0.3

Guarantee left-to-right evaluation of ordinary eager operands and call
arguments, each evaluated once. Preserve precedence, lazy branches and
implicit result checks. Specify assignment and compound stores separately.
Allow reordering that preserves observable behavior.

Verify `a() + b() * c()` calls a, b, c in order, and `f(a(), b(), c())`
does the same before calling f. A scalar field read on the left must keep
its original value if the right call changes the field. Check that failed
result access skips later effects. Cover Debug and Release.

Keep the [v0.2 contract](../expression_evaluation.md) unchanged. Escalate
duplicate evaluation, skipped required effects or later operands executed
after failed checked access in v0.2.

## 7. Data models — unscheduled

The [OpenM3 data model inventory](openm3_data_models.md) covers 7.1–7.9.
OpenM3 can generate model behavior and optimizations. None of these topics
is required for v0.3. Investigate separately if a supported writer corrupts
a partial update by confusing omission with explicit null or zero.

## 8. Suspension and lifetime across await

### 8.3. Selected owner for a field write — v0.2 SDK limitation

Keep option A from the [async contract](../async_await.md). In
`$order->customer->name = await replace($order, $fail);`, select the
original customer once and keep it alive until the write completes or
fails. If the producer replaces the customer, the replacement must
remain untouched by the write. On failure, skip the write and preserve
the producer's earlier effects.

On the staged cooperative SDK in Debug and Release, the direct write to
`?string` worked. The equivalent `string` field was rejected with
`Private direct task await requires a standalone delivery`. Keep this example for the v0.3 lowering review. Verify both field types
on success and throw, including exactly-once cleanup of the original
owner. The explicit form worked in both profiles.

```php
$selected = $order->customer;
$name = await replace($order, $fail);
$selected->name = $name;
```

### 8.4.A. References across suspension

For v0.3 investigate option B. Allow an async reference parameter for a
directly awaited call when preparation proves the named local's storage
stays alive and stable through completion and failure cleanup. Start with
locals. Require separate proof for fields and collection elements. Reject
escaping borrows. Passing a shared customer by value already permits
object mutation. Rebinding that parameter leaves the caller's slot alone.

Case D is a v0.2 SDK limitation. The [ordinary call contract](../async_await.md)
already allows a synchronous reference parameter with an awaited sibling.
On the staged cooperative SDK in Debug and Release, the first form below
was rejected with `Private direct task await requires a standalone delivery`.
The split form updated 5 to 7. Check that the call binds the original
storage, evaluates the producer once and skips the call on failure.

```php
function add(int &$total, int $amount): void { $total += $amount; }

// Direct form inside an async function
add($total, await get_amount());

// Current alternative
$amount = await get_amount();
add($total, $amount);
```

### 8.4.B. Collection elements across suspension

On the staged cooperative SDK in Debug and Release, a shared customer
saved in a local survived replacement or removal from a vector or hash.
The original customer was released after its last owner left scope.

#### v0.2 SDK limitations

- **2. Indexed field writes.** In `$list->items[$id]->name = await fetch();`
  retain the selected customer as in 8.3. Test both string and nullable
  string fields. The direct forms were rejected. Saving the customer and
  awaited value in locals worked.
- **3. Indexed compound updates.** Admit `$cart->qty[0] += await adjust($cart);`
  under the [existing update rules](../array_semantics.md#indexed-compound-updates).
  The vector example required standalone delivery. Verify single evaluation,
  the old value snapshot, destination checks and no store on failure.
- **5. Empty collection assignment.** Assigning `$list->items = [];` inside
  the async producer failed with a missing typed frame slot for both vector
  and hash. A synchronous helper worked. Verify release of the old contents
  while independently retained elements stay usable.

#### v0.3 lowering consolidation

Use one approach for preserving partially evaluated expressions across
suspension, including 8.3 and 8.4.A case D. Carry the prepared owner,
storage, key, converted value or stable reference needed by each operation.
Recheck destinations before storing and release saved values exactly once
on success or unwinding. Test equivalent synchronous and suspended forms.

#### 4. Structural changes during a pending indexed write — keep current semantics

Keep option 1 for synchronous and suspended compound updates. Preserve
the selected collection storage, vector position or hash key, and old
value. Recheck existence at write-back. A shifted element at the same
position or a reinserted key receives the result. If the destination is
missing, fail without recreating it. Preserve earlier effects. No structural
version check is required. A field write through a selected shared object
still targets that object independently of membership.

In synchronous Debug probes, starting with `[10, 20, 30]`, removing index
zero while computing an adjustment of 3 for index one yielded `[20, 23]`.
Removing a hash key and reinserting it with 100 likewise produced 23 from
the saved 20. Leaving the key absent produced `hash_missing_key`. Use these
as parity cases when direct awaited compound updates are supported.

### 8.4.C. Iteration across suspension

- **2. v0.2 SDK limitation.** Support ordinary by-value `foreach` over
  application objects with an awaited loop body. The staged cooperative
  SDK accepted a vector of integers. A vector of customers exposed three
  gaps depending on the source form: field traversal, local frame storage
  and async parameter admission. Cover vectors and hashes, including
  release on normal advance, break and exception. An indexed vector loop
  kept a removed customer alive through its iteration.
- **4. v0.3.** Apply the current-entry removal rule from 4.3 across
  suspension. Removing A while processing A, B, C must still visit B
  and C, including removal inside the awaited operation. The integer
  probe currently visits 1 then 3 after removing 1.
- **8. v0.3 investigation.** Consider writable traversal across suspension
  only when preparation proves the selected storage remains stable. Include
  aliases and calls made during suspension. Keep rejecting cases where a
  borrowed slot could be invalidated.

### 8.4.D. Resource lifetime across suspension

- **4. v0.3 investigation.** Let library authors identify guards that
  must not be held across suspension. Check a live exclusive guard at
  `await`, a guard whose scope ended and a resource that permits suspension.
  Consider aliases and explicit release before deciding diagnostic severity
  or syntax. Keep transaction policy in OpenM3.
- **7. v0.2 SDK limitation.** Acquiring a filesystem lock directly in an
  async function with `$ok bool = fs_lock_try($owner, $path);` failed in
  Debug and Release with a missing typed frame slot for `result_bool_t`.
  A synchronous helper returning a file lock handle worked. Verify direct
  acquisition, contention and cleanup on return and throw. In the helper
  case an independent acquisition was blocked during awaited work and
  succeeded after either exit. Explicit release before awaiting also worked.

### 8.4.E. Automatic exception chaining — v0.3

Adopt option B. When an exception escapes `finally` while another exception
is pending, propagate the cleanup exception and make the earlier exception
available as its previous cause. Apply the same rule with and without
suspension. Keep the v0.2 propagation and cleanup order unchanged.

Verify a failed save followed by a failed cleanup, nested finalizers,
and cleanup failure handled inside the finalizer. A pending return has
no exception to chain. Release its saved value exactly once if cleanup
throws and leave the caller's prior destination intact. Specify the
accessor, existing causes and same-object rethrows without creating cycles.

### 8.4.F. Cooperative cancellation — v0.3

Plan both explicit cancellation tokens (A) and an implicit cancellation
context inherited through direct awaits (B). Let application code use
request cancellation without forwarding an extra parameter at every call.
Let infrastructure code observe a token explicitly. Neither requires
stored or detached task handles.

Specify how a request reaches pending I/O, where cancellation is observed,
and how both forms interact. Investigate exception propagation through
ordinary cleanup, including broad catch handlers, suspension inside
`finally`, deadlines and repeated requests. Test nested calls, release of
undelivered results and preservation of the caller's prior destination.

Keep forced abandonment distinct. In v0.2 Debug and Release, an injected
host wait failure destroyed suspended child and parent frames, released a
file lock and discarded a pending result. The waiting caller caught the
failure and ran its finalizer. Suspended finalizers did not start or resume.
Preserve exactly-once destruction when cooperative execution cannot continue.
Escalate any v0.2 loss of a live owner, thread-affinity violation, leak
or repeated cleanup in admitted tasks.

## 9. Diagnostics — agreed for v0.3

Build on the [preparation diagnostics contract](../v0_2_preparation_diagnostics.md).
Preserve the source location and reason at the point of the decision.
Use the same diagnostic data for human and machine output.

| Item | Scope and example to verify |
|---|---|
| 9.1. Type errors | For `load_customer("alex")`, identify the function, argument position, parameter name, expected PHS type and actual type. |
| 9.2. Unknown names | Suggest a likely visible property or method, such as Email for Emali, when the match is clear. |
| 9.3. Ownership and lifetime | Identify the owner and the conflicting copy, transfer or borrow. Point to the previous move when a later empty access is provable. |
| 9.4. Capability explanations | Show the operation and nested field path that prevents a copy, collection insertion, suspension or transfer. Distinguish unsupported record declarations from later use errors. |
| 9.5. Unsupported features | Distinguish invalid source, unsupported features, runtime failures and compiler defects. Show source types, locations and verified alternatives where available. |
| 9.6. Runtime failures | Add source context and call stacks where available in Debug. Avoid exposing sensitive values in production logs or client responses. |
| 9.7. Generated code and extensions | Map generated failures back to authored selectors and queries. Let providers report diagnostics against the original span. |
| 9.8. Recovery | Collect independent errors while suppressing cascades from an unresolved declaration. Never publish failed output. |
| 9.9. Structured output | Provide stable codes, severity, spans, related locations and typed details for terminal output, JSON, IDEs and regression tests. |

### 9.5. v0.2 diagnostic coverage and v0.3 follow-up

PR #250 covers the original async cases. Apply the same checks to new cases.
Identify the source expression and type such as `vector<Customer>` instead
of printing generated record names. Preserve technical detail for compiler
debugging. Only suggest a split expression when it preserves evaluation
order and receiver lifetime. Test the diagnostic separately from extending
feature support. Escalate compiler failures on supported cases and invalid
source that reaches emission instead of being rejected in preparation.

The [bootstrap plan](v03_bootstrap_implementation_plan.md) tracks the
compiler's own language needs.
