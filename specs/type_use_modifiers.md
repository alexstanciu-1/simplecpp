# Object presence and ownership

Doc Status: normative

## Required and optional objects

A required object or interface and its nullable form have distinct source identities and may share native storage. Known null fails preparation at a required value boundary. Conversion from optional to required checks presence before replacing a destination or entering a callee and preserves object identity. An admitted derived-to-base conversion composes with the check. References are invariant. An override may broaden a by-value parameter or strengthen its result without introducing a failing presence check.

Required class fields must be initialized on every normal constructor exit. A throwing path need not complete initialization. Assignment establishes initialization after successful conversion. A read on the current receiver requires the field to be initialized. An ordinary method call on that receiver requires all tracked fields to be initialized. Base construction initializes the base fields. Direct writes and structured branches can establish initialization. Loops alone cannot establish it. Mutable fields permit reassignment and readonly fields permit a single write.

In PHP flavor, `readonly class` makes every declared instance field readonly under the same constructor rules. Base and derived classes must agree on the class modifier. Static methods and constants are allowed. Static properties and mutable fields contributed by traits are rejected.

### Shared-object instance fields in structs

A nominal shared-object instance field of a struct may start empty and later be reset to null, even when spelled without a question mark. Reading it through a required boundary checks presence.

A required static object field must have a supported initializer that supplies a present value. A declaration with an omitted initializer or an explicit `null` is rejected. Use a nullable static object field when initialization must happen in executable code. See [type-owned properties](static_members_v0_2.md#type-owned-properties).

## Required locals

A required class or interface local can be declared before assignment. Reading it, binding a reference or capturing it requires successful assignment on every reachable incoming path. Returns and throws remove paths from a normal join. A lazy operand or selection arm cannot establish initialization in its sibling. Loop analysis accounts for zero iterations, breaks and continues. Catch and finally entry conservatively use the facts from before the protected body.

## Record storage and access

A record declaration supplies one nominal identity, its members, and their
access requirements. A bare struct selects inline storage. A bare class
selects a required shared handle. `value<C>` selects the exact inline payload
of an eligible class. The class keeps its field initialization requirements,
method visibility and constructor contract in both representations. The
existing exception for shared-object fields declared in structs is unchanged.

A direct `new T(...)` in an exact inline destination constructs a record
without a shared allocation. An admitted optional inline destination wraps
the constructed record. An exact unique struct destination selects unique
construction. Without such a destination, ordinary inferred `new T(...)`
retains shared construction. Existing shared and inline values have no
implicit conversion in either direction.

Copying an inline record follows each field's transfer rules. Two inline
copies have independent scalar and string fields. Copying a shared field
retains the same object. Only a successfully constructed record runs its
destructor. Failure releases completed members and leaves incomplete
records without an authored destructor call.

An ordinary instance method borrows the selected payload. A method that
publishes an owning `$this`, directly or through other methods, requires an
established shared receiver. Inline class construction cannot provide the
control block needed by a constructor that observes `weak($this)`.

Source `value<C>` currently requires a concrete, non-polymorphic class
without a base, a publicly accessible destructor and supported inline
field lifetimes. Native resource and exception fields and direct collection
elements of this form are outside this publication. Redundant `value<Struct>`,
nested storage overrides and `unique<Class>` remain unavailable.

## Ownership of expression results

Check the operation requested of each normally completing alternative of a
conditional, match or coalescing expression. Only a value consumer requires
a common value type. Apply the selected alternative's conversion and
ownership rules once. Discarding a result requires no extra copy. Preserve any
observable copies, construction, checked failures and retirement required
by the expression itself. A non-returning path supplies no value or storage.

Ordinary, compound and conditional assignments and prefix updates can
continue through the selected destination.
A value consumer instead observes the committed value, or the selected
present value when conditional assignment skips its write. Postfix update
delivers the previous value. Preserve the snapshot across reentrant cleanup
that changes the destination again. A later failure leaves earlier commits
and explicit transfers in effect.

Each use still requires its own [transfer permissions](#explicit-ownership-transfer).
Writing a unique owner and then using its destination grants no implicit copy
or move. A consumer that needs an independent value must have a legal means
to obtain it. A reference consumer must meet the
[storage and lifetime rules](native_reference_safety.md#selecting-a-destination-or-a-reference).

## Optional values

An optional inline record stores a genuine optional payload. Absence constructs no payload. Storage requires the payload's storage capability, including for nested applications. Copying requires payload copyability even when the source happens to be absent. Reset destroys a present payload. Presence tests inspect the state without copying. Checked value extraction copies a present payload and fails on absence. A condition additionally requires the appropriate condition capability.

Absence owns no live payload and requires no default construction of the
source value. An implementation may retain inert backing storage only when
it has no observable construction, ownership, failure or destruction effects.
An allocating or fallible field default does not preclude absence when the
field can remain inactive. Refill after reset follows the rules for
[fresh storage](data_initialization.md#destination-lifetime).
Reset of an absent value is idempotent. Clearing or replacing a present
optional retires the old payload under the [destruction rules](destructors_v0_2.md#ownership-and-ordering).
Complete any required throwing acquisition before retirement. Consuming
transfer must relinquish the source's holdings without delaying final release.

Default reset, clearing to absence and assigning null have independent
admission and writable-place requirements. Sharing a physical operation
grants no additional source permissions. In particular, resetting an
optional payload does not reset a result protocol. A successful null
payload remains distinct from failure.

Formation of an optional requires storage for absence and safe destruction
of a live value. It does not require default construction, copying, moving
or replacement. Constructing a present value requires the selected
initialization operation. Clearing requires retirement to reusable absence.
Preparation checks assignment against both possible destination states,
even immediately after initialization to null. A potentially throwing
acquisition must complete before a live destination is retired. A staged
replacement requires a safe commit. An operation unavailable for the
payload is diagnosed at the use that requests it.

## Owning and observing handles

Explicit shared, unique and weak handles already admit emptiness. Carrier formation follows the [composition rules](#carrier-composition). Redundant storage overrides are rejected. Shared and unique owning targets must have a value type. A copyable handle parameter can default to null. A required ordinary object parameter and a unique parameter cannot use that default.

Construction uses the declared storage. An admitted local shortcut can infer its payload from a direct constructor initializer. Parameters, returns and fields require complete storage types. Inline construction does not copy an existing shared object into value storage.

An admitted explicit move transfers a named unique handle immediately, leaving its source empty and valid. Aliases observe the empty state. Self-transfer preserves ownership. Consuming calls and returns require explicit transfer from named storage. An owning temporary can pass directly to an admitted consuming boundary. Deriving a weak handle preserves observation without extending the object's lifetime. Explicit locking returns strong ownership on success and an empty handle after expiry.

The [native ownership slice](ownership_slice.md) records its concrete runtime types. Frontend admission is specific to the operation and source flavor.

## Carrier capability responsibilities

Classify each decision for an operation in its source context. The same
operation can involve several decisions, each with a different responsibility.
The categories apply to nullable values, shared, unique and weak handles,
inline class values and all three result protocols.

| Category | Rule | Example |
|---|---|---|
| **Owned** | The carrier supplies behavior introduced by its own state or storage. | Nullable presence, result success, shared retention, unique transfer and weak locking. |
| **Delegated** | After the carrier admits the requested access, the selected value's ordinary capability determines the operation. | Numeric promotion on a present payload or member lookup on the receiver record. |
| **Derived** | Combine the applicable carrier and payload requirements to determine the capability of the whole value. | Copying an inline nullable requires a copyable payload. Copying a shared handle retains the allocation even when the record cannot be copied. |
| **Restricted** | A carrier or use context can forbid an operation that the payload would otherwise support. Preparation must enforce that restriction. | Direct weak dereference, implicit transfer from a named unique owner and ordinary result arguments are forbidden. |

Resolve the exact declared type and the requested access before delegating.
Knowing the payload identity grants no permission to extract, mutate, copy
or consume it. Apply each layer's rules in order. Preserve the selected
value's ordinary operator, conversion and member contracts, including the
source flavor and destination. A read does not grant write-back. A writable
update must also satisfy the destination, conversion and lifetime rules.
Failure of a required check prevents the dependent operation and store.
Preserve [evaluation order](expression_evaluation.md), including short-circuit
behavior and the effects of operands already evaluated.

Success, presence, truth, allocation identity and consumption are separate
observations. For example, in PHP a successful `result<?int>` containing
zero is successful, present and false in a condition. Coalescing keeps zero.
A successful null payload selects the fallback. A failed result raises its
error before nullable selection. Follow the [active alternative rules](error_values_and_take.md#php-result-operations)
for boolean sentinels. An explicit weak lock yields a shared handle whose
presence still matters. `value<C>` selects the inline record at resolution
and adds no further runtime state to observe.

These categories describe existing permissions. They do not add implicit
unwrapping contexts, publish new specializations or override the
[result use](carrier_slice.md#source-result-use) and ownership rules.

## Carrier composition

These are source type formation rules. `ownership` denotes `shared`, `unique` or
`weak`. `result*` denotes `result`, `result_or_bool` or `result_or_false`.
In this table, `T` has none of those wrappers or `nullable` as its outer type.

| Outer type | Permitted forms |
| --- | --- |
| No carrier | `T` |
| Nullable | `nullable<T>` |
| Ownership | `shared<T>`, `unique<T>`, `weak<T>` |
| Result | `result*<T>`, `result*<nullable<T>>`, `result*<shared<T>>`, `result*<unique<T>>`, `result*<weak<T>>` |

Reject nested nullable wrappers, ownership combined with nullable in either
order, any nested ownership wrappers, and any result wrapper inside another
carrier. Check the resolved types after aliases, shorthand and generic
substitution. Ordinary optional class syntax retains its optional shared-handle
meaning. That syntax uses one handle representation for emptiness.

`value<Class>` selects the inline record type of the class. It can stand for
`T`, including in `nullable<value<Class>>`, `result*<value<Class>>` and
`result*<nullable<value<Class>>>`. Each layer requires an eligible payload
and its own storage, transfer and lifetime capabilities. A permitted shape
does not publish a specialization or establish backend support.

A result with a nullable or empty-capable ownership payload preserves the
outer success state independently of the payload state. A successful empty
handle or absent nullable is still a success. The
[result use contract](carrier_slice.md#source-result-use) defines how source
expressions may observe or extract these states.

## Authored generic free functions

The [constraint rules](metaprogramming_contract.md#generic-capability-composition)
apply independently to each type parameter. For example, `identity<T>`
without a where clause requires Element. In `Pair<V,K> where K: Equatable`,
only V defaults to Element. K needs separate evidence for any copy.

The [collection constraints](metaprogramming_contract.md#generic-collections)
apply to borrowed collections as well. A two-parameter example is
`function lookup<V,K>(const hash<V,K> &$h,K $k):V where K: HashKey {return $h[$k];}`.
Call it with both arguments, for example `lookup<int,string>($table,"name")`.

A PHS free function can declare one or more distinct type parameters. A call can write the
arguments directly after the function name, as in
`locate<string>($text, $start, $end)` or `make_binding<string, int>($name, $id)`.
A function with multiple type parameters requires all type arguments explicitly. Each type
argument satisfies the capability constraints of its corresponding parameter.
Preparation substitutes the types before checking call values against the
specialized signature.

`Copyable` uses [source-level copy evidence](metaprogramming_contract.md#copy-construction). It includes ordinary copyable
values such as `float`, retains shared owners when copied, and admits
nullable storage when its payload can be copied. Move-only values are
ineligible. Collection recipes additionally apply their own storage
requirements.

`DefaultConstructible` permits an omitted initializer in a generic body.
A declaration can combine it with `Copyable` and, where needed, `Equatable`.
The same binder rules apply to generic data structs and their generic methods.

```php
function make_default<T>(): T where T: DefaultConstructible {
    $out T;
    return $out;
}
```

This function can produce an absent `?Record` even when `Record` requires
constructor arguments. It cannot deliver a named unique handle without
an explicit transfer. The ordinary return rules still apply.

For a function with one type parameter, a first parameter declared as a
read-only borrowed `vector<T>` lets the caller omit the type argument:

```php
function last_element<T>(const vector<T> &$items): T where T: Element {
    return $items[count($items) - 1];
}
```

The vector argument determines the exact element type. A call may supply one
explicit type argument directly after the function name, as in
`last_element<string>($items)`. It must match the vector's element type. Preparation
resolves the vector through the same specialization lookup used in ordinary
signatures. The element must satisfy `Element`, including copy construction or shared-owner copying.
A returned shared owner retains the same object independently of the borrow.
An indexed read retains the ordinary bounds check.

For a one-parameter family with a first parameter declared as by-value `T`, an omitted type
argument comes from the first value's own type. For example, `locate($kind, 15, 17)`
selects the same specialization as `locate<LocatedTokenKind>($kind, 15, 17)`
when `$kind` has type `LocatedTokenKind`. A bare `null` or collection literal
needs a written type argument in this position.

A declaration is checked with an abstract element. Operations on the element
require support from its declared capability. For example, adding an integer to the element does not follow from
`Copyable`.

Generic signatures use the ordinary type rules for required, non-variadic
parameters and the return type. In the borrowed-vector form and when the type
is inferred from a by-value argument, each additional parameter declared as
bare `T` requires the same type. Concrete parameters use their ordinary argument
rules.

For example, `element_at<T>(const vector<T> &$items, int $index): T` takes
an independent integer index. A generic search can take a needle of type `T`
and return `?int`. A declaration with
`where T: Element, Equatable` can compare two values of `T` with `===` or `!==`.
The concrete type supplies its existing same-type identity rule, including
object identity for shared handles. A nullable value satisfies `Equatable`
when its whole-value strict comparison is available in the generic body's
source flavor. Two absent values compare equal, exactly one absence compares
unequal and two present values use the payload comparator. Comparing with a
null literal alone or extracting a checked payload does not supply this
promise. Copying, ordering and hashing require their own permissions.
A search can return zero for the first position and null for a miss.

A typed callback can reference the function's type parameters in its inputs
and result. Once the type arguments are bound, the callback uses the ordinary
exact signature and synchronous function-pointer rules. For example:

```php
function apply_value<A, B>(A $value, callback<B, A> $op): B where A: Copyable, B: Copyable {
    return $op($value);
}

$answer = apply_value<int, bool>(42, fn($n) => $n === 42);
```

These synchronous free functions take positional arguments. Recursive generic
calls keep the same ordered type arguments when returning to a family on the
specialization path. Each reachable combination of family and ordered concrete
arguments has a separate prepared implementation. Callers with the same
specialization share that implementation. Changes to implementation syntax invalidate the specialized
body, and changes to the declaration contract also invalidate its observing
callers.

## Authored generic data structs

PHP flavor supports a data struct family with one or more distinct type parameters,
each constrained by the declared capabilities. See [default construction](metaprogramming_contract.md#default-construction).

```php
data struct Located<T> where T: Copyable {
    public int $start;
    public int $end;
    public T $value;
}

$message Located<string> = {start: 4, end: 9, value: "expected identifier"};
```

A type use supplies all arguments explicitly. The family and ordered concrete
arguments identify one nominal record. Changing any argument gives a
distinct record type.

```php
data struct PendingBinding<K, V> where K: Copyable, V: Copyable {
    public K $key;
    public V $value;
}

$binding PendingBinding<string, int> = {key: "identifier", value: 42};
```

The specialized fields follow ordinary data struct storage, construction,
copying, and destruction rules. Typed keyed initializers use the written
specialization as their destination.

Generic data structs support instance fields with single storage types and
ordinary public instance methods. The receiver supplies its type arguments in
its parameters, return type, and body. For example, a method
`with_value(T $value): Located<T>` can return a copy with the same source
span and a different value. Method contracts are checked against the abstract
receiver, and calls select the concrete receiver's implementation.

A method-body edit can reuse layouts and callers when the fields, method
signatures, and imports remain equivalent. Changes to the record contract
invalidate observing layouts and callers. Generic data structs in this slice
have no inheritance.

An ordinary public method on a generic data struct may declare one additional
type parameter, with a name distinct from the receiver's parameters.
The receiver supplies its own type argument. A call may supply the method
argument explicitly or infer it from the first value when the first parameter
is declared directly as by-value `U`. In an inferred call, later bare `U`
arguments must have the same type. A bare `null` or collection literal still
needs a written method type argument.

```php
public function with_payload<U>(U $value): Located<U> where U: Copyable {
    $copy Located<U> = {start: $this->start, end: $this->end, value: $value};
    return $copy;
}
```

For example, `$token->with_payload<string>($label)` and
`$token->with_payload($label)` select the same implementation when `$label`
has type `string`. Both calls return `Located<string>`. Preparation identifies
the implementation by the receiver specialization, the authored method,
and the resolved method type argument.

An authored generic function can use its type parameter in an authored data
struct, including in the function's return type. The declaration is checked
against the abstract record's field types. For a concrete call, preparation
uses the same nominal record as a direct use with the resolved argument.

```php
function locate_element<T>(
    const vector<T> &$items, int $index, int $start, int $end
): Located<T> where T: Element {
    return locate<T>($items[$index], $start, $end);
}

function locate<T>(T $value, int $start, int $end): Located<T> where T: Copyable {
    $location Located<T> = {start: $start, end: $end, value: $value};
    return $location;
}
```

The vector argument determines `T` for `locate_element`. Within its body,
`locate<T>` receives the same type explicitly. A changed generic record contract
invalidates dependent callable signatures and their observing callers.

## Explicit ownership transfer

Apply the [move and delivery contract](metaprogramming_contract.md#move-construction-and-delivery)
to ordinary owned bindings. Transferring an inline record or an optional
preserves the live members or active alternative. Moving a shared or weak
handle preserves the referent or observation and does not move the referent.
Only the [unique owner](ownership_slice.md), [cursor](generators_v0_2.md)
and [result protocol](carrier_slice.md#source-result-use) contracts specify
their special postconditions. A private implementation transfer never widens
source permissions.
