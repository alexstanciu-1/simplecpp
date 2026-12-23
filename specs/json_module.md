# Bounded JSON module

Doc Status: normative
Scope: v0.2 native runtime rewrite; subordinate to the top-level
[decode](json_module.md) and
[encode](json_module.md) contracts.

## Surface and composition

The PHP API generator publishes the following concrete operations on request:

| Request ID | Public declaration in `scpp::json` |
| --- | --- |
| `decode` | `result_dynamic decode(const string&)` |
| `decode_mixed` | `result_mixed decode_mixed(const string&)` |
| `encode_mixed` | `result_string encode(const mixed&)` |
| `encode_publication` | `result_string encode_publication(const mixed&)` |
| `encode_dynamic` | `result_string encode(const dynamic&)` |
| `encode_int64` | `result_string encode(const int64&)` |
| `encode_float64` | `result_string encode(const float64&)` |
| `encode_bool_t` | `result_string encode(const bool_t&)` |
| `encode_string` | `result_string encode(const string&)` |
| `encode_nullable_int64` | `result_string encode(const nullable_int64&)` |
| `encode_nullable_float64` | `result_string encode(const nullable_float64&)` |
| `encode_nullable_bool_t` | `result_string encode(const nullable_bool_t&)` |
| `encode_nullable_string` | `result_string encode(const nullable_string&)` |

Add `"json": {"header": "scpp/json.hpp", "operations": [...]}` to a publication.
Each operation requires its argument/payload type and result carrier explicitly published,
including their ordinary dependencies. Families/operations can be selected independently;
scalar family conversion need not be enabled. Typed scalar encoding does not require
a published boxed family and writes directly, using the same scalar formatter as
boxed encoding. Missing dependencies, invalid operations,
duplicates and header conflicts reject before emission. The default publication is unchanged.
`tests/json/publication.json` is the complete bounded request example.

`php/json.php` owns dependency preparation; `php/render_json.php` emits concrete
bindings over `runtime/src/json/`. The public include closure is template-free.
The module uses the existing result state owner; its private outcome is only a
native transport record. Call `scpp_add_json(target core generated)` from
`cmake/Json.cmake` with the core target for that publication. The production core
archive contains boxed and packed storage. A separate proof publication links
`scpp_boxed_storage` through its own core target.

## Production build profile

`SCPP_ENABLE_JSON=ON` publishes both families, their result carriers, the four nullable scalar types and all thirteen
JSON operations, then builds `scpp_json` and `scpp_json_demo`. Scalar family crossing
is not requested. `cmake/RuntimePublication.cmake` composes explicit build demand
from the default core and module requests; PHP remains the admission authority.
The option composes with `SCPP_ENABLE_DATETIME`, including with tests disabled.

Option combinations share the shared `runtime/generated/` directory. Regeneration
fully cleans obsolete generated extensions before emitting the selected publication.
Disabling modules therefore removes their old source/header output from that root.
Independent test publications stay under the build directory, outside this cleanup root.
Generated boxed definitions belong to core when requested; parser/writer definitions
belong only to the separate JSON library. Both options default to OFF.

## Storage and failures

One donor-derived grammar constructs mixed or dynamic directly, without an intermediate
family or mode flag. Mixed retains COW semantics; dynamic retains shared container
identity. Successful null and false remain distinct from checked parse failure.
Malformed input and duplicate decoded names return errors with zero-based byte offsets;
no partial document escapes. Duplicate names are checked before key normalization.

Canonical unsigned decimal names from 0 through 2147483647 become integer keys.
Names from 2147483648 through 4294967295 return a **checked decode error**, positioned
at the key's opening quote. They do not throw the packed key-limit exception or
silently become strings. Wider numbers, signs and leading-zero names (except `"0"`)
remain string keys. This normalization is JSON-specific; ordinary boxed string-key
operations remain strictly classified. Numeric roots still support signed int64;
out-of-range integral tokens fall back to finite double. Fraction/exponent tokens
produce doubles; underflow to zero retains donor behavior. Parsing uses a private
C numeric locale; formatting uses the classic locale, without changing process locale.

The writer traverses same-family tables through a private synchronous const adapter.
Decoded arrays and objects retain their JSON identity through copies, shared aliases,
mutation and clear. A decoded object emits its member names even when its backing
table is empty or packed. Decoded arrays accept integer replacement and insertion
at the current length. String-key writes (including numeric strings), string-key
removals and sparse writes fail before changing the array. Removing an existing
integer position shifts later elements down one. Removal returns
false for a missing key within the boxed integer domain. Ordinary tables encode
according to their physical layout as before. Cycles and nonfinite floats return
checked encoding errors. Repeated aliases outside the active recursion path are valid. Every call owns its
output and active path, so failures expose no partial output and later calls recover.
Control bytes/quotes/backslashes are escaped, and escaped Unicode surrogate pairs are
validated. Raw bytes above ASCII retain the donor behavior (no new UTF-8 validation).
Allocation failures and unrelated runtime exceptions propagate; formatting does not
swallow allocation failure into partial numeric output.

## Direct typed scalar encoding

Only the four listed scalar types are admitted in this slice. Operations remain
independently demand-selected; unsupported/unrequested types and native C++ values
have no convenience overloads. No generic public encode template is introduced.
`encode(string)` encodes a JSON string, including quotes and embedded byte escapes;
it never parses the contents. Both booleans encode as JSON literals. Int64 uses
exact decimal text, including its minimum/maximum. Float64 uses the same finite
check, classic-locale max_digits10 formatting and checked failure as boxed floats.
Allocation failures retain their exception contract. The native writer owns one
set of scalar formatting overloads; boxed dispatch delegates to them, while typed
bindings pass the scalar directly without constructing a boxed value.

## Nullable scalar encoding

The four nullable encode requests require the corresponding published nullable
carrier and `result_string`. Each can be selected without a boxed API or a public
scalar encode overload. Empty encodes as successful `"null"`; present values follow
their scalar rule, so zero, false and empty string never collapse into null.
The generated binding queries presence and obtains one payload copy only when
present, then delegates to the shared native writer. This retains the existing
carrier value-copy contract (including string-copy allocation) and does not box
or mutate the payload. Nonfinite floats are checked errors; allocation failures
propagate. The source nullable remains unchanged after either failure.

Both explicit and implicit carrier extraction policies are supported. Select the
nullable encode request to obtain its presence-aware semantics: an ordinary
implicit carrier-to-scalar conversion at a scalar-only API remains ordinary checked
carrier extraction and throws when empty. This slice does not change that general
conversion policy or add encoders for result/boolean-sentinel carriers. Nested
carriers and nullable containers remain unadmitted.

## Reuse and boundaries

The lexical reader and grammar are adapted from `runtime/include/modules/json/detail/reader.hpp`
and `modules/json/json.cpp` at `2f39e536d`; scalar escaping/formatting and active-path cycle
semantics derive from `runtime/include/scpp/json/writer.hpp` at that revision. These
paths record provenance only: builds use v0.2 sources exclusively. The private
`boxed_inspection` adapter exposes no public cursor, mutable reference or subscription.
Public traversal/liveness remains RT-DEBT-01.

Standalone typed vector/hash encoding and PHP compatibility wrappers remain separate work.
The donor's recursive parser/writer has no explicit nesting-depth budget; this slice
does not establish a hostile-input resource-limit contract or a throughput claim.
See [validation](json_validation.md).

## Source bindings

With the JSON module selected, PHP exposes json_decode(string) → result<dynamic>
and json_encode(value) → result<string>. The general surface adds
json_decode_mixed(string) → result<mixed> and publishes the same decode and
encode contracts. Exact argument type selects each of the ten encode overloads,
including nullable scalars. General names follow project visibility.

The general `json_encode_publication(mixed)` operation writes
four-space indentation in stored member order and preserves explicit
JSON object and list shape. It escapes slashes and uses lowercase
Unicode escapes, including surrogate pairs for supplementary code
points. Invalid UTF-8 in a key or value produces a checked error.
Finite floats use the shortest round-trip digits with PHP
`serialize_precision=-1` spelling. Scientific notation uses an
explicit exponent sign and applies outside decimal exponents −4
through 16. Signed zero is preserved as `-0`, and nonfinite numbers
produce a checked error. The caller supplies any final newline.

For a field-derived data record, `json_encode($packet)` borrows the value and
invokes its synchronous encoding visitor. This may be a concrete
`encode(Encoder&) const` method or an equivalent LLVM visitor. Preparation checks the
reachable field schemas against the published scalar and vector-element
encoders. Each generated method sends object, field, array and typed value
operations to the same synchronous encoder. Native providers receive plain numeric
and boolean scalars by value and borrow strings, boxes and nullable carriers for
the duration of the write. Field names are declared
identifiers in schema order. Embedded records and shared owners can nest;
an absent owner writes JSON null. Repeated references on independent branches
encode independently. An active ownership cycle or nonfinite float yields a
failed `result<string>`, even after earlier fields have been written. Only a
successful operation publishes the output string. The runtime stores short results
inline and transfers the completed writer buffer into long results. Extracting a
string with the ordinary result value accessor retains its value-copy semantics.
See [data record
construction and codecs](data_initialization.md#native-codec-adapters-for-field-derived-signatures).

With the decode operation selected, PHP uses
`json_decode_as<Packet>($text)` returning `result<Packet>`. The compiler resolves
the explicit type argument in the current type scope. The JSON text is the
sole runtime argument and is evaluated once. The general API uses a type
marker. Python uses the bare schema name, as in `json_decode_as(text, Packet)`,
and rejects a value binding that shadows it. The target must resolve to a
concrete data class or struct with a generated data constructor.
The source IR bridge supports inline data structs and data classes with
layouts supported by the structural decoder. The bridge publishes a live
record or shared owner after the document is validated. It retains the
reader's exception on failure. An inherited data class reads its base and
derived inputs from the same JSON object and uses the defaults from each
field's declaring class. After validation, the generated data initializer
constructs the base before the derived fields. A direct shared field in a data
class or inline data struct consumes a nested JSON object and stages the
resulting owner until the parent is constructed.
A nullable shared field accepts explicit JSON null as an empty owner. An
omitted field uses its generated constructor default, which is the empty owner
for an ordinary nullable shared field. If the constructor requires the field,
omission fails even when the field accepts null. A required shared class type
requires an object. If validation fails after a child has been constructed,
the staged owner releases it and the Result preserves the reader diagnostic.
Supported leaves are published signed int64, boolean and string values, including
vector elements. The root must be one complete JSON object. Members may arrive
in any order. Unknown members, duplicates, missing required inputs, malformed
elements and trailing non-whitespace produce a failed result. The error message
includes the byte offset and the reader path.

A nested field may be an inline data struct or a shared data class or struct
with a supported schema. Each present record consumes one object on the same
decoder. The native `Decoder` interface exposes object and array entry,
field and element advancement, a borrowed field name, a null-consuming probe,
typed leaf reads and schema rejection. Generated typed decoders classify decoded
field names by schema index. The JSON provider tracks those indices in a record-local bit mask, one
64-bit word per 64 fields. Duplicate errors retain the original key spelling,
path and opening-quote offset, and precede validation of the following colon.
Providers using ordinary field advancement can use the default schema lookup.
For synchronous decoding from text, a generated root whose fields are all
scalar or vectors of scalars and whose cleanup cannot invoke authored code
borrows the input until it finishes reading the
document. Values and diagnostics own any bytes they retain. A root containing
a nested record (including a vector of records) takes an input snapshot because
nested construction can run before parsing finishes. The general native callback
entry point and the persistent pull reader also retain an owned input snapshot.

A typed string field owns its decoded bytes. A plain string is constructed
directly from the quoted input's contents. An escaped string uses the same
escape parser. When a closing quote immediately follows a decoded escape, the
reader consumes the quote and returns the completed string. Otherwise it scans
and appends the following ordinary bytes in one span, leaving the next quote,
backslash or control byte for the string grammar. On x86-64 GCC and Clang builds, the reader checks CPU support
before calling the AVX2 scanner on 32 or more remaining input bytes. Each
complete 32-byte block yields a mask locating its first marker. The portable
scanner handles other CPUs, shorter spans and tails using eight-byte blocks
and a final scalar scan. Short results fit inline and long results take ownership of the
decoded buffer. Native builds probe the active standard library's string
capacity before enabling selective reserve. For a measured full prefix of
1,024–65,536 bytes followed by an escape, the reader reserves room for one
decoded byte before copying the prefix. Cross builds, failed qualifications,
and builds configured with `SCPP_QUALIFY_JSON_STRING_RESERVE=OFF` use ordinary
string construction. Input ownership and error reporting follow the same rules
in both builds.

For published string and int64 vectors, generated decode requests
the complete array in one operation. The JSON provider appends in source order,
constructs each owned string with the same scalar string rules, and resumes scalar
traversal from the delimiter on malformed input. Other decoder providers inherit
the default loop over ordinary array advancement and scalar reads. Other supported
vector element types retain the generated scalar loop.
A false result from `next_field()` closes the object.
At the root it also guarantees document completion. A source call such as
`Packet::decode($reader)` takes a started JSON pull reader and returns the
record directly. An authored static method with that name takes precedence.
Use the text entry point for a checked result.

A successful result owns the struct or the class owner. Extracting a temporary
moves its payload; extracting a retained struct result into another value copies
the struct and preserves the saved result. Use `isset($result)` to test success.

## Document and node publication

The document selection publishes immutable document and node values. A copied
node retains the document arena, including after replacement of the originating
document. Parsing validates complete UTF-8, unique decoded object member names,
and a caller-supplied container depth from 1 to 256 (default 128). A nullable
diagnostic receives category, byte offset and message on failure and resets on
success. The returned result carries either a complete document or an error.
Node accessors preserve shape, source member order and exact number tokens.
Integer extraction accepts lexical signed int64 integers. All access failures
are checked results.

## Pull reader publication

The pull_reader selection publishes json_pull_reader_create and fourteen checked
methods. Copies share one cursor. start(text,file,limit) owns the input, uses
file for diagnostics and accepts depths 1–256. Use kind, begin_object,
begin_array, next_property, next_element and property_name to navigate. Read
the current scalar with read_number (original spelling), read_integer (int64),
read_string, read_boolean or read_null. A successful false from advancement
closes that container. Finish with finish_document after consuming the root,
or fail the cursor explicitly through reject(message). A failed read is
terminal; restart requires a fresh handle. Documents use the same private
structural reader, with independent public feature selection.

After checking the depth limit, the structural reader validates the complete
wire input before parsing JSON syntax. Invalid UTF-8 is reported at the start
of the malformed sequence. The reader skips complete leading 32-byte ASCII
blocks, then uses eight-byte ASCII checks and validates multibyte widths. Each
load stays within the input, including on unaligned and partial final blocks.
