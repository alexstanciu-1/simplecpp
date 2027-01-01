# Native reference safety

Doc Status: normative

A reference binds eligible stable storage of the declared type. Passing by writable reference requires writable storage. A readonly reference permits observation for the borrow's lifetime. Reference binding preserves storage identity, nullability and ownership. Replacing the value in a stable slot leaves references bound to that slot.

A return by reference requires a proven origin that survives the call. Locals, temporaries and interior collection slots that can relocate or expire cannot escape as references. Passing a whole vector or hash by reference borrows the caller's named slot for the call. Access through a dynamic key does not prove stable storage. Closure captures by reference must respect the originating storage's lifetime and the callback's escape boundary.

A PHP writable loop can lend its selected slot to a direct synchronous free function under the [scoped element borrow contract](collection_traversal.md#php-writable-vector-and-hash-foreach). The parameter must already support the declared reference mode for that type.

See [collection borrows](../compiler/docs/collection_references.md), [object and ownership boundaries](type_use_modifiers.md) and [callable reference-return checks](../compiler/tests/closure_reference_returns_native.py).

## Selecting a destination or a reference

An expression can designate a writable destination without exposing an
address. For example, a collection can provide checked reads and replacement
by key. Saving its receiver and key permits a later write through that
operation. It supplies no stable element address for a reference argument,
capture or return. A readonly borrow likewise requires independently proven
storage and lifetime.

An assignment, compound assignment, conditional assignment or prefix update
can pass its selected destination to an enclosing operation. A reference
consumer must still be able to bind that destination under the ordinary rules
for the requested mode and duration. A postfix update supplies only the old
value. Neither a value snapshot nor a conversion creates a reference origin.

For a conditional, match or coalescing expression, check each normally
completing alternative against the requested reference type, access and
lifetime. Evaluate the selection once and bind only the chosen storage.
A path that throws contributes no reference. A path that completes with
a void result cannot supply one. A call may borrow different eligible slots
on different paths. An escaping reference must also satisfy the
[same-origin rule](#same-origin-returns) on every returning path.

Preserve the selected receiver through the last use of the borrow, including
later argument evaluation and exceptional cleanup. Retain a shared owner
when needed. Inline and unique storage require proof that intervening effects
cannot invalidate the borrow. Rechecking an index before a write cannot
justify keeping a raw reference across a possible relocation.

## Private collection copies at calls

A by-value collection parameter has independent snapshot semantics. The compiler may omit
the allocation of its private copy when it proves that failure to allocate that copy is
the only possible observable difference. The proof covers argument evaluation, aliasing,
storage lifetime, and the copy and destruction effects of keys and values. Authored
destructors and user-code failures must remain observable. Allocation failures from
operations that still execute propagate under their ordinary contracts. An unknown
effect requires a private copy.

Typed vectors and hashes publish a read-only indexed lookup capability. Once the receiver and key have been evaluated, lookup preserves the collection, including its size and key set. Collections with the same snapshot contents yield the corresponding stored value or the same checked failure. Preparation selects the indexed operation from the receiver type. A borrowing proof checks its lookup capability separately from operand evaluation, copying the result, and destruction. For example, evaluating the key in `$snapshot[changeKey($writer)]` can still mutate the source through an alias.

## Private local collection snapshots

A local initialized by value from a vector or hash observes the contents at initialization through its last use, including when another alias changes the source. The compiler may omit the local’s private allocation under the same copy, destruction and failure rules as a by-value collection parameter. The source must stay alive and the compiler must prove that all uses observe the snapshot.

A synchronous function can end with an ordinary local initialized from an exact-type named parameter followed immediately by a scalar read of that local as its return value. Earlier statements can write through aliases: the snapshot observes the source when the declaration executes. Lowering inspects at most the final three statements in the top-level function body. Between the snapshot and the return, one ordinary scalar local may save a first read with identity conversion and effect-free copy and destruction. The return may read the snapshot again directly or add the saved scalar to the second read with identity operand conversions. Count, emptiness, checked indexing and key presence use the prepared reader rules. An inert literal or an ordinary by-value scalar parameter may supply the key. An intervening write, a call to compute the key, or an observable element destructor requires the ordinary copy. Checked operations retain their failures at the read.

## Writable inline record parameters

A direct synchronous free function, static method or nonvirtual instance method
can borrow an inline struct or `value<C>` through a fixed writable reference
parameter. Both use the same record storage rules. The argument must designate
writable, stable storage of exactly the declared type. Named locals, parameters
and fields admitted by the whole-field rule below qualify. Forwarding preserves
the slot. A temporary, a readonly view, a conversion, a handle to the record
or an implicitly extracted payload cannot supply that slot.

Binding requires no copy. The caller retains the record lifetime and cleanup
on both normal and exceptional exit. Field reads, writes and updates obey the
ordinary field permissions, operator, evaluation order and conversion rules.
Whole replacement is available exactly where ordinary assignment to that
record is available. Evaluate the RHS before committing replacement. Preserve
ordinary assignment cleanup and any earlier effects if evaluation fails.

Two arguments may designate the same slot. A write through one is visible
through the other, including after whole replacement. A by-value argument
still observes its independently selected value. Argument selection follows
written order. Returning the whole slot follows the same-origin rule below.
A borrow cannot otherwise escape, be captured beyond the call or suspend the callee. It does not extend
constructor, generator, callback, virtual dispatch or indexed borrow admission.

## Reference parameters and defaults

A readonly reference borrows exact-type stable storage without copying. A default on an admitted reference parameter supplies call-local storage when the argument is omitted. A writable default is fresh for each call. A return may not escape storage created for a default. Explicit arguments retain the ordinary binding rules.

In PHP, `const T &$view` borrows an ordinary value slot of exact type `T` for the duration of a synchronous call. The same binding rule applies to small scalars, strings, inline records, handles, and collections. A named local or parameter provides stable storage. The existing whole-field rule below also applies. A literal or a conversion cannot create borrowed storage. Readonly access preserves slot identity across named argument evaluation and forwarding. For example, when a readonly view and a writable parameter both bind the same integer initially holding 3, writing 9 through the writer makes the view read 9. A by-value input still reads its original 3.

A write through the view, its lexical alias or an inline field is invalid. The view cannot supply a writable parameter, transfer ownership out of the slot, or escape as a writable return. A readonly handle protects its own slot; its pointee retains its ordinary access permissions. Copying a value still requires that its type support the copy. Existing restrictions on async/generator parameters, projections and escaping borrows apply independently. Callable and override signatures preserve the reference mode. Source parameter admission is independent of collection metadata for indexing, mutation and copy elision. [Preparation tests](../compiler/tests/reference_parameters.php) · [Native reference fixture](../compiler/tests/fixtures/lowered_ir/readonly_ordinary.phs)

### Explicit whole-field borrows

A direct synchronous source function, nonvirtual method or synchronous nonretaining builder helper can bind an exact reference parameter to a declared field of the current receiver or a named local or parameter holding a shared record owner. Semantic preparation enforces this rule independently of optimization. Writable binding requires writable storage. A read-only binding uses the existing parameter capability. A value parameter still takes its ordinary snapshot.

The call selects the field slot when its argument is evaluated in written order, including for named arguments. A shared receiver stays alive through return or exception. Rebinding the holder later leaves the original field selected. Replacing the field on that same object is visible through the borrow. A helper can keep an ordinary value or shared handle read from the field under its normal assignment rules. Reference-returning, indirect, suspending and retaining calls, constructor arguments, and relocatable indexed elements remain outside this field-slot rule.

Set `SCPP_EXPLAIN_FIELD_BORROWS=1` when emitting a caller to report field arguments, their source locations, and the passing decision: a by-value copy or conversion, a shared handle retain, or an explicit borrow with its receiver lifetime. A field accessed through the already-live current receiver needs no additional retain. [Lifetime and recovery regression](../compiler/tests/scoped_field_borrow_native.py)

### Checked inline projections in direct calls

A direct synchronous, nonescaping free function can borrow a compatible
inline record from checked locally owned collection storage. An inline field
can also supply exact storage when its field and argument representations
agree. This includes a record local and a selected collection element.
A by-value parameter owns its local storage. A reference parameter does
not by itself establish exclusive control of the collection.

For a checked collection field on a shared owner, require a direct,
nonescaping implementation that preserves the enclosing storage throughout
the borrow. The proof covers scalar writes through the selected parameter
and inline fields. Check all possible selected destinations. A callback,
unknown nested call, releasing an application owner or suspending cannot
supply this guarantee. Recheck the guarantee after body-only edits.

Evaluate arguments in source order. Earlier argument effects finish before
the borrow. Later evaluations must preserve the slot. Reject a second
reference that can relocate the collection or a call that could suspend or
return the borrowed reference. Readonly and setter access still apply.
A checked value copy, implicit width conversion or delayed copy-back cannot
supply this guarantee. Iteration borrows follow the separate
[traversal rules](collection_traversal.md).

## Constructor collection borrows

A PHP class or struct constructor may declare a required fixed parameter such as
`const vector<int> &$items` or `const hash<int,string> &$items`. The ordinary
binder requires an exact-type named local or parameter. Inline construction,
allocation and parent constructor forwarding borrow that slot for the call.
Named argument staging preserves the binding when a later argument changes the
collection. Assigning the collection to a field gives the field an independent
collection value. Writes through the read-only view and writable reference
constructor declarations are rejected. [Native and recovery tests](../compiler/tests/readonly_constructors_native.py).

## Read-only collection inputs on PHP callables

A closure declares a collection borrow as `const vector<int> &$view` or
`const hash<int,string> &$view`. In a context with an expected signature it
can write `const &$view` and infer the collection type. The passing mode must
match explicitly. For example, `callback<int,const vector<int>&>` accepts a
capture-free target returning an integer. An owned callable with the same input
has type `function<int(const vector<int>&)>` and may own by-value captures.

Both forms bind an exact-type named slot for the duration of each invocation.
They support forwarding the borrow and observing a mutation through another
argument bound to the same slot. Value, mutable-reference, and read-only-reference
inputs identify distinct callable types, including in typed collections.
Only a writable input can supply a reference result.
[Callable borrow and recovery tests](../compiler/tests/readonly_callable_inputs_native.py).

## Same-origin returns

For an ordinary direct synchronous function or eligible final method, a writable
reference result designates exactly one fixed writable parameter of the same
canonical type. Its argument must be a surviving whole slot. This includes
inline structs and `value<C>`, handles, provider values, boxes and collections
with admitted writable parameters. Returning that slot requires neither copying
nor moving its contents. Replacement through the result is visible to the caller
and follows ordinary assignment permissions. The caller retains cleanup.
A field lent only for a call, an iteration element, a temporary and an extracted
payload cannot supply this origin. Cursor parameters retain their separate
[synchronous limits](generators_v0_2.md).

Every returning path must identify the same surviving reference parameter. A local alias may name that storage. Returning the alias does not extend a local variable's lifetime. Follow the source and callable-specific preparation checks for admitted forms.

## Physical borrowing of value inputs

A by-value input must first satisfy ordinary value admission. An implementation
may borrow storage for a snapshot only when the selected value stays valid
and unchanged for every observation, including later argument effects and
writes through aliases. Preserve copy failures, destruction, transfer and
exception order. In the absence of that proof, materialize the snapshot.
This choice cannot grant reference permissions or change a callable signature.
