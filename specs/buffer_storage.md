# Intrinsic buffer storage

Doc Status: normative

Dense storage, inline spill and sparse backing regions use the [qualified allocation pair](native_abi.md#allocation-and-call-boundaries). Each region has independent rollback. Failure to acquire a subsequent region releases earlier unpublished regions and preserves the original storage. Element lifetime, capacity policy and occupancy remain independent of provider selection.

## Element evidence

Determine element geometry for the dense or sparse slot in which it is used.
The repeated stride includes alignment padding. A shared body obtains the
required extent and lifetime operations through the selected descriptor.
Prove storage, copying, transfer and retirement for the actual operation.
A compact owner header alone grants no element access or mutation authority.

## Private sparse storage

Only compiler-authorized runtime units may declare or operate on `sparse_buffer<T>`.
Keep the intrinsic private when a library publishes a record containing it.
Require ordinary physical Element evidence for T. A sparse owner has independent
slots. It has no initialized prefix. The LP64 header contains data and control
pointers followed by unsigned 32-bit live count and limit, in 24 bytes. Borrow
the matching layout from the operation. Empty storage needs no allocation.
The dense buffer rules below continue to apply to dense owners.

Only storage operations publish occupancy. Each live original slot owns one
value and an opaque seven-bit tag. Vacancies, tombstones, sentinels and any
mirrored controls own none. A checked group observation is a snapshot. Check
the current original index and liveness again before access. Neither raw
addresses nor writable control bytes can escape. Bounds, sizes, alignment,
count arithmetic and control padding must be valid before use.

Evaluate operands once in order. Construct only into vacancies, acquire all
members before publication and restore the old state on failure. Replace
only live values. Use the same alias-safe replacement rules as dense storage.
Erase withdraws occupancy before retiring the value. Clear retires live
values and resets tombstones while retaining storage. Reset detaches and
releases storage. Retire in reverse physical order on bulk cleanup. Copy
independently, preserving positions and tombstones. Move empties the source.
Unpublished copies and relocated shells use internal discard, including
genuine owner releases. Preserve cleanup on exceptional exit.

A relocation plan uses zero for vacancy and one plus the source index for
each occupied destination. Verify complete unique coverage of live sources
and finish allocation before nonthrowing relocation. Preserve original tags.
Failure leaves the owner unchanged. Placement, probing and growth are
authored policy.

Preparation may permit a checked projection to borrow for a stable visit
only when all uses are nonescaping, synchronous, cannot invalidate the slot
and removing acquisition and release is unobservable. Otherwise preserve
the source snapshot. A physical provider guard must retain equivalent
shared execution when evidence differs.

## Dense storage

The lowercase type constructor `buffer<T, N, W>` takes one [Element](metaprogramming_contract.md#L150), an optional nonnegative inline element count N (default 0) and an optional counter width W in bits (default 32, supported 32 and 64). Policy arguments are integer literals. Omitted and explicit defaults denote the same type. Different policies are distinct even for the same T. Exact reference binding, substitution and range operands preserve the policy.

Preserve the resolved element identity, including explicit inline class
storage. Nested owners retain their own counter width and inline extent.
Derive size, alignment and lifetime operations recursively. A live nullable
slot owns its payload only when present. A nested owner copies its live
prefix independently and transfers heap ownership or relocates inline values
without retaining pointers into the old owner. Use the same qualification
for direct buffers and fields of applied records. Module visibility, provider
copy and release contracts, and thread confinement continue to apply.

N is an exact count of inline element slots. Positive N requires descriptor-free storage. A fresh positive-N owner has capacity N and no live values. Inline storage is part of the owner, aligned for T. It has no separate allocation and holds no pointer to itself. W limits both modes equally. Check extent, stride, alignment, rounding and temporary storage budgets before using a layout. A provider must have complete lifetime and physical evidence. Reject unsupported layouts before emission. On LP64 a descriptor-free heap owner contains a data pointer followed by two unsigned W-bit counters for live slots and capacity, occupying 16 or 24 bytes respectively with alignment eight. Width is static. The intrinsic selects physical counter access at compilation and shares element operations without requiring per-element algorithm instantiation. No per-owner layout pointer or runtime width switch is required. Existing retained sequence providers remain separate and cannot substitute for a wide owner.

For a concrete inline owner, preparation and lowering use the same physical
size and alignment evidence. Charge the actual child stride, field padding,
live flags, counter storage and tag, including nested inline owners. Charge a
shared variant slot once. At the current 2,048-byte local owner limit, accept
an exact fit and diagnose an excess during preparation. Check arithmetic
before multiplication. A generic extent whose child is still abstract is
charged when bound. A deferred size is never an empty physical slot.
Keep generic scratch and source admission requirements independent.


A buffer owns a dense live prefix of contiguous, correctly aligned slots. Empty construction makes no heap allocation and does not construct T. The compiler provides the storage operations independently of imported generic publications. The name `Buffer` remains available to authored declarations. No default constructor, comparison or key operation on T is implied. Confinement propagates through the owner.

Copies own independent storage for the live prefix and use each element's ordinary copy semantics. Capacity after copy is unspecified. An explicit buffer move preserves the exact capacity and initialized prefix, including an empty or short prefix in a previously grown allocation. This applies to initialization, replacement, by-value arguments and returns. Transfer heap ownership directly and relocate live inline elements into the receiving owner. Self-replacement preserves the owner. A moved-from slot is empty and safe to destroy. The ordinary [move rules](metaprogramming_contract.md#L282) govern when the source binding becomes available again.

Evaluate and secure each argument in source order. If a later argument fails, clean up all acquired owners exactly once. Acquire a replacement before releasing the old destination. Dropping the owner destroys exactly its live elements and releases the allocation. A buffer with a complete physical provider is itself eligible as an Element. Child lifetime evidence must remain valid after return, transfer and suspension.

| Method | Result and effects |
|---|---|
| `capacity()` | Integer number of allocated slots |
| `initialized_count()` | Integer number of live slots |
| `grow_to(int n)` | Reserve at least n slots, preserving live values. Do nothing for an already sufficient capacity. |
| `construct_next(T value)` | Require spare capacity and construct one slot before advancing the count. Never grow implicitly. |
| `read_initialized(int i)` | Produce a T by value from a live slot. |
| `replace_initialized(int i, T value)` | Replace one live element. Acquire a potentially throwing copy before committing replacement. |
| `compare_range(int at, const buffer<T>& other, int start, int count)` | Compare equal-length live intervals, returning an integer sign. |
| `copy_from(int destinationIndex, const buffer<T>& source, int sourceIndex, int count)` | Copy an initialized range, overwriting live slots or extending into spare capacity. |
| `grow_and_copy_from(int minimumCapacity, int destinationIndex, const buffer<T>& source, int sourceIndex, int count)` | Ensure capacity and transfer a range with one commit. |
| `erase(int i)` | Require one live index. Shift its successors left in order with nonthrowing relocation, destroy the final live slot and decrement the count. Retain capacity. |
| `construct_repeated(int count, T value)` | Trusted runtime units only, initially for compact non-inline storage. Append count copies into fresh slots without growing. |
| `truncate(int n)` | Require n between zero and the live count inclusive. Destroy the removed suffix and retain capacity. |
| `clear()` | Equivalent to truncating to zero. |
| `reset()` | Destroy the live prefix and release any allocation. Restore fresh storage, including the original inline capacity. |

Evaluate the receiver, count and fill once in source order. The fill may alias
a live element. Reject a negative count, insufficient spare capacity or an
unrepresentable final count or byte extent before acquiring any copy. Zero
copies leave the buffer unchanged. Keep the initialized prefix visible and
the completed suffix private until every copy succeeds. Publish the new
count once. On failure release completed acquisitions in reverse order
through the element layout. Suppress authored retirement of unpublished
inline values while releasing real ownership holds, including final strong
release. Trivial elements may use bulk copies. The caller owns capacity and
resize policy. Only the runtime build host grants access. Ordinary manifests
and source names cannot grant it.

Mutators require writable storage and return void. Only indices from zero through live count minus one are readable or replaceable. Invalid bounds, full construction or unsupported capacity raise a catchable `Exception` before invalid access. The initial storage limit is the smaller of the unsigned W-bit maximum and PTRDIFF_MAX divided by the slot stride. Check signed inputs before narrowing or multiplying. Allocation failure follows the native runtime contract. Failed acquisition preserves the live prefix and cleans up partially constructed copies. Successful reserve is observable even if a subsequent operation fails.

Follow [ordinary evaluation](expression_evaluation.md). Evaluate the receiver and arguments once. A by-value copy may land directly in its final slot when the source stays valid and observable effects and failure order are preserved. Consuming relocation constructs into inactive storage and ends the source lifetime exactly once. Replacement targets live storage. No raw address, unchecked construction, live-count setter, escaping slot reference, subscript syntax or traversal is supplied by this contract. Growth policy, sparse placement and text termination belong to callers.

## Inline ownership

All operations have the same bounds, evaluation, copy and failure semantics in both modes. Construction into a full inline owner fails until growth is requested. Reserve above N promotes to heap storage. Clear and truncate retain the active storage. A copy may choose inline storage for a short live prefix. A consuming move transfers heap ownership or relocates only live inline elements, leaving a fresh empty source. Self-move preserves the value. Final release destroys exactly the live prefix and frees only heap storage. A failed promotion preserves the previous mode, count, capacity and values. No mutable observation or interior pointer survives a possible invalidation.

Symbolic operations must request the physical geometry they use, even for count and capacity when their offsets depend on T. Owners sharing T may have different N and W. A whole-owner descriptor describes the owner including its inline bytes. It is distinct from the descriptor for each element. Inline owners cannot use the heap-only private header scratch optimization.

## Private headers and operation boundaries

A buffer has one owner and one authoritative header. A compiler may materialize
the header temporarily for an operation that neither retains its address nor
exposes intermediate state. This transfers no element ownership and registers
no additional cleanup. On successful growth publish the resulting allocation,
count and capacity before the next observation. On failure retain the original
header only when the operation guarantees it is unchanged. Final release uses
the latest live prefix exactly once.

An ordinary writable call can mutate storage and then throw. All aliases,
handlers, pending finalizers and subsequent cleanup must observe the changes
made before the throw. Preserve the identity of storage passed by reference,
including multiple arguments naming the same buffer. Reobserve storage after
argument evaluation that can replace or grow it. Do not retain a slot address
across a possible invalidation. Suspended or escaping owners must still carry
valid storage and lifetime evidence.

## Checked range comparison

`compare_range` requires an unsigned eight-bit integer element with ordinary unsigned order and dense, one-byte unsigned storage. Element, Integer, nominal backing and trivial relocation alone do not establish this contract. The compiler rejects unsupported element contracts during preparation. Both buffers have the same exact type and are borrowed synchronously for reading. Named owners and stable inline field projections may alias, including overlapping ranges in a single buffer.

Select the receiver and evaluate arguments once in source order. Observe both headers after argument effects. Require at and start in the inclusive interval from zero to the corresponding live count. Then require a nonnegative common count no greater than either remaining live length. Invalid inputs raise `buffer_index_out_of_range` even for identical ranges and zero count. Validate before narrowing, forming addresses or accessing elements. A valid zero count returns zero without accessing data.

Return -1, 0 or 1 according to the first unequal unsigned elements or equality of the entire requested range. All byte values including zero participate. No owner mutation, allocation, element copy or address escape occurs on a successful comparison. Logical lengths, terminators and length tie-breaking belong to callers.

## Checked range transfer

`copy_from` requires a writable destination and a synchronous readonly borrow of the exact same buffer type. Named owners and stable inline field projections are supported, including fields of a peer record parameter. No element address escapes. Select the destination and evaluate arguments once in source order. Observe both headers after argument effects. Offsets and count are in elements. No implicit reserve, hole creation, shifting or shrinking occurs.

Validate destination index in [0, destination live count], source index in [0, source live count], then nonnegative count at most the remaining source length. Report invalid positions or length as `buffer_index_out_of_range`. Insufficient remaining destination capacity reports `buffer_full`. Validate even empty ranges, before narrowing or forming addresses. Zero count then does nothing.

The copied values are those at operation entry, including for overlapping self-copy. On success the new live count is the greater of the old count and destination index plus count. Preserve all unaffected elements. Acquisition failure destroys any newly acquired prefix and leaves the destination unchanged. Earlier argument effects and successful explicit growth remain observable. An optimization combining growth and transfer must preserve those observations, including failure order, capacity and source lifetime.

## Atomic growth and range transfer

`grow_and_copy_from(int minimumCapacity, int destinationIndex, const buffer<T>& source, int sourceIndex, int count)` is a writable void operation. It uses the same exact borrow, evaluation order, overlap semantics and live-count rule as `copy_from`. Observe both owners after evaluating all arguments. Validate destination position, source position and length as for range transfer. Then require a nonnegative minimum and a representable required capacity, reporting `buffer_capacity_out_of_range` otherwise. Required capacity is the greater of the minimum and destination index plus count. Even an empty transfer validates both positions and honors the minimum.

Retain sufficient capacity. Otherwise acquire the incoming values while the original source is live, preserve unaffected values and commit the new allocation only after acquisition succeeds. Validation, allocation or acquisition failure leaves destination capacity, live count and values unchanged from operation entry after argument effects. Atomicity describes failure within this operation and supplies no cross-thread synchronization. Separate growth and transfer retain their distinct failure behavior.

## Composed range lifetime

The physical element layout supplies width, alignment and five optional range
operations. Copy, move, destroy and shift-left receive their own immutable
layout first. A missing operation selects the corresponding trivial operation.
Release takes an additional assignment flag. It cleans internal storage
or prepares an occupied destination for member assignment. If absent,
ordinary destruction supplies both operations. On LP64 the common prefix
occupies seven words. Extended layouts may carry
child layouts and field offsets. The compiler pairs each operation with its
matching description and guarantees that the complete description outlives
every use. No extra pointer is stored in a buffer.

Copy constructs independent values in fresh storage and unwinds the completed
prefix in reverse order on failure, including completed fields of a partial
element. Move constructs into fresh storage without throwing and leaves live,
destructible sources. Shift-left assigns into live storage and leaves the
last slot live for destruction by the caller. Destruction cannot throw.
These range operations are distinct from consuming single-value relocation.

Records composed entirely of independently owned compact buffer fields may
share lifetime implementations using their physical field descriptions.
Preserve field order, alignment, cleanup, aliasing and ordinary replacement
guarantees. Eligibility depends on the physical contract and the absence of
custom lifetime behavior. No collection name or role grants eligibility.

## Enum elements

A nullable integer-backed enum uses the split presence and value layout.
Its payload retains nominal type identity. A present zero is distinct from
absence. For a payload enum, qualify the child operations of every case
before allowing a range. Copy, relocation and release select the active
case by tag. Only acquired positions of that case participate in rollback.
Replacement acquires the incoming case before releasing the old one.

## Composed record elements

Retire a published value once on removal or final destruction. Run its
authored body while the members are live, then retire members in reverse
order. Preserve ordinary member assignment for an occupied inline record.
Relocation, discarded internal staging and cleanup of a moved-from slot
release physical resources without invoking authored bodies for internal
copies. Apply that distinction recursively to owned ranges. Release actual
strong and weak holds normally, including final strong release. Source
copies and ordinary source temporaries retain their own lifetimes.

On erase retire only the selected logical element. Preserve each surviving
value through compaction and release the moved-from tail once. On failed
private acquisition unwind completed acquisitions only, without retiring
unpublished entries. A failed source constructor retains the ordinary
completed-member cleanup rules. Carrier retirement is presence guarded.

A record meeting the existing Element requirements may supply both scalar
value and range operations through a common description of its physical
fields. Use a qualified provider directly when one exists, including the
canonical string provider. Otherwise derive the description from the stored
fields in declaration order. The selected storage representation determines
each offset, stride, alignment and lifetime operation. Reuse the same evidence
when binding shared methods and when admitting buffer elements.

Describe each physical position once. Its case memberships govern which
positions are active. A local shell and a fresh range can use the same
membership facts with different initialization and replacement obligations.
Guarded children, tagged alternatives and nested buffer policies retain
distinct meanings when encoded in the existing range descriptor. Never
infer activity from payload bytes or from a child type name.

Copy a live field according to its own contract. Retain shared and weak
handles independently, preserve nullable presence, and recurse into supported
record fields. A buffer field supplies its child layout, inline extent and
counter width. Inline elements belong to their destination after movement.
A published native field uses the same range evidence as a standalone
element. A reserved field carries its existing live flag through composition.
Only acquire an active child and publish its destination flag after success.
Relocation transfers that state. Keep a live moved-from shell until the
range owner discards it, then vacate the old slot. An inactive field
requires no default construction or destruction. Preserve the provider's
aliasing and confinement requirements through every enclosing record.
Never copy padding as a managed value. Roll back only completed acquisitions
and preserve the destination on failed staged replacement.

This profile requires bounded, addressable storage and proven safe lifetime
operations. It gives no new copy permission to unique owners or records with
unqualified custom destruction. It does not expose private fields or change
the installed collection provider declaration format.

## Checked compaction

The mutating operation compact(minimumCapacity) takes one signed source int.
Validate the floor and allocation size before changing storage. Preserve the
entire live prefix in order and capacity at least max(live count, floor).
A smaller floor requests reclamation. Exact capacity is unspecified. Restore
inline storage when the target fits. A heap transition uses nonthrowing
relocation with the same element lifetime evidence as growth. Never introduce
observable element copies. An allocation failure leaves the owner unchanged.
Apply ordinary writable receiver and outstanding borrow restrictions.

### Compiler-scoped selection

A validated collection projection may bind an existing initialized slot as
a scoped place. Check the current live prefix and use the exact physical
element descriptor. Keep the owner alive. No address may survive storage
relocation, erasure, reset, owner replacement or suspension. Protect aliases
and unwind the borrow on every exit. A saved path must perform fresh checked
selection after any potentially invalidating user operation. Ordinary
read_initialized still delivers an independent value and exposes no address.

### Boxed elements

A qualified [boxed Element](boxed_slice.md#managed-element-composition)
uses managed range operations for its whole lifetime. A copy acquires an
independent binding. Relocation transfers the binding without observing its
payload kind. Preserve the family’s alias semantics on replacement, aliased
growth and repeated construction. Release completed private acquisitions
on rollback and retire only published values on erase or clear.

## Runtime 2 dense byte qualification

The standalone target qualifies dense unsigned byte owners with either counter width and checked inline policies. The target advertises this subset independently of general Element support. Reuse prepared operations, layout evidence, argument ordering and planned cleanup. Neither an optional collection catalog nor a public allocator binding is a prerequisite. Unsupported element contracts must fail before linking.

The physical owner uses the descriptor-free layout above. Keep the live count independent of capacity and of any string terminator. For a small inline extent the trailing byte holds the inline discriminator and count. Larger extents store the full counter immediately before that discriminator. The wide heap representation may share the discriminator with the high capacity bit because the signed address limit excludes that bit. Compact counters retain all 32 bits. No inline owner contains an interior pointer. A move preserves the selected capacity. Borrowed slots refer to the authoritative owner, including across failure and finalization.

Checked bounds, full storage and unsupported capacity produce owned built-in exceptions under the [synchronous return protocol](native_abi.md#runtime-2-synchronous-returns-r2-2). Preserve the stable diagnostic identity independently of language string construction. Use the native diagnostic origin when no authored origin is supplied. Materializing a message and matching typed catches require the corresponding language services. Allocation failure, including failure to acquire the exception itself, remains an allocation-independent diagnostic. No write or partial allocation becomes visible on failure. Keep the original owner live until all alias-sensitive reads complete.

## Runtime 2 dense managed qualification

The standalone target admits dense byte and canonical string elements through
the same physical element evidence. Check each element dependency even for
unused fields and signatures. Keep the descriptor outside the owner. Statically
known operations use the resolved stride, alignment, copy, nonthrowing
relocation and retirement requirements. A string element requires the
verified canonical text provider. An independent copy owns its contents.
Relocation transfers ownership without allocating a new text payload.

Qualify the R2-3 operations for managed storage except byte-only comparisons.
Use element counts for bounds and checked byte sizes for allocations and
addressing. Never publish an incomplete copy. Preserve the original live
values and allocation on failed range acquisition, including overlapping
self-copy. Retire completed internal acquisitions on rollback. Destroy retired
elements on truncation and clear, retain capacity, and release storage on
reset and final cleanup. Preserve the source and capacity rules for whole
owner moves. The initial static qualification excluded erase, compact, repeated construction,
sparse storage and general descriptor forwarding.

In Runtime 2 an exact-root `Exception` or `?Exception` slot uses the
8-byte retained strong control reference. A record containing only one such
field has the same stride. Range copies retain the original object, including
a derived object stored through the root type. Relocation transfers the
reference, and retirement releases it. The largest inline capacity for
these 8-byte elements is 255 with compact counters and 254 with wide
counters. The original compact capacity-127 case still fits. Capacity 128
also fits with the Runtime 2 layout.

An inline Runtime 2 `buffer<nullable<string>,N>` uses an 8-byte slot
aligned to eight. A null reference represents absence. A present slot
retains a private immutable text cell, including when its value is
the empty string. The element enters and leaves the buffer through
the ordinary nullable text carrier. Range copies retain cells,
relocation transfers them, and retirement releases them. A read
acquires its own canonical text value. Growing the buffer preserves
the slot representation. The zero-extent buffer and ordinary
nullable text retain their existing layouts.

### Runtime 2 shared dense storage

Qualify the published basic scalar representations and canonical string for
dense storage through the same physical layout evidence. An unsigned
eight-bit slot uses a single byte. Preserve normalized value transport at
calls and exact slot width in storage. A symbolic buffer receives the physical
operations needed by its prepared body, including owner geometry when inline
storage depends on the element. Keep counter width and inline count attached
to the owner policy. Apply the same range, aliasing, rollback, cleanup and
capacity rules as for statically bound operations. Retain the local frame
bound and require proof of sufficient space for any shared scratch.

For a whole authored collection with a shared-element reset grant,
`clean($collection)` publishes the fresh empty owner in the existing binding
before retiring its previous buffers. A destructor invoked by retirement sees
the empty collection on its first observation. Writes it makes to that
binding remain in effect. Reference aliases observe the same binding and
value copies retain their independent contents.

### Runtime 2 dense mutation

Static and projected dense owners share checked erase and compaction. Retire
the erased value exactly once. Relocate its successors without copying or
retiring moved resources a second time. Compaction may return to inline
storage. Allocate before relinquishing the old block and preserve the original
owner on failure. Only the trusted runtime unit may construct a repeated
suffix. Evaluate the input once, validate the count and remaining capacity,
and acquire into disjoint spare slots. Roll back only completed acquisitions
on failure. Publish the new count once on success. A prior successful reserve
is a separate operation and may have changed capacity.

### Runtime 2 composed physical elements

A physical descriptor is immutable and shared. Its operations receive the
descriptor as context. Composition describes child storage and offsets outside
the value. A compact vector remains a 16-byte owner. Use the actual target
stride and alignment for each element. The 24-byte, alignment-eight bound
applies only to operations requiring fixed generic scratch. Reject unsupported
physical paths before execution, independently of semantic Element admission.

Copy dense owners into independent storage. Inline records compose field
operations in declaration order. Retain exact strong handles and preserve
object identity. On failure release completed acquisitions in reverse order
without publishing partial values. Acquire replacements before retiring the
old value, including aliases. Relocation transfers ownership without releasing
the transferred resources. Preserve real final strong release. No descriptor
or field operation may depend on the address of an enclosing value.

### Runtime 2 collection factory delivery

A prepared default construction of an empty compact collection and an
explicit empty literal have the same physical requirements. This rule
requires evidence of empty construction. It grants no default constructor
to an arbitrary element.

Pass immutable physical descriptors for the constructed owner and its
required children through the ordinary shared call convention. Bind each
projection to the declared type even when generic arguments are reordered.
A compact owner consists solely of qualified non-inline dense buffer fields.
Initialize each field empty. A consuming transfer into fresh storage preserves
capacity and the live prefix and leaves the source empty and safe to retire.
A borrowed source instead requires an independent acquisition.

An output address denotes inactive storage until successful delivery. Keep
an existing destination alive through argument evaluation and construction.
Select the result before finally, preserve subsequent observations of the
source, and release a pending result if a later failure supersedes it.
Forward output storage only when no alias, cleanup or failure can expose
partial publication. Caller-provided output space does not count as a
fixed-size generic temporary.
