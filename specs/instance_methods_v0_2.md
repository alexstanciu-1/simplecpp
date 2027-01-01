# v0.2 instance method calls
Doc Status: normative

This records the bounded instance-method contract approved on 2026-10-07. Classes
and structs share declaration, parameter, return and visibility semantics; their
storage/copy differences remain unchanged. Availability is tracked in the
CH10 checkpoint.

A nullable enum instance field on a class or struct starts absent when its initializer is omitted or `null`. An explicit case of the declared enum starts present, including a zero-valued case.

## PHP bootstrap compiler coverage

Public struct methods accept by-value parameters with optional trailing literal defaults and the return types supported by ordinary source functions, including `void`. Getter spellings in the three flavors follow.

| Flavor | Declaration inside `Point` | Call |
| --- | --- | --- |
| PHP | `public function getX(): int { return $this->x; }` | `$p->getX()` |
| C++ | `int getX() { return this->x; }` | `p->getX()` |
| JS | `getX(): int { return this.x; }` | `p.getX()` |

Instance methods default to public. PHP uses `private function getX(): int`,
JS uses TypeScript-style `private getX(): int`, and C++ uses a `private:` section
that lasts until the next access label or end of the struct. A private instance
method is accessible within its declaring struct, including on another instance.
A free function or another struct in the same file cannot call it.

Instance fields follow the same visibility rule. PHP `private int $n;`, C++
`private: int n;` and JS `private n:int;` restrict reads and writes to the
declaring struct, including accesses on another instance. Default initialization,
memberwise copying and native layout follow the ordinary field rules.

PHP `public private(set)` on an instance field permits public reads and repeated
writes from the declaring record, including writes on another instance.
Subclasses and external callers cannot replace the field, modify its inline
storage or collection entries, or bind it to a writable reference. A shared
handle still allows access to its referenced object's public members.
`protected private(set)` grants read access to the declaring record and its descendants.
An enum field with private write access can omit its case default when the
declaring constructor initializes it on every normal exit; the owner may later
assign another case. An additional `readonly` restriction retains its normal
initialization rules.

Both inline and shared receivers select the same method by the record's nominal
type. Methods can read and assign fields through `this`. A call checks the receiver before evaluating any explicit argument. When the receiver is shared, or is an inline field within a shared allocation, the call retains the selected allocation through argument evaluation and body execution. An inline receiver is updated in place. Defaults follow ordinary function conversion and omission rules. Writable reference parameters use the ordinary function binder. Each requires the exact storage type. A named local or parameter supplies it directly. An indexed inline receiver or a scoped reference to its field can also borrow a live slot when selection, later arguments and the callee preserve the storage. Mutable collection parameters require the same alias checks as shared fields. Writes are visible immediately, including before a throw. Constructors also accept trailing literal defaults. PHP class and struct constructors can also borrow a typed vector or hash using a fixed read-only reference parameter.

A PHP class or struct can initialize a scalar instance field from a visible class constant, for example `public byte $code = Flags::NUMBER;`. The field's declared type checks the value, including narrowing. Editing the constant in another source updates the field default in the generated layout.

An instance method can initialize or assign an inline local from its receiver, pass it to a by-value parameter of its own record type, or return it by value. The spelling is `$this` (PHP) or `this` (C++/JS). Both inline and shared receivers produce an inline memberwise copy. Scalar fields copy independently and shared fields retain the same allocation.

Integer instance fields also accept `&=`, `|=`, `^=`, `<<=` and `>>=` under the local bitwise and shift rules.
Writable numeric instance fields support statement `+=`, `-=`, `*=`, `/=` and `%=`
under the same arithmetic and write-back rules as locals. The selected field and
its original value survive RHS effects: if an RHS call replaces the originating
shared owner, the write finishes on the original object. An empty receiver fails
before the RHS runs. A simple literal update can use native compound assignment
where the type handler permits it.

Numeric instance fields also accept `**=` where their type admits exponentiation
assignment. In PHP, C++, and JS flavors, a parenthesized numeric field compound
produces the updated value. A bare prefix or postfix field update can supply the
complete RHS of a plain local declaration or assignment. Prefix yields the new
value, and postfix yields the old value. These results are independent scalar
snapshots; field access, evaluation order, and checked write-back retain their
ordinary rules.

## Fixed instance calls

### Shared class self values — 2026-10-23

In an ordinary source-class instance method, `$this` used as a value acquires a
shared handle to the same instance and existing owner. Assignment, by-value
arguments and returns use ordinary shared-value conversions. Inherited methods
preserve both the owner and the adjusted receiver address; no object is cloned.
The acquired handle can outlive the handle that originally invoked the method.

Direct owning acquisition in constructors/destructors rejects during preparation.
Acquisition without a live registered shared owner fails at runtime, including
indirect acquisition before shared construction completes. Inline/unique ownership
is not promoted. Borrowed receiver capture behavior is unchanged, and ordinary
strong-reference cycles are not prevented automatically.

The initial implementation binds source-class owners through v0.2 shared
construction, including outlined allocation. Its native observer and prelowered
layout use the same lifecycle policy: new object copies/moves start unbound;
assignment preserves the destination's owner. v0.1 retains its existing mechanism.
Native factories bypassing v0.2 source construction do not automatically bind an
observer; broader native adoption integration remains outside this first slice.
Ordinary/prelowered inherited retention and final release are exercised by
`compiler/my-try/tests/shared_self.py`. This is bounded feature evidence, not a
completed native compiler bootstrap or full SELF-01 acceptance claim.

### Property declaration spelling

Class/struct instance and static properties accept both `public vector<int> $items;`
and `public $items vector<int>;`. The type appears on exactly one side of the name;
even identical types on both sides reject. Both spellings define the same property
type, modifiers and initialization contract. Nullable, qualified, callable and nested
generic types use the ordinary type grammar. Existing untyped declarations with an
inferable initializer remain unchanged. This adds no parameter/property promotion.

### Plain property writes through indexed shared values — 2026-10-10

An ordinary checked indexed read returning a shared class/record handle may serve
as the receiver of plain property assignment, for example
`$entry->lines[1]->credit = 100`. This is object-property mutation, not replacement
of a container element. The indexing contract supplies the value; no vector/hash
specific property-assignment rule or container writeback is involved.

Evaluate the receiver path and key once, check the indexed read, retain the selected
shared handle and resolve the destination property before evaluating/converting the
RHS. Bounds/missing-key/null-owner failures therefore prevent RHS execution. Removal
or replacement of the original element/container during the RHS does not redirect
the selected object write. The retained receiver is released after the write's
value snapshot is obtained. Shared field owners are likewise retained across keys.

Visibility, property mutability and assignment conversions remain ordinary rules.
A copied shared handle preserves object identity; copying it from read-only container
storage does not imply deep freezing of that object. A read-only property itself
remains unwritable. Inline element values cannot be mutated through this form: a
copied record would not update the container. No native reference or alias into
container/object storage is exposed.

This bounded extension admits plain statement writes and their use in existing
assignment chains as a value. RHS assignment chains on this new destination,
compound/increment updates, inline-element mutation and new ownership-transfer
contracts remain deferred.

### Invocation

The [concrete inheritance extension](inheritance_v0_2.md) enables inherited fixed
methods and protected access with C++-compatible receiver restrictions. It supersedes
the original slice's inheritance gate below, not its virtual-dispatch/overload gates.

`$object->method(arguments)` and `$this->method(arguments)` select a fixed method
name on the receiver's declared record type. Public methods are externally callable;
private methods are callable only from the declaring record's context,
including calls on another instance of that same record. Omitted visibility is public.
Property and method names occupy separate lookup categories and may coincide.

Ordinary methods require an explicit return type and use the ordinary callable
argument/default/conversion and return rules. Defaults are not a second method-specific
mechanism. Declare instance fields in the class body and initialize them explicitly in the constructor, for example `$this->name = $name;`. PHP-flavor constructors also accept `set:$name` for a separately declared instance field on the declaring class or struct. The by-value parameter takes the field's type. Its explicit default overrides the field initializer; absence of both makes the argument required. Construction initializes the field directly from the parameter before the body runs. The parameter remains an independent local, and this initialization counts as the one permitted readonly write. The bounded
implementation admits value/void and bounded same-origin reference returns. Overloads, inheritance/virtual dispatch and
bound callable values remain separate slices, not implicit support from this contract.
Named arguments on fixed instance signatures use the receiver's visible method
declaration, including virtual and interface contracts. An explicit ancestor method
call takes its names from that ancestor lookup. Override parameter names may differ.
Supported writable and read-only parameters retain their usual storage requirements.
The compiler evaluates the receiver once before the written arguments, retains it through invocation,
and applies the [ordinary label binding and conversion rules](compiler_entry_v0_2.md#typed-value-parameters-and-returns). Static calls now have their own bounded
[contract](static_members_v0_2.md) on the same method/callable foundation.

## Shared method parameters — 2026-10-07

Instance and static methods on both classes and structs use the ordinary function
parameter contract, including fixed by-value parameters, writable `T &$value` and
read-only `const T &$value` references, and a typed trailing `T ...$values` pack.
The [read-only](native_reference_safety.md#reference-parameters-and-defaults) and
[writable literal-default rules](native_reference_safety.md#reference-parameters-and-defaults)
also apply to fixed canonical scalar reference parameters on source methods.
Explicit native reference arguments require exact compatible stable storage; no implicit conversions,
temporary binding or heap-interior borrowing are introduced. Read-only access is
enforced during preparation, including forwarding, aliases and container mutation,
under [the existing reference rules](native_reference_safety.md).

A typed variadic tail is an owned `vector<T>`, may be empty and may follow fixed
parameters (including references or supported by-value defaults). It must be last;
true reference variadics and explicit pack defaults remain excluded.
For an ordinary PHP class or struct instance method, `$receiver->sum($base, ...$items)`
evaluates the receiver once before the fixed arguments and final vector. The selected
object stays alive through invocation even if evaluating the arguments replaces its
owner. The matching vector supplies the whole by-value pack. Mutating the pack
preserves the caller’s vector storage. Base overrides and interface implementations
must preserve the variadic marker as well as the pack type.
The bounded `T &...$values` compatibility spelling below denotes read-only owned values.
Element admission/conversion and copy capability are the same as for free functions.
Explicit arguments are evaluated once in source order; value snapshots and reference
bindings retain their distinct semantics. Two references may alias the same storage;
read-only access does not promise that another alias cannot change it.

PHP constructor collection borrows follow the [read-only reference contract](native_reference_safety.md#constructor-collection-borrows). No method-specific
packing or borrowing implementation is defined.

## Same-origin method reference returns — 2026-10-07

Instance/static methods on classes/structs share the
[same-origin reference-return contract](native_reference_safety.md#same-origin-returns).
`function &select(T &$value): T` requires exactly one fixed writable reference
parameter of the return storage type. Every return selects that whole parameter,
directly, through local aliases or through nonrecursive function/method forwarding.
Ordinary completion checks still apply. Returning locals, temporaries, `$this`
properties or container interiors is rejected, as are multiple possible origins,
recursive reference returns and const-reference returns. Constructors are unchanged.

Ordinary assignment `$copy = $ops->select($value)` copies the selected value using
its normal copy contract; it does not acquire a storage alias or leak memory.
Value/COW copies remain values; shared handles retain shared identity. Noncopyable
values reject copying during preparation. `$alias =& $ops->select($value)` instead
binds the caller's original storage. Neither form extends that storage's lifetime.
Receiver retention lasts through the call only; returned storage cannot depend on
the receiver staying alive. Existing receiver eligibility is unchanged.

## Receiver evaluation, access and lifetime

Evaluate the receiver once before explicit arguments, then evaluate arguments once
in source order. Select/check a shared receiver before evaluating those arguments;
an absent handle throws the existing checked runtime error. Keep the selected shared
object alive through the entire invocation, even if argument evaluation clears or
replaces the originating handle. Release the temporary retention afterward, including
on exceptions. This is retention of the same instance, not cloning.

An inline whole-storage receiver is borrowed for the call; do not copy it merely to
invoke a method. Mutations affect that storage. `$this` is the current instance and
is permitted as a fixed property/method receiver. For a struct, `$this` is also an
existing value place: ordinary assignment, by-value arguments and by-value returns
copy it under the normal copy-capability rules. Copies are memberwise, preserving
shared-field identity and each value field's own copy semantics. A method invoked
through `shared<S>` still produces an `S` value at an `S` boundary, not a retained
shared struct handle. The receiver itself is never moved from implicitly.

Rebinding `$this`, borrowing it into a new native reference and returning a native
reference to it remain rejected by the existing receiver/reference restrictions.
Borrowed receiver captures remain borrowed; a value copy produced inside the bounded
closure follows ordinary value rules. Neither struct self copying nor class self
acquisition promotes inline or unique ownership to shared ownership.
The converter-owned `_struct_copy_` protocol is separate from this native capability. The
[bounded closure receiver contract](language/closures.md)
additionally permits explicit `use ($this)` and automatic arrow receiver capture:
these borrow the instance within the current invocation, without copying or retaining it.

Methods currently have no declared read-only receiver contract. Therefore method
calls through read-only access paths reject during preparation, even for a method
whose current body happens not to mutate. Do not infer API mutability from body text.
This preserves the [read-only reference contract](native_reference_safety.md#reference-parameters-and-defaults),
not global immutability of shared objects.

The bounded lifetime admission supports retained shared receivers, current `$this`,
and stable inline whole storage (including eligible aliases/reference parameters).
A checked inline element of a locally owned collection may supply a mutable
receiver to a synchronous nonescaping method. A checked shared owner's
collection field also qualifies when the direct implementation proves that
execution preserves the enclosing storage. Scalar updates within the selected
record qualify. An unknown nested call, escape or suspension prevents this
proof. Retaining the owner alone cannot prevent collection relocation. Evaluate the selectors once
and borrow the selected storage through argument evaluation and the call.
This requires proof that arguments preserve the collection and cannot pass
a relocating alias to the method. A value-read adapter cannot substitute a
private copy. Unique receivers, unlocked weak receivers and other unproved
interior lifetimes remain outside this bounded admission. Explicitly locking
a weak handle produces an ordinary shared receiver; an expired lock still fails the
normal presence check. These are implementation gates, not permanent prohibitions on
those storage families. Never substitute a raw pointer or unchecked C++ reference to
silently accept an unsupported lifetime.

## Read-only owned compatibility packs — 2026-10-22

Named source free functions and static/instance methods accept `T &...$values`
for every element type supported by an ordinary owned variadic pack. The callee
receives a read-only owned value pack. This spelling is distinct
from fixed `T &$value`, which retains its live alias and write-back contract.

Tail arguments use ordinary value-pack admission, conversion and copy restrictions.
Each is evaluated and snapshotted once, left-to-right; later argument effects and
writes through separate fixed references do not change earlier snapshots. The
completed pack is owned storage whose lifetime covers invocation and cleanup. Empty
packs are permitted. Fixed parameters, including their admitted defaults, may precede
the tail. The tail must remain last and cannot have an explicit default.

A caller may supply the whole tail as one trailing unpacked `vector<T>` of the
exact pack type after all fixed arguments. The vector expression runs once and
the callee receives an owned snapshot. In `inspect($items, ...$items)`, clearing
`$items` through a writable fixed parameter leaves that snapshot intact.

The callee may read, index, iterate, bind read-only local aliases and forward the
whole pack to an eligible read-only parameter. Mutation, append, replacement,
cleanup/removal and writable-reference forwarding through the pack or its aliases
reject during shared preparation. An ordinary copy creates independent mutable
value storage; returning an ordinary value copy preserves it after pack cleanup.
Reading an inline record yields a value copy. A copied shared handle retains
object identity and can mutate the referenced object. The pack slot remains
read-only. Borrowed references to pack storage may not escape the call. Existing
escape and capture restrictions apply without new lifetime inference.

The backend may borrow call-owned storage when safe, or pass owned values; it must
preserve these semantics. No caller aliasing, pack-of-references representation or
copy-back is implied by the compatibility marker. Ordinary `T ...$values` remains
a mutable owned value pack in v0.2.

A free function or static method with a read-only pack can supply an ordinary
variadic typed callback or owned callable of the same signature. The caller
supplies an owned vector and the target enforces read-only access in its body.

PHP class and struct constructors also accept read-only packs, including empty
packs during default construction and packs forwarded to a parent constructor.

This scope does not introduce explicit `const T &...$values` spelling, general
read-only value parameters, provider variadic bridges or asynchronous retention.
Those contracts remain separate. Pinned v0.1 evidence executes tested free/static
scalar read-only packs and rejects direct element writes. Its instance-method
packing probes fail native compilation; current method support follows the v0.2
contract rather than a claim of demonstrated executable baseline parity.
