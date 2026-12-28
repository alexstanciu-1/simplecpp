# Runtime 2 selected JSON catalog proof

Doc Status: planning

The preview exposes selected JSON through the generated native catalog. Its
selector file contains a record selection, and the consuming call is
catalog::decode<selection>(text). The ordinary nominal decoder has one text
argument. The native preview and installed Runtime 2 both reject an extra
selector argument or a selector used as a nominal type argument. The installed
launcher also has no selector-writer command. These are separate entry points.
The proof preserves the catalog spelling and does not add a Simple C++ consume
form. [Preview contract](../selector_writers.md)

## Selected behavior

The flat selection covers string, bool, signed int64, vector<int> and
vector<string>. Unselected members do not appear in the projection. The reader
still knows all public field names. It validates a known unselected value as
JSON and does not construct its declared type. It rejects duplicate names in
selected and skipped objects and rejects unknown root names. A required
unselected member can be omitted. An omitted selected writable member stays
absent even if the source model declared a default. Explicit zero, false,
empty strings and empty arrays are present. An explicit null for these
nonnullable fields fails. The proof covers byte offsets, source-order failure
precedence, binary text and the depth boundary in skipped values.

The initial same-build Runtime 2 witness matched 52 native catalog outputs
in installed debug and release. ASan, UBSan and LSan covered 248 injected
allocation failures with zero live blocks. All 196 failures that reached
finally preserved the prior projection. The same-build source, exact preview
denials and reproduction logs are retained with the private proof.
[Flat parity evidence](/tmp/scpp-r2-json-selector.MlvbqGzY/EVIDENCE.md)

## Sharing the prepared plan

Selector_Writer already interns the prepared selection into models, record
subtrees and catalog roots before Selector_Decoder emits its C++ readers. The
private generator passes those same objects to the Runtime 2 path. The path
generates the scanner's field names, required bits and selected kinds from the
interned plan. It uses the checked nominal vector stage for selected values
and the existing authored no-draft document scanner at the current cursor
position for skipped values. Scalar and vector presence both use the existing
staged span slots. This keeps the validation and ownership decisions in the
Runtime 2 producer. [Catalog generator](../../compiler/05_backend/cpp_support/selector_writer.php)

The unmodified installed selector preparer accepts the flat scalar subset but
rejects the canonical Runtime 2 vector leaves. It recognizes native sequence
types and sees Runtime 2 vectors as record applications. A private change to
the selector child and wildcard walks resolves only the canonical signed and
text vector applications to their element types. The installed model then
produces a normalized plan byte-identical to the preview plan, including
public names, required flags and selection membership. Native projection
types and Runtime 2 physical layout still belong to their respective
emitters. [Selector preparation](../../compiler/04_analyze/prepare/selector.php)

## Generated consumer proof

One generated flat catalog retains catalog::decode<selection::use_flat>(text)
and the existing projected C++ return type. The host adapter receives an opaque
Runtime 2 stage through a private C bridge. It copies validated values or the
owned diagnostic into the existing expected result and retires the stage.
The bridge uses the emitted 64-byte checked carrier, its existing text and
collection owner operations, and the root error control. The caller sees the
existing byte-accurate message, file and line on ordinary failure. The bridge
implementation belongs to the proof and sets no public ABI. It owns a copy of
the input and independently copies text and arrays into the native projection.

Both debug and release matched 52 native catalog traces. The executable linked
without libscpp_json.a and contained no native projection parser symbols.
ASan, UBSan and LSan covered the following allocations. Every denial preserved
an actual previous projection and left zero live Runtime 2 blocks. No native
adapter leaks were reported.

| Case | Runtime 2 allocation denials | Native adapter allocation denials |
| --- | ---: | ---: |
| Owned success | 72 | 5 |
| Late syntax failure in a skipped field | 86 | 2 |
| Omitted selected fields | 19 | 0 |

This is a private host adapter comparison. It does not satisfy the Alpha
installed application condition, which requires the LLVM 2 route without
application C++ or fallback. It also does not qualify every catalog command,
visitor or selector shape. The installed package pins and defaults are
unchanged.

Production integration needs a target-aware catalog preparation path and a
shared prepared plan that preserves provider-backed collection identities.
The catalog generator can share projected declarations with native rendering
and choose how to emit the reader without adding a source form. The installed
LLVM 2 emitter would still need to publish the generated selected entry, its
cleanup and its dependency closure through the ordinary installed tooling.
No companion should link until the selected artifact needs it. Older nominal
companion generations must continue to serve their existing schemas.

[Private generated catalog proof](/tmp/scpp-r2-json-catalog-bridge.Ylfv1HOI)
