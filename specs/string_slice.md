# Owned string and sequence boundary slice

Doc Status: supporting

Status: string metadata, preparation, generated lifecycle/operators and explicit
text casts are implemented. Generated vector support is described in vector_slice.md.

For the PHP compiler source slice, see [string locals](../compiler/docs/strings.md).
Runtime text conversions described below are not enabled in that compiler slice.

## Reviewed reuse

Reviewed `runtime/include/scpp/string_t.hpp` and
`runtime/include/scpp/support/string_representation.hpp`: retain owned
bytes, embedded NUL preservation, value copies and append behavior.
Keep standard storage private instead of exposing native containers publicly.
Do not import UTF-8, slicing, instrumentation or implicit null-pointer-to-empty
behavior. Checked pointer inputs reject null, including zero-length construction;
the default constructor will represent the empty value. Non-null pointer validity
and accessible buffer extent remain the native caller's responsibility.

Reviewed the bounds/append portions of `runtime/include/scpp/vector_t.hpp`:
retain checking signed indices before conversion to native size and use standard
owned vector storage. Do not import iterator snapshots, wrappers, reference returns
or the legacy error subsystem. The agreed public contract is at-by-value and set.
The private `sequence_index` helper checks both bounds without signedness loss.

These old-tree files are reviewed references, never build dependencies. The new
private algorithms are in `runtime/src/sequence/sequence_semantics.hpp`.

## Explicit text conversions

The user approved simpler text defaults in place of legacy PHP coercion. Reviewed
the strict parsers and scalar string conversions in `runtime/include/scpp/cast.hpp`.
The generated surface publishes explicit text conversions:

- Integer/text: base-10 integer formatting and full-string parsing, with target
  range checks. Unsigned targets reject negative spellings, including `-0`.
- Float/text: locale-independent formatting and full-string parsing.
  Formatting uses shortest round-trip `to_chars`; parsing accepts decimal fractions
  and exponents. Preserve negative zero and representable subnormal values.
  Formatting emits `nan`, `inf`, `-inf` and `-0` for the special values.
  Decimal parsing rejects overflow, underflow to zero, NaN and infinity.
- Bool/text: exactly `true` and `false` in both directions.
- Null/text: `to_string` emits `null`. The library provides no text-to-null
  parser or implicit string coercion.

Parsing does not trim whitespace, accept a leading plus, allow trailing bytes,
accept hexadecimal prefixes, or treat embedded NUL as end-of-input. This deliberately
replaces the legacy floating parser's leading-plus exception and bool parser's
empty/0/1 spellings. Exponent signs remain valid. Syntax failures throw
`std::invalid_argument`; numeric range failures throw `std::out_of_range`.

libc++ 18 on the configured toolchain lacks floating `from_chars`. A private
capability check uses it where available; otherwise a classic-locale standard
stream parser follows the same validated decimal grammar. libc++ marks representable
subnormals with failbit, so the fallback accepts that specific nonzero result and
still rejects zero underflow/overflow. No external parser library is introduced.

## Evidence and remaining work

`sequence_semantics` proves pointer/count failures, empty/binary byte strings,
signed/unsigned index extremes, integer boundaries, full-input parsing, locale
independence, floating range/round trips and strict boolean text. Standard storage
copy and self-append behavior are checked as inputs to the public ownership design.
The initial private primitive checkpoint passed fourteen release tests and its
focused UBSan proof; public consumer checks now cover generated behavior as well.

## Metadata and generated public API

The `string` record in runtime.json selects a canonical SDK provider and owns the signed count
identity (currently int64), explicit pointer construction, null rejection,
operator capabilities and text-cast policies. The optional publication `string`
record requests a header, operator names and scalar cast peers. Each requested
peer publishes both formatting and parsing; omitted peers publish neither.
Preparation resolves the native count representation from target facts and checks
published boolean dependencies, permitted cast families,
header conflicts and duplicate/unknown requests. Absence of the publication record
emits no string class or text conversions.

The provider publishes the native storage contract separately from the semantic
operations. The compiler consumes validated size, alignment, representation and
lifetime facts. The allocator and private long-string algorithm are implementation
details. Preserve the published inline capacity, binary data, trailing zero,
borrow stability and checked failures.

The prepared artifact records operator symbols, execution/result identities,
implementation bindings, result categories, text conversion algorithms/failure
facts, constructor arguments and member receiver/borrow facts. These are physical
API plans, not source type checking, evaluation sequencing or compiler integration.
The compiler still owns those decisions.

`scpp/string.hpp` exposes the concrete `scpp::string`, also optionally imported by
short_names.hpp. It provides explicit `const char*` and `(const char*, __INT64_TYPE__)`
constructors for the default int64 count identity, copy/move/assignment/destruction,
size, empty, data, append and clear. `size()` returns that native signed count.
The prepared `count_representation` is derived from the metadata count identity and
validated target registry; its physical signatures use that representation. Counts
do not require publishing the int64 wrapper or its native constructors. There is
no compatibility overload accepting wrapped counts; native callers must migrate.
Negative counts and null pointers (including null with zero count) still throw;
size conversion remains checked before returning.
Requested operators are +, +=, ==, !=, <, <=, > and >=. Comparisons return bool_t;
+= returns the left reference. There is no implicit string truthiness, numeric
coercion, native numeric construction or automatic native-pointer concatenation.
Use `a + string{"Ada"}`. C-string construction consumes up to the first NUL;
pointer/count construction preserves every supplied byte. Size measures bytes.

The public object occupies 24 bytes. Up to 22 payload bytes live inline, with a
separate byte length and trailing NUL. Longer strings own private buffer storage.
Default and moved-from values are inline and empty. Native consumers
can inspect the limit via `string::inline_capacity` and the current form via
`is_inline()`. Neither form adds standard-library includes to the public API.
Copies own independent bytes; moves leave an empty, reusable source. Copy assignment
constructs the replacement before changing the target. Self-copy, self-move and
self-append are supported. Clear releases the stored value. `data()` is a native
read-only byte view, valid only until mutation, move or destruction of its owner;
callers must not retain it across those operations. No mutable native storage or
standard-library references are exposed.

A decoded literal keeps its canonical string identity and ordinary overload and conversion rules. An identity-converted literal used only by binary byte comparison or canonical byte length may supply static bytes directly. Such use need not construct an owner, allocate, throw for a skipped allocation or register cleanup. Required size checks, effects, conversions and failures of actual acquisitions remain observable. Length counts all decoded bytes including embedded zeros, excluding any extra terminator. Comparison uses unsigned lexicographic order, breaking equal prefixes by length. Three-way comparison returns exactly -1, 0 or 1.

A compiler-internal read-only byte view consists of data and length. Static data remains live with its module. An owner-backed view is valid only during the proven stable use, ending before mutation, move, destruction, unknown invalidating effects or suspension. It cannot escape. Preserve required snapshots and temporary owners until the last read on every path. No access to data is needed for an empty prefix. An ordinary operation requiring ownership still obtains a string. This grants no public view type, raw pointer conversion or implicit borrowing in arbitrary calls.

An identity literal may also supply counted static bytes to append, including interpolation tails, and to concatenation. Static bytes cannot alias a growing destination. Preserve destination selection, presence and bounds checks, and required write-back even for empty suffixes. Check the combined logical length before growth. A failed append leaves the value unchanged. Keep ordinary alias-aware append for owner sources.

A fresh concatenation with a literal may construct its final owned value directly from two stable inputs. Preserve left-to-right effects, conversions, checked reads and required snapshots. Finish construction before replacing an existing target. Skipped intermediates require neither allocation nor cleanup. Failures of actual acquisitions propagate and only completed values become live. This permission does not reassociate arbitrary chains.

The generated implementation is grouped in src/runtime.cpp with scalar definitions;
integer/value headers forward-declare string for explicit text constructors.
No public header includes private runtime helpers or standard template declarations.
Private text algorithms remain handwritten; public signatures, wiring and lifecycle
are generated from the prepared family contract.

`string_consumer` exercises binary/long strings, copy/move/self operations,
concatenation/ordering, checked casts, null/count failures and composed native numeric
bridge lookup. `string_preparation` checks dependency rejection, selective casts and
deterministic ordering. `string_publication` compiles/runs a reduced API with only
string equality, no text casts, no float and no numeric operators. Public-header
closure checks include string.hpp.

Generated vectors and cross-family composition are covered by vector_slice.md and
runtime_api_summary.md; the evidence above describes the string-specific checkpoint.

Cleanup: the generated scalars.cpp name is retired in favor of runtime.cpp now that
it owns scalar and string definitions. Inventory/build/fixture references follow the
new artifact. No historical file needs archival.

Validation: all seventeen tests pass in the release preset and in a fresh standalone
Clang/libc++ UBSan build generated from no derived files. Ninja's dependency records
contain no original-repository includes. The full publication additionally formats
and parses extrema for all eight integer types. The generated string consumer passes
ASan+UBSan using Clang/libstdc++, which exercises the floating from_chars path as well
as the default libc++ fallback. Leak detection is disabled for that environment's
known LSan limitation; no clean LSan run is claimed.

## Byte positions

String length and indexed access count encoded bytes, including embedded NUL. For example, the UTF-8 encoding of `é中😀` has length 9. Indexing outside the stored bytes throws. Compiler offsets and source spans likewise count bytes. See the [source string bindings](../compiler/docs/strings.md#metadata-declared-byte-functions).

## Explicit byte helpers

The general API publishes the following operations independently. C++ flavor
can use selected general names by default. Other flavors require general_api.
All positions and lengths here count bytes, including embedded NUL.

| Operation | Result and bounds |
| --- | --- |
| string_byte_len(s) | int. Lowered as the size of the string. |
| string_byte_at(s, i) | int in 0…255, or −1 outside [0,size). |
| string_byte_slice(s, i, n) | Owned string. Negative bounds or a start past the end produce empty. An overrun truncates. |
| string_byte_slice_equals(s, i, n, literal) | bool. Match exactly n bytes in a fully contained window, including the empty window at the end. |
| string_byte_find(s, needle[, i]) | result_or_false<int>. Start defaults to zero and must be in [0,size], otherwise ValueError. Empty needle can match at the end. A hit at zero is present. |
| string_byte_find_if(s, predicate[, i]) | Same offset bounds and result as string_byte_find. Visits unsigned bytes (0…255) in order, stopping at the first true result. Starting at the end returns false. |

The predicate has the source signature `callback<bool,int>` and accepts a named
function or capture-free closure. It sees the subject as it was at call entry,
even if it reassigns the original string. Predicate exceptions propagate.

PHP implode(separator, parts) also accepts a published hash with string values
and either integer or string keys. It joins the values in iteration order and
preserves empty values and embedded NUL bytes.

## Explicit UTF-8 helpers

The general helper `string_utf8_is_valid(string): bool` tests whether the entire
byte string encodes Unicode scalar values in UTF-8. Empty input and embedded NUL
are valid. Truncated and overlong sequences, stray continuation bytes, surrogate
encodings and code points above U+10FFFF return false.

string_utf8_codepoint_count(s) returns the number of Unicode scalar values.
string_utf8_codepoint_at(s,i) returns a scalar as int, or −1 outside the input.
string_utf8_slice_codepoints(s,start,length) returns an owning substring.
Negative bounds give an empty slice and lengths past the end truncate.
All three validate the complete input. A malformed sequence anywhere switches
the whole operation to unsigned byte units. U+0000 counts as one scalar and
decomposed combining marks count individually. No normalization is performed.

## Repetition

PHP `str_repeat` and the C++ and JS flavor `repeat` bindings share one
authored operation in the SDK. Preserve the original argument labels and
evaluate supplied arguments once in written order. Reject a negative count
with invalid argument `negative_string_repeat` even for empty input. Zero
count or empty input then yields an empty string. Check the physical output
limit divided by the nonzero input length before multiplying. Excess raises
length error `string_repeat_too_large`. Repeat the exact bytes, including
NUL. Finish construction before echo publishes any bytes of the result.

## Text builders

The general API publishes two owning value types. Prefix each operation below
with its type name and an underscore, for example `text_builder_take_string`.

| Type | Operations |
| --- | --- |
| `string_parts_builder` | create, reserve, capacity, count, byte_len, append_string, append_int, append_bool, to_string, clear |
| `text_builder` | create, reserve_bytes, capacity_bytes, byte_len, append_string, append_int, append_bool, to_string, take_string, clear |

Both builders satisfy `DefaultConstructible`. An omitted local or instance
field initializer constructs an empty builder. Inline records copy their
builders independently. If copying fails, retire completed members and leave
an existing replacement destination unchanged. Holder records may participate
in nullable and result storage under the ordinary composition rules. This
does not publish direct builder carriers.

Synchronous builder helpers that borrow a builder without retaining it accept
the same [scoped field slots](native_reference_safety.md#explicit-whole-field-borrows)
as direct source calls. Queries preserve readonly access and mutations require
writable storage. Select the receiver before evaluating later arguments.

Assignment and by-value parameters copy
the contents independently. Mutating helpers take a writable reference to an
exact-type slot. Queries borrow their operand for the call. A PHP-flavor
synchronous free function may declare a readonly builder parameter with
`const text_builder &$value` or `const string_parts_builder &$value`.

String append preserves the exact bytes. Integer and boolean append use the
[canonical scalar formatter](compiler_scalars_v0_2.md#canonical-scalar-text-in-v02).
Boolean append contributes `true` or `false`, with byte lengths four and five.
The parts builder counts every append, including explicitly empty strings.
Reserve requests a minimum capacity in parts or bytes according to the type.
A negative request raises ValueError. Clear empties the builder. A snapshot
owns its bytes independently, and take additionally empties the text builder
for reuse. Capacity after take is unspecified.

## PHP scalar byte helpers

The authored SDK supplies byte reversal, ASCII ROT13 and both form and raw URL encoding and decoding through ordinary library exports. Preserve the existing PHP names, labels and byte rules below. Private helpers may share policy across these exports. Native internal consumers may retain their own dependencies until migrated.

`ord(s)` reads the first unsigned byte and yields zero for an empty string.
`chr(n)` writes the low eight bits of the integer as a single byte, including
NUL. These use the PHP 8.5 value results, without emitting PHP deprecation
notices. `strrev(s)` reverses the bytes. `str_rot13(s)` rotates ASCII letters
and preserves every other byte. `chop(s[,mask])` shares both published PHP
rtrim forms, including the explicit byte-mask behavior.

PHP `strstr` (alias `strchr`) and `stristr` return the suffix beginning at the
first substring match. `stristr` folds ASCII for comparison and preserves the
subject's original bytes in its result. `strrchr` searches backward for the
first byte of the needle, using a NUL byte for an empty needle. All three
operations accept the optional bool `before_needle`, which returns the prefix
up to the match. A successful empty prefix or suffix is a present string.
`strpbrk` returns the suffix at the first byte in a supplied set and raises
`ValueError` for an empty set. All five names return `result_or_false<string>`
and preserve embedded NULs.

PHP `strspn(subject, characters[, offset[, length]])` counts consecutive
bytes in the set, starting at the window's first byte. `strcspn` counts
consecutive bytes outside the set. Both return an integer. Offset defaults
to zero. A negative offset counts from the end and clamps at the start.
Omitted and null length select the entire remaining window. A negative
length excludes bytes from its end, and zero selects an empty window.
A window beyond either bound truncates to the available bytes. NUL is
an ordinary byte in both operands.

PHP `ucwords(string[, separators])` uppercases the first ASCII lowercase
letter at byte zero or immediately following a separator. The default set
is space, tab, CR, LF, form feed and vertical tab. A custom set replaces it.
Separator membership uses the byte after capitalization, so
`ucwords("aaaa", "a")` yields `"AaAa"`.
`nl2br(string[, use_xhtml])` inserts `<br />` by default, or `<br>` when
false, before each CRLF, LFCR, lone CR or lone LF and retains the newline bytes.
`addslashes` prefixes quotes and backslashes with a backslash and encodes NUL
as backslash followed by ASCII zero. `stripslashes` removes each escape
backslash, decodes escaped ASCII zero to NUL and discards a lone trailing
backslash. All four return byte strings.

PHP `chunk_split(s[, length[, separator]])` appends the separator to every
byte chunk, including the final chunk. Empty input yields one separator.
Length defaults to 76 and must be positive. The default separator is CRLF.

PHP `wordwrap(s[, width[, break[, cut_long_words]]])` wraps at ASCII spaces,
preserves existing occurrences of the configured break and splits long words
only when requested. Defaults are 75 bytes, LF and false. Empty input returns
an empty string before option validation. Otherwise an empty break raises
`ValueError`, as does width zero with cutting enabled. Negative widths follow
PHP's wrapping behavior. Both helpers publish positional optional arguments.

PHP `strtr(string, from, to)` translates original bytes in one pass. It pairs
the two alphabets up to the shorter length. For a repeated source byte the
last paired entry wins. Unmapped bytes pass through unchanged.

Scalar PHP `str_ireplace(search, replace, subject[, count])` uses the
`str_replace` argument order and exact writable integer count. Matches are
non-overlapping and ignore ASCII letter case. The count includes identity
replacements and is overwritten with zero on a miss or empty search. Both
helpers accept embedded NULs. Collection overloads remain deferred.

PHP `str_increment(string)` and `str_decrement(string)` step a nonempty
ASCII alphanumeric byte string from the right. Each position carries or
borrows in its own alphabet (digits, uppercase or lowercase). A carry past
the first byte grows the string (`9z` becomes `10a`). A borrow can shorten
it (`10a` becomes `9z`). Increment accepts leading zeroes. Decrement
rejects any leading zero and the single letters `a` and `A`. Empty input,
non-alphanumeric bytes and decrement underflow raise `ValueError`.

PHP `strnatcmp(string1, string2)` and `strnatcasecmp(string1, string2)`
compare byte strings in natural order. Both ignore redundant zeroes in the
initial digit run. Later digit runs beginning with zero on either side compare
digit by digit; other digit runs compare by length and then digits, without an
integer size limit. Equal runs resume comparison at the immediate suffix byte.
The insensitive form compares ASCII letters in uppercase. Embedded NULs are
ordinary bytes. The result is a negative integer, zero or a positive integer.

PHP `quoted_printable_encode(string)` preserves CRLF pairs and escapes lone
CR, LF, tabs, NUL and other nonprintable bytes with uppercase hex. A space
immediately before CR is escaped; a final space stays literal. The encoder
uses PHP 8.5's 75-column soft-break rule (`=\r\n`). Bytes 80–DF, E0–EF
and F0–F4 (hex) require room for 6, 9 and 12 columns respectively before
emitting the three-byte escape. Bytes F5–FF emit their escape without first
checking the column limit.

PHP `quoted_printable_decode(string)` accepts either hex case and removes a
soft break at CRLF, CR or LF, including intervening spaces and tabs after
the equals sign. A final equals sign followed only by spaces or tabs is
discarded. Other malformed escapes pass through. As observed on PHP 8.5.12,
a literal NUL ends the encoded input; `=00` emits a NUL and decoding continues.

PHP publishes four byte-string URL component helpers with one string parameter
named `string` and an owning string result. Both encoders pass ASCII letters,
digits and `-_.` and use uppercase percent escapes. `urlencode` spells space
as plus. `rawurlencode` passes tilde and spells space as `%20`.
Both decoders consume each valid percent escape once, accepting either hex
case and any decoded byte. A malformed percent sign passes through, and
scanning resumes at the following byte. `urldecode` maps literal plus to space;
`rawurldecode` preserves it. Applications requiring strict escapes validate
the original component.

PHP `htmlspecialchars(string, flags = 11, encoding = null, double_encode = true)`
returns an owning string. The v0.2 encoding is UTF-8, including when omitted or
null. Explicit `UTF-8` accepts ASCII case differences. HTML 4.01 escapes ampersand
and both angle brackets. `ENT_NOQUOTES` preserves quotes, `ENT_COMPAT` escapes
double quotes, and `ENT_QUOTES` also escapes apostrophes as `&#039;`. The default
flags are `ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401`. Every ampersand is escaped,
including one in an existing entity.

For malformed UTF-8, `ENT_IGNORE` drops the invalid sequence and takes precedence
over `ENT_SUBSTITUTE`, which emits U+FFFD. Without either flag, malformed input
produces an empty result. Valid NUL and other control bytes survive. Unsupported
flags (including other document types and `ENT_DISALLOWED`), an explicit encoding
outside UTF-8 (including empty), and false double encoding raise a value error
before processing any bytes.

## Authored string storage

The canonical implementation owns one `buffer<byte,23,64>` with room for 22 inline payload bytes. Nonempty values include one
live trailing zero beyond the logical length. An empty value may have no live
slots and exposes a stable zero for synchronous native reads. Embedded zero
bytes are data. Check length plus terminator before growth. Copies are
independent, moves empty the source and failed acquisition preserves a live
destination. Borrowed bytes cannot survive invalidation, including callback
mutation. Never expose a mutable raw pointer to application code.

The implementation accepts at most INT64_MAX minus one logical bytes, reserving
one trailing slot. Check sums and saturate growth before arithmetic can
overflow. Representability does not imply successful allocation. Fresh values
through 22 bytes need no heap allocation. Reserve never shrinks storage.
Truncation retains capacity, including on an empty value. Move preserves
the source capacity in the destination and leaves an empty inline source.
Clear releases any heap allocation and restores empty inline storage.
The generated native surface preserves the published constructors, operators,
checked views and errors. Native pointer construction rejects null even at
length zero. Private bootstrap failures must not cross this boundary as new
application exception types. Keep checked acquisition and cleanup independent
of a functioning high-level string implementation.

## Capturing synchronous string inputs

An earlier identity-converted string argument may use its stable source
storage for a synchronous non-retaining read when preparation establishes
that later argument evaluation and the call cannot invalidate or change the
observed value. Preserve source evaluation, conversion, failure and cleanup
rules. A const reference parameter alone does not establish this proof.
Keep the independent value when later effects, writable aliases, callbacks,
suspension or retention may affect it. This grants no additional reference
permissions to callers.

## Private contiguous observations

Only compiler-authorized runtime code may explicitly bind an immutable byte
view of a stable named string. Its representation is the contiguous address
and logical element count of a read view, with no ownership or storage
obligation of its own. Exclude the terminator and include embedded zero bytes.
The initial element domain is unsigned bytes. No public pointer, view type
constructor or general borrowing permission is introduced.

Bind a view at most for the lexical scope of its owner and local binding.
Reject escape, retention, rebinding, mutation of the owner, unproven aliases
or calls that could invalidate the view, callback capture, suspension and
worker transfer. Independent local output construction is permitted when
proven disjoint. Subranges inherit the same restrictions. Require checked
indices and ranges unless already proven in bounds. Read-only traversal
cannot publish writable slots. A materialized string owns its bytes.
Use the provider's checked push and range operations for separate output.
Preserve existing public byte helper bounds, failure and result contracts.

### Runtime byte search and delimiter scanning

A trusted runtime body can call `__scpp_find_byte(view, byte, start)` on a
scoped byte view. Evaluate operands once in order. Require an unsigned byte
and an integer offset in [0, length]. An invalid start follows the checked
view bounds failure path. Search the half-open suffix for the first equal
byte, including zero and high bytes. Return its index relative to this view
or the view length on a miss. An empty suffix performs no read. No address
escapes. The same lifetime and visibility restrictions as indexed reads apply.

A checked region comparison may test a nonempty delimiter at a candidate
position without constructing an owner. Check the start before subtraction.
An insufficient suffix cannot match. Multi-byte splitting consumes complete
nonoverlapping matches and preserves empty fields and trailing separators.
The public string_byte_find result and failure rules remain unchanged.

PHP explode takes separator then subject. An omitted limit keeps all fields,
zero behaves as one, positive limits retain the unsplit remainder in the
last field and negative limits omit that many final fields, including at the
minimum signed integer. C++ and JS split take the subject first and cap the
number of fields without retaining a remainder. C++ rejects negative caps.
JS converts the explicit cap to its low 32 bits. All three reject an empty
separator before applying the limit. Preserve the metadata-defined flavor
surface and the existing ValueError diagnostics.
