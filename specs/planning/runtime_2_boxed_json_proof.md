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
