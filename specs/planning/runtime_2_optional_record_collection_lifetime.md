# Runtime 2 optional inline record collections

Doc Status: planning

The qualified nullable inline payload is a struct with a published Element
lifetime and direct numeric, Boolean or string fields. A presence word guards
payload operations. Published retirement invokes the authored destructor while
its fields are live and releases members in reverse declaration order.
Unpublished range copies release their completed members without invoking
authored retirement. An absent row owns no payload. A failed replacement
leaves the live destination unchanged.

A hash retires published values in insertion order. Reserve and erase move
surviving values without an additional authored retirement. The forwarded
layout retains the ordinary width, alignment, acquire and replace operations.
Its zero-member descriptor carries the one-entry private discard companion
in the auxiliary table position. Ordinary leaf descriptors have zero members
and a null table. Compound descriptors have a positive member count and
a member table. The forward descriptor is issued only for a verified guarded
nullable inline Element with authored cleanup. The existing private-range
cleanup fact selects the companion for an abstract forwarding snapshot.
Statically typed private result scratch uses the same guarded discard directly.

The ordinary installed Debug and Release runs reproduce the unchanged
optional record collection fixture from both native preview backends.
The fixture covers construction, normal and exceptional release, iteration
mutation, early break and empty traversal. A focused hash fixture additionally
checks reserve, relocation on erase, ordered clear and ordered final release.
Counted insertion and overwrite denials preserve the old values and key order.
The nullable vector range rollback retires no unpublished copies and matches
both native preview allocation-denial traces.

The companion preserves the descriptor size, calling convention, fields of a
value, and standard collection source files. An archive that issues the
companion requires the emitter-owned service nullable-hash-range-discard-v1.
Earlier verified archives retain their existing physical contract and an
earlier SDK denies a new package requiring the companion. An old integer-map
archive and a newly compiled guarded hash run in one process. Their RuntimeHash
bodies have distinct link identities. The ordinary detached generic export
profile rejects a generic body that creates and forwards an abstract hash
value. No old detached export provides that guarded forwarding path.

Whole-hash replacement under allocation denial remains a separate cleanup
case. The focused Runtime 2 probe preserves the target's prior entries and
insertion order. Two late failures still invoke authored cleanup on private
staged members. Both matched native backends expose partially replaced
storage on late allocation denial and may report a bounds failure from
iteration in the finalizer. Those observations do not define the rollback
contract. The ordinary archive service check uses a no-op authored destructor.
An archive destructor that performs output encounters a separate recursion
in the archive stdout cleanup emitter.
