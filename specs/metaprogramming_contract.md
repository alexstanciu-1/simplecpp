# Generic contracts and publication

Doc Status: normative

Preparation resolves declared parameter kinds and constraints before materialization. Formation, copying, traversal, indexing and equality have separate requirements. A value-storable type need not be copyable. A container operation that copies its element requires that element capability, including through nested applications.

Materialize requested concrete operations and record dependencies for incremental reuse. Runtime metadata publishes the supported applications and their native requirements. An unresolved or unsatisfied requirement fails at the requesting boundary. See [runtime bindings](../compiler/docs/runtime_bindings.md) and [runtime publication](runtime_public_headers.md).

## Implicit storage capability

Storage requires a representation, a way to begin and end a live value, and
a destination that respects its lifetime dependencies. A type can supply the
representation symbolically. Concrete layout, including size and alignment,
belongs to the target or its validated native provider. A handle stores its
own representation. An inline aggregate requires finite storage for every
subobject. An optional constructs and destroys only its active payload.

Storage alone promises no default construction, copying, transfer, replacement
or relocation. An immovable value can occupy its final location. Ordinary
by-value generic use also requires a transfer strategy. Existing explicit
Copyable requirements still apply to operations that copy. Storable is implicit and introduces no
new source spelling or author assertion.

Preparation checks destination permissions, initialization, access and borrow
duration independently. Physical storage for a result protocol confers no
ordinary field, argument or collection permission. An unavailable operation
must still reject at the boundary that needs it.

## Default construction

`DefaultConstructible` promises a usable zero-input construction operation.
It can be required independently of `Copyable`. A generic body may rely
only on the declared promises, including when omitting an input of an
embedded generic data record. Supplying the input explicitly needs no
default. Check the concrete operation at binding and forward the promise
through symbolic calls. Copy and return delivery still require their own
existing operations. See [construction](data_initialization.md#construction-of-a-typed-destination).

## Copy construction

`Copyable` permits construction of a second live value from an existing
readable one. Ending either lifetime leaves the other valid. A copy may
allocate, throw or introduce observable cleanup. A failed copy releases
completed parts and leaves the source valid. Preparation checks the promise
before any optimization can elide the operation.

- Ordinary scalars including null, strings and integer enum values copy by
  value. Fixed arrays retain their exact shape and destination restrictions.
- Inline records derive the promise from their base and stored members.
  All possible payload enum cases must support copying. Only the active
  alternative is copied. A nullable requires a copyable payload.
- Shared and ordinary class handles retain identity. Weak handles copy
  observation without extending target lifetime. Unique handles cannot copy.
- Vector elements and both keys and values of an ordinary hash must support
  the copies required by their collection. Publication remains independent.
- A boxed copy preserves the family's alias rules. PHP-flavor mixed
  containers detach on mutation. Dynamic containers share their identity.
  Copying either text builder creates independent editable contents.
- A provider may promise retained copies of a handle. Aliases share state,
  including close or invalidation. Retention gives no permission to cross
  threads or extend a borrowed lifetime. An exact native reference input
  can borrow a handle without requiring a source copy.
- Generic bodies must prove these requirements even without concrete
  callers. An imported value requires an explicit provider promise.
  Native constructibility, inference, effect-free copying and storage alone
  do not authorize a source copy.

Fresh construction, borrowing, transfer, protocol forwarding and replacement
retain their own rules. A by-value argument, capture or return that copies
an existing value requires the same promise as local initialization.
