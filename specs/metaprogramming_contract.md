# Generic contracts and publication

Doc Status: normative

Preparation resolves declared parameter kinds and constraints before materialization. Formation, copying, traversal, indexing and equality have separate requirements. A value-storable type need not be copyable. A container operation that copies its element requires that element capability, including through nested applications.

Materialize requested concrete operations and record dependencies for incremental reuse. Runtime metadata publishes the supported applications and their native requirements. An unresolved or unsatisfied requirement fails at the requesting boundary. See [runtime bindings](../compiler/docs/runtime_bindings.md) and [runtime publication](runtime_public_headers.md).

## Common compilation of generic declarations

A generic declaration is an ordinary declaration with abstract type
information. Ordinary semantic preparation resolves operations, argument
binding, conversions, access permissions, ownership and lifetime obligations
under the declared promises. Concrete binding checks the substituted types
and any obligations that depend on them. Each source rule has one owner
across shared and specialized implementations.

Ordinary lowering consumes those decisions and owns evaluation order,
control flow, result delivery and cleanup edges. A physical operation may
use a known representation, a descriptor supplied by the caller or an ABI
adapter. For example, the same prepared indexed read requires a bounds check
and the selected delivery operation whether the slot stride is constant or
supplied at the call. Neither route may independently reinterpret the source
expression or choose a different conversion or transfer.

Generic machinery may collect and propagate requirements, substitute type
arguments, bind physical providers, publish calling conventions and select
the implementation requested by the declaration. Check symbolic source
permissions even in unused declarations. For a demanded shared body, report
an unavailable operation or descriptor at the request with the relevant
binder and originating operation. Preserve ordinary source diagnostics.
A missing provider never authorizes implicit specialization.

For installed libraries, [generic publication strategies](authored_libraries.md#generic-publication-strategies) determine whether the consumer binds a compiled definition or instantiates packaged source. Both use these same semantic rules. Optimizer specialization of a shared call does not change the publication strategy.

## Shared generic implementations

Ordinary preparation and lowering own all executable source bodies, including
generic functions and methods. A physical provider implements a prepared
operation. It cannot compile an independent sequence of source statements.
Concrete type identities, record layouts, receiver bindings and native ABI
adapters do not imply separate executable bodies.

The default implementation for authored generics is shared lowering
with budgeted caller visibility. Keep an independently callable owner even
when the optimizer sees the body in another unit. Visibility never changes
admission. Explicit specialization remains a verification reference and an
implementation option. Only the declaration can request separate typed
bodies. The former environment switch has no effect. A typed bridge may
adapt a call to a shared algorithm without copying its source body. Recheck
dependent preparation and output on declaration policy changes. Changes in
visibility invalidate affected consumers.

In PHS, place the bare marker `#[Specialize]` before a generic function
or before the public modifier of a method on a generic data struct. It
requests a separate physical implementation for each demanded binding.
The compiler checks the symbolic body even when no caller demands it.
Duplicate markers, shared exports and installed shared members are invalid.
A shared caller may invoke an explicitly specialized free function with a
fully bound signature using its ordinary calling convention. A symbolic
argument still needs a physical adapter. Diagnose the call when that
adapter is unavailable. Follow demand through shared functions and methods
and remove the implementation when its last reachable call disappears.
The marker is part of the declaration contract used by incremental compilation.

Both routes preserve the same source permissions, binding identities, call
order, failure behavior, aliasing and exported ABI. Preparation checks each
binding and checks the algorithm against the parameter promises. Deriving
the physical needs of validated operations, including forwarded calls, grants
no additional source permission. An eligible declaration has one algorithm
and one private convention across callers. Count shared definitions, typed bridges and
explicitly specialized bodies separately in measurements.

A private signature maps each source input to the whole value or the
members demanded by the body. An unused borrow can require no physical
input. Its source argument still participates in evaluation, conversion
and cleanup. The caller, forwarding bodies and callee use the same mapping,
including when a body edit changes which members are needed without
changing the number of inputs. Result storage and service descriptors have
independent identities. A leading collection parameter alone does not
establish a method receiver.

Pass required immutable descriptors first in declaration order. A borrowed
address alone needs no descriptor. A composed descriptor can reference its
ordered argument descriptors. Lifetime operations receive descriptor context
so one implementation can operate on different applications. Descriptor
references remain valid through cleanup. Descriptors need no per-value storage
or per-call allocation. Representation sharing never merges semantic types.

The caller supplies independent aligned storage for by-value inputs, borrowed
addresses for const references and inactive storage for an owned result.
Preserve the ordinary copy or transfer decision. Activate the result only on
successful construction. On failure release only acquired lifetimes, once,
in reverse order, including intermediate arguments inside a forwarding body.
Never destroy a borrow. Relocation ends its source once. A change to a shared
signature or its transitive physical needs invalidates dependent callers.
Retire implementations when their last live demand disappears.

### Operation requirements

A symbolic type has the permissions of its declared constraints. Derive
requirements separately for each binder and forward only those needed by the
operation. The same source operation, including any conversion back to a
writable destination, must be valid for every admitted substitution. Storage
geometry and a borrowed address confer no additional permissions.

A prepared operation can have ordinary inputs, projected inputs or both.
Collect requirements for each possible control-flow edge. At execution
evaluate only the selected edges, with each selector evaluated once. A
closed local keeps its ordinary storage, including any cleanup, even when
its initializer reads a descriptor-backed argument. Reading an operand
and delivering an independent snapshot impose different obligations.
A closed callable environment uses the ordinary capture rules. An open
environment needs a provider for every captured value and borrow.
A by-value capture acquires its snapshot when the closure is created. If
acquisition succeeds, that snapshot has its own cleanup on every exit.
A borrowed capture keeps the original address and its destination policy,
including across nested captures. The descriptor for the value alone may
describe a narrower representation than the caller's writable slot.
Escaping closures must own their captured data. Any retained provider must
remain valid independently of the creating frame. Capturing a reference
does not extend the lifetime of the referenced storage.

A protected return that a finalizer can replace needs independent pending
storage and cleanup. Reject a shared implementation when its result provider
cannot supply that storage. An active handler across suspension also needs
a resumable frame. Neither case permits automatic specialization.

Replacement must tolerate aliasing. Acquire the incoming value before
retiring the old value. Publish the replacement before invoking displaced
cleanup. A reentrant write to the same destination survives cleanup. Failure
before publication preserves the original destination. A transfer from an
independent stage consumes that stage exactly once.

### Direct calls to shared algorithms

For eligible direct calls the bound family and ordered type arguments supply
parameter and result types without requiring a distinct executable symbol or
a concrete declaration. Use the same argument permissions, conversions and
lifetime checks as the specialized reference. A typed bridge is unnecessary
at a direct call, including across source units. A change to descriptor
positions, delivery, result convention or implementation route requires
republication of dependent calls even with an unchanged source signature.

Worker validation must follow the actual instantiated parameter and result
contracts and every reachable operation, including calls within a shared
body. Sharing grants no permission to transfer or borrow across threads.
The absence of a specialized body is never evidence of worker safety.

### Composed direct bindings

Substitution preserves binder positions through vector elements and both
ordered hash arguments (value, key). Resolve substituted applications through
the ordinary canonical factory. This grants no additional source permissions
or inference. An unpublished application still fails at its ordinary boundary.
A shared forwarding edge may project or compose type arguments. Recursion
must not grow a type expression indefinitely.

Lowering derives physical requirements from validated operations. Borrowing
an address alone needs no layout. When a callee requires a composed operation,
resolve the immutable descriptor at the outer concrete call where possible.
Keep child order and operation identity stable across units. A descriptor
must outlive every use. A normalized argument word cannot establish physical
element width or alignment. Keep ABI adapters at representation boundaries.
Cross-unit identity requirements of native containers continue to apply.

Copy constructs into inactive aligned storage. Relocation constructs there
and ends the source lifetime exactly once without throwing. A native move
that leaves its source alive needs a separate destruction in the adapter.
Replacement may stage a throwing copy before nonthrowing commit. Bound
temporary storage and clean up only completed lifetimes. Diagnose unsupported
layouts, operations and call shapes for the requested implementation. Dependency changes
include nested child layout, policy and ordered descriptor demands even
when the number of parameters is unchanged.

### Shared vector operations and delivery

The shared convention can project prepared count, empty, capacity, index
presence, checked reads and append on qualified dense vectors. A header
observation alone needs no element descriptor. An element operation receives
the binding for its physical slot, including stride and required acquisition
semantics. A normalized argument word alone cannot supply this proof. Fixed
index parameters, writable receivers and void results keep their declared
passing modes. Forwarding must preserve these requirements. Keep the existing
native layout and its provider identity for growth, destruction and interop.

Lowering may supply the final address for a fresh owned result when it proves
that storage is inactive, correctly aligned and disjoint from all inputs.
Activate cleanup only after success, including for discarded results. An
initialized empty vector is live. Preserve staged replacement for live or
uncertain destinations and preserve the original value on acquisition failure.
This convention adds no source permissions or new collection publications.

## Generic capability composition

Each PHS declaration binds its type parameters in declaration order. An omitted
constraint for a parameter means `Element`. This applies independently to free
functions, data structs and method parameters. A written capability list
replaces that default for its parameter and includes its transitive promises.
A where clause may name a subset in any order. Unknown or repeated names,
repeated clauses for a parameter and empty lists are errors. Diagnostics for
a failed default identify the implicit Element requirement.

Check the body against its promises even without calls. A stronger promise
can satisfy a weaker one across a generic call. Two unrelated parameters
remain distinct even when a caller supplies the same type. Inferring a type
argument does not infer a requirement from the body. Concrete substitution
still checks the actual slot, operation, visibility and publication.

`Element` entails `Copyable`. It requires storable, independently copyable
values with a proven nonthrowing relocation into aligned inactive storage,
nonthrowing destruction and a legal replacement operation. Relocation ends
the old physical lifetime exactly once and preserves the logical value.
An authored destructor, including one on a nested or present nullable
payload, requires proof of accessible retirement and independent storage
release through every live member. Require the complete physical provider
before binding the operation. This proof grants no public move permission.
A staged replacement may acquire a copy that
throws before commit. Neither missing native evidence nor an address-fixed
lifetime supplies relocation. Public move syntax, default construction,
comparison, thread transfer and key semantics are independent. Element
does not publish a collection specialization. A concrete vector erase must
also prove a nonthrowing shift under its slot and reference rules. Hash
keys additionally need stable hashing and compatible key equality.

Preparation derives a logical 32-bit capability mask from the canonical
type's settled evidence and the generated implication graph. Omission of
a written constraint is declaration information. Keep it separate from
effective promises. Internal capabilities do not add source constraint
names. Preserve flavor-specific operation rules. Recompute dependent facts
after rebinding or layout changes and never cache a pending layout as a denial.

The mask answers semantic questions. Storage evidence, associated types,
method bindings, physical projections and access at a particular expression
remain independent. Qualify the actual physical operations required at
substitution. A missing range implementation must not change the answer
to an independent single-value capability query. Preserve the existing
shared ABI, including the distinction between copying and relocating.

`Integer` selects the active arithmetic integer family. It entails `HashKey` (and therefore `Element`),
`Movable`, `DefaultConstructible` and `Equatable`. Integer representation alone
does not qualify an enum or compatibility-only uint64.

For an Integer binder T, the active providers grant arithmetic and bitwise
operations on T and the canonical integer word in either order. These mixed
operations calculate in the word domain. Two operands of the same binder
calculate in T, restoring its width before any enclosing operation. Shifts
preserve the left domain and validate the count against its width. Integer
power uses the checked word domain. Independent binders have no common
arithmetic promise. Preserve ordinary [integer semantics](numeric_module.md#integer-arithmetic-and-comparison),
including evaluation order, native overflow limits and zero-divisor errors.

Ordinary equality and ordering compare numeric values. Strict identity
requires the same binder. Three-way comparison returns an integer word.
Unary signs and complement preserve T. A condition tests for nonzero.
Default initialization supplies zero. Prefix and postfix updates publish
the width-restored result and yield the new and old values respectively.

Forming `?T` or `result<T>` in a private generic body requires that carrier
at each binding. Forward the requirement through calls using the corresponding
type argument. An exported generic must declare sufficient guarantees.
Integer supplies both payload contracts. A structural requirement confers
no operations on T. The shared scalar implementation currently transports
Integer payloads. A binding without a compatible shared layout is diagnosed.

In PHS, direct output of an Integer uses the integer writer when every
active provider publishes that transport. Apply operand width restoration
before formatting. Element by itself grants no output operation.

Conversion from T to the integer word is exact. Explicit conversion from
the word to T, including a typed destination or return, checks the range
before commit. A scoped type parameter can name a cast target. A constant
that fits only some providers creates an obligation on its binder. Forward
that obligation through calls and diagnose an incompatible concrete binding
at the original conversion. A compound assignment checks write-back after
calculation. A failed operation leaves the destination unmodified by the
store. The ordinary assignment expression rules still apply. Element alone
grants none of these additional numeric permissions.

`Equatable` can stand alone. It permits strict identity and its complement
between two values of the same binder, preserving evaluation and failure
order. It grants no copy, loose equality, ordering or hashing permission.

### Generic collections

`HashKey` entails `Element`. Its provider supplies nonthrowing hashing and
key equality. Key equality is an equivalence relation. Equal keys have equal
hashes. Copy and membership preserve key identity, including across mutation
of a referenced object. No cross-process stability is required. Public
`Equatable` and key equality are independent. There is no public hash operation
or user-defined key policy in this slice.

Each active arithmetic integer supplies this policy. Compatibility uint64
retains key support independently of Integer. String keys use complete bytes
and shared record keys use allocation identity. Preserve published optional
owner behavior. Do not infer this promise from representation alone.

Every symbolic `vector<T>` and `hash<V,K>` requires Element for T or V and
HashKey for K, including borrowed signatures. An omitted K constraint still
means Element. Its position does not infer a key policy. Declare `where K:
HashKey` or a stronger constraint. Check each level recursively. A qualifying
collection supplies Element when its own storage and lifetime guarantees hold.
It does not thereby supply HashKey. Forwarding preserves binder identity.

Formation alone grants no permission to mutate a borrow, compare values,
default-fill, append an implicit integer key, materialize an optional lookup,
or cross a worker boundary. Check these operations separately. Erase requires
a safe shift strategy. Relocation into vacated inactive storage may implement
a shift if it ends each source lifetime once and respects reference validity.
Element itself does not require nonthrowing move assignment.

Concrete publication and executable storage remain separate requirements.
Report a missing implementation at concrete binding. A generic promise does
not publish a new native collection or revoke an existing concrete provider.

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

When independent value semantics are proven without materializing a private
copy, the allocation solely for that copy and its possible allocation
failure may disappear. Preserve authored copy and destruction effects,
provider-defined semantic failures and observable ownership and lifetime
changes. Copy permission alone does not establish this proof.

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

## Move construction and delivery

`Movable` promises that an owned value can be transferred into a new lifetime.
It is independent of `Copyable`, default construction, replacement, relocation,
thread access and native nonthrowing move evidence. Storage alone makes no
transfer promise. Direct construction in the final slot can avoid a transfer.
A generic body using `move($x)` must prove Movable from its binder or the
composed type. Forward the requirement at symbolic calls and check it again
at concrete binding. A generic record's stored members must supply the
operations required by the record. A handle transfers its own representation.

Ordinary returns of named values including by-value parameters require the
usual copy permission unless a distinct protocol applies. A named move-only
owner must be transferred explicitly. A compiler may privately transfer an
already legal copy when no observation, failure, borrow or cleanup can tell
the difference. An explicit move consumes the source even when the physical
implementation uses a snapshot. A native copy may implement delivery only
when it preserves the source contract, including destruction effects and
[reserved capacity on explicit buffer moves](buffer_storage.md).

For an ordinary value, move requires an initialized writable owned local or
by-value parameter. References, borrowed views, fields, indexed slots, globals
and captured bindings do not confer this permission. A moved binding is
unavailable for reading, borrowing, updating or moving again until successful
whole-value initialization or replacement. Joins preserve possible consumption.
An unsuccessful later operation does not restore a consumed input. Evaluate
operands once in source order. A move supplies a value, never a writable
reference. Preserve existing source-specific rules for unique owners (empty),
cursors (closed) and exact result forwarding (consumed). Move does not permit
whole result copies, result parameters or an escape from confinement.

## Replacement of writable values

Plain assignment selects a writable destination once. Establishing a deferred
binding begins a lifetime. Replacing a live value preserves the destination
binding and its aliases. Where control flow permits either state, use the
actual state. Source availability after a move is independent of whether the
storage still needs cleanup.

Copy assignment and move assignment are independent internal capabilities.
Copyable and Movable describe construction. Neither promises native assignment.
A generic body must prove its source delivery from the binder. An existing-value
copy requires Copyable and explicit consumption requires Movable or an admitted
special transfer protocol. At substitution check the concrete destination's
replacement operation as well. A legal staged implementation may supply it.
There is no public Assignable constraint.

Evaluate the RHS and complete required conversion and checks before publishing
the new value. Failure before publication leaves the previous value in place
except for effects already performed, including explicit consumption. This
does not promise rollback of a throwing member assignment. Inline assignment
remains memberwise and preserves the whole object's lifetime. Acquiring a
replacement handle must respect the previous owner's lifetime. Optional
values update a live payload or change the active alternative as appropriate.

Preserve permitted self-copy and self-move, including aliasing through references.
An exact self-transfer preserves the value when the operation is legal.
Eliding a store must preserve evaluation, checks and source postconditions.
Result and cursor restrictions, reference lifetimes, worker confinement and
indexed insertion or mutation permissions continue to apply independently.

## Composed field storage

Ordinary classes, inline structs and eligible value classes may hold published
runtime values, including handles. Apply the same field requirements regardless
of declaration origin. A field needs validated size and alignment, a permitted
initialization path, cleanup and operations for every requested use. Source
default construction requires a valid provider default. Its native operation
may throw. A native default does not imply an open resource.

Propagate managed lifetime, copying, replacement and confinement through
enclosing values. Copying a handle retains its provider-defined identity.
Copying an inline record does not make an aliased resource independent.
No containing value grants worker access, cross-thread disposal or escape
from a borrowed lifetime. Preserve restrictions on other storage contexts.

Resolve concrete operations statically. Missing field evidence must be
diagnosed before emission. Never infer trivial copying from size or an
infallible constructor from pointer-shaped storage.

For [authored library exports](authored_libraries.md#descriptor-based-free-functions), the declaration itself roots the shared algorithm and its private callees. The local concrete fallback is unavailable across the public binary boundary. A caller supplies the published physical requirements after checking the semantic constraints.

## Runtime 2 shared Element qualification

For the isolated LLVM target, use the existing prepared generic plans, ordered
physical projections and lowered operations. Within a compilation, share
eligible Element bodies across direct calls, forwarding permutations and
record methods. Pass only requested projections, in plan order, before
the value addresses. A caller may use the same immutable provider for several
roles. Never infer binder identity from a coincidentally equal representation.
A header-only operation may omit the element provider when the header has
fixed offsets. Keep physical evidence outside each value.

Use independent storage for snapshots, checked active lifetimes for scratch
and inactive output for fresh results. Publish the output only on success.
Use the ordinary Runtime 2 tagged failure word and cleanup edges. A borrow
does not transfer ownership. Distinguish normalized scalar words from physical
slot widths. Reject unavailable physical contracts before linking. Qualifying
internal sharing does not authorize installed generic exports or arbitrary
record elements. Count concrete implementations separately from shared bodies.

### Runtime 2 private authored collections

A compiler-selected runtime source can participate in ordinary module preparation
and shared method lowering. Its source identity and content participate in
incremental invalidation. Only the host-selected unit receives trusted storage
permissions. A matching name, copied declaration, user manifest or call into
the unit does not confer those permissions on application code.

The first private record is RuntimeVector<T>. Its methods own growth, bounds
policy and resize decisions. They consume the same physical operations as other
qualified bodies. Use fixed scalar transport for integer indexes and boolean
results independently of the payload descriptor. Preserve the existing tagged
failure word, cleanup edges and exact catalog diagnostics for trusted literal
throws. Do not grant general exception construction to the application. This
internal source interface does not publish an open generic archive or change
the default provider selection.

### Runtime 2 source collection identity

When the collections source package is selected, vector<T> and RuntimeVector<T>
denote one application of the trusted source declaration. Standard identity
is independent of installed method plans. Prepare source bodies normally.
Only the selected unit may supply the checked private buffer projection and
its element access and iteration permissions. Reject conflicting declarations
and incompatible storage. Watch the provider for incremental invalidation.

Apply the existing vector, indexing and traversal contracts to this identity.
By-value arguments own independent snapshots. Preserve evaluation order,
cleanup on failure and the original owner's lifetime through checked access.
For non-optional payloads the selected source list may publish a presence
test through its checked has method. Indexed isset then evaluates the owner
and index once and returns false for every index outside the live prefix.
Require independently qualified physical descriptors for nested elements.
