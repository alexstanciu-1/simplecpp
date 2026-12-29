# Runtime 2 evidence for the published R03 and R04 rows

Doc Status: planning

This index attaches evidence to [support_v02.tsv](support_v02.tsv) at joined
`3038b78c232d94bce22050ea78b14adf0e47b0c2`. The table hash is
`e70cd7a0862c4438b1ecb1042a11e889c7a6bcf9257816da4405f8cdceed35d5`.
The historical C++ and LLVM 1 comparisons are recorded in [R03](r03_results.md)
and [R04](r04_results.md). Runtime 2 adds an installed LLVM 2 observation to a
row. The published support and the native reference claims stay in the table.

The focused launcher runs used the corrected relocated Core and Wide workflow
copies with the exact compiler preflight from `3038b78c2`. The package catalogs
are the explicit packed boxed and cooperative stages from the
[joined replay](runtime_2_alpha_joined_review.md#fresh-selected-core-and-wide-sdks).
Core is `ec778c313aff097bd1e17fead46da32deaabc28abd37a6cce45836096292f9d3`
and Wide is `b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.
The corrected R05 workflow finished on both copies. Previous focused passes
below keep the pins in their linked reports.

| Row | Installed witness and scope | Remaining release evidence |
| --- | --- | --- |
| G01 | The original [arity driver](../../../compiler/tests/compiler_capabilities/release/arity.py) passed warm and fresh Core builds in Debug and Release. Field reorder changes the other unit’s caller IR. Restoration recovers the original caller IR. The client prints `last\|payload\|false\|7\|fifth\|last` with six shared bodies. | Repeat at the frozen release candidate. |
| G02 | The original seven edits are denied in warm and fresh Core Debug and Release. After restoration the executable and LLVM units match the initial good build. | Repeat at the frozen release candidate. |
| G03 | Existing [generic launcher replay](../../../runtime_2/qualification/replay.py) with the original Wide manifests passed `module.unified_generics`, `module.unified_records`, and `module.unified_composition` in Debug at this checkpoint. The [detached relay](../../../runtime_2/qualification/installed_generic_exports.py) also checks selected generic calls and managed destinations in both builds. | Attach the generated call, method, inference, permutation, destination and sharing counts from [composition.py](../../../compiler/tests/compiler_capabilities/release/composition.py) to an installed Runtime 2 runner. The [focused R03 replay](runtime_2_alpha_joined_review.md#focused-r01-and-r03-replay-on-the-corrected-sdks) verifies 11 application shared definitions in each grouped owner and sharing fixture. The three Wide manifest successes alone do not establish the old matrix projection count. |
| G04 | [Installed generic exports](../../../runtime_2/qualification/installed_generic_exports.py) checks the real Core Integer capability denial, retains the warm product, and checks conflicting library generations independently. [Element diagnostics](../../../compiler/tests/compiler_capabilities/element_eligibility/run.py) supply the reference missing-Element and unsupported-operation sources. | Replay the Wide invalid-promise cases from the [composition catalogue](../../../compiler/tests/compiler_capabilities/unified_composition/matrix.php) with their intended diagnostics and positive neighboring cases. |
| G05 | The installed runner publishes the original five [physical exports](../../../compiler/tests/compiler_capabilities/release/physical.py), verifies one definition of each, and exercises their pinned linkage in a [compact detached client](../../../runtime_2/qualification/physical_export_consumer.phs) in Debug and Release. The [installed generic exports qualifier](../../../runtime_2/qualification/installed_generic_exports.py) adds detached relay, ownership, Integer and generation conflict coverage. | Repeat on the frozen Core pin. E06 carries the original full physical callers and lifetime evidence. |
| E01 | [Standalone boxed Element](../../../runtime_2/qualification/boxed_json/element_check.py) and [detached generic Element](../../../runtime_2/qualification/boxed_json/generic_element_check.py) exercise the packed SDK. [Generic exports](../../../runtime_2/qualification/installed_generic_exports.py) exercises nullable owner copies, vector delivery, and text-keyed hash values. | The complete Core copy, range, list and map family from [Element eligibility](../../../compiler/tests/compiler_capabilities/element_eligibility/run.py) still needs a single installed report, including unboxed fixed and managed providers. |
| E02 | Core `scpp check` on the existing Element driver's `struct Token {public int $id;}` and `buffer<unique<Token>>`, `vector<unique<Token>>`, and `hash<unique<Token>,int>` rejected all three with `Element requires Copyable`. These are preparation denials. | Retain the three source diagnostics in the installed report. |
| E03 | Core rejects `$n int16=3;` without the numeric import and accepts it with the import. A parameter `const json_document &$handle` or `const json_pull_reader &$handle` is unknown in Core and in Wide without an import. Both are admitted with the Wide JSON import. The probes only check declarations. [Numeric execution control](../../../runtime_2/qualification/numeric_transport/check.py). | Retain the Core and Wide import pairs and their different numeric and JSON diagnostic wording. The Core JSON catalog lacks the Wide document and pull-reader companions. |
| E04 | The installed Core replay passed all 30 observations at `454c263b4`, including the unchanged budget success fixture, physical boundaries and cross-unit layout recovery. The focused compact nullable-text buffer and detached receipt checks cover the new representation. | Replay on the frozen promotion candidate. See the [E04 qualification](../compiler_capabilities/e04_inline_budget_boundaries.md#joined-compact-buffer-and-detached-archive). |
| E05 | The [focused installed replay](#published-e05-key-and-access-replay) passed the nested Element, HashKey and access witnesses, including the original managed sparse source cases. The separate detached receipt replay covers `SparseProbe<int,int>`. | Replay the row on the frozen promotion candidate. |
| E06 | [Detached generic Elements](../../../runtime_2/qualification/boxed_json/generic_element_check.py) gives a retained leaf plus relay with managed returns and rollback. [Installed generic exports](../../../runtime_2/qualification/installed_generic_exports.py) gives nullable Exception and text-hash ownership. The [physical fixture](../../../compiler/tests/compiler_capabilities/release/physical.py) defines the wider forwarding and temporary-lifetime reference. | Attach the remaining physical fresh temporary, bounded scratch and access cases against the staged Core ABI. Keep the existing narrower readonly nullable-hash control distinct from the by-value native matches. |
| H01 | All 22 original observations passed on the [joined startup and carrier build](#owned-text-startup-and-yielded-field-snapshots), including checked write states and silent successful runs. The [R01 fixtures](../../../runtime_2/qualification/r01_fixtures.py) cover additional nullable places and carrier unwind. | Repeat at the frozen release candidate. |
| H02 | The same [installed carrier and place replay](../../../runtime_2/qualification/r01_fixtures.py), [indexed record replacement](../../../runtime_2/qualification/record_vector_copy/replacement_check.py), and [detached generic Elements](../../../runtime_2/qualification/boxed_json/generic_element_check.py) cover cross-unit effects, aliasing, staged assignment and cleanup. | Attach the remaining global/record/owner cases and generated destination/alias states from the [horizontal source oracle](../../../compiler/tests/compiler_capabilities/release/horizontal.php). |
| H03 | The [exact-pin replay](#h03-with-pinned-lifecycle-qualifiers) combines all eight original source observations with installed wait cancellation and worker lifecycle checks. | Repeat with the optional lifecycle inputs on the frozen release candidate. |
| H04 | All 18 original declaration denials matched their source-located diagnostics and published no executable. Both legal nullable-integer return controls passed in each mode. [Joined observations](#two-owner-locals-behind-cursor-weak-views). | Repeat at the frozen release candidate. |
| H05 | The [original cross-flavor program](#two-owner-locals-behind-cursor-weak-views) produces `11:1:0` in both modes. Its C++-flavor `library.cpp` unit uses a vector value and default and has a verified LLVM digest. | Repeat at the frozen release candidate. |
| H06 | The same program exercises the JS-flavor `table.js` hash parameter and default and records its separate LLVM digest. | Repeat at the frozen release candidate. |
| H07 | The same program exercises the Python-flavor `read.py` typed vector parameter and records its separate LLVM digest. | Repeat at the frozen release candidate. |
| P01 | The [Wide smoke](../../../runtime_2/qualification/wide_selection/check.py) selects all twelve modules and companions, runs the regex callback and actually initializes GTK/WebKit. The boxed case calls JSON and query. [Core frozen](../../../runtime_2/qualification/core_frozen/check.py), [query](../../../runtime_2/qualification/query/check.py), and the [Wide queue note](runtime_2_r05_wide_queue.md) give additional installed module composition and recovery evidence. | Build a Runtime 2 report for the offline module integration corpus from [R03](r03_results.md) and attach hosted runs independently. Import census and desktop smoke do not execute every published operation. |

G06 stays deferred and P02 experimental. Neither is a witness requirement.

## Replaying individual rows

From the exact source checkout, `q=runtime_2/qualification`. Use a new work
path per run. These targeted commands use a supplied relocated SDK and retain
the original manifests. `replay.py` records observations and requires inspection
of `report.jsonl` for unexpected failures. The period in a selector is escaped
for a literal match.

```bash
python3 -B "$q/replay.py" freeze "$WORK/release.jsonl"
python3 -B "$q/replay.py" run "$WORK/release.jsonl" "$CORE" "$WORK/arity" \
  --launcher --select '^release\.arity$'
python3 -B "$q/replay.py" freeze "$WORK/generics.jsonl" --generics
python3 -B "$q/replay.py" run "$WORK/generics.jsonl" "$WIDE" "$WORK/grouped" \
  --launcher --select '^module\.(unified_generics|unified_records|unified_composition)$'
python3 -B "$q/installed_generic_exports.py" "$CORE" "$WORK/exports"
```

The new local probes and manifests for the arity, Element denial, bound, and
cross-flavor cases are indexed by
`/tmp/scpp-row-witnesses-3038/witness.log`. Both cross-flavor builds and both
arity builds verified the emitted LLVM file digests, selected fields archive
`57d32da9c34c998e8abe0f63d54b8971fb81f557ad51d72c7509ee1e3d09485e`,
and empty native inputs, bindings and fallback adapters.

The focused G01 and G02 WSL preflight at `31afaefb8` also ran the ten
arity revisions through the ordinary Core launcher in Debug and Release.
Field reorder and restoration matched fresh emitted LLVM. All seven
invalid revisions, including the late Integer constraint and type-identity
cases, produced their expected diagnostics without changing the saved
executable or manifest. The probe and log are under
`/tmp/scpp-r2-alpha-focused.9qAGzgmR/`. This evidence predates the frozen
release candidate and still needs attachment to the stage-aware report.

## Offline and hosted evidence

- Run and diagnostic compilation, detached/provider integrity, fields,
  generic lifetimes, and LLVM manifest audits need no external live service.
  Cooperative and thread probes need local clocks, libc and a permitted
  Linux process/thread environment. Native comparisons use separate preview
  compiler/runtime artifacts. The Wide stage still needs its host libraries
  to publish modules even when the particular application is offline.
- P01 local service evidence can use a temporary file for Curl, a local
  process/Unix endpoint, a private MariaDB socket and a private FastCGI
  listener. The [MySQLi retained-mode fixture](../../../runtime_2/qualification/mysqli/frozen_capture_switch_check.py)
  and [FastCGI qualifier](../../../runtime_2/qualification/fcgi/check.py)
  assert live behavior separately. Deployment and production datasets
  are outside these tests.
- UI/Webview require GTK and WebKit development/runtime discovery and an
  accessible display. The joined hosted replay used WSL qualification
  dependencies and Xvfb. The ordinary clean-host installation and display
  path remain separate evidence.

The preview [reliability driver](../../../compiler/tests/compiler_capabilities/release/reliability.py)
reads `build/clang/standard-sdk/selection.json` and assumes the preview
module inventory and both preview backends. Use the separate
[installed replay runner](../../../runtime_2/qualification/support_replay.py)
for explicit relocated Runtime 2 stages. From a checkout that contains the
candidate and the runner, pass the exact candidate revision and a new work
directory outside both stages.

```bash
python3 -B runtime_2/qualification/support_replay.py "$WORK/r2-support-smoke" \
  --core "$CORE" --wide "$WIDE" --revision "$REVISION" \
  --row G01 --row E02 --row H07
```

The report always lists the 19 routed rows and the two outside the scope.
`--row` is repeatable. Omit it for a full replay on dev002 when that run is
authorized. `report.json` distinguishes passed, failed, partial, unavailable,
missing witness and unselected rows. A subset can complete successfully
while the full qualification field remains false. Selected partial or
unavailable rows cause a nonzero exit. `commands.jsonl` and the separate
stdout/stderr files preserve the original outcomes. The report records
candidate compiler file verification, the actual installed package and
profile pins, LLVM and native dependency evidence, and the original source
oracles. The generated inputs and archives are independently fingerprinted
from the supplied stages. A compiler match does not establish that the
stages were freshly published from that candidate.

Prepare a usable X11 display and pass `--display` for the desktop witness.
Use repeatable `--service curl`, `--service mysqli` and `--service fcgi` to
request the corresponding disposable local hosted fixtures. The report
records missing prerequisites explicitly. `--sanitize` enables the
instrumented sparse source probe if that installation provides its verified
source receipt. Sanitizer records apply only to that separate probe.

The full installed G03/G04 projection replay and P01 native differential
controls remain incomplete. The P01 adapter accepts a pinned native capture
and an explicit focused offline selection. The E06 route runs the original physical sources
and verifies detached exports. Its allocation and scratch projections and
instrumented lifetime comparison remain separate. Empty-output successes and
an import census are retained as partial evidence. No full matrices were used
for this index.


### Generated G03/G04 launcher route

The installed runner reads the [original composition generator](../../../compiler/tests/compiler_capabilities/unified_composition/matrix.php)
with `--inventory`. The inventory has 4,486 positive cases, 32 diagnostic
cases, and 572 grouped programs across 48 suites. The Runtime 2 adapter
preserves each original source and manifest digest. In successful execution
cases it adds an output marker on the success edge of the original check.
The original checked failure programs keep their exact stdout, stderr and
exit status. Positive controls for rejected cases come from the same
original inventory. A focused selection executes a grouped program when
all of its member cases are selected.

The report distinguishes candidate build diagnostics, compiler crashes,
failed execution and shared-body differences. It stores both the actual
installed lowering plan and the verified application LLVM signature.
`available_externally` optimizer bodies are recorded separately from
source-owned definitions. The original common projection and destination
oracles still apply. The old preview aggregate projection pin is a comparison
point for a complete inventory. Record-provider projection differences need
explicit review across the two physical ABIs.

```bash
python3 -B runtime_2/qualification/support_replay.py "$WORK/r2-composition" \
  --core "$CORE" --wide "$WIDE" --revision "$REVISION" --row G03 --row G04 \
  --composition-case '^basic/(assignment/.*|reject/element arithmetic)$' \
  --composition-case '^destinations/(destCommit/int|rejectDestination/temporary)$'
```

A focused WSL run with candidate `e30b65e55` over the existing installed
Wide catalog `b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`
matched ten original positive cases and two grouped programs per variant.
The ten cases produced fourteen source-owned shared LLVM definitions and
zero local concrete implementations per variant. The original
[method case generator](../../../compiler/tests/compiler_capabilities/unified_composition/methods.php#L12)
case `methods/same/plus/int8` failed both builds with
`runtime_2 unsupported element action truncate`. Three original promise
denials and their positive controls matched in Debug and Release. G03 failed
within this selection. G04 remains partial. The run did not republish the
existing archives or run a sanitizer.
[WSL report](/tmp/scpp-r2-g03-g04.bB4AcFwb/smoke-final/report.json) ·
[Debug diagnostic](/tmp/scpp-r2-g03-g04.bB4AcFwb/smoke-final/logs/00047.err) ·
[Release diagnostic](/tmp/scpp-r2-g03-g04.bB4AcFwb/smoke-final/logs/00048.err)

### Focused E06 replay on `a6d05c4b0`

The original [physical.phs](../../../compiler/tests/compiler_capabilities/release/physical.phs)
failed both installed Core builds with `Unsupported composed storage ir_optional_record_Wide`.
The candidate compiler was `a6d05c4b01760520d4dcdf72588e149ff5d0878d`.
The reused Core catalog was `ec778c313aff097bd1e17fead46da32deaabc28abd37a6cce45836096292f9d3`
and the detached physical library pin was
`358e9527e91aedb1935a43aa39b84bb9b351df0fd0475f1169ab023725f4376c`.
`physical_checked`, `physical_replace`, `physical_budget` and `physical_large`
matched their original behavior oracles in Debug and Release. The installed
executables linked each requested detached export exactly once. E06 remains
failed because `physical.phs` never reached execution. This replay used the
candidate compiler overlaid on the previously staged catalogs. Fresh package
publication and the physical sanitizer adapter were not exercised.

The WSL [E06 report](/tmp/scpp-r2-installed-support-runner.sN5tEEW2/physical-smoke/report.json)
contains the manifest and archive evidence for the eight successful observations.
[Debug diagnostic](/tmp/scpp-r2-installed-support-runner.sN5tEEW2/physical-smoke/logs/00005.err) ·
[Release diagnostic](/tmp/scpp-r2-installed-support-runner.sN5tEEW2/physical-smoke/logs/00006.err)

### Core shared exports and the nullable physical projection on `246204393`

The ordinary Core launcher replayed the detached leaf and relay for G05 in
Debug and Release. The E06 route independently published the five exports from
[`physical.py`](../../../compiler/tests/compiler_capabilities/release/physical.py)
and retired the provider sources before building the five original consumers.
The runner verified that both supplied SDK inventories matched
`2462043939a63e42b6cec6f4da0883ceeb6f7a9b` and remained unchanged. The Core
catalog was `ec778c313aff097bd1e17fead46da32deaabc28abd37a6cce45836096292f9d3`.
The physical package was
`358e9527e91aedb1935a43aa39b84bb9b351df0fd0475f1169ab023725f4376c`,
with provider archive
`99e8b2ccbb779e0cf7e980e422fd9ed813f5fe923b1f69a75aad06962e916845.a`.

| Original consumer | Debug and Release | Direct calls to verified archive symbols in app LLVM, per mode |
| --- | --- | --- |
| `physical_checked` | Matched preview stdout, overflow diagnostic, exit status, and finalizer output | `copy_ref` once, `plus_ten` twice, `select_middle` once |
| `physical_replace` | Matched replacement and clear output | `keep` once |
| `physical_budget` | Matched the 85-slot managed buffer observation | `keep` twice, `deep_copy` once |
| `physical_large` | Matched the 4,120-byte managed return observation | `keep` twice, `deep_copy` once |
| `physical` | Both builds stopped at `Unsupported composed storage ir_optional_record_Wide` | No executable |

The manifest for each passing build selected the same provider archive. Its
export symbols were defined once in the archive and declared and called by the
app; the app IR defined none of them. The manifests recorded empty native source,
support source and adapter inventories. These observations cover all five
shared entries and include provider-independent ABI projections for readonly
borrows, checked Integer operands, different argument binders, and managed
destinations. The runtime comparisons use the existing preview expectations;
this replay did not rebuild the native preview or rerun its sanitizer matrix.

A reduced detached `keep<?Wide>($maybe)` failed at the same diagnostic in both
modes. Replacing just that call with a typed local nullable copy made the original
larger consumer print `wide|fail|caught|drop7|end` in both modes. Standalone
local nullable copy and detached `keep<Wide>` controls both preserved the same
heap-backed value including its embedded NUL. The remaining case requires a
composed Element descriptor for the optional inline record, guarded because
its payload contains managed fields. The diagnostic comes from caller-side
composed storage geometry. Existing provider pin and ordinary shared body
publication succeeded. Closing that case requires proving the descriptor's
active payload copy and retirement behavior through the unchanged consumer.
The modified consumer is an isolation control only.

```sh
XDEBUG_MODE=off python3 -B runtime_2/qualification/support_replay.py \
  /tmp/scpp-r2-g05-physical-replay \
  --core /tmp/scpp-r2-alpha-current-core.U0WYEdWE/sdk \
  --wide /tmp/scpp-r2-retained-joined.ATRlfzSL/sdk \
  --revision 2462043939a63e42b6cec6f4da0883ceeb6f7a9b \
  --row G05 --row E06 --timeout 30
```

[Replay report](/tmp/scpp-r2-g05-physical.SBkdUiIj/selected/report.json) ·
[Shared call audit](/tmp/scpp-r2-g05-physical.SBkdUiIj/shared-calls.py) ·
[Nullable isolation controls](/tmp/scpp-r2-g05-physical.SBkdUiIj/full-without-optional-export/main.phs)

### Focused E01 replay on `a6d05c4b0`

The original Core [documents.phs](../../../compiler/tests/compiler_capabilities/standard_collections/documents.phs)
text-builder fixture failed installed Debug and Release with
`runtime_2 unsupported instruction collection_assign`. The Wide JSON
control passed both modes. The original vector-prices control exited
successfully with empty output and supplies partial evidence.
[WSL adapter log](/tmp/scpp-r2-installed-support-runner.sN5tEEW2/adapters-smoke.log)

### E06 nullable shared call on `de880156d`

The installed Core stage at `de880156d59d9a483f333faf5e0e58768fceded6`
attested all 342 compiler inputs at digest
`431d0c95b24b7049d87f1d065c25445ec39c139da514060a3ff42c8b3eb9926e`
before and after this focused replay. The original source producer
published and detached the five physical exports at
`cc30b8921190a0a07c289d6d23d137f3fb773fd890435dc32a369da29ce3bd7b`.
Their symbols each have one archive definition. `keep` retains the
published storage-only `Element` projection, tagged `i64` status, and
fresh trailing output pointer.

| Installed comparison | Debug and Release |
| --- | --- |
| Original `physical.phs` and isolated detached `keep<?Wide>` | `Unsupported composed storage ir_optional_record_Wide`. |
| Otherwise-equivalent source-local generic call | Same failure. |
| Concrete source-local function and ordinary local copy of `?Wide` | Both preserve the counted NUL payload and print `drop7` after the last owner retires. |
| Detached `keep<?Tiny>` with one required string field | Passes and retains the counted NUL payload. Adding either a nullable string field or a shared `Probe` field independently produces `Unsupported composed storage ir_optional_record_Tiny`. |
| Original dense `physical_budget.phs` | Passes through the same detached publication and retains its managed text. |

Preparation identifies `?Wide` as semantic Element and accepts the
addressable argument. Its payload is composed with size 88, alignment 8,
and lowered fields `string`, `i64`, `string`, `nullable_string`, and
`shared`. Lowering produces the presence-word wrapper and asks for
`element_ir_optional_record_Wide`. Preparation lacks the presence-aware
Element fact because its field filter excludes both `nullable_string`
and the shared owner. The supported `?Tiny` has that fact and range
admission. The concrete local call reaches LLVM without an Element
projection. The emitter trace stops in `Llvm2_Composition::geometry`
at `composition.php:64`, while rendering the shared call's physical
argument. The first failing condition is the managed optional geometry
with no qualified presence-aware lifetime. This happens before the
caller links the archive.
[Prepared Element admission](../../../compiler/04_analyze/prepare/element_provider.php:40) ·
[LLVM geometry check](../../../compiler/05_backend/emit_llvm_2/composition.php:56)

[Exact Core stage](/tmp/scpp-r2-e06-optional-wide.neSeHvri/attestation.json) ·
[Ordinary launcher comparisons and detached receipt](/tmp/scpp-r2-e06-optional-wide.neSeHvri/reduction.json) ·
[Prepared and lowered detached call with emitter trace](/tmp/scpp-r2-e06-optional-wide.neSeHvri/emitter-wide-detached.json) ·
[Source-local generic emitter trace](/tmp/scpp-r2-e06-optional-wide.neSeHvri/emitter-wide-local-generic.json) ·
[Supported nullable control](/tmp/scpp-r2-e06-optional-wide.neSeHvri/emitter-tiny-detached.json)

### Focused P01 paired replay on `e30b65e55`

The joined adapter at `ce30fa049` compared 34 invocations across six
original projects in installed Debug and Release. All agreed with the pinned
native preview on arguments, exit status, stdout, and stderr. The original
`flow_guard.phs` and `selector_model` passed the native build and failed
both installed builds. The installed diagnostics were `Variadic parameter
requires a supported vector element` and `runtime_2 requires memberwise
transfer`, respectively. The installed `regex_tables` failed with
`Unavailable runtime service: closures`. The selected preview lacked the
regex module, so this case has no paired result.

The installed stage fingerprints remained stable. P01 remains failed.
The remaining 136 offline projects and hosted witnesses were outside this
focused run. The native reference capture digest is
`2d01f6b2bf72d875b284761a2fbc79a856770271cd8ddf562c105e4d2874f325`.
[Joined WSL report](/tmp/scpp-r2-p01-joined.YIjhONgR/run/report.json)

### Frozen Preview reference for P01 `regex_tables`

The original Preview SDK `ce2bb5992f1ff75bb6a727765ec0e49c38e893575455b04cd77713894c65d127`
confirmed `Missing preview modules: regex`. A clean source archive of the
certified Preview revision `e826418d3cca00c49e01da3d9712c06af550a586`
produced a C++ SDK advertising Numeric and Regex. The existing differential
runner verified the unchanged `regex_tables` source and recorded all four
native invocations with their exit statuses, stdout and stderr. The module
and source hashes match the earlier prerequisite report. The native exits
were 0, 1, 1 and 1. The three failure diagnostics were `carrier_no_value`,
`hash_missing_key` and `hash_missing_key`. The capture represents this one
Preview reference case.

The resulting SDK interface pin was
`7fa09a8a088c73b0d49fdebbc4b852cf9aa3f684f1426c949e74aceccdc674a6`.
It supplied Regex provider archive
`058a78e69bf2facf7789f055e3ca4190f1b8999cdb1efb5d3580b596a64ec412`
and the PCRE2 shared library
`6075a70c30fd7216b9214ae50f2def0ce835092b034088ed9bd64c6a376c740f`.
The single-case reference JSON had SHA-256
`3f8c579964fea3816648a5604d420c4f02b20a7391825c2d87c7f3f9442f055f`.

The producer used Ubuntu 24.04, PHP 8.5.7, Clang and libc++ 18.1.3,
CMake 3.28.3, Ninja 1.11.1 and the preset's mold linker. CMake resolved
`pcre2.h` and the `libpcre2-8.so` link input from
`libpcre2-dev:amd64 10.42-4ubuntu2.2`. Other optional modules and hosted
services were unnecessary. From the qualification checkout, use an empty
absolute work directory and a matching toolchain.

```bash
QUALIFIER="$PWD/runtime_2/qualification/p01_differential.py"
PREVIEW=e826418d3cca00c49e01da3d9712c06af550a586
mkdir "$WORK/preview"
git archive "$PREVIEW" | tar -xf - -C "$WORK/preview"
cd "$WORK/preview"
cmake --preset default -DSCPP_ENABLE_NUMERIC=ON -DSCPP_ENABLE_REGEX=ON
cmake --build --preset default -j4 --target \
  scpp_compiler_publication scpp_runtime scpp_llvm_support scpp_regex
XDEBUG_MODE=off php8.5 runtime_next/string/package.php publish-collections \
  "$WORK/sdk-cpp" cpp "$PWD/runtime_next/string/src" "$PWD/runtime_next/string/provider.json"
PIN=$(cat "$WORK/sdk-cpp/current")
sha256sum "$WORK/sdk-cpp/$PIN/interface.json"
python3 -B "$QUALIFIER" capture "$WORK/regex-capture" --preview "$WORK/preview" \
  --sdk "$WORK/sdk-cpp/$PIN" --pin "$PIN" --target cpp --php php8.5 --case regex_tables
```

[Verified native reference](/tmp/scpp-r2-p01-regex-reference.xFRcgFPi/regex-capture/reference.json) ·
[Prior SDK prerequisite control](/tmp/scpp-r2-p01-regex-reference.xFRcgFPi/known-preview-control/reference.json) ·
[Producer dependency versions](/tmp/scpp-r2-p01-regex-reference.xFRcgFPi/producer-dependencies.tsv)

### Complete P01 native capture readiness

The joined runner at `2c0e9cd28` enumerates 145 offline cases: 75 original
oracles and 70 controls. A focused WSL inventory prepared each unchanged
source and manifest. The only explicit module requirements are Numeric for
seven cases, JSON for `record_result_fields`, and Regex for `regex_tables`.
The offline capture uses local process, file, and thread support. P01 hosted
service witnesses have separate dependencies and evidence.
[Prepared fixture inventory](/tmp/scpp-r2-p01-ready.LgX37blg/readiness.json)

| Native reference | Reusable evidence |
| --- | --- |
| `2d01f6b2…` on Preview interface `ce2bb599…` | Eight native cases have matching original source and manifest hashes. Six matched installed `e30b65e55`, and `flow_guard.phs` matched installed `b79e7a0e0`. The documented paired failure for `selector_model` occurred in the installed build. [Reference](/tmp/scpp-r2-p01-differential.e2v0qCEE/native-exact/reference.json) |
| `3f8c5799…` on `7fa09a8a…` | `regex_tables` has an unchanged verified native trace. The paired installed `5b8e081b8` run rejected the callback in both modes. [Reference](/tmp/scpp-r2-p01-regex-reference.xFRcgFPi/regex-capture/reference.json) |
| `753e247e…` on `7fa09a8a…` | `sequence_assignment/batch.phs` and `structured/loops.phs` matched the installed candidate in both modes. [Reference](/tmp/scpp-r2-preflight-299.qCjtjkw5/slash-preview/reference.json) · [Installed report](/tmp/scpp-r2-startup-snapshot-joined.86__mjhz/p01-nested/report.json) |
| `da0803e82707d3849c3869a9215819cd902704a941eb04520a402b355124efe1` on `927239c8ddea7e3fa5a04c12ff0286a8ce7dbd992f44c90fe4fcf509a29fad92` | Five native cases verified with 35 traces on a single SDK advertising Numeric, JSON and Regex. The Regex, `flow_guard.phs`, and `sequence_assignment/batch.phs` cases retained their exact source and trace records. The additional `record_result_fields` and `parallel_numeric` cases have native evidence from this run. [Reference](/tmp/scpp-r2-p01-ready.LgX37blg/three-module-smoke/reference.json) |

These receipts cover 13 distinct native-verified cases. Nine of those have
matching installed evidence across earlier candidate pins. Use the existing
receipts for focused replay. The full reference requires one capture with a
single verified Preview SDK and runner inventory from the frozen candidate.

The producer smoke below used Ubuntu 24.04, PHP 8.5.7, CMake 3.28.3,
Ninja 1.11.1, Clang and libc++ 18.1.3, the preset's mold linker, Python
3.12, Git and tar, and the normal C/C++ toolchain headers and libraries.
Regex requires the PCRE2-8 development header and link input. The verified
host used `libpcre2-dev:amd64 10.42-4ubuntu2.2`. Numeric and JSON build from
the Preview tree. The capture invokes `clang++-18` with libc++ and uses
`LC_ALL=C` and `TZ=UTC`. Preserve the exact compiler and package provenance
reported by the capture and the external toolchain versions.
[Toolchain versions](/tmp/scpp-r2-p01-ready.LgX37blg/toolchain.txt)

Run from the frozen qualification checkout after freeze with an empty
absolute `WORK` directory and the certified Preview git object available.
The producer and five-case probe ran in WSL. The 145-case command awaits
full qualification on the agreed host.

```bash
set -euo pipefail
QUALIFICATION_DIR="$PWD/runtime_2/qualification"
PREVIEW=e826418d3cca00c49e01da3d9712c06af550a586
mkdir "$WORK/preview"
git archive "$PREVIEW" | tar -xf - -C "$WORK/preview"
(
  cd "$WORK/preview"
  cmake --preset default -DSCPP_ENABLE_NUMERIC=ON -DSCPP_ENABLE_JSON=ON -DSCPP_ENABLE_REGEX=ON
  cmake --build --preset default -j4 --target \
    scpp_compiler_publication scpp_runtime scpp_llvm_support scpp_json scpp_regex
  XDEBUG_MODE=off php8.5 runtime_next/string/package.php publish-collections \
    "$WORK/sdk-cpp" cpp "$PWD/runtime_next/string/src" "$PWD/runtime_next/string/provider.json"
)
PIN=$(cat "$WORK/sdk-cpp/current")
printf '%s  %s\n' "$PIN" "$WORK/sdk-cpp/$PIN/interface.json" | sha256sum --check
PYTHONPATH="$QUALIFICATION_DIR" python3 -B - > "$WORK/cases.txt" <<'PY'
from p01_differential import corpus
runtime, controls = corpus()
names = (*runtime.CASES, *controls.CASES)
if len(names) != 145 or len(set(names)) != 145:
    raise SystemExit('Unexpected P01 corpus inventory')
print(*names, sep='\n')
PY
case_args=()
while IFS= read -r name; do
  case_args+=(--case "$name")
done < "$WORK/cases.txt"
LC_ALL=C TZ=UTC XDEBUG_MODE=off python3 -B "$QUALIFICATION_DIR/p01_differential.py" \
  capture "$WORK/native-reference" --preview "$WORK/preview" --sdk "$WORK/sdk-cpp/$PIN" \
  --pin "$PIN" --target cpp --php php8.5 "${case_args[@]}"
python3 -B - "$WORK/cases.txt" "$WORK/native-reference/reference.json" <<'PY'
import json
from pathlib import Path
import sys
expected = set(Path(sys.argv[1]).read_text().splitlines())
records = json.loads(Path(sys.argv[2]).read_text())['records']
missing, extra = expected - records.keys(), records.keys() - expected
incomplete = [name for name, row in records.items()
              if row['state'] != 'verified' or not row.get('traces')]
if missing or extra or incomplete:
    raise SystemExit(f'Missing: {sorted(missing)}\nExtra: {sorted(extra)}\nIncomplete: {sorted(incomplete)}')
PY
sha256sum "$WORK/native-reference/reference.json"
```

A successful capture command can report unavailable cases. Complete the
record check before pinning the reference. Supply that single file and digest
to the frozen installed `support_replay.py` P01 run using `--p01-reference`
and `--p01-reference-sha256`, with Core and Wide stages attested to the
candidate and no `--p01-case` filter. Hosted services retain their separate
qualification requirements.

### Known-blocker replay on `1fe4aaa5e`

The focused replay used fresh installed Core and Wide SDKs. The original
G03 `methods/same/plus/int8` case matched its oracle in Debug and Release,
with one source-owned shared LLVM definition and zero concrete plans per
mode. This closes the individual failure observed at `e30b65e55`. The
other generated cases remain outside this run.

The same P01 probes still fail in both installed modes. `flow_guard.phs`
rejects the variadic Element type. `selector_model` requires memberwise
transfer. `regex_tables` rejects the closure role, and its preview regex
comparison remains unavailable. The SDK fingerprints stayed unchanged.
No hosted or dev002 tests ran.
[Focused WSL report](/tmp/scpp-r2-readiness.XgDGmEjB/replay/report.json)

### Fresh installed Core generic replay on `1e6095413`

Ordinary staging produced Core catalog
`ec778c313aff097bd1e17fead46da32deaabc28abd37a6cce45836096292f9d3`
with the packed and cooperative profiles. The installed verifier matched
all 340 candidate compiler and generator inputs. The source and detached
generic witness passed Debug and Release. It checked the Integer constraint,
conflicting generations and warm recovery. The detached leaf and relay
publications were `dd7779121f5d581746b1983a7fde957fc6a7e626d4e29a5815c9157eae087256`
and `abb915edfc536506c84165abaa1ffeae3256d5592a28a9d889a7294b90b5ce6d`.
Nullable Exception and reserved nullable text hash cases verified their
prepared ownership descriptors in the imported call path.

The detached 4,120-byte managed scratch witness exercised the heap path.
In both modes, ASan/UBSan with LeakSanitizer enabled passed 42 injected
allocation failures, including 31 prior-value observations, with zero
tracked live allocations. LeakSanitizer required a scoped local host run
because it could not attach inside the command sandbox. This is focused
G05 and physical-lifetime evidence. E06 and the broader physical replay
remain open.
[Generic export log](/tmp/scpp-r2-alpha-generic-refresh.6Vy5nlLi/generics.log) ·
[Allocation and sanitizer log](/tmp/scpp-r2-alpha-generic-refresh.6Vy5nlLi/heap-leak-sanitized.log)

### Horizontal replay on `9e416df1c`

The focused H03–H07 replay used both attested profiles with identical
compiler inputs. The Wide cross-flavor program passed H05, H06 and H07
in Debug and Release. It printed `11:1:0` in every run. The `.cpp`, `.js`
and `.py` inputs have separate verified application LLVM units. The SDK
catalog and input fingerprints stayed unchanged.

In H03, the original integer control and void/never programs exited
successfully with empty output. This supplies partial evidence. The
original `generator_finally` stopped at `Unavailable runtime service:
generator` on the C++-flavor producer. The original `async_delivery`
reported unsupported async results across the four flavors, including
nullable integers, and rejected the async unique result. Both installed
modes reproduced these failures with the cooperative selection active.
The focused PHS cooperative replay still passes its separate witness.

In H04 all 18 declarations rejected in each mode. Thirteen matched the
required diagnostics per mode. Five cases using
`result_or_false<?int>` rejected during specialization, before reaching
their expected field, parameter or global-storage diagnostic. A separate
valid function returning `result_or_false<?int>` exercised false, null,
and present zero. The ordinary preview envelope at `e826418d3` printed
`false|true|true` in both modes. Installed Runtime 2 rejected the same
function in both modes with `Unavailable runtime specialization:
result_or_false<nullable<int>>`. The release row remains failed.
[H03 and flavor replay](/tmp/scpp-r2-alpha-horizontal.Wu42ZP3b/replay/report.json) ·
[H04 replay and positive reduction](/tmp/scpp-r2-alpha-h04.28rPt4X5)

The installed H04 route also runs the legal return as a positive control,
paired with the same source using `result_or_bool<?int>`. The comparisons
distinguish successful absence from successful zero. Both families print
`false|true|true|true|true` in native preview Debug and Release. The installed
Wide compiler at `246204393` matches both `result_or_bool<?int>` controls,
rejects both `result_or_false<?int>` controls, and still matches thirteen
of eighteen original denials per mode. Both SDK fingerprints remain
unchanged. [Paired installed and preview observations](/tmp/scpp-r2-alpha-h04-gate.JCAABisS)

### Focused H02 carrier assignment on `a2888372e`

The original `carrier_value_arguments` fixture matched both frozen preview
emitters on installed Wide Debug and Release. The default cleanup trace,
named call and typed callback failures (`FDS`), return finalizer failure
(`UTS`), and failed reference-slot or direct assignment (`41` and `42`)
matched. Both assignments preserved the caller's prior owner. Each failing
case exited 1. The builds used verified LLVM artifacts and linked libc.
[Installed replay](/tmp/scpp-r2-h02-carriers.RL0nNErT/installed.log) ·
[Assignment checks](/tmp/scpp-r2-h02-carriers.RL0nNErT/assignment.log)

### Capability blockers recorded before the joined sparse and async fixes

The focused installed Core and Wide replays use 341 verified compiler inputs
per SDK. Their inventories remained unchanged. The table records the failures
at those checkpoints. Later fixes are qualified separately below.

| Row | Exact witness | Debug and Release |
| --- | --- | --- |
| E01 | `documents.phs` | LLVM 2 rejects `collection_assign`. [Replay](/tmp/scpp-r2-alpha-e01-status.0a_41d5e/result.json) |
| E05 | Original `SparseProbe<string,string>` direct methods | At `d4d9312ab`, the source provider requires integer keys and values. The four dense controls and the integer-pair sparse check pass. [Replay](/tmp/scpp-r2-alpha-d4d.dl1wbzcu/e05/report.json) |
| E06 | `physical` | Caller-side composed storage rejects `keep<?Wide>`. The other four original clients still pass, including the 4,120-byte managed return. [Replay](/tmp/scpp-r2-alpha-2da7.ou6lihz3/e06-status/report.json) |
| P01 | `flow_guard.phs`, `selector_model` | The paired native builds pass. Installed builds reject the variadic Element and memberwise transfer respectively. [Replay](/tmp/scpp-r2-alpha-2da7.ou6lihz3/p01-status/report.json) |
| P01 | `regex_tables` | Installed lowering rejects the closure role. The pinned preview reference lacks the Regex module for this witness, leaving its comparison open. [Replay](/tmp/scpp-r2-alpha-2da7.ou6lihz3/p01-status/report.json) |

The unchanged H02 `owner_formation` fixture matched all four Alpha
observations in each mode. The absent callable keeps stdout `ADD` and
exit 1, with the approved `empty_owner` diagnostic in Runtime 2. The
frozen preview retains `std::exception`. The installed replay records
this exact case as a scoped diagnostic difference.
[Installed H02 observations](/tmp/scpp-r2-h02-approved.ikxfeuq7/report.json)

### Focused H01 peer and numeric parity on `a2888372e`

The installed Wide stage verified all 341 compiler and generator inputs
against `a2888372e18deb32e1044673978529009a215a2d`. Its catalog is
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.
The original [peer fixture](../../../compiler/tests/compiler_capabilities/release/horizontal_peers.phs)
exited 0 with exact stdout `Rok` and empty stderr in Debug and Release.
The original [numeric fixture](../../../compiler/tests/compiler_capabilities/numeric_payloads.phs)
and its Python source matched the default output
`LRLRnan|inf|-inf|-0|-0|0|-0|0`. The original 27-argument overflow case
exited 1 with stdout `LR2` and stderr `power_overflow` followed by a
newline. Both frozen native previews matched all three observations.

Installed LLVM 2 manifests had no application native sources or adapters.
Both products selected the verified fields archive
`57d32da9c34c998e8abe0f63d54b8971fb81f557ad51d72c7509ee1e3d09485e`.
The peer binary had only libc as a dynamic dependency. The numeric binary
used libc and libm. The full H01 row remains open.

[SDK attestation](/tmp/scpp-r2-h01-peers.jfxRIxRJ/stage.json) ·
[Installed replay](/tmp/scpp-r2-h01-peers.jfxRIxRJ/final-installed.log) ·
[Native C++ comparison](/tmp/scpp-r2-h01-peers.jfxRIxRJ/cpp.log) ·
[Native LLVM comparison](/tmp/scpp-r2-h01-peers.jfxRIxRJ/llvm.log)

### Focused H02 globals and managed field writes on `e22acb03a`

The original [global writes fixture](../../../compiler/tests/compiler_capabilities/global_writes.phs)
matched the default counted-text output and all three checked failures in
installed Wide Debug and Release and both frozen native previews. The
failures preserved `changed` after the text RHS updates the global and
throws, preserved byte value `7` on range failure, and emitted no
stdout on absent numeric payload extraction. The installed app used LLVM
units for all source flavors and linked the verified fields archive and libc.

The original [managed field writes fixture](../../../compiler/tests/compiler_capabilities/managed_field_writes.phs)
matched the default trace and both protected failures in the previews.
Installed Wide initially rejected the Boolean task result at line 61.
Direct `bool` delivery now uses the existing scheduler word and separate
status. Both installed builds pass six focused cases matching the two
previews, including successful false through `await` and `async_wait`
and a replacing finalizer exception that leaves a prior true destination.
Two injected host failures in each build preserve the prior value.
The focused qualifier verifies the existing wrapper denials and checks
the installed scheduler archive and LLVM manifests.

The unchanged fixture now reaches three preparation denials for suspension
inside an expression. The blocked contexts are the text field assignment
at line 21, the owner field assignment with a conditional RHS at line 70,
and the short-circuit owner comparison at line 322. The full H02 row
remains open.

[Global writes replay](/tmp/scpp-r2-h02-global-writes.HRrzPtZx/installed.log) ·
[Boolean qualifier](../../../runtime_2/qualification/authored_scheduler/check_bool_result.py) ·
[Managed field replay and reductions](/tmp/scpp-r2-h02-global-writes.HRrzPtZx/bool-candidate.log)

### H02 short-circuit awaits and suspended field stores

The branch slice on `d4d9312ab45978196ea9ff0c8c33efa29261432a`
admits a direct integer await on the left of `===` or `!==` with an
integer literal in an if/elseif predicate. Existing branch lowering
finishes each comparison on its resume edge before choosing a logical
successor. Only the reached operand starts a child. The common frame
plan now visits the existing ops inside structured branches and lexical
regions, so each real suspension records its own active cleanup.
The comparison literal needs no saved value across suspension.

Installed Wide Debug and Release pass the original async owner-input
excerpt of [managed field writes](../../../compiler/tests/compiler_capabilities/managed_field_writes.phs)
with the stock suffix `DDDCDFGDDDFGDDX`. Six separate AND and OR traces
match the native previews, including skipped RHS work and unchanged
destination when either reached child fails. The qualifier verifies both
application LLVM units and the ordinary cooperative archive.

On the branch-only candidate, both field writes remained gated. Native previews select the
original field owner before starting the RHS child. The child can rebind
the registry without redirecting the final store. The text case keeps
counted heap text through successful delivery. The owner case completes
its awaited Boolean before evaluating the single selected constructor
or owner arm. On failure each case preserves both original field values
and keeps the registry rebind performed by the RHS child.

Removing only the field gate in a disposable compiler emits an address
before suspension which the post-resume store uses directly. LLVM
verification rejects both reduced producers for a field GEP that does
not dominate its store. The field fix needs the retained owner in a
typed frame slot and a post-resume field projection from that same
owner. This keeps the original early receiver check and ownership
cleanup while preventing re-evaluation of the registry expression.
The original installed fixture still reports the two field write
denials at lines 21 and 70 in both modes.

[Branch qualifier](../../../runtime_2/qualification/authored_scheduler/check_word_branch.py) ·
[Installed replay](/tmp/scpp-r2-h02-suspension.kpXh19kq/qualification.log) ·
[Native and field verification evidence](/tmp/scpp-r2-h02-suspension.kpXh19kq)

### H02 retained field stores across suspension

The field-store candidate starts at joined `269d7c2a648a355d44627b80ca72e9cfea6fc153`.
It captures and checks the original shared receiver before the RHS starts.
After that child and the selected arm succeed, lowering projects the fixed
field from the retained owner slot without evaluating the registry path
again. A ready-to-use field pointer is no longer carried through the
suspension. The existing typed frame and lexical cleanup hold and retire
the receiver. The original owner-field fixture also uses private frame
slots for an inline shared/weak record and the selected branch's inherited
word-only allocation scratch. These reuse their ordinary record layouts
and cleanup rules.

The complete unchanged [managed field writes fixture](../../../compiler/tests/compiler_capabilities/managed_field_writes.phs)
matches the default and both failure traces in installed Wide Debug and
Release. Five additional controls match both native previews and exercise
a rebound receiver whose last strong reference is in the suspended frame.
Its destructor observes the committed field after successful delivery.
On a child exception or permanent late host wait failure, the destructor
observes the old field exactly once and the caller sees the registry
rebind performed by the RHS child. A first-wait failure leaves the
registry and its original live receiver intact. Both installed modes
verify the complete fixture's LLVM with `opt-18` and preserve the
diagnostic gate on numeric and unique-owner field awaits.

[Installed qualifier](../../../runtime_2/qualification/authored_scheduler/check_field_stores.py) ·
[Installed replay](/tmp/scpp-r2-h02-field-store.bNFScll7/final.log) ·
[Native C++ comparison](/tmp/scpp-r2-h02-field-store.bNFScll7/native-cpp.log) ·
[Native LLVM comparison](/tmp/scpp-r2-h02-field-store.bNFScll7/native-llvm.log)

### H04 source-only false sentinel publication on `9d5eb7312`

The Runtime 2 compiler catalog now admits the exact authored
`result_or_false<nullable<int64>>` specialization from the same existing
service that admits `result_or_bool<nullable<int64>>`. The latter row and
the fingerprinted target facts remain unchanged. The regenerated frontend
registry differs by one entry. The existing lowering delivered the inner
`{i64, i64}` nullable integer and outer success/alternate fields through
the ordinary tagged return and destination pointer across two source
units. The library publishing control failed with `Unsupported export:
age` and produced no archive.

The H04 support replay recorded 18 expected denials and two successful
paired nullable sentinel returns per mode. It verified 340 compiler
inputs per SDK against `9d5eb7312e8ed48e653b748a77baf4ce18a872fd`,
both existing package catalog pins, and unchanged stage inventories. Core
was freshly installed. Wide was a private copy of the previously qualified
stage with the exact compiler inputs and the same regenerated frontend catalog.

The two-unit Core witness compared take, strict equality in both operand
orders, ordered effects, and forwarding through a finalizer directly to
the ordinary preview at `e826418d3`. Both build modes printed
`FFFF-10-2-2|ok` on success and `Ctrue` when a failing finalizer cancelled
the pending return. The latter exited with status 1 and
`division_by_zero` on stderr. The destination remained 17. Invalid
whole-result reassignment, a true sentinel, and a reference parameter
each preserved the warm executable and LLVM manifest bytes and mtimes at
rejection. After restoration the executable bytes and all LLVM artifacts
matched the prior build, with the same LLVM artifacts in a fresh build.
The restored manifest refreshed its input and inventory digests.

```sh
XDEBUG_MODE=off python3 -B runtime_2/qualification/support_replay.py \
  /tmp/scpp-r2-h04-recheck \
  --core /tmp/scpp-r2-h04-publication.aCuRlEjc/final-core \
  --wide /tmp/scpp-r2-h04-publication.aCuRlEjc/final-wide \
  --revision 9d5eb7312e8ed48e653b748a77baf4ce18a872fd --row H04 --timeout 30
```

[H04 report](/tmp/scpp-r2-h04-publication.aCuRlEjc/final-replay/report.json) ·
[Preview and installed traces](/tmp/scpp-r2-h04-publication.aCuRlEjc/advanced-candidate.log) ·
[Warm and export controls](/tmp/scpp-r2-h04-publication.aCuRlEjc/warm-candidate.log)

### Focused replay of the updates through `e6f18e17f`

On the installed WSL stage attested against `61121ae11`, the tracked
inline JSON vector replay passed in Debug and Release. It covered growth,
a late row error, trailing-byte rollback, cursor unwinding, temporary
ownership transfer, reverse row cleanup and preservation of the prior
destination. The computed cursor calls from `e0abadcaf` also matched both
expected transcripts, including producer cleanup before caller cleanup
on division by zero. LLVM verification passed on those cursor units.

Worker enum replacement from `d4b7e4f92` matched all 28 expected installed
traces across Debug and Release with active and sleep waits. The installed
launcher linked the selected worker archive and emitted the enum loads
and stores directly in LLVM. The native comparator passed the preceding
84 vector, hash and nested enum traces, then rejected the replacement
fixture before code generation with
`Unsupported scalar lowering: scpp\\compiler\\ast_index_assignment`.
The unchanged replacement fixture also fails before code generation in
both frozen previews. The corrected qualifier keeps 84 native comparisons
for the existing enum reads and 28 separate installed replacement checks.
Both groups passed on the joined `d038a02ba` compiler.
[Frozen comparator and replacement coverage](../runtime_2_worker_enum_replacement_reference.md)

[WSL stage and focused work directories](/tmp/scpp-r2-alpha-611.twkfio9g)

### G01 and G02 arity and recovery on `575d00f96`

The [installed replay](/tmp/scpp-r2-alpha-g01g02.B7lT93FJ/replay-shared/report.json)
used the original two-unit arity sources through ordinary Core Debug and
Release launchers. Both profiles attested 342 staged compiler inputs and
the SDK inventories remained unchanged. G01 matched 14 observations,
including warm and fresh LLVM unit identity after field reorder and
restoration. The caller unit changed when the declaration reordered its
fields and returned to the original LLVM identity on restoration. Every
successful build kept six unique shared definitions and no concrete
generic bodies.

G02 matched 30 observations. Each mode denied seven warm and seven fresh
builds covering a renamed declaration, duplicate binders, insufficient,
excess and omitted arguments, a late Integer constraint and incompatible
record identity. Warm rejection preserved the prior executable and LLVM
manifest. Fresh rejection published no executable. Restoring the sources
reproduced the initial executable and LLVM unit digests.

### Joined sparse and suspended field replay

At `d038a02ba`, the installed Core and Wide stages each matched 342
compiler inputs. The original managed-field fixture matched all three
frozen runtime cases through installed Wide Debug and Release. The
additional focused qualifier verified the emitted LLVM, five lifetime
controls and four host-wait faults in each mode. The receiver survives
the child’s registry rebind, and cleanup observes the old field on
failure or the new field after a successful store.

The same joined compiler passed the original `SparseProbe<string,string>`
direct-method witness and the Core allocation and lifetime qualification in
both modes. There were 148 injected allocation denials in Debug and 143 in
Release, with zero tracked live allocations remaining. The E05 replay on
`cf400ff22` also passed each dense case and integer sparse traversal. It
remains partial while the original nested text/integer field and the
remaining HashKey and access evidence are outstanding.

[Joined field and sparse witnesses](/tmp/scpp-r2-alpha-joined-d038.pRfMPuao)
· [E05 row replay](/tmp/scpp-r2-alpha-sparse.Ir8Txf1J/e05/report.json)

### Installed Element admission and budget boundaries

On `cfb3663ea`, the installed E02 and E03 routes passed all six and 16
observations respectively. Unique owners were denied as non-Copyable in
the three range families. Positive import controls and missing-module
denials covered numeric and both opaque JSON roles.

E04 passed 22 of 28 observations. The byte limit, seven other oversized
controls and the cross-unit layout edit and restoration matched. The
original budget program and the isolated oversized `buffer<Problem,128>`
both fail earlier with `Unavailable experimental buffer layout: Problem`
in Debug and Release. The oversized `SharedSlots` case fails earlier
with `needs active-case range lifetime`. These failures leave E04 open.
[Element boundaries report](/tmp/scpp-r2-alpha-joined-d038.pRfMPuao/element-boundaries/report.json)

### Joined nested sparse field

At `849f8c487`, both SDKs matched 342 compiler inputs. The E05 route
observed all 13 cases and preserved the staged inventories. The original
nested `SparseProbe<string,int>` case uses the source provider and a
32-byte descriptor-driven entry under the existing sparse header. The
three-unit Wide fixture checked whole-record copy and growth under 61
Debug and 57 Release fault injections, with eight and seven observations
of retained prior state respectively. Every injection left zero tracked
live allocations. The same executable passed in a fresh invocation.

The Core detached archive passed nine synchronous and four generator traces
per mode at the same integer-pair receipt. Rejection, archive damage and
restoration preserved or recovered both warm products. E05 still has open
HashKey and access comparisons outside these focused source and receipt
checks. [Joined E05 report](/tmp/scpp-r2-alpha-nested.Z6LGenbA/e05/report.json)
· [Managed and detached qualification](/tmp/scpp-r2-alpha-nested.Z6LGenbA)

### Additional H02 original-source results

On the isolated `06ae873a7` SDK, both modes matched every original
`carrier_value_arguments` observation, `record_references` and
`required_owner_initialization`. The two `owner_collection_storage`
and eleven `scalar_field_writes` failure observations matched in each
mode. Those two fixtures retain partial status for their silent normal
oracles.

Two native-positive cases remain. The original `owner_capture_lifetime`
stops at the shared-owner generator. A shared capture with scalar output
is also denied while its scalar-only control passes. The original
`value_move` rejects moving a `dynamic` local. Both frozen native previews
pass the original move witness, including mutation through the preserved
alias. Installed `mixed` preserves copy-on-write in the matched move
control. [H02 installed and frozen evidence](/tmp/scpp-r2-h02-source-replay.kINbZ1io)

### Published E05 key and access replay

The E05 table requires nested record and collection traversal on Core, with
Element, HashKey and access grants. Against compiler revision `114778aca`,
the [Core row report](/tmp/scpp-r2-e05-published-core/report.json) passed
42 observations in the installed Debug and Release modes. Replaying the same
route as a supplemental [Wide control](/tmp/scpp-r2-e05-published-wide/report.json)
also passed all 42. Each stage matched 342 compiler inputs at digest
`b878c4245ff007a0c242da99439ab503493b92a4287ee8a68a4877a9805c7046`,
and the input attestations were unchanged after the runs.

- The original dense Element groups and the unchanged behavior of
  [sharing.phs](../../../compiler/tests/compiler_capabilities/release/sharing.phs)
  and split-unit [owned.phs](../../../compiler/tests/compiler_capabilities/release/owned.phs)
  cover managed nested copies, forwarded and repeated key binders,
  embedded NULs, readonly observation and writable traversal. The
  owned fixture also preserves the original checked bounds outcome.
  A nested vector keyed by a shared object retains its independent
  element copy and finds the original key by allocation identity
  after the object's payload changes.
- Eleven compile denials per mode cover the missing concrete and symbolic
  key policies, incorrectly typed keyed read, write, presence and
  coalescing, writes through readonly vector, hash and nested borrows,
  and direct access to private vector or sparse storage. Each requires a
  source-located primary diagnostic and leaves no fresh executable.
- The [whole original sparse client](/tmp/scpp-r2-e05-full-original/report.json)
  also passed in Core Debug and Release through the ordinary source provider,
  with `rt2/exercise.inc` in its own unit. The E05 route separately keeps
  the original managed string/string direct-method and nested string/int
  field controls at source receipt
  `c4a7b86df57326c13761f15fcc096fb577f42d2fb01d16d116d13ec234ac0b7e`.
- The approved detached archive receipt
  `6b9ff41f528d50faa4027d9d9c0224b1f2965ae613eb45504e257dde3f2c1035`
  covers the integer pair. Nine synchronous and four generator traces per
  mode pass with publisher and provider source removed. Mismatched
  receipts and archive damage preserve the warm executable and manifest,
  and restoring the receipt recovers the same program. The receipt denies
  managed specializations. The managed sparse cases above use source
  publication. The preview [archive driver](../../../compiler/tests/compiler_capabilities/rt2/installed.py)
  also contains managed-shape archive cases. Extending the Runtime 2
  detached receipt to those shapes would require a separately agreed ABI.

These focused passes are local WSL evidence. Promotion still requires
replay at the frozen joined pin.

### Fresh installation after `82a30ad47`

Fresh Core and isolated Wide installs at joined compiler `684449c2f`
matched 342 tracked inputs against replay pin `483791390`. Both selected
target facts SHA-256
`a4674f8ddccf87af60ed98221f7e99bbbe9098cea8c1aa89f3de6fb6ce0ddd08`.
The E05 route passed all 42 published observations, and both SDK inventories
stayed unchanged.

The newly included text-record reset and clear cases matched in both
modes, including the three neighboring denials. All six signed-record
cursor cases also matched in both modes and their emitted LLVM verified.
The installed scheduler qualifier passed the integer and Boolean vector
captures with the existing allocation and wait-failure checks. The
complete suspended-field-store fixture and its rollback controls passed on
the fresh Wide install.
[Fresh installs and focused logs](/tmp/scpp-r2-alpha-684.RHx9FeKo)
· [E05 report](/tmp/scpp-r2-alpha-684.RHx9FeKo/e05-complete/report.json)

### Joined shared and weak cursors, packed dynamic move, and active-case ranges

The Core and Wide stages for `c0b9c5bdd` each matched 342 compiler
inputs. The independently qualified shared and weak witnesses preserve
producer identity, suspension, prior outputs and lifetime across
separate units. A shared capture retains the original owner across a
caller rebind. A weak capture keeps observation without extending strong
lifetime. Yielded handles own their own reference. The joined Wide weak
qualifier passed both modes, including expiry, advance and capture failure,
warm rejection and fresh recovery. The unchanged ownership corpus now
reaches the unique capture at line 142.
[Shared proof](/tmp/scpp-r2-h02-shared-rebased.muq7IV3F)
· [Weak proof](/tmp/scpp-r2-h02-weak-cursor.ltoKYNEv)

The installed Core packed-history move qualifier passed both modes and
the cross-unit rejection and recovery control. Moving a dynamic local
preserves the shared identity seen by aliases and consumes only the
moved binding. The move and copy controls made 14 requests during normal
delivery and 13 with a throwing finalizer. All 108 injected failures
left zero tracked allocations. Failed delivery kept the prior destination.
The unchanged scalar-only profile retains its Movable denial for dynamic.
[Joined qualification](/tmp/scpp-r2-alpha-c0b.aLLW9eLx)
· [Worker allocation and sanitizer logs](/tmp/scpp-r2-packed-dynamic-qualification.FydgPOak)

The SharedSlots active-case range supports extent 63 at the existing
32-byte stride and diagnoses extent 64 under the budget. The joined
qualifier passed four live scenarios and seven allocation denials per
mode on Core. The independently attested rebased Core and Wide tests
matched both frozen previews on the same live cases. The original E04
row still requires the approved Exception and compact nullable-text
paths. [E04 decisions and range proof](../compiler_capabilities/e04_inline_budget_boundaries.md)

### Joined Exception buffer and nullable-integer filter replay

At `7d50d6a7b`, the installed Core and Wide stages each matched 342
compiler inputs. The Core Exception range qualifier passed Debug and
Release at compact extents 127, 128 and 255, rejected 256, and checked
the existing wide-counter boundary at 254/255. Eight injected failures in
each mode preserved the prior live values and left zero tracked allocations.
The cross-unit witness retained the original derived root object across
buffer copy, erase, growth, replacement, rethrow and reset.

The named nullable-integer filter from `a7f75e5f2` also passed on that
installed Core stage once its qualifier selected the qualified source keys
from the actual LLVM manifest. Both modes observed 11 allocation denials
with zero tracked allocations. The prior destination survived failures at
each of the checked predicate-visit boundaries. Neighboring keyed,
closure and nullable-Boolean cases kept their expected diagnostics.
[Exact joined rehearsal](/tmp/scpp-r2-alpha-7d50.f14Q0B4m)

### E01 derived exception buffer admission on `48ccf3c48`

The installed Core SDK at `48ccf3c489b279e5936241cfec5e9b180c25b47c`
attested all 342 compiler inputs at digest
`836e56ab18a5194c4fe7583d261db74297b5afd25411920e583af64ad6b8ba91`
before and after this focused replay. The unchanged E01 `exceptions.phs`
rejects at `26:19` in Debug and Release with
`Unavailable experimental buffer layout: Detail`.

| Installed reduction | Debug and Release |
| --- | --- |
| Empty `final class Detail extends Exception {}` used in `buffer<Detail,1>` | Same admission diagnostic. |
| That type used in `buffer<?Detail,1>` | Corresponding `?Detail` layout diagnostic. |
| That type used in a `buffer<Detail>` without inline storage | Same `Detail` diagnostic. |
| Ordinary shared class `Plain` in `buffer<Plain,1>` | Construct, grow, read and reset preserve object identity. |
| Existing exact-root `Exception` and `?Exception` lifetime witness storing `Detail` objects | Passes through LLVM 2, including derived rethrow, finally, identity-bearing data and exactly-once retirement. |

Prepared `Detail` and `?Detail` are copyable shared owners with semantic
Element support. Range admission returns false for both. The fixed-slot
owner check explicitly excludes descendants of `Exception`. Both native
root forms take the earlier `type_exception` route and select
`element_shared`. The emitted root descriptor has stride and alignment
eight and uses the existing strong acquire and retire operations. The
ordinary owner also passes fixed-slot admission. The first rejection is
in `Element_Provider::require_range`, before either inline budget
calculation or LLVM emission.
[Fixed-slot and range checks](../../../compiler/04_analyze/prepare/element_provider.php:93)

Physical sizing has a separate root-only eight-byte branch. The derived
owner reports the general physical kind `exception`, which has no native
storage inventory entry. A diagnostic-only probe that directly asked for
the rejected owner's inline geometry reached that missing entry after
bypassing range admission. Ordinary client builds stop earlier at the
range check. Required and nullable derived collection admission still
needs qualification alongside preservation of the derived identity.
[Physical sizing](../../../compiler/types/physical_storage.php:39)

[Attested Core stage](/tmp/scpp-r2-e01-detail.K2W9Ylf1/attestation.json) ·
[Ordinary launcher comparisons](/tmp/scpp-r2-e01-detail.K2W9Ylf1/reduction.json) ·
[Prepared type and provider facts](/tmp/scpp-r2-e01-detail.K2W9Ylf1/prepared.json)

### Joined controlled cursor captures

The installed Wide stage attested all 342 compiler inputs at joined
`8f6d1cf20`. Both build modes passed the focus on controlled unique and
required shared captures, including named argument order, a throwing
later suffix, an already-empty unique capture, required-owner rejection
before open, and successful warm recovery. A connected unique capture
uses the existing controlled representation. An unrelated private owner
in the same function keeps direct payload allocation.

The isolated worker also verified shared and weak regression witnesses and
instrumented LLVM. A forced capture allocation failure cleaned up without
opening the frame. The unchanged H02 ownership corpus reaches
`checked_frame_replacement` at line 286 in each mode.
[Installed and frozen comparator evidence](/tmp/scpp-r2-h02-controlled-owner-cursor.cMOEs60G)

### Checked cursor frame replacement

The installed Wide stage at joined `347456667` matched all 342 compiler
inputs. Both modes passed present replacement after caller rebind, absent
required replacement, optional null, construction failure, and warm and
fresh recovery. The persistent frame keeps the prior owner live until the
staged replacement succeeds. On failure the producer finalizer runs
before retiring that owner once. The existing public owner and cursor
layouts apply. The unchanged ownership corpus now reaches
`frame_lock_value` at line 452.
[Joined replay](/tmp/scpp-r2-alpha-347.re6NFvck)
· [Frozen comparisons and sanitizer logs](/tmp/scpp-r2-h02-checked-frame-replace.14LUYZK6)

### Weak lock and shared cursor delivery

At `27c8f75281de6f1dd5def520e7d8ee867a7927b7`, the installed Wide SDK
passed the lock, checked replacement and weak-capture qualifiers in
Debug and Release. All 342 compiler inputs and the catalog were
unchanged after the replay. The lock qualifier covers an owner dying
between advances, expiry before first resume, an empty capture,
caller-held delivery, abandonment, and a throwing consumer. It also
checks warm failure and clean recovery. The lock and advance helpers
reuse the existing owner and cursor layouts and allocate no new owner.

On the isolated `4d979722b` compiler, those six cases matched both
frozen preview backends and passed ASan, UBSan and LeakSanitizer. The
unchanged H02 corpus reaches `frame_projection_byte` at line 542 on
that pin in both modes.
[Joined replay](/tmp/scpp-r2-composed-lock.KAMY6ZWN)
· [Frozen comparisons and sanitizer logs](/tmp/scpp-r2-h02-lock-value-cursor.8lXsKxHq)

### Focused generic composition and installed exports at c9fae7bb8

The installed runner attested 342 staged compiler inputs per SDK at
`c9fae7bb8546f9745b29be2139cbb96f31fc16cb`. Wide matched four original
G03 cases, including `methods/same/plus/int8` and an integer destination,
and two G04 denials with positive neighbors in Debug and Release. One
complete original G03 group passed in each mode. Both rows remain
partial under this selection. The full inventory has 4,486 G03 cases
and 32 G04 cases.

The separate Core installed generic export driver passed its source and
detached libraries, checked Integer admission, warm recovery, nullable
Exception transport and reserved nullable text hash transport in both
modes. This establishes that path on the composed candidate. The original
Preview generic record suite still has a separate member-projection gap
at `Box::replace`.

[Composition report](/tmp/scpp-r2-composed-lock.KAMY6ZWN/composition-targets/report.json)
· [Installed generic export artifacts](/tmp/scpp-r2-composed-lock.KAMY6ZWN/g05-detached)

### Composed byte and weak observer projections

The installed Wide SDK at `b6d0f0964a54f8db48f5d6e6ff8628ab8618e908`
passed direct byte and weak observer projection in Debug and Release.
Each observer read locks at its original resume point and releases the
temporary owner before delivery. An expired or empty owner leaves the
caller's previous value in place. Warm rejected edits and restoration
preserved the expected application state. All 342 staged compiler
inputs and both SDK catalogs were unchanged after the focused replay.

The exact observer comparison at `2499f8684` matched both frozen preview
backends and passed ASan, UBSan and LeakSanitizer. The unchanged H02
fixture advances to `frame_field_operators` on line 585. The direct byte
fixture matched the frozen LLVM preview. A frozen C++ code-generation
defect in the existing-destination case was isolated by a fresh iteration
binding followed by explicit assignment. Both previews matched that
control. The installed qualifier also covers the existing destination.

The composed Core SDK passed checked generic record replacement from
source and detached archives in both modes. Bad bounds and re-pinned
metadata conformance checks preserve the prior values or warm artifacts,
respectively. The original generic record suite still reaches an open
`Box::get` projection. [Replacement evidence](runtime_2_tagged_generic_record_replace.md)

On the preceding staged pin `4851f4449`, the corrected nullable-map
qualifier used the manifest's qualified source keys and passed 11
allocation denials per mode, with no tracked live blocks. It also
passed source edit, rejection, restoration and fresh LLVM comparisons.
The installed Wide nominal Boolean JSON vector check passed strict
decode, failed replacement and cursor delivery in both modes.

[Composed Core and Wide replay](/tmp/scpp-r2-observer-composed.OjIz1GXs)
· [Frozen observer comparison](/tmp/scpp-r2-h02-observer-field.raYuUDmJ)
· [Rebased nullable and JSON replay](/tmp/scpp-r2-byte-replace-rebase.98tX0au8)

### Pinned sparse cursor planning repair

Published `271b3ab02` reproduced a compiler failure in the private
sparse cursor qualifier. A pinned shared-field traversal had already
selected its collection frame. Direct scalar projection then selected
the same producer a second time and discarded one of its typed local
word slots. The missing slot raised an internal error before the
expected storage denial.

At `258da50ee3108690508394a1521041dfae2fa882`, pinned traversals retain
their existing qualified frame plan. The original sparse regression
passes four output and cleanup traces, source diagnostics for missing
capability or storage and invalid captures or key/value layouts, and
byte-identical recovery after a producer edit. The negative layout
assertion uses the source-located diagnostic also confirmed on the
pre-projection compiler `27c8f7528`. The direct-byte and weak-observer
qualifiers pass in installed Wide Debug and Release.

Both freshly published SDKs matched 342 compiler inputs per profile.
Wide publication used the existing isolated WSL development dependency
view. The preceding published pin `271b3ab02` also passed focused E04 and
H04 replay.
[Sparse and cursor evidence](/tmp/scpp-r2-sparse-fresh.BQ2Un6b3)
· [E04 and H04 report](/tmp/scpp-r2-getter-composed.szVfytoR/core-regressions/report.json)

### Numeric field effects across cursor resumes

At `7c7d94a48058e947d93c5afcf23ac5109b2e01af`, installed Wide ran
numeric field operators in Debug and Release. The qualifier covers
updates and yielded values, RHS evaluation order, receiver rebinding,
throwing RHS, missing receiver, and early abandonment. Warm rejection
and recovery preserved the expected artifacts. The pinned sparse
replay passed on the same compiler.

The independent `e094e13bb` comparison matched six traces on both
frozen preview backends and passed ASan, UBSan and LeakSanitizer. The
unchanged H02 source now reaches `frame_text_fields` on line 677.

Installed Wide JSON vector fields also passed both modes on
`258da50ee`, with 94 injected allocation denials per mode and zero
tracked live blocks. ASan and UBSan remained enabled with
LeakSanitizer disabled for this counted WSL replay.
[Composed numeric and sparse replay](/tmp/scpp-r2-pair-fields-composed.IPurHiYv)
· [Frozen numeric comparator](/tmp/scpp-r2-h02-frame-field-operators.EXNssczx)
· [JSON counted replay](/tmp/scpp-r2-sparse-fresh.BQ2Un6b3/json-vector-counted)

### Managed text field reads across cursor resumes

The installed Wide text-field qualifier at `ef5dd79c0` passed Debug
and Release. It verifies the original receiver and RHS ordering, owned
text delivery across cursor move, counted NUL bytes, missing receiver,
throwing RHS and abandonment. Warm input rejection and byte-identical
recovery passed. The pinned sparse replay also passed on this compiler.

The isolated `9dbba0afb` comparison matched seven traces on each
frozen preview backend and passed ASan, UBSan and LeakSanitizer. Two
selected text-copy allocation denials preserved the prior caller value
and committed field and retired each owner once. The unchanged H02
source now reaches `frame_text_projection` at line 689.

The E04 replay at `ef5dd79c0` passed 34 observations, including a
two-unit exact-fit inline owner of records with a nullable text field
and rejection at the next extent. The owner retains existing Runtime 2
field geometry when it grows and copies live values.
[Composed installed evidence](/tmp/scpp-r2-dict-text-geometry.lWTYJjOf)
· [Frozen text comparisons and allocation logs](/tmp/scpp-r2-h02-frame-text-fields.sfYtDw51)

The class-member regrouping at `8750d28c5` passed the 620-file PHP
style check. Installed Core Dict, installed Wide cursor text and all
34 E04 observations passed again with the same package catalogs and
342 attested inputs per SDK.
[Final E04 report](/tmp/scpp-r2-dict-text-geometry.lWTYJjOf/e04-final/report.json)

### Temporary unique text projection and cross-source callers

At `ba3862c9e`, installed Core and Wide Debug and Release passed the
temporary projection qualifier. The producer copies the field text
before retiring its temporary unique owner. The 16-byte capture-free
frame stores no owner across suspension. The qualifier checks destructor
order, throwing construction, unopened and moved cursors, and warm
rejection and restoration. The existing managed-text and sparse
qualifiers also pass.

The isolated `e189dd823` candidate matched six cases on both frozen
preview backends. ASan, UBSan and LeakSanitizer passed. Denying the
yielded heap-text copy preserved the caller's prior output, with one
destructor before the producer and caller finalizers. The unchanged H02
fixture now reaches `frame_keyed_fields` on line 731 in both builds.

The H05, H06 and H07 installed cross-source rows passed on `ba3862c9e`
with two observations each. The ordinary Wide application combines
PHP, C++, JavaScript and Python surface syntax in LLVM 2 without
application C++ compilation or fallback. Both SDK inventories were
unchanged after the replay.
[Composed cursor and cross-source reports](/tmp/scpp-r2-temporary-cursor-joined.K7McuPN9)
· [Frozen comparison and allocation logs](/tmp/scpp-r2-h02-temporary-text-projection.9KJeBGUD)

### Keyed text field delivery and the complete generic record fixture

At `17afb6171abe1e29df1e51425fbb26cb91535327`, installed Wide
Debug and Release passed the keyed cursor qualifier. The producer
stages the text key, evaluates the value, and publishes the pair after
both succeed. The isolated `fbce63ebf` producer matches both frozen
preview backends. Its injected heap-key copy denial preserves the
caller's earlier key and value, skips value evaluation and retires the
owner once. The unchanged H02 fixture reaches `frame_expired_key`.
[Composed keyed cursor evidence](/tmp/scpp-r2-bounds-notices-rebased.Q5NuNJGL/keyed-wide)
· [Frozen keyed comparator and allocator replay](/tmp/scpp-r2-h02-keyed-fields.GJLC7JqW)

The freshly installed Core and Wide SDKs on the same pin ran the full
unchanged generic record source, including appended `composed.inc`,
from source and detached archives in Debug and Release. All four
buffer diagnostics reached their language catch. Derived and foreign
controls, a detached library with an internal catch, an earlier
compatible Dict archive, counted allocation failures and warm artifact
recovery passed. Each SDK matched 342 compiler inputs before and after
the replay. [Checked buffer evidence](runtime_2_checked_buffer_bounds.md)

### Focused freeze gate refresh at b79e7a0e0

The installed Core and Wide SDKs matched 342 compiler inputs at
`b79e7a0e010f1cc825e0d259ea79e4e7dcb3edf6`. The stage inventories
remained unchanged after these replays.

- E01 passed 18 observations. The document collection assignment,
  callable Element syntax, active-case enum buffer read, and Detail
  exception layout each reject in both build modes. Provider-specific
  edit states and instrumentation also need coverage.
- E06 passed eight detached physical-export observations. Both
  `physical` builds still reject `ir_optional_record_Wide`. This is
  the remaining caller-side composed nullable record case.
- The paired P01 `flow_guard.phs` case matches the pinned native
  trace across all four invocations in each installed Wide mode.
  `selector_model` still rejects memberwise transfer and
  `regex_tables` still rejects closure selection in both builds.
  The pinned Preview for this replay lacks Regex. Other offline and
  hosted cases are outside this selection.

[E01 report](/tmp/scpp-r2-bounds-notices-rebased.Q5NuNJGL/freeze-e01-refresh/report.json)
· [E06 report](/tmp/scpp-r2-bounds-notices-rebased.Q5NuNJGL/freeze-e06-refresh/report.json)
· [Paired P01 report](/tmp/scpp-r2-bounds-notices-rebased.Q5NuNJGL/freeze-p01-paired/report.json)

### Expired-key and keyed-weak delivery

At `946c25d56b7d0725616db43d301df3394b669bfa`, the installed Wide
SDK passed expired-key and keyed-weak delivery plus the existing
weak-capture and pinned sparse regressions. Debug and Release preserve
the caller's previous key and value on failure and recover warm
artifacts after rejected edits. The keyed weak observer survives
cursor retirement while the object's strong lifetime ends at its
existing cleanup point. The composed stage retained the existing
package catalogs and all 342 compiler inputs.

The isolated `ff6de8c64` and `f5cd478ff` comparators matched both
frozen preview backends. Both passed LLVM verification, ASan, UBSan
and LeakSanitizer, including denied allocation during second-resume
key staging. The original H02 source now reaches
`frame_keyed_expired` at line 752 in both installed modes.

The installed Core derived-exception constructor and rethrow qualifier
also passed after its inspection used the manifest entry. Each mode
passed 24 injected allocation denials with zero counted live allocations.
ASan and UBSan ran with LeakSanitizer disabled for this counted replay.
[Composed keyed and sparse evidence](/tmp/scpp-r2-keyed-weak-joined.0livfADQ)
· [Frozen expiry comparison](/tmp/scpp-r2-h02-expired-key.6Y79UDuM)
· [Frozen keyed-weak comparison](/tmp/scpp-r2-h02-keyed-weak.CUkLl0xX)
· [Derived exception replay](/tmp/scpp-r2-expired-key-joined.1iMIZRvf/derived-qualified)

### Keyed delivery of an expired weak identity

At `da25941a23730a6e427509cabfe3ba891c9fb849`, installed Wide
Debug and Release passed the keyed expired-identity witness and its
keyed weak, owned capture and pinned sparse regressions. The existing
typed frame publishes the signed key and retains the original weak
identity. A second-resume error replaced by a finalizer preserves
the caller's prior pair and drains the nested cleanup. Both staged
SDKs retained their catalogs and 342 verified inputs.

The isolated `e14cb6851` compiler matched six traces on both frozen
preview backends and passed LLVM verification, ASan, UBSan and
LeakSanitizer. In that exact installed replay the unchanged H02
source reaches `frame_key_argument_failure` at line 819. The composed
Core compiler also passed all three named input transforms in Debug
and Release, with 42 allocation denials per mode, zero live blocks,
and matching warm and fresh LLVM.
[Composed Core and Wide evidence](/tmp/scpp-r2-keyed-expired-joined.fsFzbsrq)
· [Frozen expiry comparison](/tmp/scpp-r2-h02-keyed-expired.fVYUa3Ro)

### Keyed unique-owner handoff

At `979b04a83eddf9614fd32f2190d38b20126b3460`, installed Core and
Wide Debug and Release passed the keyed unique-owner handoff
qualifier. The cursor stages its key before evaluating the value call.
A failure preserves the caller's previous key and value. Written
argument order determines whether a moved owner retires before the
producer finally or the frame owner retires afterward. The installed
Wide expired-identity, owned capture and pinned sparse regressions
passed. The two SDK catalogs and 342 verified inputs were unchanged.

The independent `b7ae9c2b5` replay matched six cases on both frozen
preview backends and passed LLVM verification, ASan, UBSan and
LeakSanitizer. An injected staged-key allocation failure skipped both
call arguments, ran the finalizers and retired the unique owner once.
The unchanged H02 fixture reaches `frame_labels` at line 890 in both
installed modes.
[Composed Core and Wide evidence](/tmp/scpp-r2-key-argument-joined.cAnjLnAC)
· [Frozen comparisons and fault replay](/tmp/scpp-r2-h02-key-argument.dR6vSonO)

### Keyed text method results

Installed Core and Wide Debug and Release at `cfe9be157` passed the
keyed method-label replay. The producer preserves ordinary method
dispatch and evaluates the key method before the value method. The
composed `6c355e8ef` Wide replay also passed, along with the prior
keyed unique handoff and pinned sparse regressions. The staged
compiler and catalog inventories remained unchanged.

The independent `85494654c` run matched six traces on both frozen
preview backends. LLVM verification, ASan, UBSan and LeakSanitizer
passed. Separate failures in key and value allocation preserved the
caller pair and ordered retirement. The unchanged H02 source reaches
`packed_frame_items` at line 945 in both installed modes.
[Composed Wide replay](/tmp/scpp-r2-labels-scratch-composed.diqjmuZe/labels)
· [Frozen comparison and allocation evidence](/tmp/scpp-r2-h02-keyed-labels.RfiY2bF2)

At `5ac366ccd`, an installed P01 replay with the verified Regex-enabled
Preview capture confirmed that `regex_tables` rejects at line 158 in
both Wide modes with `Unavailable runtime service: closures`. The
same input executes four verified paths in Preview. This is a
confirmed owned callback build gap.
[Paired Regex report](/tmp/scpp-r2-key-argument-joined.cAnjLnAC/p01-regex-paired/report.json)

### Focused arity, edit recovery and collection access at 0de41e4d1

The installed runner attested 342 compiler inputs per SDK at
`0de41e4d1162db2248e1e8b5f6e975d86b0ae034`. G01 passed all 14
observations and G02 passed all 30, covering generated declarations,
warm rejection, restoration and fresh builds. E05 passed all 42
nested collection access observations on the published profile. The
SDK inventories stayed unchanged.
[Arity and edit replay](/tmp/scpp-r2-labels-scratch-composed.diqjmuZe/freeze-arity/report.json)
· [E05 collection access replay](/tmp/scpp-r2-labels-scratch-composed.diqjmuZe/freeze-e05/report.json)

### Packed word and owner cursor captures

The composed `9971df5bccca8b4cc1da2903751e91a93d231d5f` compiler
passed installed Core and Wide Debug and Release for the packed owner
cursor qualifier. Named arguments follow written order and omitted
defaults enter the existing typed frame plan. The frame retains shared,
weak and unique identity, retires captures in reverse declaration order,
and leaves an unrelated private unique on its direct-payload path.
An earlier or later capture failure leaves the frame uninitialized.
The Wide keyed labels, sparse cursor and shared scratch regressions
also passed. Both SDK catalogs and 342 verified inputs were unchanged.

The independent `75d81d53b` run matched six traces on both frozen
preview backends and passed LLVM verification, ASan, UBSan and
LeakSanitizer. Counted instrumentation observed one frame initialization
on success and zero for either staging failure. An injected in-frame
replacement failure preserved the prior yielded word and retired the
old unique before the old shared owner. The unchanged ownership source
reaches `packed_frame_text` at line 1012 in both composed installed builds.
[Composed Core and Wide replay](/tmp/scpp-r2-packed-owner-joined.n3krCXhv)
· [Frozen comparisons and counted faults](/tmp/scpp-r2-h02-packed-owner.JKu6hS0A)

### Packed text captures and nullable-byte generated writes

The composed `a14886d1b` Core and Wide stages passed the packed text
qualifier in Debug and Release. The opener moves the staged canonical
strings into the existing typed frame in written argument order. It
preserves omitted defaults and delivers an independently owned text
key. The isolated `b61de3543` run matched six frozen Preview traces
and passed LLVM verification, ASan, UBSan and LeakSanitizer. Injected
reassignment and key-copy failures preserved the last delivered pair,
and staging failures left the frame uninitialized.

The same freshly published compiler catalog admits
`result<nullable<byte>>` through the existing nullable integer service
and the existing compact byte payload. All 99 generated H01 cases
matched their original oracle in each installed build. A separate
two-unit Core witness preserved null, present zero, present 255 and
the prior destination on error. Overall H01 passed 20 of 22
observations. Its remaining two failures are the long namespace text
global in the `owned_strings` fixture, one in each mode.

At `44ac18b017306f5aaeda9f998bc60d79332bc620`, the composed Wide
stage passed packed text delivery, guarded receiver scratch and all
34 E04 observations. The untouched H02 source reaches
`packed_frame_numeric` at line 1066 in both modes. The freshly
installed threaded Core stage passed 72 mixed-width, all-word and
scalar overlay comparisons to Preview in both build and wait modes.
The staged compiler and catalog attestations cover 342 inputs per SDK.
[Fresh H01 replay](/tmp/scpp-r2-packed-text-h01.DoctHjem/h01/report.json)
· [Composed captures and R04 replay](/tmp/scpp-r2-h01-packed-overlay.l1pJqpPJ)
· [Frozen packed text comparison](/tmp/scpp-r2-h02-packed-text.2PcGfFbq)

### Packed numeric slots and selected weak observers

The packed numeric cursor uses a 72-byte frame with typed slots for
narrow integer, byte, and floating-point values. The by-reference
updates use the producer's frame slots. Six focused traces matched
both frozen Preview backends, including narrow overflow preserving the
last delivered value, signed zero, subnormal and infinite values, and
quiet NaN. The numeric qualifier passed installed Core and Wide in
Debug and Release at `3b5090f92`.

The selected observer uses an existing 32-byte frame and evaluates the
selected weak arm. Six focused traces matched both frozen Preview
backends. Instrumented loads verified that the other arm is skipped,
expired and empty remain distinct, and a failed selected arm preserves
the prior observer before ordered cleanup. Both isolated qualifiers
passed LLVM verification, ASan, UBSan and LeakSanitizer. On the
isolated `c60d6941f` compiler, the unchanged H02 ownership source
advances to `frame_yielded_owner` at line 1129 in both installed modes.

The composed `c51261377` compiler passed selected-observer replay on
Core and Wide and repeated numeric replay on Wide, in Debug and Release.
The stages have 342 verified inputs per SDK and unchanged catalog and
publication receipts.
[Composed replay](/tmp/scpp-r2-selected-joined.wiel2328)
· [Frozen numeric comparison](/tmp/scpp-r2-h02-packed-numeric.G5pVd3qy)
· [Frozen observer comparison](/tmp/scpp-r2-h02-selected-observer.i9lG00K7)

### Owned text startup and yielded field snapshots

The composed `19b7f458ace02ff137f06db4cfb5354d02319b5e` compiler
passed the original five `owned_strings` outcomes per mode and the
counted startup allocation, normal exit, and failed-entry traces in
installed Core Debug and Release. At `3433f2fa6`, installed Wide passed
all 22 H01 observations, including `nullable_results`. The runner
recognizes the four original fixtures that explicitly assert zero status
and empty streams on success. Both frozen Preview backends independently
matched all 24 executions of those fixtures.
[Startup and incremental evidence](runtime_2_owned_text_startup.md)
· [Composed H01 report](/tmp/scpp-r2-startup-snapshot-joined.86__mjhz/h01-final/report.json)

The same compiler passed the Wide yielded-owner and selected-observer
qualifiers in Debug and Release. A yielded nullable field retains the
selected child independently of the holder, and a checked read through
an absent holder preserves the caller's prior owner. The isolated
`0dc6b41b6` run matched both Preview backends, passed LLVM verification
and ASan, UBSan and LeakSanitizer, and counted no allocations inside
field snapshots. The unchanged ownership source then reaches the
separate `frame_literal_key` gate in the provider unit in both modes.

The same Core stage also passed the source and detached generic-export
qualifier, including checked Integer admission, managed returns and warm
recovery. Both stage receipts verify 342 compiler inputs and unchanged
catalog and publication data.
[Composed replay](/tmp/scpp-r2-startup-snapshot-joined.86__mjhz)
· [Frozen yielded-owner comparisons](/tmp/scpp-r2-h02-yielded-owner.g75LK6ct)

### Capture-free literal cursor keys and replay preflight

The literal-key slice uses the existing 16-byte capture-free frame and
the canonical owned-text key storage. The isolated `7ab0effa6` comparison
matched six traces against both Preview backends. LLVM verification and
ASan, UBSan and LeakSanitizer passed. Denying the final heap-key allocation
preserved the preceding counted-NUL key and value and ran nested cleanup
in order. The composed `826ca45fd` compiler passed the literal-key
qualifier on Core and Wide and repeated the yielded-owner qualifier on
Wide, in Debug and Release. All 22 H01 observations passed again. The
unchanged ownership source reaches the `frame_owner_views` body at
line 274 in both modes.
[Frozen literal-key comparisons](/tmp/scpp-r2-h02-literal-key.hrqneopY)
· [Composed replay](/tmp/scpp-r2-literal-startup-joined.xefnf6km)

The P01 runner now encodes slash-containing offline case IDs into a single
work directory name. `sequence_assignment/batch.phs` and
`structured/loops.phs` matched the unchanged pinned Preview capture in
both installed modes at `3433f2fa6`. The focused result remains partial.
[Nested-case P01 replay](/tmp/scpp-r2-startup-snapshot-joined.86__mjhz/p01-nested/report.json)
· [Freeze host prerequisites](runtime_2_r05_distribution.md)

On the preceding public `ca3f76064` candidate, the eight original H03
source/mode observations matched all ten expected executions, including
`generator_finally` and `async_delivery`. The runner still records an
independent hosted wait and worker lifecycle gap. The attested Wide stage
at `ca3f76064` also passed the instrumented wait scenarios. The ordinary
worker lifecycle evidence is from an earlier candidate. Attach these
paths to the same frozen pin during qualification.
[H03 source report](/tmp/scpp-r2-h03-joined-replay.cUP3Hf2g/h03/report.json)
· [H03 follow-up evidence](runtime_2_h03_suspension_gaps.md)

### Two owner locals behind cursor weak views

The composed `d65bc9b53` compiler passed the two-owner view qualifier
on Core and Wide in Debug and Release. The Wide stage also passed the
weak-cursor warm denial and recovery control and repeated literal-key
replay. A third owner slot supplies the denial control. Both stage
receipts verify 342 compiler inputs with identical runtime catalog and
publication data to their preceding stages.

The isolated `19ccb4bc9` compiler matched six traces on both frozen
Preview backends and passed LLVM verification, ASan, UBSan and
LeakSanitizer. Failure on the first owner constructor enters no lexical
cleanup. Failure on the second preserves the first delivered observer,
runs the active finalizer, and retires only the live first owner.
The unchanged H02 ownership source reaches `frame_weak_locals` at
line 352 in both composed installed modes.
[Composed replay](/tmp/scpp-r2-owner-views-joined.2k_k_d5e)
· [Frozen comparisons and allocation denial](/tmp/scpp-r2-h02-owner-views.qe2eCwV4)

On public `65fc5afb4`, H04 matched all 18 declaration denials and both
legal nullable-integer return controls in each Wide build mode. The
single unchanged H05–H07 cross-flavor program returned `11:1:0` in both
modes. Its four application source units have identical per-unit LLVM
digests across modes and link the verified Fields archive without
application C++ or fallback.
[H04 report](/tmp/scpp-r2-h04-exact.7fGKU7jY/latest-h04/report.json)
· [H05–H07 per-source report](/tmp/scpp-r2-h05-h07-exact.tjvyQDqc/report.json)

### Weak capture and local observer slots

The composed `ac1b5b33ec2a098d038fab1bea184f47c0ee9412` compiler
passed installed Core and Wide Debug and Release. The 40-byte frame
reuses typed slots for the captured weak observer, two weak locals and
one shared local. A temporary owner is released before its expired
observer is yielded. Failure constructing another observer preserves
the previously delivered value and runs the active finalizer. The
isolated `964062b4b` comparison matched six traces on both Preview
backends and passed LLVM verification, ASan, UBSan and LeakSanitizer,
including an injected allocation failure. The composed Wide stage
also repeated both prior owner-view and weak-delivery qualifiers in both
modes. Both stages verified 342 input files. The unchanged ownership
source now reaches `frame_unique_locals` at line 399 in both modes.
[Composed replay](/tmp/scpp-r2-weak-locals-joined.s5xrga11)
· [Frozen comparisons and allocation denial](/tmp/scpp-r2-h02-weak-locals.hkSM4P3a)

### Capability freeze blockers refreshed on `5b8e081b8`

The attested stages were unchanged after each focused replay. These
cases remain in the capability workstream.

| Row | Observed on the published candidate |
| --- | --- |
| E01 | 18 of 26 observations passed. The document collection assignment, callable Element declaration, active-case enum buffer read, and `Detail` exception buffer element still reject in both modes. [Replay](/tmp/scpp-r2-owner-views-joined.2k_k_d5e/e01-refresh/report.json) |
| E06 | 8 of 10 observations passed, including the 4,120-byte managed return. The original detached client calling `keep<?Wide>` fails in caller-side composed storage in both modes. [Replay](/tmp/scpp-r2-owner-views-joined.2k_k_d5e/e06-refresh/report.json) |
| P01 | The pinned Regex-enabled Preview reference includes the owned-callback fixture. Both installed modes still reject its callback at line 158. This replay selects `regex_tables` alone. [Replay](/tmp/scpp-r2-owner-views-joined.2k_k_d5e/p01-regex-refresh/report.json) |

### G05 independent shared export boundary at `5b8e081b8`

[G05](support_v02.tsv) qualifies ordinary synchronous, separately published
shared free functions over Element or Integer. The producer emits one
callable definition per export before a consumer exists. Its pinned interface
records ordered binders and constraints, value or readonly-reference
parameters, result binder and ordered descriptor projections. A relocated
consumer supplies the underlying descriptors and fresh destination, calls
those symbols without provider source or a caller-owned specialization,
and preserves checked failure and generation conflict behavior. See the
[descriptor export contract](../../authored_libraries.md#descriptor-based-free-functions).

On Core `5b8e081b895b257b41c8f88e8cf2b92396596c3f`, the existing
[installed generic exports qualifier](../../../runtime_2/qualification/installed_generic_exports.py)
passed source and detached leaf/relay, checked Integer admission, generation
conflict and recovery, and nullable Exception and text-hash ownership. The
principal application's exit 42 and empty streams are exact expected values.
The qualifier verified them and emitted its own success record. On that pin the
runner recorded the driver as `observed` and the row as `partial`.

A separate focused launcher check published the exact original
[`physical.py` producer](../../../compiler/tests/compiler_capabilities/release/physical.py)
before creating the client, then detached its sources. Publication
`cc30b8921190a0a07c289d6d23d137f3fb773fd890435dc32a369da29ce3bd7b`
carried one archive definition of each export in
`99e8b2ccbb779e0cf7e980e422fd9ed813f5fe923b1f69a75aad06962e916845.a`.
The receipt declared Element for `copy_ref`, `deep_copy` and `keep`, Integer
for `plus_ten`, and three ordered Element binders for `select_middle`.
`copy_ref` uses a readonly-reference operand. All five use the current
`tagged-i64` return with a fresh trailing destination. `select_middle`
published the result and Element projection for binder 1. The other four
project binder 0.

The tiny separate client exercised all five exports in Debug and Release
with its own record containing heap text and a counted NUL. The checked
Integer body served both signed `int8` and unsigned `byte`. Each mode had
one direct call to each shared symbol and two calls to `plus_ten`, with no
caller definition or specialization and no C++ or fallback. A string
argument to `plus_ten` was denied in both modes, preserved both warm
artifacts, and restored the original executable after recovery.

The exact E06 replay on the same pin published the original five exports
and accepted four of five original clients, including the 4,120-byte managed
case. The original `physical` fails before execution at caller-side
`keep<?Wide>` with `Unsupported composed storage ir_optional_record_Wide`.
This is a product gap in a semantically admitted Element layout. E06 owns
its unchanged forwarding, temporary, scratch and lifetime witness and its
separate sanitizer evidence. G05 has independent exact-pin publication,
receipt and symbol evidence. Full release support still depends on closing
the E06 product gap.

[Current G05 row](/tmp/scpp-r2-g05-audit-5b8.2ekro2vx/g05-runner/report.json) ·
[Exact producer and five-export caller](/tmp/scpp-r2-g05-audit-5b8.2ekro2vx/physical-g05-report.json) ·
[Focused publication driver](/tmp/scpp-r2-g05-audit-5b8.2ekro2vx/publish-audit.py) ·
[Same-pin original E06 report](/tmp/scpp-r2-owner-views-joined.2k_k_d5e/e06-refresh/report.json)

### H03 with pinned lifecycle qualifiers

The composed `241f623a1062c2c76b865effdc1c9861c785d831` replay passed
all eight original source observations and both lifecycle qualifiers.
The wait qualifier used Debug and Release. The worker lifecycle driver
used Debug with both active and sleep waits, including denied startup,
reuse, restoration and exactly-once joins. The report verifies the
worker and cooperative archives linked by those binaries and unchanged
Core and Wide stage attestations. An invalid Preview pin and an absent
worker receipt leave the source results available and mark the extra
inputs unavailable. The standalone worker qualifier still supports the
stock installer path.
[Composed report](/tmp/scpp-r2-active-combined-joined.qw1_wjxn/h03/report.json)
· [Qualification command and Preview identity](runtime_2_h03_suspension_gaps.md#optional-exact-pin-lifecycle-evidence)

### Unique moves within a cursor frame

The composed `f685405186e1021a70da979ba9d2091ca39fa2db` compiler uses
the existing typed 32-byte frame for the unique capture and two unique
locals. A move clears the source slot before handing over the pointer.
Only a successful acquisition replaces a live destination. The isolated
`0af841c5a` comparison matched six traces on both Preview backends, and
LLVM verification and ASan, UBSan and LeakSanitizer passed. Counted
allocation checks attributed zero allocations to the moves. Denying a
replacement acquisition preserved the caller's prior result and retired
the remaining live unique exactly once. An unrelated private unique
still used its direct payload. The composed Core and Wide stages passed
the movement qualifier in Debug and Release. Wide also repeated weak
locals and all ten H03 observations. The unchanged ownership source reaches
`frame_call_values` at line 491 in both installed modes.
[Composed replay](/tmp/scpp-r2-unique-locals-joined.jd3ukb4l)
· [Frozen comparisons and allocation denial](/tmp/scpp-r2-h02-unique-locals.KgIGNYwm)

### G05 runner gate at `0c5755c99`

A focused `--row G05` replay passed at
`0c5755c99cf826d179efc216ef3ae3e519558db4`. The runner published the
unchanged `physical.py` producer before creating the compact client,
verified the detached receipt and archive hashes, and counted one archive
definition of each shared export. The compact LLVM 2 client made six
direct calls to the five exports in each build mode, including signed
`int8` and unsigned `byte` calls to `plus_ten`. It retained a heap-backed
record value with a counted NUL and emitted no caller-owned generic body.
The same detached `plus_ten<string>` wrong-call control reported the
Integer constraint at its source location in Debug and Release, with no
executable. The existing generic export driver also passed and the stage
inventories stayed fixed.

The shared publication helper serves the separate E06 route. Its same-pin
control still matched eight original observations and reached the unchanged
`Unsupported composed storage ir_optional_record_Wide` failure in both
builds of `physical`. E06 retains that caller layout gap and the wider
lifetime and sanitizer requirements.

[G05 publication, linkage and wrong-call report](/tmp/scpp-r2-g05-runner-0c5.0o6ddi46/g05-release-witness/report.json) ·
[E06 separate control](/tmp/scpp-r2-g05-runner-0c5.0o6ddi46/e06-control/report.json)

At composed `8c83e41a6`, all six G05 observations passed with unchanged
stage attestations. The E06 control again recorded eight matches and the
two known `physical` caller-layout failures.
[Composed G05 report](/tmp/scpp-r2-unique-locals-joined.jd3ukb4l/g05-final/report.json) ·
[Composed E06 report](/tmp/scpp-r2-unique-locals-joined.jd3ukb4l/e06-control/report.json)

### Fallible calls replacing a unique cursor local

The composed `6de2b4b5703d1890933b31b1d1078a191c9aaa6d` compiler
qualifies the existing packed 40-byte frame with unique and word captures
and one local of each kind. The ordinary helper consumes the staged owner
at its written argument position. A later argument failure runs the
helper's cleanup before the cursor drains its live local. Reversed named
arguments keep the still-captured owner live through that earlier failure
point. On success the replacement uses the existing tagged owner delivery.

On isolated `e2ec46f55` the targeted traces matched both frozen Preview
backends and installed Debug and Release. LLVM verification and ASan,
UBSan and LeakSanitizer passed. The composed `51e6fa32e` replay also
passed the existing unique-local and keyed-argument controls in Wide.
The unchanged H02 ownership source reaches `frame_projection_values`
at line 537 in both composed installed builds. The earlier line 542
diagnostic came from generator declaration checking. The exact line 537
reduction also fails at `4d979722b`, which isolates the existing missing
word and Boolean projection path.
[Composed replay](/tmp/scpp-r2-frame-call-joined.1cl848ne)
· [Style-checked stages](/tmp/scpp-r2-frame-call-styled.m4vdbauz)
· [Frozen comparisons and sanitizer results](/tmp/scpp-r2-h02-frame-call-values.nNw51Cng)

### Current G03/G04 preflight

The attested SDKs at `2c0e9cd28` matched seven original G03 cases, one
complete original group, four original G04 denials and their positive
neighbors in Debug and Release. The grouped program reported ten shared
definitions and zero concrete plans. The guarded receiver and ordinary
generic record qualifiers also passed, including source and detached
`Box::replace`, checked bounds, bad-metadata rollback and recovery. The
full 4,486-case G03, 32-case G04, and 572 grouped-program inventories
remain part of the frozen replay.
[Focused report](/tmp/scpp-r2-g03-g04-ready.am1Hpgav/replay/report.json)

### By-reference numeric and Boolean cursor projections

At `61a445cbc3aa91da193c5b8a8c32472ed42bbc57` the installed Core and
Wide stages passed the projection qualifier in Debug and Release. The
existing 16-byte scalar frame makes the captured word addressable to the
ordinary helper. A yielded addition snapshots its left operand before
the factory changes the word by reference. The helper projects the
field and retires the temporary before returning to the cursor.

The isolated `badd4c0a2` run matched both Preview backends, including
the false condition and a failed second acquisition. LLVM verification
and ASan, UBSan and LeakSanitizer passed. Injected allocation failure
left the prior value at 16 after retiring the one completed temporary.
The composed Wide stage repeated the captured-owner and fallible-call
qualifiers. All 342 compiler inputs attest on both installed profiles.
The unchanged H02 ownership source reaches `frame_unique_update` at
line 633 in both modes.
[Composed replay](/tmp/scpp-r2-frame-projection-joined.9yul_fo9)
· [Frozen comparisons and allocation denial](/tmp/scpp-r2-h02-frame-projection.3amoZsUz)

The same Wide stage matched the single three-module Preview capture for
original `record_result_fields` and `parallel_numeric` cases. In each
installed mode, eight JSON and eighteen Numeric traces matched. The
focused P01 result remains partial for the full corpus and hosted cases.
[Paired P01 result](/tmp/scpp-r2-frame-projection-joined.9yul_fo9/p01-json-numeric/report.json)

### Captured unique field updates on freshly installed profiles

The composed `10ea0f0f2fbc3ab2dcd8a729f159b173b92cd579` candidate
includes the three capability commits through `3ce444bdb`. Fresh Core and
Wide installs select cooperative async and threaded workers and attest
all 342 compiler inputs. Both pass the unique-update and by-reference
projection qualifiers in Debug and Release. The unique update uses the
ordinary checked helper and selects the field destination before the
right-hand side. Preparation rejects a right-hand side that would consume
the borrowed owner.

Isolated `202edce5c` matched both frozen Preview backends, including
retirement after a throwing right-hand side, retained caller output,
and the invalidating-expression diagnostic. The isolated run passed LLVM
verification, ASan, UBSan and LeakSanitizer. The unchanged ownership source
reaches `frame_owner_conditions` at line 803 on the composed stage in
both modes. The historical keyed-transform qualifier
passed Core Debug and Release with zero live blocks on its counted
allocation denials. Wide repeated the 52 JSON and Numeric P01 comparisons
against the pinned Preview capture. The refreshed E01 and E06 counts
remain 18 of 26 and 8 of 10, with the same four E01 failures and the
same `keep<?Wide>` caller-storage failure in both modes. Stage attestations
were unchanged after replay.
[Fresh installed evidence](/tmp/scpp-r2-capabilities-unique-joined.SqsjeC5C)
· [Frozen unique-update comparisons](/tmp/scpp-r2-h02-frame-unique-update.CIxXkEWq)
· [E06 sanitizer preflight](runtime_2_e06_sanitizer_audit.md)
· [Disposable switch rehearsal](runtime_2_r01_r02_switch_rehearsal.md)

### Lazy owner conditions with a retained cursor alias

At `f89bda63c31e11b38223a57aa40e71cf26c543e5` the composed Core
and Wide stages passed the owner-condition qualifier in Debug and Release.
The existing 32-byte typed frame retains a shared alias and one condition
word across resumes. The ordinary condition helper short-circuits the
unselected callable. A failure from the selected callable leaves the
last delivered value in place and releases the active alias. The isolated
`9744d4bb4` traces matched both Preview backends, with LLVM verification
and ASan, UBSan and LeakSanitizer passing. The composed Wide stage also
passed the existing captured field-operator qualifier. The unchanged
ownership source reaches `frame_method_values` at line 869 in both modes.
[Composed replay](/tmp/scpp-r2-owner-conditions-joined.gs_rv625)
· [Frozen comparisons and sanitizer results](/tmp/scpp-r2-h02-frame-owner-conditions.mJlUNrHA)

Focused P01 replay on the same attested stages matched all four
`flow_guard.phs` traces per mode. `selector_model` still requires
memberwise transfer and `regex_tables` still rejects the owned callback
in both installed modes. Both cases use pinned Preview captures.
[Selector and flow report](/tmp/scpp-r2-owner-conditions-joined.gs_rv625/p01-selector-flow/report.json)
· [Regex report](/tmp/scpp-r2-owner-conditions-joined.gs_rv625/p01-regex/report.json)

H03 repeated all eight source observations and both lifecycle qualifiers
on the composed stage. The report verifies the linked cooperative and
worker archives from the newly published provider stage. Both SDK
attestations remained unchanged after replay.
[H03 report](/tmp/scpp-r2-owner-conditions-joined.gs_rv625/h03/report.json)

### Cursor virtual dispatch with an addressable captured receiver

The composed `0e31a447469d7a1eb802ca5fd1a65e98f1272d5a` compiler passed
the method qualifier on Core and Wide in Debug and Release. The existing
24-byte frame retains a narrowed shared alias across resumes. The
ordinary helper protects the chosen virtual receiver before the
by-reference argument can replace the capture. Nullsafe calls skip their
arguments for an absent receiver. Selected-argument failure preserves the
previous result and retires the held owners in order. The isolated
`9ce6682a` matched six traces on both Preview backends, with LLVM
verification, ASan, UBSan and LeakSanitizer passing. The composed Wide
replay also passed the owner-condition and weak observer projection
qualifiers. The unchanged ownership source reaches `frame_interface_values`
at line 886 in both modes.
[Composed replay](/tmp/scpp-r2-frame-method-joined.io3rqvii)
· [Frozen comparisons and sanitizer results](/tmp/scpp-r2-h02-frame-method-values.Q1IYfypW)

The R01 carrier and unwind replay on the prior `6ad912994` compiler
passed all six fixtures and 37 nullable-place outcomes in each mode.
[R01 artifacts](/tmp/scpp-r2-owner-conditions-joined.gs_rv625/r01-refreshed)

The reusable E06 sanitizer helper reproduced the exact provider archive
from the fresh `10ea0f0f2` replay before creating a separate instrumented
archive. `physical_large` passed Debug and Release with address checks.
The default leak phase returned unavailable in the WSL harness because
LeakSanitizer could not attach. The helper also rejected the unmatched
`physical` case before creating an instrumented output directory.
[ASan results](/tmp/scpp-r2-frame-method-joined.io3rqvii/e06-asan/report.json)
· [Leak-phase result](/tmp/scpp-r2-frame-method-joined.io3rqvii/e06-leak-default/report.json)
· [Replay instructions](runtime_2_e06_sanitizer_audit.md)

### Interface dispatch from a retained cursor capture

The composed `3f62229032792592fe53bfbf77a67b04e1c3ad8d` compiler
passed the required-interface qualifier in installed Core and Wide Debug
and Release. The 16-byte frame retains the required shared capture and
the ordinary helper dispatches via the existing interface slot lookup.
Releasing the caller's owner before resume leaves the cursor's receiver
live. A throwing method after argument evaluation preserves the last
result and retires the captured owner once. The isolated `0a4f84283`
comparison matched both Preview backends, passed LLVM verification,
ASan, UBSan and LeakSanitizer, and checked abandonment, unopened cursors
and recovery after a rejected edit.

The composed Wide stage repeated the virtual and nullsafe method and
weak-lock qualifiers in both modes. Stage manifests verify all 342
compiler inputs with the prior runtime catalogs and archive receipts.
The unchanged H02 ownership source reaches `frame_observer_states`
at line 894 in both installed modes.
[Composed replay](/tmp/scpp-r2-frame-interface-joined._dwsx793)
· [Frozen comparisons and sanitizer results](/tmp/scpp-r2-h02-frame-interface-values.ZGdlnbcb)

On public `2badd2dd0`, the separate original H02 applications
`owner_collection_storage`, `required_owner_initialization` and
`record_references` matched seven ordinary launcher observations in each
mode, including four expected ownership failures. All six application
bundles use LLVM 2 and require only libc dynamically.
[H02 neighbor report](/tmp/scpp-r2-h02-neighbors.VHjBCEvX/report.json)

The composed `3f6222903` stages passed the six E02 `Copyable` denials and
all sixteen E03 module and capability visibility observations. Stage
attestations remained unchanged after the replay.
[E02 and E03 report](/tmp/scpp-r2-frame-interface-joined._dwsx793/constraint-imports/report.json)

### Weak observer states and the owned closure gate

The composed `abf930c3918cef411f665d95d20090f8c10fcaf5` compiler
passed the weak-observer state qualifier in installed Core and Wide Debug
and Release. The 16-byte typed frame keeps the weak capture. Each checked
lock retires the temporary strong owner before publishing the branch
result. The isolated `468e8e43d` comparison matched five traces against
both Preview backends, including empty capture, expiry before first
resume, release after a live yield and unopened retirement. LLVM
verification, ASan, UBSan and LeakSanitizer passed. The composed Wide
build also passed the interface-dispatch qualifier in both modes.

The original H02 ownership application clears cursor preparation and
both installed modes reach `watch_later` at line 49. It requires an
escaping Boolean closure that retains a weak capture. The current build
rejects that closure before execution.
[Composed replay](/tmp/scpp-r2-frame-observer-states-joined.nfv1h8rv)
· [Frozen comparisons and sanitizer results](/tmp/scpp-r2-h02-frame-observer-states.nIRsmYa7)

The H02 runner recognizes explicit successful silence for
`scalar_field_writes` and `owner_collection_storage`. Both original
fixtures assert successful exit with empty streams after their source
checks. Both Preview backends and installed Debug and Release matched
all 30 executions of these two sources.
[Silent-success report](/tmp/scpp-r2-h02-neighbors.VHjBCEvX/status-policy/report.json)

At `55cd50073` the complete installed H02 source row matched 32 of 34
observations. The two failures are the same `watch_later` closure in
Debug and Release. All other source cases and the generated assignment
and alias states passed. Both stage attestations remained unchanged.
[H02 row report](/tmp/scpp-r2-frame-observer-states-joined.nfv1h8rv/h02-row/report.json)

### Wide callback publication after the managed-call batch

The fresh Wide installer at `896e85933` rejected the established Regex
renderer field `function<string(vector<string>)>` during publication.
The shared managed-call check introduced by `19290e566` also requires the
compact layout policy. Regex publication previously admitted the canonical
vector signature through its compiler-selected collection identity.
`33780ab44` uses that existing check and the ordinary signed-key hash
check alongside the newer managed value call path. The text-keyed text hash
keeps its scoped Regex admission.

The capability branch published equivalent admission in `7cb67632d`.
The joined branch uses that published repair. The local `33780ab44`
revision supplies independent installer and focused callback evidence.
The rebased `fec473e57` also passed fresh ordinary Core and Wide
installation with all 342 compiler inputs attested. Its Wide stage
repeated the four original lexical Regex modes and all 29 direct callback
allocation denials.
[Fresh rebased SDKs](/tmp/scpp-r2-weak-closure-current.dQEGZY8R)

Fresh Core and Wide installs at `33780ab44` passed and verified all 342
compiler inputs with cooperative async and threaded workers selected.
The new inline-filter qualifier passed Core Debug and Release, with 126
counted allocation denials per mode, zero live blocks, and matching warm
and fresh LLVM. Wide passed all four unchanged lexical Regex callback
modes and the direct callback's 29 allocation denials. The composed
`6dbb69658` stage still reproduces P01's separate owned Regex callback
rejection in both modes. Its E01 and E06 counts remain 18 of 26 and 8 of
10. Both stage attestations were unchanged after replay.
[Failed installer log](/tmp/scpp-r2-capabilities-observer-joined.1511p3G7/wide-stage.log)
· [Fresh corrected SDKs](/tmp/scpp-r2-capabilities-observer-fixed.tgyjPIrl)
· [E01 and E06 report](/tmp/scpp-r2-weak-closure-joined.5wmj1f4l/e01-e06/report.json)
· [P01 report](/tmp/scpp-r2-weak-closure-joined.5wmj1f4l/p01-regex/report.json)

### Escaping Boolean closure with a weak capture

The composed `6dbb69658b180fc26bba47b0e5981f225dd7c636` compiler
passed `watch_later` in installed Core and Wide Debug and Release.
The ordinary owned environment stores a retained weak handle and the
ordinary tagged invocation pins the callable for the duration of the
call. The closure distinguishes empty from expired and keeps its weak
identity after the caller's copy is cleared. The isolated `2ef67464f`
comparison matched five traces against both Preview backends, with
LLVM verification, ASan, UBSan and LeakSanitizer passing. A denied
replacement allocation preserves the prior callable, retires staged
values, and leaves zero live allocations. The unchanged ownership source
now reaches the separate stored callable with a by-value weak argument
at line 90 in both installed modes.
[Composed replay](/tmp/scpp-r2-weak-closure-joined.5wmj1f4l)
· [Frozen comparisons and allocation denial](/tmp/scpp-r2-h02-watch-later.aCvh9MpE)

### Stored callable with a by-value weak argument

The composed `10d9fd87b14610c458ad838b9289530f0c8f0c83` compiler
qualifies a capture-free Boolean callable with a by-value weak owner
argument. The caller stages a weak snapshot in the existing owner slot
and the indirect entry receives that slot by address. Clearing the
callee's copy preserves the original weak observer. The isolated
`7d6220755` comparison matched seven normal and throwing traces against
both Preview backends and installed Debug and Release. LLVM verification,
ASan, UBSan and LeakSanitizer passed. Replacement allocation denial
preserved the previous callable and left zero live blocks in both modes.

The composed qualifier passed on both Core and Wide in Debug and Release.
The unchanged H02 ownership application now reaches the capture-free
consuming unique callable at line 98 in both installed modes.
[Composed replay](/tmp/scpp-r2-weak-predicate-current.z9rubznm)
· [Frozen comparisons and allocation denial](/tmp/scpp-r2-h02-stored-weak-predicate.zJAoO3PH)

### Stored callable consuming a unique owner

The composed `0bc210301a52c19bda587fdf40978ce6ccf7cc74` compiler
passed installed Core and Wide Debug and Release. The capture-free
callable uses the existing controlled unique pointer and tagged indirect
result. The call consumes the staged input once. An empty input moves
successfully. A throwing body before or after a move leaves the prior
caller destination in place and runs the active cleanup. The qualifier
also verifies warm rejection and recovery. The composed Wide stage
repeated the by-value weak predicate qualifier in both modes.

The unchanged H02 ownership application now reaches the writable
reference-return call at line 103 in both modes.
[Composed replay](/tmp/scpp-r2-owned-unique-joined.nszz4tkm)
· [Frozen comparisons](/tmp/scpp-r2-h02-owned-unique-callable.b1C99sEO)

At isolated `853189cf4`, the six traces passed LLVM verification,
ASan, UBSan and LeakSanitizer in both modes. Normal and empty handoffs
counted two acquisitions and releases, replacement counted three, and
opening a replacement callable counted four. Denying acquisition four
preserved the original callable and retired the three acquired values.
All counted cases ended with zero live allocations. The direct private
control retains its raw-payload emitted IR and observed destructor trace.
[Audited allocation and sanitizer log](/tmp/scpp-r2-h02-owned-unique-callable.b1C99sEO/target-verified.log)

On public `c46471a54`, G05 repeated all six independent publication and
linkage observations. H03 repeated all eight source observations and both
pinned lifecycle qualifiers. Both reports verified unchanged Core and
Wide stages.
[G05 report](/tmp/scpp-r2-weak-predicate-current.z9rubznm/g05-current/report.json)
· [H03 report](/tmp/scpp-r2-weak-predicate-current.z9rubznm/h03-current/report.json)

### First owned callback failure in the original P01 Regex fixture

The installed Wide stage at `c46471a54aac7a056c4f4bc5faa89c3a95cd8d3e`
attested all 342 compiler inputs at digest
`2754115d4cdf12770a4fb744eca722a85f0984ab58835bf16c73f5329bd16444`
before and after this focused replay. It selects Regex publication
`fd522cf8abdf30bcc0cdf36f64778c339777cbb6f48fbdafbe101718c8803983`.
The ordinary Debug and Release builds of the unchanged `regex_tables`
source and manifest stop at `main.phs:158:12`, on the returned lambda in
`owned_rule()`, with `Unavailable runtime service: closures`.

| Scratch reduction | Installed Debug and Release |
| --- | --- |
| Capture-free factory with the same numbered-row signature and ordered Regex table | Builds and prints `held`. |
| Exact original `RuleToken` and `owned_rule()` with a one-entry Regex table | The returned lambda gives the same `closures` diagnostic at line 7. |
| Exact original factory and direct callable invocation without Regex selection | Same factory diagnostic. |
| The original `new RuleToken()` passed to an ordinary `shared<RuleToken>` parameter | Prints `7\|D`, including authored retirement. |
| Escaping factory and one-entry Regex table with only `struct RuleToken` changed to `class RuleToken` | Prints `heldD`, including retirement after the table releases the owner. |

The prepared original capture has type `shared<RuleToken>`, is by value,
and has a retained shared slot. Its underlying declaration kind is
`structure`. Its callback identity is the published numbered row
`function<string(vector<string>)>`, with a by-value vector snapshot and
string result. The ordinary Regex table export takes a readonly table,
readonly subject, word limit and flags, and a writable count. The capture-free
control actually calls this `ordinary-v2` export and emits a tagged callback
entry with output, row and environment addresses. Its application manifest
contains no C++ or fallback. The installed Regex table also invokes the
class-capture comparator through the existing transport.
[Installed export source](../../../runtime_2/regex/callback_table.phs:74)

Preparation leaves `regex_capture_snapshot` unset for the struct. The same
prepared owner kind and callback signature with a class payload set the
snapshot fact. The current snapshot check admits shared or weak class
and interface payloads. The struct therefore reaches the ordinary owned
closure fallback's `closures` service check before environment emission.
This identifies the first limitation on the unchanged fixture. The
separate table copy, mutation, and retained extraction checks remain
part of the required original replay.
[Snapshot preparation](../../../compiler/04_analyze/prepare/prepare.php:6523) ·
[Owned closure admission](../../../compiler/05_backend/lowering/callables.php:629)

[Attested Wide stage](/tmp/scpp-r2-regex-owned.kS7YqisH/attestation.json) ·
[Ordinary launcher reductions](/tmp/scpp-r2-regex-owned.kS7YqisH/reduction.json) ·
[Prepared struct capture](/tmp/scpp-r2-regex-owned.kS7YqisH/prepared-shared-escape-with-regex.json) ·
[Prepared class capture](/tmp/scpp-r2-regex-owned.kS7YqisH/prepared-class-escape-with-regex.json) ·
[Class control replay](/tmp/scpp-r2-regex-owned.kS7YqisH/class-probe/report.json)

### Current arity and retained rejection replay

Public `de880156d59d9a483f333faf5e0e58768fceded6` passed all
14 G01 and 30 G02 observations in installed Core. The cases cover
valid generic arity, rejected declarations, retained outputs, restored
source and fresh build equivalence. Both SDK attestations remained
unchanged.
[G01/G02 report](/tmp/scpp-r2-owned-unique-joined.nszz4tkm/arity-edits/report.json)

### Independent H02 callable reductions

On public `c46471a54`, the writable-reference and inferred unique factory
reductions match the `VD` trace in both frozen Preview backends. Runtime 2
matches their direct named controls in installed Debug and Release. The
stored writable unique reference fails at invocation, while the inferred
zero-argument unique factory fails closure admission. The unchanged
`check_closure_defaults` reduction passes `DADB` in both backends and
both installed modes. Its omitted weak and shared arguments also pass
in separate installed controls.
[Frozen Preview report](/tmp/scpp-r2-h02-callable-audit.NbhTZV9J/native-report.json)
· [Installed report](/tmp/scpp-r2-h02-callable-audit.NbhTZV9J/installed-report.json)

### Writable unique reference and lexical factory in H02

The named adapter and owned invocation reuse the origin-0 validator for
the writable unique reference. LLVM 2 keeps the returned address in a
private pointer spill and returns the original caller slot. The reference
address itself carries no owning retain or release. A rebind through the
alias changes only the original slot, and a throwing target preserves
the prior state. The independent `15de38da4` witness matched both Preview
backends and installed Debug and Release, with LLVM verification,
ASan, UBSan and LeakSanitizer passing.
[Reference comparison](/tmp/scpp-r2-h02-owned-unique-reference.7EQs8I3p)

The capture-free zero-argument unique factory uses the existing lexical
entry and tagged unique result. The independent `f36212004` witness
matched both Preview backends, including omitted owner defaults, normal
delivery, and failure followed by retry. The combined Core and Wide
replay passed in Debug and Release. Failure before delivery retired the
partial owner and preserved the prior destination through `finally`.
[Factory comparison](/tmp/scpp-r2-h02-callable-audit.NbhTZV9J/factory-candidate)
· [Combined factory replay](/tmp/scpp-r2-lexical-unique-factory-joined.j4l3udul/factory-replay)

At `62fa2132e46c5db45d2d562d3c7ab0161b6b4894` the complete H02 row
passed all 34 observations with unchanged SDK attestations. The exact
original `owner_capture_lifetime` case contributed eight executions in
each mode. Its successful output and all seven failure traces matched
the frozen oracle, including exit status and diagnostics.
[Complete H02 report](/tmp/scpp-r2-unique-reference-joined.o_x3wx7i/h02-row/report.json)
· [Independent original ownership replay](/tmp/scpp-r2-h02-owned-unique-reference.7EQs8I3p/combined-runtime-evidence.json)

### H02 on freshly staged capability metadata

The rebased `1ea676951a7d2b7bad3077c1f1d02ae310abff6b` passes all
34 H02 observations on fresh Core and Wide installs through the
capability batch ending at `df06b1248`. Both SDKs verified 342 compiler
inputs and the regenerated platform metadata. All 16 original ownership
executions matched the frozen oracle again. The new shared-value,
shared-key and composed collection reset controls passed ten Core
observations in Debug and Release. The tests verify empty publication
before retirement, alias visibility and preservation of the held copy.

The same staged candidate still has four original E01 failures (18 of 26
observations passed), the E06 `keep<?Wide>` failure (8 of 10 passed), and
the P01 owned Regex callback rejection at line 158 in both modes. Stage
attestations remained unchanged after each support replay.
[Fresh staged evidence](/tmp/scpp-r2-h02-capabilities-joined.VNDxJnN0)
· [H02 report](/tmp/scpp-r2-h02-capabilities-joined.VNDxJnN0/h02/report.json)
· [E01 and E06 report](/tmp/scpp-r2-h02-capabilities-joined.VNDxJnN0/e01-e06/report.json)
· [P01 Regex report](/tmp/scpp-r2-h02-capabilities-joined.VNDxJnN0/p01-regex/report.json)

### E01 owned callable storage and admission on `4208b0217`

The original `callable.phs` is byte-identical to the E01 fixture. The
ordinary installed Core SDK still rejects its two `buffer<function<int()>>`
declarations in Debug and Release. A direct named nullary call, a scalar
buffer, and signed unary callable vectors and string-keyed hashes pass.
The nullary vector and hash controls independently reject during type
resolution. The baseline stage attestation still matches all 342 compiler
inputs and the original package receipts.

A diagnostic Core SDK was republished through `runtime_2/stage.sh` with
one generator-template change that grants `owned_callable_element` to
`buffer`. With that grant, the minimal named callable survives growth,
readback and reset in both modes. Its LLVM manifests have no native or
support sources, bindings, helper calls or adapters. The unchanged
fixture advances to the nullary vector declaration at line 52. This
isolates the absent buffer grant from the separate signature restriction
on ordinary source vectors and hashes.

The fixture's buffer-only prefix exposes a further lowering boundary.
The receiver-capturing nullary lambda at line 23 requires the unavailable
`closures` service. Minimal scalar and receiver nullary captures both
reproduce it even outside collections, while a scalar unary capture runs.
A complete fix must cover the nullary call and owned environment lifetime
in addition to admitting the container slots. The diagnostic grant was
used only in the temporary SDK.
[Debug and Release observations](/tmp/scpp-r2-e01-callable.jZ6rnHNu/final-results.json)

### E01 active-case managed enum ranges on `3fda0f577`

The byte-identical `enums.phs` still fails at the `attach` parameter
`buffer<Reading,2>` in installed Core Debug and Release. Minimal fixed and
heap buffers and the installed authored hash all give the same missing
active-case range lifetime diagnostic. A direct `Reading::Pair` local
retains its receiver after the source owner leaves scope, reads the
receiver's value, and destroys it exactly once when replaced by `Idle`.
The direct trace is `43[D]` in both modes.

Scalar payload ranges pass growth, replacement and readback. The existing
single text-slot plan also passes growth, copy, replacement and reset with
heap-backed text, one empty case and two single-string cases. An additional
empty case rejects, as do an integer case mixed with a string case and a
single owner case. The common range check explicitly limits managed enum
admission to the qualified text-slot shape. General range support requires
lifetime operations that follow each active case's settled layout, including
owner release and independent copies across replacement and growth.

All ten original and reduced cases agree in Debug and Release. The six
successful manifests use LLVM alone. The 342-input Core stage and package
receipts match before and after the replay.
[Installed observations](/tmp/scpp-r2-e01-enum.RAcitFvb/results.json)

### E01 document buffer insertion on `0706ee3f0`

The byte-identical `documents.phs` still fails in installed Core Debug
and Release with `runtime_2 unsupported instruction collection_assign`.
The original prefix through `$r->other=$a->text` passes. Extending it
through `Slots::send<int>` reproduces the failure. A source-local direct
buffer insertion reproduces it with one record and one `text_builder`
field, and the same buffer can grow while empty. A generic integer store
passes. The reduction does not require the shared generic call chain.

Matched record buffers with `string_parts_builder` or ordinary `string`
fields pass insertion, growth, readback and reset in both modes. Common
record field copy can emit `collection_assign` for an initialized native
field. The LLVM 2 builder branch handles that opcode for
`string_parts_builder` and accepts `error_assign` and move-replace for
both builder types. The one-field insertion isolates the unsupported
text-builder copy case from nested collection publication and generic
specialization. The original fixture still needs replay after the copy
operation is implemented and its ownership behavior verified.

The Core stage and package receipts match after replay. The SDK used for
this run already includes the seven capability backlog commits through
`df06b1248`. [Call chain and direct probes](/tmp/scpp-r2-e01-documents.g4Zz2ePi/shared-results.json)
· [Matched storage controls](/tmp/scpp-r2-e01-documents.g4Zz2ePi/storage-results.json)

### E01 document builder field copy on `3d5632130`

LLVM 2 routes initialized text-builder field copies through the existing
builder transfer. That transfer acquires an independent copy before
replacing the destination. The source fixture and preparation policies
are unchanged.

The unchanged `documents.phs` passed through the freshly staged Core
launcher in Debug and Release. All four LLVM units per mode passed LLVM
verification, with empty native-source, support-source, helper-call,
binding and adapter inventories. The exact support replay reports 20 of
26 observations, up from 18. The callable, enum and derived exception
fixtures still fail in both modes. Besides the fresh Core, the report
attests a copy of the previous Wide SDK with the sole changed compiler
input applied. Both 342-input stage receipts remain unchanged after replay.
[Installed E01 report](/tmp/scpp-r2-e01-document-fix.IlE1X7gM/e01/report.json)

The original fixture released every tracked block after each of 259
injected allocation failures in each mode. The same fixture passed
ASan, UBSan and LeakSanitizer on success and at the first, midpoint and
last denial. A separate document replacement witness released every
tracked block after each of 37 allocation denials per mode, including
six replacement denials that preserved the prior destination and the
source's full text and part count. Successful replacement published both
new fields.
[Original allocation replay](/tmp/scpp-r2-e01-document-fix.IlE1X7gM/original-qualification.json)
· [Instrumented replay](/tmp/scpp-r2-e01-document-fix.IlE1X7gM/original-sanitized.json)
· [Replacement rollback](/tmp/scpp-r2-e01-document-fix.IlE1X7gM/replacement-qualification.json)

### E01 derived exception buffer storage on `4c8dfa291`

Runtime 2 uses the existing eight-byte strong-owner Element slot for
required and nullable derived Exception handles. Preparation selects the
same retain and retire provider as for root handles. The source type and
dynamic exception identity remain available through generic copies, typed
catches and ordinary field reads. Preview storage is unaffected by the
Runtime 2 policy gate.

The original `exceptions.phs` passed through freshly staged Core Debug
and Release with trace `[D][D!`. The original checks required and nullable
derived slots, growth, replacement, generic return, identity, typed catches
and marker retirement. The focused E01 replay observed 22 of 26 cases.
The original callable and managed enum fixtures still reject in both build
modes. Both 342-input SDK attestations were unchanged after replay. The
Wide copy carries the exact compiler changes over the prior staged packages.
[Installed E01 report](/tmp/scpp-r2-e01-derived-fix.vK1VYTjv/e01/report.json)

LLVM verification passed all four original units in each mode. All 25
allocation denials per mode released every tracked allocation. ASan, UBSan
and LeakSanitizer passed success and denials 1, 12 and 25. An oversized
`buffer<Detail,256>` was rejected and preserved the warm executable,
manifest and LLVM before recovery. Restoring the source recovered the
same executable and all four LLVM units in each mode and matched fresh
builds. Republishing the manifest updated its input and inventory digests.
[Allocation replay](/tmp/scpp-r2-e01-derived-fix.vK1VYTjv/original-qualification.json)
· [Instrumented replay](/tmp/scpp-r2-e01-derived-fix.vK1VYTjv/original-sanitized.json)
· [Warm and fresh replay](/tmp/scpp-r2-e01-derived-fix.vK1VYTjv/warm-qualification.json)
