# Runtime 2 boxed JSON decode proof

Doc Status: planning

The isolated `private-boxed-json-proof-v1` catalog qualifies synchronous
`result<mixed>` and `result<dynamic>` behind an ordinary detached proof archive.
Each call uses the checked indirect return convention. Success constructs the
24-byte box in a fresh caller slot, and normal parse failure returns the owned
originless error. Extraction preserves the existing destination on failure.
Return and finally cleanup use the same owned box operations used outside JSON.

The prototype keeps the existing 24-byte box and 32-byte row layouts. Word two
records table shape as zero for an ordinary table, one for a JSON array, or two
for a JSON object. The parser sets it on a fresh table before publishing any
alias. Box copies retain the word, and detach or clear reuse it when publishing
new backing. An array checks the original string-key classification and dense
bounds after ordinary packed-key validation. A normal v3 archive would disregard
these restrictions. The proof therefore uses its own canonical ABI identity and
an installation-owned, proof-only binder. It does not activate a runtime module
or add a source API in earlier profiles.

The authored decoder reuses quoted strings, number lexing, whitespace, and signed
integer extraction from the document reader. The proof publisher compiles one authored reader for each exact boxed family.
Both builds create their native family directly and validate duplicate decoded
names before key
normalization. A key-limit failure follows that key's child value, before later
siblings. The boxed proof preserves the native reader's raw high bytes and
does not impose the strict document reader's depth limit. Lexically integral
numbers use signed int64 when representable. Other numeric tokens use a
C-locale binary64 parse through verified `newlocale`, `strtod_l`, and
`freelocale`. Nonfinite values are ordinary decode errors. The locale belongs to
the call and the process locale is not changed.

Run [the installed proof](../../runtime_2/qualification/boxed_json/check.py) with
a preview checkout containing the built native JSON and core archives. It
compares both detached Runtime 2 decoders with the corresponding native preview
in debug and release. Cases cover boxed null and false, empty and nested shape, raw and
escaped bytes, numeric versus byte keys, integral boundaries and correctly
rounded binary64 extrema, mixed copy isolation and dynamic shared mutation, diagnostic ordering and
originless errors. The rollback probe enumerates allocations with previously
owned output and a nested new value. The ordinary launcher links the proof
archive and libc. The C++ program serves only as the native comparison.

On the opt-in v4 catalog, the installed JSON publisher includes both decoders.
The ordinary launcher exposes PHP `json_decode` and general
`json_decode` / `json_decode_mixed` after the project selects `runtime::json`.
The corresponding scalar-only packages continue to publish their encoder rows.
The two checked decoder roles require exact readonly text signatures and
the boxed storage and result services pinned by the archive interface.

[The public qualification](../../runtime_2/qualification/boxed_json/public_check.py)
runs the same native comparison through those source names in a detached SDK.
It also checks retained destinations, disabled source visibility, package pins,
service and type validation, and recovery after restoring a valid generation.
Structural codecs, `json_decode_as`, and the SDK profile selection retain their
existing contracts.

## Compact boxed encoding

The opt-in v4 JSON archive adds the exact mixed and dynamic overloads of
ordinary json_encode. Both use the existing by-value boxed operand and
checked string result ABI. The top-level snapshot only retains the input.
The authored traversal uses the existing checked keys, ordered value
iteration, byte escaping and finite binary64 formatter. It writes one
private output string and transfers it on success. A checked formatting
or cycle failure releases the partial output and preserves the caller's
previous destination.

The trusted JSON provider can read the existing float payload bits after
checking its kind and can inspect the identity of a currently borrowed
table. These operations remain private. Public v4 floating conversion
and public table identity admission are unchanged. The writer tracks
identities along the active path. Repeated aliases on independent
branches encode independently. A dynamic self-reference produces the
originless checked cycle error, while mixed self-assignment follows its
existing copy-on-write rules.

The real preview keeps a materialized ordinary table in object form after
successful removal. For example, an ordinary mixed table which inserts
keys 0 and 2, then removes key 2, encodes as {"0":90}. A fresh packed
table with the same live row encodes as [90]. In the copy case the
original mixed table stays packed. In the shared dynamic case both
aliases observe the materialized object. The staged v4 source currently
rejects the remove member. Its ordinary admitter only exposes insertion,
replacement and clear to this writer. Across those operations, an
ordinary table whose keys are consecutive integers in insertion order
can use array form. Explicit JSON markers still determine the form of
decoded arrays and objects, including after clearing.

### Open ordinary-table history

The private provider stores one ordered row vector with a pointer, live
length and capacity. The existing per-value shape distinguishes ordinary,
decoded arrays and decoded objects. Its metadata is copied with a value,
while a dynamic alias shares later table mutations. An ordinary
materialization flag in a value copy would therefore be insufficient.
Reusing the decoded-object marker would also change clear and explicit
object behavior. Two ordinary histories can converge on the same live
rows after removal, so a scan of rows cannot recover that distinction.
The provider's row capacity has no reader-compatible spare flag. Earlier
emitted units compare the full capacity word before appending. Keep
removal and any persistent materialization state separate pending a
shared provider decision. No layout or version change is proposed by this
encoder slice.

The public qualification compares the detached installation with the
native compact writer on strings, numeric limits, signed zero,
nested and empty shapes, key ordering, raw bytes, aliases and cycles.
Its counted allocation checks cover owned success, self-assignment or
cycles, and nonfinite errors in each family. The reference executable
uses the preview C++ writer. The installed consumer links the authored
JSON archive and libc. Publication-format JSON, new boxed operations
and default activation remain separate.

### Shape word and generation comparison

An unpublished v4 probe exercised the existing shape word through actual
mixed detachment and dynamic sharing. Marking a mixed value as an object,
copying it, and then writing into one copy preserved the object marker on
both snapshots while the other snapshot retained its old value. Marking
one already-shared dynamic alias changed only that wrapper's shape word.
The two wrappers then reported object and ordinary markers while both
read the same newly inserted integer. This rules out a wrapper-only
history marker for the dynamic operation.

An owner-level marker could retain the existing payload size, but older
emitted units do not participate in every state transition. Mixed
detachment creates a new owner with the default descriptor, and in-place
clear currently leaves the descriptor in place. A versioned provider
could coordinate those transitions. Before activating it, verify both
cross-generation import directions, shared aliases after clear and
reinsertion, and mixed copies on both sides of materialization. A scoped
boxed generation check would let scalar archive compatibility remain a
separate question from the stronger, target-wide value ABI check.

The current candidate deliberately retains the same v4 value ABI and
provider generation. A detached ordinary box archive built by the exact
previous compiler still produces the expected sparse object through the
new encoder. The v3 target rejects that v4 archive at canonical ABI
verification. The new compiler accepts the genuine old JSON archive for
its existing scalar encode and boxed decode roles, denies boxed encode
on that pin, and recovers after the current pin is restored. The previous
compiler rejects the new archive's expanded role inventory and recovers
on its own pin. A changed backing-state representation needs separate compatibility
evidence before accepting older providers.

The joined installed qualification matched 36 compact cases per family
in both debug and release. Across 407 injected allocation failures,
ASan, UBSan and LSan found zero live blocks. All 215 failures observed in
finally preserved the prior owned output. The existing boxed decoder
qualification also passed.
