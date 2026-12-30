# Runtime 2 mixed curl options and packed history

Doc Status: planning

`private-boxed-packed-history-proof-v1` is an explicit SDK profile for the
published PHP `curl_setopt(handle, option, mixed)` overload. The same curl
publisher command installs one extra export on that profile. The ordinary
archive passes the box by value with the existing mixed input ABI and the
handle by readonly reference. Strings, integers and Booleans use the typed
setters. A physically packed container is read in its original order, and
all elements must be strings before the typed header setter runs. The typed
setter validates NUL and commits the replacement. Failed dispatch preserves
stored options and invalidates the response cache with the native diagnostic.

## Physical and serialized representation

The JSON reader's `decode_table` tags an empty container as an explicit
array or object before inserting each parsed value. Numeric object keys are
normalized by the same rule as the preview. Dense integer inserts preserve
physical packing, including for an explicit object. Inserting a sparse
integer or text key materializes the owner on commit. Successful removal
from a non-array also materializes the owner. Replacing an existing entry
or missing a removal leaves that owner's history intact. Explicit array
removal shifts dense keys, and clear resets the packed state.

The revision extends the existing materialized owner descriptor marker to
explicit objects. It uses the same 24-byte box, 24-byte table payload,
8-byte alignment and shared control descriptor slot. A mixed detach carries
the marker into the replacement owner at commit. The serializer still uses
the explicit JSON tag for explicit arrays and objects. The packed predicate
is private to the curl publisher.

On the native preview, fresh `{}` accepts the header option and clears the
list. After removing the sole key of `{"x":"..."}`, the remaining empty
object serializes as `{}` and rejects the option with code 43 and `unsupported
curl option value`. Giving both objects key zero produces the same serialized
`{"0":"..."}` with different curl outcomes. Clearing the materialized object
restores packing. Removing the sole element of an explicit JSON array keeps
it packed. An ordinary table that became sparse stays materialized after
its sparse key is removed.

An isolated trial kept the old v5 canonical ABI to demonstrate the collision.
A detached remover built on the old compiler, generation
`ce0974f301e4716b775d82f6c62e28a381eef618adbd958264d4f43007d93685`, left an
explicit object indistinguishable from a fresh owner after removing key
zero. The new reader accepted that old result and rejected the same removal
compiled with the new marker rule. The revised SDK uses a separate
canonical value ABI and republishes text, collections and authored packages
for that identity. Old producers and mutators still run under their matching
v5 SDK. Both materialized v5 and stock retain their publication paths.

## Focused WSL evidence

Base `d464dea560df00666f42b9f95f853bda199e12dd`. Revised scalar ABI
`runtime_2-cb18a283fc7db57b81c9159d432c913592c375956f87eef1efa33a941c3a3982`,
collections `fb85703a67f2dc3ed44ab172fcf52a72a3c4fe130ef313d71bd2e2df2bd29fb9`.
The curl package generation is
`b584cb226187f9f7ca8c503f4e535ea873224ed4c255c46b3979ae84c5a708c4` with archive
`0ce6d1b34fedb7df3e28fc75a80d66efb8988c2a29d0c57b0aecb9094047b7a8`.
The JSON package generation is
`5f5498148976f093d6f5ea49630a7100ca8b6f6ef9c2b1f6dacb955512cc53c8` with archive
`26503fcf5a31898b18c4cedd9015ade290dfd3e81d930e751c5e6ec8282f7c9f`.

The [qualifier](../../../runtime_2/qualification/curl/boxed_options/check.py)
compares native preview to installed and detached Debug and Release. The
ordinary dispatcher covers binary POST data, header duplicates, numeric
string keys, sparse history, associative/float/null rejection, validation
precedence, alias cache invalidation, prior option preservation and clearing.
The decoded history witness covers the explicit object and array transitions,
including a shared mixed owner before removal. Application manifests use the
exact chosen archives and the installed LLVM application pipeline.

Old curl and JSON package selections and the old detached remover reject
under the revised ABI. The old SDK still executes its own packages and
rejects the revised curl package. Fresh publications reproduce the previous
v5 curl `25a5bef9addb1be083031aeeeb85611d109767853827c166ff97e5353eb98e9b`,
v5 JSON `e25ae53db7d2ac7f36809e8afe9ef3997fe0c5b39dd38dec9b14f91ace3e7aba`
and stock curl `7526a783693337ba3315869cff755471c345786749ef141ddacb206627ae811d`
generations exactly. The revised profile remains an isolated review
candidate.
