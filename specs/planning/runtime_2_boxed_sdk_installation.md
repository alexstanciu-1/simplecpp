# Explicit Runtime 2 boxed SDK installation

Doc Status: planning

`runtime_2/stage.sh NEW_DIRECTORY --boxed-sdk` publishes the same packed-history
metadata profile as `--profile=private-boxed-packed-history-proof-v1`. The
staging command runs the existing canonical text, JSON, structural JSON,
filesystem, and fields publishers in a sibling temporary directory. It only
publishes the destination when all publishers succeed. For Curl, MySQLi, and other separately published modules, use their existing
activation and host prerequisites. The boxed staging command builds a separate,
opt-in installation.

`scpp` takes the catalog and text provider from its own installation. The
loader computes the value ABI from that catalog, verifies the archives and
required collection generation, and checks runtime role authority using the
existing manifest grants. The structural reader is verified on demand for a
nominal use under `runtime::json`. The existing fields publisher registers its
ambient grant in this installation. The loader requires the matching ABI and
admitted boxed services on ordinary archive imports. Projects select the ABI by choosing their launcher installation.

## Focused installed verification

Run `python3 -B runtime_2/qualification/boxed_json/sdk_check.py NEW_WORK_DIRECTORY`.
The script relocates the installation, deletes the publishing work and sources
for the delivered archives, and builds the projects with the installed
launcher. The installed compiler support, canonical authored collection sources,
and sealed text artifact are part of the SDK. It verifies Debug and Release
results, actual archive link inputs, and the absence of an application C++ emitter
or linked C++ runtime. A second consumer loads an ordinary detached archive
that returns checked mixed and dynamic values, observes copy isolation and
alias mutation, and preserves a previous mixed value on ordinary failure. A
stale trusted catalog pin fails and the warm consumers recover. The earlier
v4 and v5 installations exercise their own boxed JSON and reject the new archive.

| Package | Observed interface pin |
| --- | --- |
| Packed-history JSON | `5f5498148976f093d6f5ea49630a7100ca8b6f6ef9c2b1f6dacb955512cc53c8` |
| Packed-history structural JSON | `5a68f45f31e25c14a4886b3884ee6bfa2cb8b4b0219a518655e769a5e6d2a1ba` |
| Packed-history filesystem | `bd11a446fda608a416145eb6932fd6699b6af9a1c5d7a4dfdc37a97d187f19e1` |
| Packed-history fields | `41d64af1b1e5794712f27a9ef030bf1faa9e2e2047d76319b95dddc6d212d58a` |
| Earlier stock JSON | `e599b98cc82cd46ac10cecdc6d448e0f267b5860593f43edd6aa5f5be01c214c` |
| Earlier v4 JSON | `6f2b932688f39ccbc91439624c5c281e529a320a2b966e10fc8aa0028680d2fc` |
| Earlier v5 JSON | `e25ae53db7d2ac7f36809e8afe9ef3997fe0c5b39dd38dec9b14f91ace3e7aba` |

## Remaining boxed preview rows

The full preview support matrix remains the promotion target. These are first
observed stops on the selected installation.

| Published surface | Observed stop |
| --- | --- |
| Direct boxed operators | The published direct operator fixture, including counted-string concatenation, passes with the ordinary numeric grant. PHP boxed concatenation assignment also matches the preview. |
| Dynamic member and storage variants | Computed indexed compounds and updates pass through local and instance-field storage. Named static default-null declarations, reads, whole-value assignment and computed static writes have focused qualification. |
| Vector-to-box casts | Explicit scalar and record vector casts are qualified. Both preview backends and the packed installation deny explicit nested vector boxing at the inner vector element type. |
| Non-null boxed static initializer and dynamic namespace global | The existing preparation gates deny these forms. |

Full frozen semantic, performance, and failure qualification remain promotion
gates.

## Boxed integer cursor captures

The packed-history SDK admits PHP-flavor `Iterator<int>` and
`Iterator<int,int>` producers with one required by-value `mixed` or
`dynamic` parameter and value-only traversal of that parameter. An explicit
integer yield key uses the existing checked cursor outputs and may be
discarded by the consumer. The focused `Iterator<int,string>` slice accepts
keyed traversal with `yield (string)$key => (int)$item`, reusing the existing
owned text output slot. A private shared snapshot owns the capture and the
reached boxed row. A text-key producer also has a managed reached key.
Mixed copies preserve their value across caller mutation. Dynamic aliases
continue sharing live rows, bounded by the initial extent. Early close,
exhaustion and failed advance drain producer cleanup before releasing
the capture.

The frozen `boxed_delivery` source runs with its ordinary numeric grant.
Run `python3 -B runtime_2/qualification/boxed_cursor/check.py RELOCATED_SDK NEW_WORK_DIRECTORY`
for both installed modes, cross-source lifetime and diagnostic traces,
compiler edit and recovery, exact archive checks and counted failure
cleanup. The focused traces agree with both preview backends, including
the caller's previous value and both `finally` effects after failure.
A producer can yield repeated or signed integer keys independently of
the source table's keys. The string key is converted in written order
before the row value, even when the consumer discards keys. A separate
owned temporary holds counted key bytes, including embedded NUL. The
temporary moves to the existing text output only after the value
conversion succeeds. On failure it is released before producer cleanup,
and the caller keeps its prior value. A marker-armed allocation denial
in each preview backend and Runtime 2 preempts the wrong-kind value
diagnostic. The previews print `allocation failed` and Runtime 2 prints
`allocation_failed`. Both preview backends deny directly casting the
traversed boxed key to an integer.
The relocated stage used compiler inventory
`f99f1e0b11b98e8658bea0cfe85e4ce70f818551a4f4b0a7e19713c7c2d7a2ec`
and its ambient fields interface
`41d64af1b1e5794712f27a9ef030bf1faa9e2e2047d76319b95dddc6d212d58a`.
The stock catalog still admits ordinary integer cursors, and the previous
materialized catalog still denies boxed producer parameters.

## Checked boxed scalar extraction

The opt-in packed-history SDK admits the published `mixed` and `dynamic`
numeric extraction paths. Explicit and typed extraction reuse the
canonical integer and float conversions. Narrow signed and unsigned
destinations use the existing checked range rule after normalization.
Assignment still requires the destination kind, and the preview's
unsupported implicit assignment to a narrow integer remains denied.
Wrong kinds raise `boxed_scalar_kind`. A reached out-of-range conversion
raises `integer_cast_out_of_range` before replacing the destination.

The [focused qualifier](../../runtime_2/qualification/boxed_implicit/checked_numeric.py)
replays the unchanged `boxed_float_extraction` fixture and nine
`runtime::numeric` cases in native preview and installed Debug and Release.
The float fixture preserves signed zero through optional return and
covers typed locals, fields, constructor and function arguments, and
vector elements. The integer witness covers signed int16 endpoints,
single evaluation and rollback, float truncation, missing and wrong kinds,
and the existing byte, int8, int32, uint16, and uint32 rules. Rebuilt SDK
runtime packages were byte-identical to the previous selection.

The complete native `boxed_conversions.py` workload passes. The installed
workload advances through checked numeric and Boolean extraction and scalar
family conversion. It reaches `Boxing a carrier requires a box carrier-input
provider` at line 148, where a nullable `int16` initializes a mixed value.

## Explicit scalar conversion between boxed families

The packed-history SDK admits explicit `mixed` to `dynamic` and `dynamic`
to `mixed` casts for null, Boolean, signed integer, float, and string.
Runtime 2 copies the scalar representation and retains the existing
immutable text owner. The receiving slot is written only after the
source kind passes the check. Packed, keyed, empty, and nested containers
are rejected with `boxed_container_family_conversion`. Preparation
continues to reject obvious container literals and implicit family
conversion. Same-family mixed copy-on-write and dynamic shared table
writes retain their existing contract.

The [focused qualifier](../../runtime_2/qualification/boxed_implicit/family_check.py)
replays five native cases in installed Debug and Release. It covers both
cast directions, retained counted text, signed zero, single evaluation,
and empty and nested container failures that preserve the destination
and its aliases. The family conversion control matches all four outcomes of the native
prefix, including the scalar round trip and original container failure. A detached ordinary archive selected publication
`72aacac3193c97b06a5484d26973849d9ca1196793073a7ac9e67f151f3f2a6a`
with producer archive
`2d7754b523b2d7e22dbf62dd3bf2eae2e46e399daeeaa3bb56749efa5e172177`.
The previous same-layout SDK rejects the new archive via its physical
`boxed-scalar-family-conversion-v1` requirement. Existing SDK packages
retain their archived value layouts and generation pins.

## Checked boxed Boolean extraction

The opt-in packed-history SDK admits typed and explicit Boolean extraction
from a boxed Boolean, integer, or float. Numeric conversions use the existing
zero/nonzero rule, including false for both signed zeros and true for
infinity and NaN. Reassignment to an existing Boolean requires a stored
Boolean. Wrong kinds report `boxed_scalar_kind` before updating the
destination. A by-value `?bool` argument keeps boxed null as absence and
applies typed extraction to a present value.

The [focused qualifier](../../runtime_2/qualification/boxed_implicit/boolean_check.py)
compares nine native outcomes in installed Debug and Release. It checks
one operand evaluation, failure cleanup, preserved destination values and
the distinction between nullable absence and present false. The original
conversion program's prefix through its Boolean and keyed-numeric rows
matches all four native outcomes in both modes. The subsequent nullable
input qualifier replays the full unchanged program. Runtime packages,
physical layouts and diagnostic numbers are unchanged.

## PHP nullable scalar input

The packed-history SDK validates nullable input against the existing PHP
implicit payload rules and the destination's scalar domain. The common
lowerer evaluates the carrier once. A missing carrier produces boxed null.
A present scalar uses its verified split slot or nullable text layout, then
uses the ordinary boxing operation. Counted text is copied from the live
carrier only after presence succeeds. The existing box and carrier layouts
remain unchanged.

The [qualifier](../../runtime_2/qualification/boxed_nullable/check.py)
replays all four unchanged `boxed_conversions.py` outcomes in installed
Debug and Release. The cross-source native comparison covers signed narrow
values, false, signed zero, present empty and absent text, counted binary
text, replacement and boxing at call and return boundaries. All six
allocation denials leave zero live blocks. Failures before replacement
preserve the previous mixed value. The unchanged `boxed_key_coalesce`
fixture also matches all three native preview outcomes in both modes,
including absent, empty and binary nullable values inside keyed literals.

## Standalone boxed Elements

Both opt-in materialized catalogs use the same 24-byte, 8-aligned boxed
slot and existing managed range callbacks for standalone `mixed` and
`dynamic` elements. The callbacks retain on copy, transfer on relocation,
and release on retirement. Mixed writes detach copied bindings, and dynamic
aliases share mutations. Boxed keys remain outside HashKey.

The unchanged `boxed_elements_buffer.phs` and
`boxed_elements_collections.phs` pass installed Debug and Release under
both catalogs and match the native C++ and LLVM preview runs. The
`boxed_elements.phs` shared generic fixture prints `121212` with the
packed-history catalog. Materialized v5 reaches the strict null comparison
at line 39. The focused `element_check.py` exercises both collection growth
rollback paths, exact earlier catalog pins, and the composed-record control.

### Detached generic Elements

Run `python3 -B runtime_2/qualification/boxed_json/generic_element_check.py --sanitize`
for the ordinary archive path. The packed-history SDK publishes leaf exports
with borrowed and by-value Element arguments and fresh tagged results. A
second ordinary library forwards the borrowed descriptor and retains the
pinned leaf archive. The consumer provides concrete family descriptors in
Debug and Release. It uses only the relay package and the selected SDK
closure after removal of publisher source and the original leaf package.

The consumer observes mixed copy-on-write and dynamic shared mutation. An
exception after the archive returns keeps the previous target and retires the
temporary. The observer counted 22 allocation-denial positions with zero
live blocks. Warm builds reject damage to the retained leaf archive and a
conflicting explicit leaf generation. Restoration recovers the original
output and executable. The earlier v5 SDK rejects the packed canonical ABI.

| Package | Observed interface pin | Observed own archive SHA-256 |
| --- | --- | --- |
| Element leaf | `4777bc6cd05df6b551f3037e6aed27be47f4dd76e9abc6e8c8703f5790aec36e` | `486c0bf961af037bdd8226c97f7ac5c323b7cf316990850170fb81df7b6fb168` |
| Element relay | `f21e285a47ba29b83e991a71a20ffbcab9e2bcfdaf2867666f4fe679a9c7b463` | `64bff9d5be76b7a2d6bc9811a929d7a32de56557ed77143d180b62401fb83c31` |

## Boxed integer operators

The packed-history SDK admits homogeneous boxed `&`, `|`, `^`, `<<` and
`>>`, including a compatible ordinary integer peer in either order. The
compiler evaluates both operands before it validates their original kinds.
Lowering uses common int64 arithmetic and checked shifts and returns a
scalar integer. Invalid kinds take precedence over shift-count validation.
Complement uses the existing `boxed_expected_integer` preview diagnostic.

The [qualifier](../../runtime_2/qualification/boxed_integer/check.py)
checks the unchanged preview fixture and an integer-peer witness in Debug
and Release. It verifies effect order and an unchanged prior destination
when a shift fails. A detached ordinary archive advertises
`boxed-integer-complement-v1`. The previous same-layout SDK rejects the
archive before linking. Focused Simple C++ and JavaScript syntax probes
also passed in both installed build modes.

## PHP boxed member and output policy

In the packed-history SDK, named and computed `dynamic` keys use ordinary
boxed lookup. Plain writes use the prepared storage place and save the keys
once before the RHS. Nested writes resolve the path after the RHS. The
installed witness verifies that a computed key may rebind a holder and the
write still reaches the original selected field. A throwing RHS preserves
the value visible through an alias.

PHP echo uses `Array` and `Object` for the table case. Checked scalar-to-string
conversion still rejects a table. Literal-key interpolation of a `mixed`
row requires an existing entry and continues to format a stored null.
The [qualifier](../../runtime_2/qualification/boxed_policy/check.py)
checks the unchanged preview fixture and four focused native comparisons.
Debug and Release also matched a cross-source edit and clean recovery after
a failed source removal. The tested implementation uses the existing boxed
handle, table owner and key operations.

## Computed boxed updates

The packed-history SDK uses the prepared boxed path for computed indexed
compounds and discarded prefix and postfix updates. Lowering saves the
keys before checking the existing leaf. The compound evaluates its RHS
once and rechecks the current path before writing. A missing leaf skips
the RHS on the first read and prevents reinsertion after removal during
the RHS. A readonly `dynamic` binding permits shared table changes through
the captured owner and retains the normal prohibition on replacing the
field. Readonly `mixed` continues to deny container writes through its
value binding.

The [qualifier](../../runtime_2/qualification/boxed_policy/mutation_check.py)
matches native in Debug and Release for the unchanged computed mutation
body, nested key and fallback order, two missing-leaf failures, and
retention of a rebound field owner. It checks the readonly dynamic alias
case and denies field replacement and readonly mixed mutation. Warm key
changes rebuild the consumer. Invalid key types and missing source leave
the previous program and LLVM manifest intact, and restoration matches a
fresh build. Numeric updates reuse the existing checked boxed calculation
and leave slot geometry unchanged.

## Boxed ordering and direct arithmetic

The packed-history SDK uses the generated scalar policy for both checked
comparison and arithmetic. Numeric ordering promotes int/float pairs, and
text ordering compares complete counted bytes. The installed
[ordering qualifier](../../runtime_2/qualification/boxed_ordering/check.py)
replays 288 native tag pairs in Debug and Release, including unchanged
prior destinations on a failed check. The 144-case equality replay also
passes on the joined candidate.

The [arithmetic qualifier](../../runtime_2/qualification/boxed_arithmetic/check.py)
checks the six direct numeric operators and the counted text addition
published in Simple C++ and JavaScript. Lowering snapshots an effectful
left operand before the RHS, borrows plain text from its stable slot, and
uses the same checked int64 and binary64 calculations as indexed updates.
Direct expressions publish the promoted numeric kind. Compound updates
retain the separate same-kind write-back check. The installed runs cover
six native outcomes including exact wrong-kind, divide and remainder
errors. PHP, Simple C++ and JavaScript warm edits change the output,
source removal is rejected without replacing the prior build, and
restoration matches a fresh build. The tested applications use LLVM 2
without generated application C++ or native adapters.

## Named static dynamic slots

A named PHP `static dynamic` declaration with an omitted or null initializer
publishes a single inert box. Separate source units import that same slot.
Whole-value assignment publishes only after its RHS succeeds. The defining
unit retires the final box at process exit. The
[static qualifier](../../runtime_2/qualification/boxed_json/static_check.py)
uses native and installed Debug and Release. It verifies dedicated LLVM
storage, exactly one retirement, recovery after a rejected source edit,
and 28 allocation denials with zero live blocks after retirement. The
prior materialized profile still rejects the declaration.

## PHP positional lists and canonical vector casts

The packed-history SDK admits PHP nonempty ordered literals in both families.
It evaluates element expressions once in written order and keeps their owned
snapshots through construction. Explicit casts from standard vectors take
bool, int64, float64, and owned strings through the verified dense projection.
The producer is evaluated once. Construction reserves the private table and
inserts consecutive indices. The table owns each inserted value before the
source or a temporary can retire. Failure unwinds the partial table before any
replacement of the caller's prior destination. Ordinary list history stays on
the existing packed-history owner. Implicit vector boxing remains unsupported.

`runtime_2/qualification/boxed_json/vector_lists_check.py` compares the unchanged
PHP, C++, and JS consumer source against a prepared native C++ preview, including
cross-unit calls, binary text, packed order, alias mutation, and a throwing
literal operand. It replays producer edit, deletion, recovery, and a fresh build.
The optional `--sanitize` runs counted allocation denials on the installed
lowered path. Historical explicit v4 and v5 installations keep their prior
admission and reproduce their original JSON pins.

## PHP argument aliases

`cli_args()` and `cli_argv()` use the packed-history catalog's PHP binding.
Each call obtains a fresh canonical `vector<string>` snapshot through the
existing startup service, then uses the scalar-vector packing path. This
retains argument order and raw bytes, including the invocation spelling in
slot zero. The temporary vector lives through the boxing step. Every box owns
its strings independently. A failed acquisition retires both the reached
vector prefix and any staged boxed values before the destination is replaced.
This path materializes both the temporary vector and the final boxed table.
Heap-backed argument text is copied at both boundaries.

`runtime_2/qualification/boxed_json/cli_check.py` runs the existing CLI source
fixture through the native preview and the relocated boxed SDK. The second
fixture tests both aliases without `general_api`, across source units, and
mutates one snapshot before obtaining another. The qualifier checks exact raw
argument bytes, arity and flavor boundaries, warm recovery, earlier profile
pins, and counted allocation rollback for both spellings.

## False-only mixed result carrier

The packed-history profile can deliver `result_or_false<mixed>` from ordinary
source functions and verified archives. The lowering uses the existing tagged
aggregate. Its eight-byte presence word is at offset 0, the canonical 24-byte
mixed slot starts at offset 8, and the eight-byte false alternative is at
offset 32. The 40-byte record has eight-byte alignment. The producer receives
caller storage and returns the ordinary tagged exit word. The archive uses
`ordinary-v2` with `boxed-table-archive-v1` and `authored-sentinel-mixed`.

A successful payload owns its normal mixed value, including false, null, and an
empty container. Extraction retains the payload with the usual copy-on-write
semantics. The false alternative has an inert payload slot. Failed `take`
preserves the destination. Checked extraction raises `carrier_no_value`, and an
exception from a producer's finally retires the saved result before the caller
can publish it. The preview rejects uninitialized declarations, whole-result
copy, and direct comparison with a boolean. The staged profile follows those
boundaries. Public regex overloads have their own publication checks.

`runtime_2/qualification/boxed_json/false_result_check.py` compares the unchanged
`falseable_mixed` fixture and the managed producer/consumer against native,
validates the detached archive contract, checks producer edit/delete recovery,
and counts allocation rollback in ordinary and cancelling returns.

## Boxed PHP regex selection

With the packed-history SDK and explicit `runtime::regex`, the authored archive
publishes mixed-input `preg_grep` and the three scalar-pattern `preg_filter`
arities. Ordered `preg_filter` uses the established pattern/replacement
collection projections and the same mixed subject selection. The regex verifier
checks all six added archive rows independently of the catalog's callback group.

The provider traverses the mixed input in encounter order and uses the existing
boxed scalar string conversion. Selected keys retain their kind and bytes.
Ordinary no-match cases produce a successful empty table. Invalid patterns and
match failures return the false alternative, leaving a failed `take`
destination available. The filter keeps identity replacements, produces the
partial count through a failed rule or row, and handles empty pattern lists
without attempting to convert entries. All PCRE2 handles and temporary boxed
values retire on failure.

`runtime_2/qualification/boxed_json/regex_selection_check.py` compares the same
positional sources with native, exercises ordered collection rules and late
regex errors, and checks actual archive links after relocation and source
removal. It verifies the existing installed named-argument ordering separately.
The current native preview frontend denies named calls through its preg_filter
overload group. The measured preview also requires an explicit payload cast
when a mixed result carrier is used as the grep subject. This preserves current
source admission while the broader wording in the grep contract is reviewed.

## Application activation on the composed Core and Wide SDKs

The focused WSL replay at `a104ba23a` used the installed Core and
compiler-equivalent Wide SDKs. Core is staged with
`--boxed-sdk --cooperative-async`. Wide adds `--wide`. Both installs
select the same generated compiler fundamentals and cooperative archive.
The applications use the ordinary `scpp run` with a clean host environment.
The pure and combined manifests specify the application name, entry and
source list. They omit runtime grants and `general_api`.

| Control | Core and Wide, Debug and Release |
| --- | --- |
| PHP `mixed` copy-on-write and `dynamic` alias mutation | Output `7:19:23:23`. No scheduler dependency. |
| Same boxed operations with cross-unit `await` and `async_wait` | Output `7:19:23:23:42`. The built program executes one observed `clock_nanosleep`. |
| PHP `json_encode` of a boxed value | The ordinary `runtime::json` grant enables the call. |
| General `json_decode_mixed` | The ordinary `runtime::json` grant and `general_api: true` enable the call. |
| Request either `runtime::boxed` or `runtime::async` | The manifest loader rejects the unknown submodule. |

The combined fixture's LLVM manifest names scheduler publication
`3646a83014d09add3bb0ef2ac51f0320f22f3f52cb20b6655f1b373a9dc125b2`
and archive `4dd88109f44af6ab7689a844c77db8f90418111056c5750af7f98ea8d28eb806`.
The other controls link no scheduler archive. The application receipts
contain LLVM units and selected SDK archives without C++ application
units or adapters. The selected Core catalog is
`ec778c313aff097bd1e17fead46da32deaabc28abd37a6cce45836096292f9d3`.
The selected Wide catalog is
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.

These controls locate boxed and cooperative activation in the installed
SDK profile. Source API selection and ordinary module dependencies
continue to follow the application manifest. The
[open H03 frame and delivery gaps](v0.2_release/runtime_2_h03_suspension_gaps.md)
remain capability work. This check leaves installer and release defaults
alone.

[Replay log](/tmp/scpp-r2-app-private-activation.WDbomJUR/replay-final.log) ·
[Command receipts](/tmp/scpp-r2-app-private-activation.WDbomJUR/replay-final/commands.json)
