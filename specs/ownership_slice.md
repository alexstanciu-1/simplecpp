# Concrete ownership and inline values

Doc Status: normative
Scope: source ownership of application structs and native runtime/API generation
for registered concrete records. See [record storage and access](type_use_modifiers.md#record-storage-and-access)
for inline class values and destination-driven construction.
The [carrier capability responsibilities](type_use_modifiers.md#carrier-capability-responsibilities)
distinguish handle operations from access to the underlying record.

## Ownership policy and optimization

Preparation establishes the source ownership contract. Lowering places acquisitions, transfers and releases on normal and exceptional paths. The runtime implements counting and weak locking through the [runtime boundary](authored_libraries.md#runtime-implementation-and-authority). A confined implementation may use ordinary counts only where confinement is guaranteed. Preserve synchronization and memory ordering wherever concurrent access is permitted. This grants no additional worker permissions.

An optimizer may omit redundant count operations, a control block or an allocation independently when it proves equivalent observable behavior. Keep the resolved type, source permissions and published ABI. Preserve construction and call effects, identity, aliases, weak observation and expiry, address stability where required, failure behavior, destruction order and exactly-once final release. Preserve returned values and the lifetime of any storage they depend on. Unknown effects require conservative handling.

For example, returning a scalar field of a local shared object may permit local storage or elimination of the object. Prove that construction and intervening calls do not expose the owner in a way that requires shared storage. A returned reference, escaping capture or published weak observer can invalidate that proof. A managed field returned by value must acquire or transfer its own required lifetime before receiver cleanup. These permissions do not require an optimization pass.

A private physical provider may implement shared, weak and unique operations. The compiler selects the provider only after representation qualification. It supplies payload-specific initialization, rollback and completed destruction through typed lifecycle targets. A provider must never import an application type. Keep direct unique free of count traffic. Reject unsupported representation boundaries in a reduced SDK before linking. Count overflow traps and must never wrap or unwind through cleanup.

A private closed-group proof cannot cross an unqualified call, return or field boundary. Use the existing general representation consistently across every escaping alias, including weak observers and collection slots. Preserve the general unique disposal contract on transfer. All units must agree on identity-sensitive operations. Keep payload callbacks in the owning application and physical control operations in the provider. Preserve construction visibility, weak expiry before reentrant finalization and field-only rollback. Physical publication grants no new source permissions.

### Physical ownership

Carry the [physical disposal obligation](native_abi.md#allocation-and-call-boundaries) through the existing factory, rollback and final release paths. Static layout evidence or the retained provider contract must suffice at the last release, including a weak release after payload death. Keep control and payload dispositions distinct when stored separately. Never consult retired payload fields for release evidence.

Ordinary application shared and weak slots carry one control address.
All aliases, including separately compiled views, must agree on its physical
contract. An exact owner may use a pair of 32-bit counts followed by aligned
payload storage when every access, replacement and release can obtain the
matching lifetime evidence. Supply it statically or through the existing
descriptor context. A dynamic owner may retain one immutable descriptor
pointer alongside the counts. Allow a provider's existing representation
where this proof is unavailable. Never reinterpret one representation as
another or change identity on a view conversion.

Check size and alignment before allocation. Hide unfinished payloads from
weak locking. On construction failure unwind initialized resources without
calling the completed object's authored destructor. On final strong release
expire weak locking before destruction, preserve an implicit weak hold
through destruction and dispose storage on final weak release. Surviving
weak references may retain co-allocated storage but no live payload.
Preserve overflow checks, publication before release, confinement and
provider-specific synchronization. Physical optimization grants no new
source permissions.

### Exact unique storage

An exact unique handle may point directly at its aligned payload when the
compiler proves a single layout and matching disposal for every allocation,
move, borrow and cleanup in the connected group. Empty is null. A scoped
payload borrow may cross a call while the owner stays private. Keep ordinary
transport throughout any group with unproved uses, escaping handles or ABI
boundaries. Equal pointer widths do not establish interoperability.

Acquire fresh storage before replacing a live value. Failed construction
releases initialized fields and the allocation without completed destruction.
Move clears its source, then replacement publishes the incoming address before
retiring the old payload. Clear a retiring slot before final destruction.
Preserve checked access before argument effects, stable payload addresses and
exactly one matching deallocation. These rules leave source permissions,
shared and weak ownership and published interfaces unchanged.

## Application struct ownership

The source compiler also supports `unique<T>` for an exact concrete application struct. A typed unique local, value parameter or result selects unique construction for `new T()` in that destination. Inferred construction retains its existing shared semantics. A fresh unique result can initialize another unique destination. Transferring a named owner by value, including returning it, requires `move($owner)`. Moving empties the source slot. Reference parameters borrow the slot; a readonly reference cannot be moved from. Field access on an empty owner raises `ownership_empty_access`.

Replacing an owner releases the previous payload exactly once. An argument consumed before a later argument throws is cleaned up before unwinding the caller's enclosing scope. Inheritance conversions belong to Category 7. A unique owner stored as an instance field requires a future move-only aggregate contract.

An ordinary synchronous method may borrow an unaliased unique local, a
by-value unique parameter, or a fresh unique return. Evaluate the receiver
once and check it before evaluating arguments. An empty receiver raises
`ownership_empty_access` and skips the arguments. A fresh owner stays alive
through the call and is cleaned up on normal or exceptional exit. Borrowing
does not consume a named owner. Preparation rejects arguments that could
move, replace, alias or suspend across a selected named owner. Borrowed
reference parameters and aliased slots need a stronger lifetime proof.

## Owners and publication

The generator defines the fixed ownership and inline value recipes.
Runtime metadata supplies publication requests and provider routing.
`tools/api_generator/php/families.php` prepares concrete record specializations,
qualification conversions and layouts from validated native C++ probe facts.
`tools/api_generator/php/render_modules.php` emits the concrete lifecycle/API.
Inline value capabilities remain native-payload-dependent. Both owners belong to
the sole production PHP generator, not a separate lowering pipeline.
`runtime/src/ownership/ownership_semantics.hpp` privately owns placement lifetime
operations and checked payload access. Actual shared/weak/unique ownership uses
standard-library smart pointers; there is no new reference-count algorithm.

An optional publication block selects external, consumer-owned concrete records:

```json
"ownership": {
  "header": "scpp/ownership.hpp",
  "records": [{
    "name": "record_probe",
    "header": "scpp/ownership_records.hpp",
    "constructors": [["int64"]],
    "families": ["shared", "weak", "unique", "value"],
    "const_families": ["shared", "weak", "unique"]
  }]
}
```

This produces `value_record_probe`, mutable-pointee `shared_record_probe`,
`weak_record_probe`, `unique_record_probe`, and their `*_const_record_probe` variants.
The record must be a complete class in namespace scpp with a template-free public
header, a nonthrowing destructor and the requested constructors. The compiler
checks those C++ requirements. Record bindings are explicit trusted build inputs,
not inferred source types; source ownership formation/role checks remain compiler
responsibility. Names/headers, duplicate requests, scalar constructor dependencies
and weak-to-shared publication dependencies are checked during preparation.
Constructor parameters are published scalar values only in this bounded slice;
record/handle parameters, generic constructors and inheritance conversions are absent.
Weak must be requested alongside shared for the same payload and const qualification.
Either family list can be omitted; the combined request must be nonempty. Value-only,
const-only, unique-only and shared-only requests are supported. Const families admit
shared/weak/unique only. Requests are sorted for deterministic output.

The test publication at `tests/ownership/publication.json` uses four small handwritten
records: copyable, immovable, over-aligned move-only and throwing-move payloads. These are consumer proofs, not built-in
runtime records. Generated artifacts are under the selected build directory's `generated/ownership-proof/`
and ignored by Git. Default runtime and compiler publications are unchanged.
This alternative publication is linked separately, never with another independently
generated definition of the same scpp scalar types. Request one unified publication
for a combined executable. Ownership source is `src/ownership.cpp`; consumers must
compile it along with the scalar source and provide record definitions.

## Public API and states

Shared and unique publish default-empty construction, destruction, move, reset,
swap, `has_value() -> bool_t`, explicit native-bool condition and checked `*` / `->`.
Shared additionally copies ownership without copying the record. Unique copy is
deleted. Payload creation uses a concrete static factory such as:

```cpp
auto owner = scpp::shared_record_probe::make(scpp::int64{7});
scpp::weak_record_probe observer{owner};
auto retained = observer.lock();
if (retained) {
    retained->value = scpp::int64{9};
}
```

Weak publishes default-empty construction, explicit construction from matching
shared, copy/move/reset/swap and `lock() -> shared_record_probe`. Locking an expired
or empty weak returns empty shared and is noexcept. No weak condition, direct
access, implicit shared conversion, expiration-based null comparison, use-count
observer or implicit payload extraction is exposed.

Empty shared/unique access throws `std::runtime_error("ownership_empty_access")`.
References/pointers obtained via checked access borrow the payload; they do not
extend lifetime. No standalone raw get/release/adopt/reset-pointer or native
smart-pointer accessor is exposed. Null-sentinel constructors/assignment, inheritance
conversions and ownership identity operators are not published yet; default construction and reset provide the empty state.

For compiler-generated application struct owners, a typed local starts empty and
`new Point()` uses the allocation factory in all three flavors. Source assignment from null
clears the owner. Both equality spellings and both inequality spellings accept
a shared owner and null in either order and test presence. The compiler lowers
null tests without copying the owner. For same-type shared struct owners both
equality operators compare allocation identity. The compiler also supports
`weak<T>` fields, locals and function boundaries, `weak(owner)` and
`lock(observer)`. Its application struct implementation is thread-confined. A checked read or write calls the compiled
runtime error helper on empty access. The generated public declaration of that
helper requires no standard library headers.

In PHP flavor, `unset($node->observer)` clears a declared `weak<T>` instance field
on a local receiver or on `$this`. The usual field-write rules apply, including
`private(set)`. Clearing an empty or expired field is valid. Reset releases only
that slot's weak hold. Other observers and the target's strong owners retain their
usual lifetimes.

Application allocations share one immutable pair of concrete destroy and deallocate
callbacks per allocation type across translation units. Each control block stores
one pointer to the table and two 32-bit counts. The weak count includes one hold
until destruction of the payload finishes. On the qualified 64-bit target the
control occupies 16 bytes. The two-pointer strong and weak handle layouts are
unchanged. Republish and rebuild native consumers together when upgrading from
the former 24-byte control block, including modules constructing exceptions.

Moves empty their source; self-copy and self-move preserve ownership. Last strong
release destroys the payload exactly once. Weak owners retain only the control
block; coallocated storage can remain reserved after payload destruction until
last weak release. Noncopyable records may be shared and weakly observed.
Failed payload construction frees its storage. Factory evaluation completes before
assignment, so failed replacement preserves the existing owner.

Application ownership is thread-confined by default. Application shared and weak
control blocks use non-atomic counts. Copying, moving or locking a handle does
not grant cross-thread access. An operation needs a separate transfer or borrow
contract, including for storage reachable through a record, a callable environment
or an active carrier payload. An empty value does not widen its type's permissions.

For the separately published native standard-library smart-pointer API,
distinct handles may be used across threads under standard smart-pointer ownership
guarantees. Concurrent mutation of the same handle or mutable payload needs external
synchronization. A const handle does not make its payload const. Weak lock performs
the ownership acquisition; no preceding check substitutes for it. No cycle collector
or atomic mutation of a handle object is provided.

A shared application class constructor may evaluate `weak($this)` and pass or store the observer.
A base constructor observes the same allocation as its most-derived instance, with its own typed view.
Locking that observer yields an empty handle until the entire constructor chain succeeds. If construction
throws, every observer obtained this way stays expired and may be copied or released. An existing
assignment destination retains its previous value. Class constructors still cannot publish strong
`$this`. Constructor arguments, field writes and other external effects follow their ordinary rules.


In PHP flavor, an instance method of a constructed class can use `$this` as a required shared
handle, including returning an interface view or passing the receiver as a value argument.
An owning use preserves both the allocation and the receiver view. Calls on the borrowed
receiver can forward this capability through ordinary and virtual methods. Construction,
destruction and receiver-borrowing closures cannot publish the receiver, including indirectly
through such a forwarding call.

## Inline values and const pointees

The generator defines inline values with explicit construction, payload-defined
special members and borrowed access. Handle emptiness and weak locking do not
apply. Metadata retains the `const_pointee` policy `explicit_add_const`.

`value_record_probe` contains a direct `record_probe` member. Requested constructors
are explicit; `constructors: [[]]` requests default value initialization only if the
payload supports it. No default constructor is invented for other publications.
The wrapper declares no copy/move/destructor: C++ derives those special members and
their exception specifications from the payload. Immovable records remain immovable;
throwing moves propagate normally. A move does not create an empty value state.
Payload copy semantics apply recursively according to each member's own semantics;
this does not promise recursive deep cloning of referenced objects. `*` and `->`
provide mutable or const borrows according to the value object's constness, without
implicit payload conversion, reset or a nullable state. Size and alignment are
statically checked against the payload, including over-aligned records.

```cpp
scpp::value_record_probe item{scpp::int64{7}};
auto copy = item;                     // Copies the record.
copy->value = scpp::int64{8};
auto owner = scpp::shared_record_probe::make(scpp::int64{7});
scpp::shared_const_record_probe view{owner};
scpp::weak_const_record_probe observer{view};
auto retained = observer.lock();     // shared_const_record_probe
```

Const-pointee owners use private `std::shared_ptr<const Record>` / unique/weak
equivalents, with checked access returning const references/pointers. They can also
be created directly through `make`. A const handle to a mutable record still exposes
a mutable record, following C++. A const-pointee handle grants read-only access; it
does not prevent other mutable aliases from modifying the object or provide thread
synchronization.

Where both endpoints are published, explicit constructors add pointee constness:

| Target | Mutable source | Effect |
| --- | --- | --- |
| shared_const | shared const reference / rvalue | Retain identity / transfer and empty source |
| unique_const | unique rvalue | Transfer and empty source |
| weak_const | weak const reference / rvalue | Retain observation / transfer and empty source |
| weak_const | shared const reference | Observe same control block |

Matching weak-from-shared construction also exists for const pointees. Const removal,
cross-record conversions and unique-to-shared transfer are absent. Qualification
constructors are noexcept, explicit and allocation-free; no cross-type assignment
is added. Preparation records these concrete conversion signatures and effects in
`prepared.json`; emission consumes the same prepared conversion list. Value special
members are described as native-payload-dependent rather than guessed by the tool.
Source value normalization and compiler ownership admission remain compiler work.

## Representation and allocation contract

Each concrete handle contains an aligned byte array; its private native smart pointer
is explicitly constructed inside it and destroyed exactly once. Copies/moves invoke
native constructors/assignments, never memcpy. Access uses properly laundered typed
pointers. The generator measures native-library smart-pointer sizes/alignment, and
every emitted specialization statically verifies its own actual native layout.
A deliberately mismatched layout is a compile-fail proof.

This is native-toolchain-specific generation, not a sealed portable ABI. Regenerate
and rebuild all consumers when changing the target/toolchain. Layout assertions
check size/alignment compatibility; they do not make mixed-toolchain binaries safe.
The public transitive include closure contains no templates or standard-library
implementation types. Private headers may use both.

Supported-toolchain measurement with nonallocating probe records:

| Operation | Allocation calls |
| --- | ---: |
| Inline value construction/copy/move/destruction | 0 wrapper allocations |
| Explicit add-const handle conversions | 0 |
| Default empty handles | 0 |
| Shared/weak copies and handle moves | 0 |
| Weak derivation and successful/expired lock | 0 |
| Reset/swap | 0 |
| Shared creation via make_shared | 1 |
| Unique creation via make_unique | 1 |

On the tested 64-bit Clang/libc++ target: shared and weak handles are 16 bytes,
unique handles are 8 bytes. These are measured bindings, not universal sizes or a
standard-mandated allocation count. Payload-internal allocations are separate.
Global allocation probes target these ordinary-aligned records; they do not measure
arbitrary over-aligned/custom-allocator payloads. Constructor-failure accounting
uses a nonallocating fixture exception to isolate ownership storage from linked
exception-library allocation/free implementations.

## Reuse and deliberate limits

Reviewed legacy shared_p/unique_p/weak_p/memory headers supply the semantic pattern:
standard ownership, checked access, explicit allocation factories and weak locking.
Focused lifetime tests adapt the shared-last-owner, weak lock, move/reset and
noncopyable invariants. No legacy module/header is a build dependency.
Generated concrete lifecycle functions replace publicly templated wrappers and the
compiler-style per-handle pimpl allocation. Narrow private helpers centralize native
object lifetime operations.

Source value normalization, inheritance/shared-self,
unique-to-shared transfer, result/container composition,
null-source lowering and compiler snapshot adaptation remain separate work. The
current public carrier extraction rules do not apply to these handles.

## Validation record

All 34 CTest checks pass in Release and UBSan configurations under Ninja/eight
jobs/Clang/libc++/mold. Ownership proofs cover metadata rejection and deterministic
emission, default and reduced family preparation, template-free transitive headers,
compile-time layout mismatch rejection, forbidden API operations, noncopyable
payloads, copy/move/self-assignment, checked empty access, factory allocation
failure, constructor failure and preservation of an existing destination. Inline
value tests additionally prove independent copies, immovable and move-only payloads,
over-alignment and throwing move construction/assignment. Const-pointee tests prove
identity preservation, moved-from emptiness, read-only access, qualification-only
conversion, const weak locking, balanced allocation/free counts and no payload copy.
Compile-fail probes reject const writes, const removal and immovable value copies.

The consumer measures allocations with nonallocating records and includes 64
lock-versus-final-release rounds, checking payload validity and exactly-once
destruction. This is focused concurrent coverage, not a ThreadSanitizer or exhaustive
concurrency proof. Focused Clang/libstdc++ ASan+UBSan also passes with leak detection
disabled for the sandbox environment; no LeakSanitizer success is claimed.

The [ordinary move contract](metaprogramming_contract.md#move-construction-and-delivery)
also applies to shared and weak bindings. Unique transfer keeps its empty-source
rule, including through a writable reference. It remains explicit on return.
