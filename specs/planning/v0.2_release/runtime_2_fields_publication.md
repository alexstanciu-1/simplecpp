# Runtime 2 installed string fields

Doc Status: planning

The first candidate uses composed base `6db971732`. The stage's opt-in fields
publisher selects the core PHP `explode` and vector `implode` roles, using
the launcher's exact canonical vector generation. The [queue-report](../../../examples/queue-report/main.phs)
uses `explode("\n", $text)` and `explode("|", $row)` without an explicit
module grant. Its `fs_get` dependency still requires the installed filesystem
module and the existing explicit activation in its source manifest.

The provider reuses the authored fields algorithms from the development
source. The initial split and vector join use three ordinary archive signatures
with readonly text or canonical vector parameters and a by-value integer
limit. The CSV reader adds four readonly fixed-arity signatures on base
`e59d96545`. The C++ and JS forms on base `9ee88004c` use the same
canonical text and vector package shapes. The current
source preparation selects the fixed arity and preserves written evaluation
order. It supplies contextual vector construction for PHP list literals.
Canonical names resolve only from the selected installation's catalog.
Archive metadata parameter labels exist for ordinary imports. The public
source roles preserve the installed preview's named-argument diagnostics.

## Error behavior

The installed preview implements an empty separator as native
`scpp::ValueError("Split requires a nonempty separator")`. The strict source
handler catches language Exception objects, and a typed source
`catch (ValueError ...)` is rejected by the preview.

A source fixture passes three effectful arguments to the invalid split and
assigns into a live vector. The matched installed preview SDK exits 1,
prints `finally:123:old` on stdout and the exact diagnostic on stderr, and
bypasses `catch (Exception)`. Runtime 2 development fields produce the same
outcome. The plain relocated archive from the earlier proof instead binds a
root `Exception` to the source catch and exits 0. Giving the trusted authored
algorithm unit the existing catalogued failure route matches the preview
without changing the tagged error representation. A source-catchable
`ValueError` identity is a separate exception feature.

## Surface and remaining work

| Source operation | Preview rule | Candidate |
| --- | --- | --- |
| PHP `explode(separator, string[, limit])` | Two arguments keep all fields. Zero behaves as one. Positive limits retain the unsplit remainder. Negative limits drop final fields, including at the minimum integer. A multi-byte delimiter is consumed as a nonoverlapping match. Empty separators fail before limit policy. Named arguments are rejected. | Both fixed arities. |
| PHP `implode(separator, parts)` | Two arguments. Vector and string-valued hash with signed integer or string keys. Preserve iteration order, empties and NUL. Named arguments are rejected. | Canonical vector with contextual list literals, plus the exact readonly `hash<string,int64>` and `hash<string,string>` applications. |
| C++ `text.split(separator[, cap])`, `join(parts, separator)` | Subject first. Optional cap truncates fields without retaining a remainder. Zero yields an empty vector and a negative cap raises `Split limit must be nonnegative`. Empty separator takes precedence. | Both split arities and the free vector join. |
| JS `text.split(separator[, cap])`, `parts.join(separator)` | Subject first. Explicit cap converts to its low 32 bits and truncates without keeping a remainder. Empty separator is rejected before cap application. | Both split arities and the vector member join. |
| PHP `str_getcsv(record[, separator, enclosure, escape])` | Four positional arities. Defaults are comma, double quote and backslash. Empty escape disables escaping. Validate separator, enclosure and escape widths in that order. Blank record gives one empty field. Preserve quoted and other empty fields, doubled enclosures, embedded line breaks and NUL. Named arguments are rejected. | All four fixed arities. Reuses the authored reader and trusted catalog-failure behavior. |
| PHP `fputcsv(stream, fields[, separator, enclosure, escape, eol])` | Five positional arities in the explicit I/O module. Evaluate supplied arguments before ordered control validation. Format the entire row before stream writability and one ordinary write. Keep short counts, including zero, and failure. The default ending is newline. | Requires installed file stream and ordinary write, independently of `fs_get`. The matched preview stage used here lacks `runtime::io`; its fixture was not executed. |

The source role keys keep C++ free join, JS vector member join and the PHP
spellings distinct. The new staged opt-in is the
default collection profile chosen by the trusted Runtime 2 launcher. The
existing explicit development collections and fields commands remain usable.

## Disposable staged run

```bash
repo="$PWD"
stage=$(mktemp -d)/standalone
bash runtime_2/stage.sh "$stage"
cd "$stage"
php8.5 compiler/metadata/publish.php "$PWD/compiler/generated"
php8.5 publish_text.php
python3 -B "$repo/runtime_2/qualification/fields/check.py" fields-verification
```

The runner covers initial absence, the two frozen PHP rows, literal and owned
arguments, caps and negative limits, raw bytes, the exact ValueError
observation, nominal arity and named denials, package validation and warm
recovery. The CSV fixtures compare length-framed bytes for all four arities
and preserve the existing diagnostic and destination through finally for
ordered invalid controls. Add `--preview /path/to/installed/scpp` to run the
same CSV byte, control failure and named-denial fixtures through a matched
installed preview launcher. The same oracle option checks the C++ and JS split
and join source forms, cap edge cases, evaluation order, embedded NUL, and the
two noncatchable split diagnostics. It then installs the filesystem archive in the same disposable
catalog and runs the unchanged queue-report with both archives. The shipping
catalog remains independent of this opt-in.

A separate counted archive run passed ASan, UBSan and LSan across all 21
single allocation failures. Thirteen cases preserved the prior vector and
seven preserved the prior string through `finally`. No emitted allocations
remained live. The focused run used the actual provider and launcher LLVM
units.

The staged CSV archive matched the preview on 15 curated byte observations,
six invalid-control observations, named-argument denial, and a separate
96-case seeded byte-and-control comparison.
A counted sanitizer run through the archive and caller observed 19 allocation
failures with zero outstanding blocks. Seventeen failures preserved the
previous vector through finally.


The C++ negative-cap diagnostic adds an ID to the existing Runtime 2 diagnostic
catalog. It uses the existing checked guard transport and leaves result and
collection geometry unchanged. The updated target facts require republishing
compiler metadata, canonical text and the selected archives before replay.

The staged member fixtures matched the installed preview for both successful
source forms, all three invalid split cases, and five source-form denials.
The counted JS split and join archive run passed ASan, UBSan and LSan across
24 allocation failures with zero outstanding blocks. Thirteen failures
preserved the previous vector and ten preserved the previous string.


## PHP hash joins

On composed base `818214085`, both published hash joins borrow the existing
standard hash application through the ordinary readonly archive interface. The
string-key row uses the same canonical application projection as the
integer-key row. Each hash layout still comes from its pinned declaration and
the standard collection lowering. The qualified archive adds two ordinary
overloads under PHP `implode`. Bare keyed literals, unrelated map shapes and
named arguments follow the preview denials. C++ and JS retain their vector
forms.

The detached-source archive and the matched installed preview agree on raw
NUL and high bytes, empty values and separators, overwrites, removal and
reinsertion order, and mutations during earlier arguments. The qualification
rejects a wrong key signature, a stale collection generation, and damaged or
missing archive contents, then recovers on the same launcher cache.
ASan, UBSan and LSan passed all 28 counted allocation injections across
both key types with zero outstanding blocks. Eight of those failures
exercised preservation of the map and prior destination through finally.
