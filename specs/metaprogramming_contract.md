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
