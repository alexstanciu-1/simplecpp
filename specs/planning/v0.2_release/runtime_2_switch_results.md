# Runtime 2 switch rehearsal

Doc Status: planning

[Plan](runtime_2_switch_preparation.md) · [Qualification tools](../../../runtime_2/qualification/README.md) · [R2-15](runtime_2_r215_results.md)

## R2-16 · frozen baseline

The isolated implementation branch starts at e0cb73aca, with the same compiler and runtime as 0e5033cc9. Existing checkout edits are outside the comparison. The [inventory scanner](../../../runtime_2/qualification/inventory.py) finds all 519 previous rows and five additions, including three binary64 arithmetic instructions, string truth and a text drop selector. The 524 rows include 406 enum members, 69 lowered operation declarations and 49 historical dispatch markers. Explicit references in LLVM 2 include 30 of 150 scalar opcodes and 34 of 69 operation names. References can be negative guards. Indirect routing also exists. The target advertises 26 services.

The frozen input has 127 cases including the 29 existing capability programs in their original manifests, the release arity client and 97 focused cases. The matrix SHA-256 is `03c0e158bd120cf4b24614f39d175d2f9e5ee33a897a27696089af0546569ca2`. Two intentional diagnostics have separate outcomes. Full runs are reserved for dev002. Small local controls passed for all four source flavors calling across units, disabled width rejection and a protected cleanup. A byte field exposed a missing layout. A release fixture requiring the numeric module stopped at dependency discovery. Wider width fixtures request that module explicitly. Do not silently enable it for other callers.

## R2-17 · ordinary expressions

The standalone installation can activate the declaration-only numeric module on explicit request. Removing the dependency rejects the same source on the same build path. Process entry captures the Linux argument count for calls across units. The scalar global service publishes only literal word storage. The existing managed global requirement stays unavailable.

Focused local checks passed for checked integer powers (including the signed minimum, unused square overflow, exponent failure and RHS effects), floating division and unordered comparison, null output, packed fields and layout queries. The four-build module check includes one expected rejection. Eight focused execution cases also enter the sanitizer runner. Unchanged grouped integer control, floating/boolean, scalar write and integer enum fixtures passed. Both invalid enum runs failed with the reference diagnostic, after printing `3:High` and `Last` respectively. The previous optional native vector lookup in static field discovery could crash a reduced installation. A type test now avoids resolving an absent singleton.

The renderer uses prepared enum cases and a private projection per enum and requested operation in a unit. Computed case lookup checks the full word. Literal views remain read-only and the canonical provider constructs owned names. No C++ case helpers are linked. The style checker retained 18 pre-existing findings. Numeric text formatting, text parsing, string-backed enum lookup and managed global lifetime are separate gaps. In particular `control.float_output` needs the contract's shortest round-trip output. A fixed printf precision is insufficient. No new external service was added.

## R2-18 · managed cleanup and delivery

The direct return plan previously spelled every value as a word. A two-field plain record produced invalid LLVM at its first call. The same tagged return layout now takes the declared aggregate payload for direct records. Managed returns keep caller-owned output. Inline cleanup and final strong release invoke the same nonthrowing destructor. A prepared completion flag guards nested authored destruction. Resource cleanup still runs for a partially built owner, with every nested byte owner initialized first.

Local checks passed for eight lifetime programs and four additional injected provider failures. Failing either of two heap-string initializers on inline and shared parents exposed only completed children to authored destruction. Four cross-unit builds passed, including a changed destructor and byte-identical fresh and incremental executables. Five frozen controls for self-replacement, inline copies, managed return and strong ownership passed. The focused checks include early return and protected failure.

Remaining gates are visible in the matrix. `owner.unique` and `owner.weak` require unqualified ownership layouts. `owner.optional` and `owner.optional_text` require carrier publication. `owner.result` and `owner.nested_result` lack source bindings. The physical tagged return probe alone cannot establish those contracts. `release.record_field_reads` now reaches optional record storage, and `release.owner_construction` requires exception handlers. Retain the explicit rejections until their representation, publication and unwind rules are qualified. No new ownership, optional or result representation was chosen.

## R2-19 · first composition checkpoint

The six-parameter release client and focused nested collection projections now run. A selected initialized slot had lost its owner layout, causing a nested buffer to be read as a string. Lowering now preserves the selected slot and emission requires its physical descriptor. Compact nested buffers reuse the dense member descriptor at offset zero. Non-default nested inline and wide layouts remain negative controls.

Two nested alias/copy probes passed local address and leak checks. Three injected failures during append kept the destination empty and the source at two live entries. Projected physical writes now acquire before retiring the destination. The independent generic hash factory frame rejection remains under investigation.

## R2-19 · factory and forwarding checkpoint

A generic map factory incorrectly charged a downstream snapshot allowance to an integer key while reserving only 24 bytes for a 64-byte owner. Preparation now records the validated owner width, settles fixed providers locally and forwards only the remaining constraints. LLVM sizes the local from its supplied descriptor. No change to the frame budget or descriptor ABI.

Four grouped programs and two injected failures passed. A forwarded fixed-key factory and a reordered two-binder factory each emitted eight shared definitions including the six hash operations. A temporary map holding a vector used eleven including three vector operations. There were zero concrete generic bodies in those three checks. The ordinary next-index function is excluded. Both previous 123/124-field frame boundary checks passed, retaining the existing concrete fallback above the limit. Two independent map probes passed local address and leak checks.

## R2-20 · authored runtime checkpoint

The private text package now uses the authored checked byte setter and decimal parser/formatter. The parser accepts the leading plus and preserves malformed-suffix priority over overflow. Signed endpoints, embedded zeros, byte writes after RHS mutation, checked ranges, PHP whitespace, repetition, case operations, replacement and byte predicates have focused execution tests. Two injected failures during replacement preserved the original destination. Trusted failures use an explicit target list. The publisher validates each supported arity and argument mode against the actual lowered role. Ordinary lowering can consume a declared headerless service.

An unconditional split/join source pulled concrete functions and text dependencies into an unrelated integer vector. The existing internal source selection therefore has a supplemental collections plus fields profile. Split and join ran with unchanged client sources under this profile. Eight grouped builds included six executions, rejection without the package, rollback on allocation failure, an unchanged rebuild and removal of the package. Two focused address/leak checks passed. The linked application has two ordinary text functions, one ordinary hash ordinal helper and shared vector bodies. These are separate results from the frozen default inventory.

Remaining decisions include automatic demand for ordinary source helpers, full overloads including map joins and counted replacement, and the missing result protocol behind PHP strpos. A search predicate cannot stand in for the latter. No plain integer substitution, public storage operation or foreign library was introduced.

## R2-21 · independent installation checkpoint

A new standalone staging directory occupied 6.2 MiB locally. A two-source client consumed two transitive libraries. Editing the deepest provider at identical size and timestamp caused a relink with all three application objects reused. The output changed and the rebuilt IR and executable matched a clean build. The sealed package included both archives and ran after moving both source trees away. Independently damaging each archive was rejected without replacing the executable. Restoring the package recovered the client.

A second rehearsal changed an authored case-conversion body at identical length and republished the package. Its consumer changed behavior, matched a clean compile, rejected a mismatched seal without losing the executable and recovered the original bytes. Combined local checks ran 15 builds including three expected rejections. Full remote verification remains separate.

## Additional width qualification

Lowering retains signedness for concrete reads. The shared storage descriptor retains physical width. Five missing target entries were sufficient for signed 8/16/32-bit and unsigned 16/32-bit elements. A focused client combining all five types used exactly four shared implementations (first, append, at and size) with no concrete generic bodies. Adjacent reads, overflow before write-back, narrow record fields, hash updates and inline unsigned storage passed. Three local address/leak probes also passed. The optional numeric module remains necessary for the corresponding source names.

## Additional ownership qualification

Nested strong releases remained interleaved with sibling destructors for both inline and allocated parents. Failed construction released acquired descendants without running the incomplete parent's destructor. A failed owner replacement preserved the previous owner. A failing finally block canceled and retired the pending managed record result.

Two existing shared-owner observations lacked rendering. Identity compares the two stable snapshots. Presence compares the selected handle to null. The supplied by-value snapshot also needed pointer transport in the common signature used by calls, definitions and declarations. The earlier mismatch generated invalid IR in a two-argument call. Four focused owner programs and three cross-unit builds passed, including RHS replacement, explicit moves, argument cleanup after failure and byte-identical clean versus incremental executables after a provider edit. Weak and unique providers remain unavailable.

## Additional binary64 output qualification

The reference formatter in `runtime/src/sequence/sequence_semantics.hpp` specifies shortest round-trip output and fixed spelling on equal length. No new formatting policy was required. The authored provider expands the exact value and both rounding midpoints in bounded base-1,000,000,000 limbs. It chooses the shortest admissible decimal, breaking exact ties toward the even digit. A caller passes the existing binary64 word through the ordinary format and output instructions. No native decimal formatter was added. This closes the earlier float output gap. Casts, interpolation and decimal floating parsing have separate admission gates.

Twenty-four focused spellings matched the local reference formatter. A separate raw-word smoke probe matched 40 independent expectations. The temporary spilled for the negative maximum finite value. A leak check and injected allocation failure both passed, including the caller's finally block. The exhaustive exponent-boundary probe and package cost comparison are reserved for dev002.

## Additional text and collection composition

Seven focused collection programs passed, including retention of the selected object while the RHS replaced its last external handle, a missing owner that skips both later expressions, re-selection after removal, and a class containing a vector of its own handles. Inline self-recursion still stops at the ordinary source layout gate.

String-backed enum lookup consumes prepared case bytes and the same physical equality used by text keys. Both modes and two nominal enum types shared one lookup implementation. The existing try-lookup sentinel and checked miss diagnostic were preserved. A stored optional enum previously reached an unavailable native vector singleton while testing unrelated carrier eligibility. Those tests now inspect the existing payload. Both grouped fixtures passed, including embedded zeros, long labels, empty keys, optional presence, a failed replacement and once-only argument evaluation.

The direct destructor output shortcut now requires the prepared integer transport. Boolean fields use canonical formatting in inline and shared destruction. Failed derived construction retires completed bases only. Focused constructor and destructor probes passed.

Thirteen additional existing PHP bindings cover first and low bytes, reversal, ROT13, hex encoding, chop, word capitalization, slash escaping and both URL policies. The provider reuses the established byte algorithms and explicit text roles. No new target service is needed. Three grouped programs passed locally, including round trips over all 256 bytes, malformed escapes and both allocations failing separately while replacing the input. The original matrix denominator stays fixed.

## Additional record and alternative coverage

Writable row forwarding, alias snapshots, same-origin reference returns and replacing a held receiver passed with PHP, C++ and JS syntax in both provider orders. The full historical fixture still requests typed catches. The standalone tests use the shared preparation path for all three flavors and emit only LLVM.

An inactive alternative now runs its existing reset action through the ordinary cleanup renderer. Injecting failure during the second string copy exposed a separate partial assignment. The old tag survived with the first field of the new alternative. The [replacement contract](../../metaprogramming_contract.md#replacement-of-writable-values) and existing staging rule already protect fallible acquisitions. Lowering now includes the allocating string and sequence copies in its recursive fallibility query. Four focused programs and seven injected failures passed for string pairs, shared alternatives, nested string fields and an owned buffer. The descriptor route for a collection of alternatives remains separately gated.

For scalar-only payload enums, `lowered_layout::inert_words()` proves every physical lane is initialized. The existing aggregate descriptor is sufficient. One focused program carried a payload through a shared generic function, a buffer, a vector and a map with 15 owned generic bodies and zero concrete implementations. A managed string alternative remains a negative descriptor control. Its physical operations must use only active fields, which the current unconditional member table cannot express.

Sanitizer preparation now annotates one-line bodies and helpers with attributes such as `nounwind`. A focused enum storage ASan and leak run passed. The two word-key helper definitions included the attribute, and disassembly contained ASan load checks in emitted functions.

A program containing `echo __FILE__;` or `echo __DIR__;` reaches `lowered_source_path`. The reference resolves a normalized executable-relative path using the startup location. Runtime 2 has no executable-location service. Emitting a compile-time literal would change behavior after relocation. Defer until a platform role is approved or the surface is explicitly limited.

The target now publishes the existing float formatter for explicit casts and interpolation as well as output. All three use the same binary64 role and ordinary conversion facts. Two focused cases passed, including once-only effects, negative zero, nonfinite spellings and allocation failure preserving the earlier string. The canonical rules in [scalar formatting](../../compiler_scalars_v0_2.md) and [explicit conversions](../../string_slice.md#explicit-text-conversions) supersede the outdated nonfinite diagnostic in the core interface overview.

The standalone generator now applies the existing Stringable publication to the scalar catalog. Direct and discarded `to_string()` calls share native receiver recognition. The result is ordinary owned text. A heap snapshot, allocation failure, normalized null, bool, byte, binary64 and five optional integer widths passed focused checks. No system header is required. A class implementing the nominal interface still requires `storage:method`, beyond the qualified exact-owner layout. A same-named ordinary method without the interface works by direct call.

### Additional R2-17 arithmetic checks

The Python source unit now uses the checked signed quotient for floor and
modulo. True division rounds the exact integer ratio once for inputs beyond
the exact range of binary64. Truncating and floor floating remainder use exact
power-of-two reduction to avoid adding a libm dependency. Five grouped programs
passed locally, including rollback on a failing compound write. The independent
raw-word smoke test passed 159 integer and 170 floating checks. The complete
seeded comparison belongs to R2-22. Floating power still needs a qualified
implementation or a decision on an external math service.

### Additional dense owner policies

Two prior denials were specific to a 32-bit header assumption, even though
the owner projection and in-memory field size were already available. Direct
children in the existing member table now also accept a statically bound owner
using the same range callbacks as the canonical text owner. The erased compact
field path remains shared. No additional member fields, public operations or
counter widths were added. Physical policy wrappers remain in the IR.

A single generic identity returned all three owner layouts (inline byte,
inline int and wide inline string). A mixed-width record used three shared
vector operations. A nested wide byte owner survived clearing its source.
Three injected acquisition failures left the outer count zero and both source
elements live. Three focused local ASan/LSan probes passed. Oversized nested
owners are still denied. Initializing a projected record from arbitrary
noncompact owner fields remains separate from copying a completed record.

Fallible static string initialization remains gated. The reference renderer
uses global constructors. The standalone contract requires that only the
outer entry report tagged failures after cleanup. For example, a global
initialized to a 23-byte literal can fail before the first source effect.
A terminal call from a global constructor would bypass cleanup. Review an
entry-owned startup list versus a startup failure handoff before adding this
lifetime to the installed package contract.

### Additional text surface and member calls

The published text service now accepts prepared widening for integer arguments.
A narrow index that mutates an earlier string argument preserved the earlier
snapshot. The standalone publisher validates each adapter's accepted arities
and physical parameter modes. Multiple flavors may name the same operation
only when the implementation agrees at the selected arity.

The scalar portions of `runtime_module/members.cpp` and `js_members.js`
matched the existing reference oracle, including C++ length versus JS end,
negative search positions, past-end empty needles, replacement argument order,
form-feed versus NUL trim, count windows and padding. Seven executions and one
intentional invalid trim call passed locally. An independent damaged-package
and invalid-role replay passed. PHP position results still need result carriers.
This comparison does not include member split and join. It uses C++ syntax
as a Simple C++ source flavor and emits only LLVM.

### Comparison and transfer algorithms

The reference byte, folded, prefix, natural and substring comparisons now
share checked storage reads. Byte comparison preserves the first differing
byte subtraction, whereas three-way ordering normalizes the sign. Substring
replacement and translation, paired line breaks, quoted-printable conversion
and ASCII increment use existing string construction. URL and quoted-printable
decoding share hexadecimal escape validation. Six local cases passed,
including the 256-byte round trip, exact CRLF bytes at a soft line break,
embedded NULs, malformed escapes and three error paths. Dynamic diagnostics
for decrement and operations returning sentinel results remain separate.

### Cross-unit lifetime stress

Six consumer builds passed with a separate provider. Reordered units agreed
about the displaced record, retained a selected receiver through a failing
replacement and released argument temporaries when a later argument failed.
A failed finally cancelled an indirect managed return. Injecting failure in
the provider at owner allocation and the subsequent long string construction
produced zero and one final release respectively. These cases are part of
the integrated sanitizer run.

### Line break, wrapping and padding controls

Six additional local runs exercise empty and partial chunks, default and
explicit line endings, long words, embedded zero in a separator, both halves
of incomplete padding and five failure exits. The publisher rejected an
ambiguous service alias for padding. PHP checks an empty pattern even when
the requested width is short. C++ and JS methods retain their original
behavior. Distinct call bindings share the underlying padding loop.

### Writable text outputs

Existing runtime argument lowering already passes a writable integer place.
The standalone publisher now validates its word type and reference mode
independently from the string output place. Both counted replacements use
the same prepared arguments and authored search loop. Tests covered reordered
named arguments, forwarding, case folding, aliasing and a zero match count.
The prior destination and count survived two injected failures. A provider
with the output changed to by-value was rejected before publication. Ordinary
record fields remain invalid as writable arguments to these functions.

### Optional CSV record reader

The opt-in fields module uses the reference CSV algorithm with ordinary
checked string indexing, substring and collection operations. All 24 PHP
records from the standard collection controls agreed locally with PHP when
blank records normalize to one empty field. Six grouped checks cover those
records, invalid controls and rollback. An injected allocation failure left
the previous vector intact. The split and join controls still passed after
the additional definition. Stream operations and automatic registration
remain outside this profile.

### Mutation and rollback stress

A deterministic 384-step map of string vectors agreed with an independent
ordered model after every operation, with full snapshots at intervals.
There were 15 owned shared definitions and no concrete generic functions.
The new whole-program rollback probe counts all emitted allocation calls,
including those in separate providers. First and last failures passed for
CSV, managed return and displaced record fixtures. All four managed return
failure positions passed local ASan and leak checks. The final sweep is
reserved for dev002.

### Integer binder boundary

A private parameter snapshot uses the prepared trivial byte transfer and the
descriptor stride. Seven integer representations share one body and four
physical widths. A cross-unit five-field record also preserved signed and
unsigned boundaries through a vector and a shared call.

The [Integer contract](../../metaprogramming_contract.md) also requires
`function widen<T>(T $x):int where T:Integer{return (int)$x;}`.
Calling this with int8(-1) or byte(255) stops at emission of the widen action.
Both slots have identical bytes. Ordinary lowering computes the proper
bounds in lowered_element_layout, but the private LLVM 2 storage constant
currently deduplicates by width and alignment. The operation cannot infer
signedness. For review, compare retaining the reference renderer's bounds
suffix behind the existing descriptor prefix with forwarding a separate
integer domain projection. Neither was introduced during this run. Preserve
ordinary arithmetic and avoid counting a concrete call as a shared body.

### Third-binder identity regression

Two concrete equality calls with identical first and second arguments and
different third types each passed alone but collided when combined. The
instance cache included every argument while its private symbol hashed only
the first two. Length-framing all components except the last retains the
existing one- and two-argument names. The isolated cross-unit regression
proved two different concrete definitions in both orders, retirement of
one demand, failed edit, clean-equivalent recovery and a no-op rebuild.
An accompanying delivery function uses one shared body across the same
two type tuples. This repairs existing fallback identity without selecting
any new concrete route. A separate four-argument check passed too.

### Service denial diagnostics

Standalone failures now identify Runtime 2 and the affected source path or
library. The bootstrap SDK keeps its own diagnostics. Focused controls passed
for missing ownership and global services, a re-sealed library requesting an
unavailable service, stale interface and ABI metadata, and a valid rebuild.

### Concrete virtual calls

Existing declared method fields now bind and load function pointers in LLVM 2.
Indirect calls use the same return layout, error and cleanup edges as direct
calls. A nominal formatter on a statically known class can use its existing
virtual slot. Three two-unit builds passed, including both declaration orders,
inherited formatting, scalar, void and managed returns, final release and
failure through finally. Failed allocation in the text provider and in the
overriding method both released the pinned receiver exactly once.

The owner header still has no erased interface table. Passing an object to
`function show(Stringable $x):string{return (string)$x;}` reaches
`lowered_interface_lookup` and remains unsupported. Keep the existing
abstract-method rejection. Review erased lookup separately before expanding
the exact strong-owner layout.

### Existing inline nullable record layout

The target now checks the existing present/payload layout structurally
instead of requesting one service per record name. Field requirements still
apply recursively. Absence takes the ordinary `carrier_no_value` failure edge.
A focused heap case caught an omitted authored destructor. Final release now
clears presence before invoking the payload destructor and still retires
the physical members. Seven grouped builds passed, including absence,
clearing, self-replacement, checked parameters and returns, last strong
release and three failed acquisitions. Three additional ASan/LSan checks
were clean. The combined record-read release fixture gets as far as
`storage:unique`. Scalar carrier publication and result services stay separate.

### Split scalar publication

The standalone fundamental catalog feeds the ordinary carrier generator
with the same nine split scalar payloads and operation policies as the
existing publication. Generated definitions require no C++ headers.
The split layouts, payload transfer and return ABI already existed.
Three grouped programs passed for all nine payloads through cross-unit
parameters, fields and returns, checked narrow write-back, omitted output
on absence, peer comparisons, reference filling and failed extraction.
The numeric module is still required for extended widths. A separate
focused replay passed `owner.optional` and `release.null_presence`.
The scalar-field and global-write release clients now reach the independent
managed nullable string boundary.

### Nullable descriptor propagation

Dense buffer admission now registers the same carrier layout used by
ordinary sequence operations before checking its required physical service.
Only nullable record payloads with scalar-only backing can use unconditional
descriptor transfer. Recursive geometry continues to reject authored
destruction. Four programs passed for independent buffer slots, presence
across a map read, vector fields and checked failure. Two negative cases
confirmed that string-owning and destructible payloads do not silently
become unconditional. One generic definition served both nullable integer
and nullable byte. A managed conditional member needs a presence-aware
physical operation before it can share this route.

### Split integer sentinels

The two existing integer sentinel layouts use ordinary structured value
returns with the unchanged propagation word. A projected sentinel remains
an ordinary alternative, never a tagged throw. The split-only catalog
explicitly withholds aggregate result publication to prevent unresolved
results falling through into native wrapper construction. Full SDK
publication retains aggregate support.

Cross-unit tests passed for forwarding, zero versus false, both boolean
sentinels, strict observations, propagation through finally and extraction
to a previously unplaced integer. A first-use `take` had captured the SSA
value before branching gave it storage. Capturing the output after
materialization preserves the old value on a miss. Three permanent
negative probes distinguish overlapping bool payloads, unpublished payloads
and forbidden result parameters.

### Search results

Authored forward, reverse and ASCII-folded signed-offset searches reuse
the same byte window as C++ and JavaScript surface methods. PHP publishes
the ordinary split integer result so an offset of zero remains a success.
The verified text role records the physical output, rejects an incompatible
sentinel protocol and shares the application's direct structured return
transport. No additional import is needed.

Five grouped programs passed for both arities of the four searches, embedded
zeros, empty patterns, suffix and negative windows, once-only operand order,
take, strict comparisons, both invalid offset bounds and an injected failure.
The mixed-flavor member group and damaged-role checks passed. The focused
`text.find` replay passed against the original expectation.

### Byte masks and checked construction

The existing readonly split argument adapter supplies the optional length
for both span functions, without a new borrow or storage policy. A fixed
inline byte mask covers the complete domain. The ordinary all-flavor binding
also publishes checked single-byte construction separately from PHP low-byte
conversion. All three builds passed for 256 values, both endpoint failures,
embedded zero, absent and negative lengths and signed word extrema.

### Fixed byte storage

Four grouped programs passed for nested extents, record layout and copying,
destructuring, iteration, writes and both bounds through finally. The
prepared physical width determines inline storage. The existing per-axis
extent and stride drive address formation only after the unsigned check,
including logically empty rows with a backing byte. Traversal no longer
calls absent native vector factories while classifying fixed arrays.
The separate native membership function is still unpublished.

### Numeric formatting

All six ordinary integer and binary64 `number_format` overloads reuse
the source selector. The prepared service selects a validated word role.
The authored provider reuses decimal expansion, midpoint selection and
the reference decimal carry and grouping algorithm. A power-of-ten carry
must adjust digit position before fractional rounding. The reference
fixtures, 40 raw words at each of three precisions, five grouped builds,
a failed output reservation, incorrect arity and argument denials were
checked locally. The provider needs no native formatter. Boxed selection
remains unavailable.

### Early capture requirements

Two unchanged release clients crashed when publication queried a native
vector declaration while describing generator captures. Requiring the
already declared generator service at its source declaration avoids
lowering a provider the target cannot supply. Both now diagnose the
missing service. The focused denial/recovery group passed 15 builds
including ten expected rejections and four executions. Generator and
closure support remain open.

### Static owner access

Checked same-type and ancestor casts reuse the prepared presence-only
test on a selected strong owner. Two grouped programs passed for single
evaluation, shared mutation, absence, failed replacement through finally
and final release. A dynamic `$base instanceof Derived` still requires
allocation identity. The current final-release callback is not a nominal
type identifier across units. Keep the explicit service denial pending a
choice of identity and interface lookup mechanism. Bodyless abstract
slots during base construction likewise need a safe invocation rule
before lifting the abstract-method restriction.

### Restricted union storage

The existing physical active word and payload word count define the LLVM
aggregate. Four grouped probes passed for overlaid addresses, member
sizes, record copies and returns, inactive nested updates, empty storage
and preserving the prior member on a failed checked conversion. The
existing admission gate for a union as a buffer element remains in place.

### Invocation-local file execution

The lowered entry table, traversal-order index and cleanup actions already
describe application-local file attempts. Local-executable TLS holds only
the current table address. The entry guard restores it on exit. Trial
general TLS generated an additional loader import, while local-executable
TLS kept only libc. Existing library preparation rejects file bodies.
Nine focused builds covered one denial and eight runs including reordered
slots, clean and incremental equivalence, a warm build, repeated aliases,
argument and body retries through finally, recursive rejection and ordinary
value-returning require. A separate IR driver invoked the same compiled
entry twice, with a fresh table each time.

### Immutable declarations and table reads

Ordinary constants use the existing literal route. Each consumer emits
one private table per referenced declaration with checked word or view
selection. A view is copied into fresh owned storage. The standalone
publication skips C++ inline adapter construction and fingerprints the
ordered lowered values. The actual eleven-entry compiler port environment
table passed against its PHP reference. Five grouped runs covered embedded
zeros, enum traversal, same-size same-mtime edits, negative indices and
rollback on a failed long-string copy. The fault injector now ignores
non-allocating units and still requires an actual edit for every trial.

### Standard collection clients

Freeze a separate 22-program SDK replay with `replay.py freeze FILE --standard` (SHA-256 `b8fc4df1d1d985c5624b138d33f426b6f3abdd20202232b20840698d0d49ce1c`). The 127-case matrix remains byte-identical. Recognize selected authored collection families during PHP root-name and import resolution even when the concrete native registry omits those names. The original main nesting fixture, namespace aliases, grouped growth and traversal run unchanged locally. Explicit source installation still makes provider implementation names visible, unlike a private installed SDK. Keep that collision visible in the replay.

### General API and fill delivery

- The existing general API gate controls the authored absolute byte helpers (length, read, slice, exact comparison, search) and the existing inferred collection factory. Negative offsets, oversize slices, embedded zeros, sentinel zero versus false and missing API permission are separate checks. The unchanged SDK fresh-append fixture passes, including mutation while evaluating the start offset.
- Install the fill name with the selected source profile, validate resize availability and use the existing prepared initializer. Confirmed single evaluation for zero and negative count, both compact forms, three independent long copies and five injected failures. No native vector specialization needed. The SDK surface now reaches copied hash lookup, which still requires native publication evidence and, for strings, a managed optional representation. Preserve this failure in the matrix.

### Whole-module generic replay and discarded delivery

The eight supplementary modules from `replay.py freeze FILE --generics` preserve their source order, imports and dependencies (SHA-256 `8630f0fdc46ee47227b52c56e7c1df80f7249df5694c22cf1557559f34b367dc`). These found two independent failures.

- Discarding a projected managed result reached record copy with a null destination. Select the physical result contract before asking ordinary record lowering for a temporary. The unchanged four-file composed client now completes. Its first and last of 122 acquisitions were faulted locally.
- Preparing a generic record local or staged replacement counted slots but omitted the variable-width member snapshots when dividing the existing 2,048-byte frame. Preparation now includes those fields. No increase to the limit. The unchanged unified record module prints `ra18|4bee|x2|hello7hello|8world`. A separate client combines a 64-byte hash, owned text, reversed arguments and discarded calls. Its six application helpers all used shared definitions.

The acquisition sweep also covers repeated rows containing a final owner, failed replacement of a keyed owner, and nested map copies through a filled vector. Locally injected each of their 117 acquisitions independently, with zero outstanding allocations. The final sweep includes all 143 acquisition points of the projected client as well.
