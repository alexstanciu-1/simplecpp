# Runtime 2 installed JSON pull reader

Doc Status: planning

`php8.5 publish_json_document.php --pull-reader` adds the authored pull
reader companion to a stage with scalar JSON installed. The application's
ordinary `runtime::json` request selects it. The reader and document
companions can be installed independently.

One opaque owner pointer represents each reader handle. Copies share the
same authored cursor and frame stack. A successful start retains the counted
input and filename. Operations use the same UTF-8, numeric and quoted
string scanners as document parsing. Container entry, selected value
state, key membership, advancement, and failure are authored Simple C++.
A completed read publishes the owned scalar or checked error through
the ordinary tagged return. A grammar or protocol failure terminates
the shared cursor. A new read requires a fresh handle.

The [installed witness](../../runtime_2/qualification/json_reader/check.py)
runs the constructor and all fourteen methods from a relocated SDK. PHP,
C++, JS, and Python source calls verify the expected receiver spellings.
The same source passes native preview. Debug and Release match on aliased
advancement, exact number spelling, embedded NUL, uninitialized and failed
reads, rejection, UTF-8 validation before syntax, escaped duplicate keys,
and error byte position before and after the cursor becomes terminal.
The detached CLI fixture links the reader and scalar archives with libc.
A separate application uses the document and reader APIs together in both
build profiles.

The joined sanitizer replay instrumented the emitted reader and its
consumer. All 140 injected allocation failures left zero live blocks.

| Artifact | SHA-256 |
| --- | --- |
| Reader publication | `e3ba47f53b94ae3096cb80c9a874658095f46a69c73c13dfb23021baa4a8679d` |
| Reader archive | `311a478d9878d38df2cb5aa447c3ababed617cb8417e19b74ef5d635e83c9ec8` |
| Document publication | `b70c781ae42382ddfda5b82a3483a26fc1f2d28794b95350e725324ca284fade` |

## Shared structural traversal

The document consumer uses the same authored cursor operations and
failure state as the standalone reader. Container frames retain the start
and width of the selected object key or the current array index. The
reader assembles the diagnostic path only when an operation fails.

The shared-traversal reader publication is
`d87b4294740f1e238adcd7c2e80e5efae2c01e8323154f4fe0662aaee07cbe66`,
with archive
`341847e5f1bf3ff7e9e5fdaa147f8f41b2514e191f6777fdaf204e3bc2e1ed1f`.
The native and detached installed replays passed in both build profiles,
and the two earlier archives replayed the combined consumer before
restoring the new pair. All 140 reader allocation denials retired every
allocation. The joined default, boxed v4 and materialized v5 stages each
ran the standalone and combined consumers. The reader archive bytes
matched across all three SDK selections.

Generated record decoding was open at the shared-traversal checkpoint.

## Generated record decoding

An SDK with the structural cursor export supplies generated
`Record::decode(reader)` for flat data structs with text, Boolean and
signed int64 fields or vectors of text and int64. Field defaults,
required fields and schema dependencies are the same as for the checked
text decoder. An authored static method still takes precedence.
The compiler passes the prepared schema to the authored cursor and
transfers the completed owned fields into the caller's record. Nested
reads consume only the selected object. At the root, decoding also
requires document completion.

Native preview reports failures from this direct entry outside
`catch (Exception)`, while still running `finally`. LLVM 2 preserves
that behavior by transferring the owned diagnostic through its existing
tagged unwind and using a distinct private owner descriptor. The entry
reports the same text after cleanup. A `finally` that throws can replace
the pending error. The checked text decoder still returns a checked
result.

The two-unit installed witness matches native on defaults, vectors with
embedded NUL and owned text, nested cursor continuation, checked
field type and required-field failures, trailing input, authored method
precedence, and preservation of the prior record through failure. The
warm check changes the declared default, rejects an unsupported replacement field type,
and recovers when the original schema is restored. The previous reader
archive still serves its standalone and document consumers. It lacks
the generated decode entry. All 82 injected allocation denials in the
successful record-decoder fixture left zero live blocks. Sanitized failure
probes also verified diagnostic ownership after propagation, replacement
from `finally`, and denial of the diagnostic wrapper allocation. The
existing checked text and generated cursor paths ran together through the
opt-in v4 launcher in both modes.

| Artifact | SHA-256 |
| --- | --- |
| Reader publication with generated decode | `f90d85ad11526bc18d52da4823220862e83a3990c1d8d80d1c23d299d221569c` |
| Reader archive with generated decode | `5e871a87c1082f116a7eba10533a9a6a2a30aebc0401692b032a60cafc0fcf14` |
| Document publication | `56b7e9603ce29a5e94a9059c69cc38f63217dd0cb7bc80f7531046f826b7900b` |

## Nested inline data structs

The paired tree exports stage inline data structs and vectors of those
structs for both `Record::decode(reader)` and `json_decode_as<Record>(text)`.
A nested record uses the same authored cursor as the surrounding document.
A vector of records stages a contiguous run of row indices after reading
its children, even when those children append their own vectors. Common
lowering resolves the prepared field types and fills ordinary record and
vector storage after the reader succeeds. Both exports retain the same
checked result and stage layout as the flat decoder.

The two-unit witness exercises omitted and present nested defaults, multiple
managed record elements with their own integer vectors, embedded NUL,
cursor continuation, and exact diagnostics for bad fields, missing inputs,
unknown names, duplicate names and trailing content. A failed cursor
decode runs `finally` with the previous record still in place. A failed
checked text decode preserves the previous destination and returns the
reader's diagnostic. The warm replay edits a child default in the producer
unit and checks that the generated cursor caller observes the new default.

The joined Debug and Release replay used detached archives and matched the
native witness. The same launcher replayed the initial reader and document
pair and the prior flat decoder before restoring the new reader. The opt-in
v4 check exercised its flat checked text provider alongside the new cursor
and tree exports. The reader archive bytes match in stock and v4. All 310
allocation denials in the tree witness left zero live blocks. A separate
failure probe verified retirement of the staged data and diagnostic after
unwinding.

| Artifact | SHA-256 |
| --- | --- |
| Reader publication with the tree exports | `0bebd4edb7365ab524a193bfbc09052b4bfedcd78890880912432ae4df6c77a1` |
| Reader archive with the tree exports | `06e8be4eaf31c84cd58a2062b4c33e46f221f62108e9b0cd1372ba4ede12ca64` |

## Data class owners

The installed reader also accepts acyclic data classes, inherited inputs,
required and nullable shared fields, and vectors of required shared class
owners. A required nullable field accepts explicit null and must still
appear. The private archive advertises this schema extension. Common
lowering reconstructs the validated inputs using the existing shared
allocation and tagged result, including initialization of base fields
before derived fields.

The native and installed witness agrees on initialized defaults, nullable
fields, a missed required input, and prior destination and destructor
order after a failed direct cursor decode. The separate installed vector
witness covers multiple owned list elements and an invalid later element.
The vector witness has no runnable native comparator in the available
preview configurations. Sanitizer probes denied all 159 acquisitions in
the direct owner fixture and all 214 in the vector fixture. Both failure
probes verify that the diagnostic and staged values are released.

| Artifact | SHA-256 |
| --- | --- |
| Reader publication with owner schemas | `7338eb2ac6335812a8af7ec349f80905d20d99c5be1538a98d59209b29841c41` |
| Reader archive with owner schemas | `2d0efe35ece1be27bcd354959110df95862830febb0230236347a97c04e635db` |

## Recursive schemas and child cleanup

Common lowering emits private typed builders for recursive schemas. Builders
borrow the same validated staging pools at each call and accept a row index.
Each schema uses its required inline and shared delivery modes. The reader
archive and its schema format remain compatible. Native and installed replay
agree on recursive classes, a 32-level walk, the reader depth limit, cursor
continuation and preservation of the prior destination. Installed cases also
cover a recursive vector of owners and one struct used inline and as an
explicit shared owner. All 322 acquisition denials across the three
recursive fixtures leave zero live allocations.

The typed cursor also handles authored cleanup on shared child classes.
It completes and stores each child before advancing the reader. Each
parent owns its partial inputs in declaration order. The common cleanup
planner releases those inputs in reverse order when a later value fails
and transfers them to the parent only on success. A normally checked
text failure keeps the reader's error, and direct cursor failure runs
the caller's `finally` with the previous destination.

The native two-field failure fixture writes the second field before the
first and verifies reverse declaration order before checked error delivery.
The cursor fixture completes only one child and verifies its destruction
before the caller's `finally`. The installed vector fixture qualifies
retirement of multiple completed elements after a later malformed one. All
127 injected acquisition denials across the two fixtures leave zero live
allocations.
The available native plans could not build that vector fixture. The previous
owner-aware reader still decodes recursive records and denies the new child
cleanup case. Restoring the current pin enables the case again. Inline types
with authored cleanup and the frozen consumer matrix remain open.

| Artifact | SHA-256 |
| --- | --- |
| Reader publication with typed record steps | `71fdcec5593a9362e06a4a032cd2a88d02cdaa24de1a7855fe0113e9e4fc787e` |
| Reader archive with typed record steps | `0de041cfc952721b4e263c35887773ac1a849e2f5d62824ff6e3e4f02ecdc201` |

## Inline child cleanup

The existing typed reader steps preserve completed inline children in
caller-owned Result slots until the parent consumes them. Those slots run
authored drops in reverse declaration order if a later read or acquisition
fails. Successful construction consumes the existing presence guard and
commits the final subobject to the parent. The reader publication and its
archive are unchanged.

Native and installed replay agree on reverse-key input rollback, a direct
cursor read that fails after completing one child, shared parent replacement,
omitted defaults inside nested inline storage, and a cursor return into an
inline parent. Counted sanitizers deny all 68 acquisitions in Debug and
Release. A late denial destroys both completed children in declaration
rollback order, preserves the prior parent, and leaves zero live allocations.

The reader still gates combinations of recursion and authored inline children,
and vectors of inline elements with authored drops. The ordinary Element
provider admits the latter elements outside this decoder. The native JSON
comparator rejects the tested vector field before execution, and the staged
reader's vector append currently acquires a copy of each element.
