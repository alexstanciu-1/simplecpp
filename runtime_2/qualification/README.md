# Runtime 2 promotion checks

Doc Status: supporting

Freeze independent expectations in a full checkout before changing candidate code.
Keep the generated file outside both installations. The replay needs only Python,
the frozen file and a staged compiler. Use [the installation instructions](../README.md)
for each compiler. The baseline uses the R2-15 tree. Use dev002 for complete runs.

```bash
q=runtime_2/qualification
python3 -B "$q/inventory.py" "$work/static"
python3 -B "$q/replay.py" freeze "$work/cases.jsonl"
python3 -B "$q/replay.py" run "$work/cases.jsonl" "$baseline" "$work/before"
python3 -B "$q/replay.py" run "$work/cases.jsonl" "$candidate" "$work/after"
python3 -B "$q/replay.py" compare "$work/before/report.jsonl" "$work/after/report.jsonl"
```

For focused local checks use a fresh destination and pass a regular expression,
e.g. `--select '^module\.'`. A run collects all observations, including failures.
Comparison reports transitions and fails on lost successes, incorrect admissions,
crashes, timeouts, invalid native output or semantic mismatches. Remaining
diagnostics still require review. The harness distinguishes the native build
from execution and uses observed diagnostic classes to triage earlier failures.
It cannot determine parser versus preparation ownership from every message.

Run `replay.py run MATRIX SITE DEST --launcher` to exercise the staged public
`scpp build` command and its installed catalog. This profile verifies the LLVM
manifest and generated source digests, rejects native source and helper inputs,
and checks the executable's dynamic dependencies. Compare launcher reports
against the same profile when measuring changes.

The release group stages the existing capability fixtures with their original
module requests, plus the arity client. A rejection of a module leaves its entire
body untested. Focused witnesses exercise smaller independent contracts. Expected
rejections never count as successful executions. Inventory references include
guards and annotations. Missing explicit mentions can still use a shared path.
Use the separate integrated runner for sanitizers, libraries and incremental tests.

The numeric transport check replays the cross-unit preview scalar fixture,
five narrow-width arithmetic cases, and opaque `uint64` storage through the
installed launcher. Use a staged SDK with target metadata and canonical text.

```bash
python3 -B "$q/numeric_transport/check.py" "$stage" "$work/numeric-transport"
```

Run the checked and numbered regex check in a fresh stage with canonical text
published and the local PCRE2-8 development archive available. It publishes
the provider, checks both ordinary launcher profiles and verifies recovery
after a damaged engine archive.

```bash
python3 -B "$q/regex/check.py" "$stage" "$work/regex"
```

Run `replay.py run MATRIX SITE DEST --select '^text\.(split|join)$' --fields`
in a separate output directory to exercise the optional installed source package.
This uses the frozen sources and expected output. Keep this supplemental result
separate from ordinary collection-only coverage.

Use a fresh stage with target metadata and the text archive to qualify the private CSV
row formatter. This check publishes the five formatting arities in a disposable
ordinary archive, detaches its sources and exercises the preview bytes and control
diagnostics without activating the I/O module.

```bash
python3 -B "$q/csv_row/check.py" "$site" "$work/csv-row"
```

The worker record parity check builds the published fixtures against a
prepared native C++ checkout and runs the same cases through an ordinary
installed SDK. It publishes the selected worker archive in a copy of the
fresh stage and detaches its sources before building the consumers.

```bash
python3 -B "$q/workers_threaded/check_record_parity.py" "$stage" "$work/record-parity" \
  --native-checkout "$native_checkout" --native-archive "$native_checkout/build/clang/libscpp_runtime.a"
```

Use the same qualifier with `--point-padding` to build the full published
Point harness with both worker wait policies. It also checks the PHP padding
constants, all three argument counts, binary fill, and the exact diagnostics
and preserved destination for invalid padding in both installed profiles.

```bash
python3 -B "$q/workers_threaded/check_record_parity.py" "$stage" "$work/point-padding" \
  --native-checkout "$native_checkout" --native-archive "$native_checkout/build/clang/libscpp_runtime.a" --point-padding
```

The named static dynamic qualifier compares three source units with native
C++ in Debug and Release. It checks a shared null-defaulted slot, whole-value
replacement, failure rollback, and final retirement with allocation denials.

```bash
python3 -B "$q/boxed_json/static_check.py" "$native_checkout" \
  "$native_checkout/build/clang/libscpp_runtime.a" "$work/static-dynamic"
```

The computed static qualifier runs the published fixture in both installed
profiles and native C++. It covers saved keys across RHS replacement,
append and checked write-back, plus missing-leaf and null-root failures.

```bash
python3 -B "$q/boxed_json/static_computed_check.py" "$native_checkout" \
  "$native_checkout/build/clang/libscpp_runtime.a" "$work/static-computed"
```

The explicit boxed record qualifier compares casts written in PHP, Simple C++
and JavaScript against native preview. It checks nested records, dense vectors
of records, failed schema edits, and allocation rollback in Debug and Release.
Use a stage installed with `--boxed-sdk` and add `--sanitize` for AddressSanitizer
and UndefinedBehaviorSanitizer with leak detection.

```bash
python3 -B "$q/boxed_json/record_export_check.py" "$stage" "$native_checkout" "$work/record-export"
```

The indexed record qualifiers compare lexical copies, assignment into an
existing record, and replacement of a live vector element against native
preview. The replacement check always counts allocation denials. Use
`--sanitize` to run it with sanitizers as well.

```bash
python3 -B "$q/record_vector_copy/check.py" "$stage" "$native_checkout" "$work/record-copy"
python3 -B "$q/record_vector_copy/assignment_check.py" "$stage" "$native_checkout" "$work/record-assignment"
python3 -B "$q/record_vector_copy/replacement_check.py" "$stage" "$native_checkout" "$work/record-replacement"
```

The installed R01 replay uses the existing carrier and nullable-place
oracles. Run it against a stage installed with `--boxed-sdk`.

```bash
python3 -B "$q/r01_fixtures.py" "$stage" "$work/r01-fixtures"
```

The boxed dispatch qualifier runs the published mixed interface call in
native C++ and both installed profiles. The heap-backed case checks sender
isolation, a throwing implementation, and allocation denial through the
caller's checked cleanup.

```bash
python3 -B "$q/boxed_json/dispatch_check.py" "$native_checkout" \
  "$native_checkout/build/clang/libscpp_runtime.a" "$work/boxed-dispatch"
```

Run the isolated sparse storage check with a fresh stage and canonical text
published. The check prepares the existing `SparseProbe` provider body with
private linkage, exercises tombstone traversal, reuse, checked reads, copy and
relocation, and verifies rejection through the ordinary service gate. It also
verifies that the trusted path requires a qualified physical element layout.

```bash
python3 -B "$q/sparse/check.py" "$stage" "$work/sparse"
```

Run the sibling check to exercise checked sparse cursor traversal in the same
staged compiler. It compares a private snapshot with a pinned shared field
across removal, slot reuse, relocation, abandonment and a failed byte delivery.
The installed launcher check then publishes the source provider in a fresh
stage, runs those traces through normal debug and release builds, and checks
receipt, service, source and ownership rejection. The detached check copies the
fresh stage, relocates the published provider without its publisher or seed,
and verifies that a valid ordinary archive cannot fill the same runtime role.

```bash
python3 -B "$q/sparse/check_cursor.py" "$stage" "$work/sparse-cursor"
python3 -B "$q/sparse/check_detached.py" "$stage" "$work/detached-sparse-cursor"
python3 -B "$q/sparse/check_installed.py" "$stage" "$work/installed-sparse-cursor"
```

After the source provider has been published, check ordinary synchronous
sparse `foreach` across separate application source units. The check covers
private snapshots, alias mutation through a const view, checked output, and
warm publication rollback. Pass `--sanitize` to repeat both allocation paths
under ASan and UBSan with counted allocation denial.

```bash
python3 -B "$q/sparse/check_synchronous.py" "$stage" "$work/synchronous-sparse"
```

The archive qualifier publishes the detached sparse provider in a disposable
SDK, removes the publisher and seed, relocates the installation, and runs
both traversal fixtures. It checks that invalid receipts preserve both warm
products. With `--sanitize`, the allocation probe instruments the emitted
provider IR before linking it with the consumer witnesses.

```bash
python3 -B "$q/sparse/check_archive.py" "$stage" "$work/sparse-archive" --sanitize
```

Run the private JSON document reader check from a fresh staged compiler with
target metadata and canonical text published. The test publishes an ordinary
proof archive and removes its sources. It checks malformed UTF-8 against
Python's strict decoder, and verifies raw number spans, quoted string bytes,
duplicate decoded keys, diagnostic paths, syntax offsets and nesting limits.
The draft witness checks parent indices, direct child order, and node views
that retain the old document across replacement. Accessor witnesses check
object order, scoped member lookup and failed destinations. The diagnostic witness checks
detail replacement, reset and retention. On dev002, use `--sanitize` to inject
draft and diagnostic acquisition failures and verify the prior document stays live.

```bash
cd "$site"
python3 -B "$checkout/runtime_2/qualification/json_document/check_lexical.py" "$work/json-lexical"
```

Run the Linux x86-64 filesystem snapshot check in a fresh stage with canonical
text published. It installs the optional filesystem archive, detaches its
sources, and links the ordinary compiler output with a C fault witness. The
witness checks argument order, exact errors, bounded reads, descriptor retirement,
and rollback during acquisition and extraction. Pass `--native-reference` with
a directory containing the matching preview fixtures at `native-out/run` and
`native-fail-out/run` to compare each ordinary trace and the preview's allocation
diagnostic.

```bash
python3 -B "$q/filesystem_snapshot/check.py" "$stage" "$work/filesystem-snapshot"
```

Run the Linux filesystem reservation check with a fresh stage and canonical
text published. It verifies source-detached archive delivery, distinct
concurrent claims, pathname ownership, and faults on both sides of result
publication. Pass `--native-reference` with the matching preview executable
to replay its reservation and allocation traces.

```bash
python3 -B "$q/filesystem_stage/check.py" "$stage" "$work/filesystem-stage"
```

The separate binary64 qualification uses the emitted stream fixture from the
installed checks. It replaces only the test entry point to supply exact bit
patterns. The generated writer and its actual provider execute normally.
Python supplies independent shortest digits. The oracle compares fixed and
scientific spelling lengths including exact large integral values. The test
includes exponent transitions, both parities, decimal powers, special values
and a seeded sample. Use `--smoke` for the focused check.

```bash
python3 -B "$q/binary64.py" "$work/verification/binary64_stream"
```

The installed JSON checks produce a separate `json-binary64-stream` fixture.
The same driver exercises its linked archive against classic general format
with 17 significant digits and observes the checked error path for nonfinite
values.

```bash
python3 -B "$q/binary64.py" "$work/json-verification/json-binary64-stream" --json --smoke
```

Use the installed mixed-language division fixture for an independent raw-word
cross-check. This links the emitted units into a disposable shared library
and calls the actual functions with their normal direct scalar return ABI.
The oracle covers signed-word floor, modulo, true division, truncating and
floor floating remainder, exceptional cases and signed zero. Pass `--smoke`
to run the small set locally.

```bash
python3 -B "$q/quotients.py" "$work/verification/division_words"
```

For the cross-unit acquisition sweep, use the staged integrated runner's
output directory. Run this after the integrated checks, outside timed runs.

```bash
python3 -B "$q/rollback.py" "$work/verification" --sanitize
```

The driver redirects allocator calls only in temporary copies of emitted IR.
One counter spans all units, including the text provider. The control must
reproduce the original executable bytes on stdout. Each injected acquisition
must fail with the expected diagnostic and return with zero outstanding blocks.
Use a fixture name and `--smoke` for the first and last failure only. Scope
the sweep to successful programs whose allocations are all mandatory. This
supplements the semantic checks that assert exact partial output.

Count current program artifacts from either the replay directory or the staged
verification directory. This inspects the manifest and checks digests before
counting. It deliberately omits stale IR, sanitizer rewrites and library
internals. Aggregate counts sum across programs, including repeated clients.
Use per-program rows for scaling comparisons. The concrete count identifies
the compiler's private generic function symbols. Other ordinary method
definitions still require inspection. Visibility copies are separate from
owned shared definitions. Text bytes are included in total IR.

```bash
python3 -B "$q/artifacts.py" "$work/after" "$work/after-artifacts.jsonl"
python3 -B "$q/artifacts.py" "$work/verification" "$work/suite-artifacts.jsonl"
```

Run `python3 -B binary64.py SITE/verify/precision_stream --grouped` for the
same words at three precisions. The independent Decimal oracle rounds half
away from zero using exact digits beyond the shortest fixed decimal.

To qualify the opt-in process RSS package, start with a fresh stage whose
metadata and canonical text have been published. The check copies that stage,
publishes and activates the process archive in the copy, and uses the public
PHP roles with the provider source detached. It checks host ordering and
partial-scan behavior, flag effects, missing and malformed packages, and the
separate libc-only link plans.

```bash
python3 -B "$q/process_peak_rss/check.py" "$site" "$work/peak-rss"
```

### Receive the reviewed Alpha archives

Use the clean qualification checkout and an existing empty run directory
for the SDK inputs. Supply the full product and qualification revisions
and both archive hashes from the reviewed handoff.

```bash
python3 -B "$q/freeze_receivers.py" "$run" \
  --product "$product" --qualifier-revision "$qualifier" \
  --core "$core_archive" --core-sha256 "$core_sha256" \
  --wide "$wide_archive" --wide-sha256 "$wide_sha256"
```

The receiver publishes both relocated SDKs and `stage-attestation.json`
after checking the archive bytes, profile, compiler, authored inputs and
release notices. Run the installed replay against
`$run/installed/Core SDK/simplecpp` and `$run/installed/Wide SDK/simplecpp`.

### Replay the frozen support matrix on dev002

Use the reviewed Preview corpus and H03 Preview tree with their independently
recorded hashes. The hosted suites need an X display and the local Curl,
MariaDB and FastCGI prerequisites. Use fresh directories for the ordinary
report and both instrumented companions. Keep the clean default CTest
run at `ctest --preset default -j24`.

```bash
evidence="$run/installed-evidence"
mkdir "$evidence"
xvfb-run -a -s '-screen 0 1280x720x24 -nolisten tcp' bash -c \
  'exec python3 -B "$@" --display "$DISPLAY"' bash "$q/support_replay.py" \
  "$evidence/full-support" --revision "$product" \
  --core "$run/installed/Core SDK/simplecpp" --wide "$run/installed/Wide SDK/simplecpp" \
  --composition-jobs 24 --sanitize --timeout 1200 \
  --service curl --service mysqli --service fcgi \
  --p01-reference "$preview_corpus" --p01-reference-sha256 "$preview_corpus_sha256" \
  --h03-preview "$h03_preview" --h03-preview-sha256 "$h03_preview_sha256" \
  --e01-lifecycle-work "$evidence/e01-lifecycle" --e06-sanitizer-work "$evidence/e06-sanitizer"
```

G03 records the exact projection inventory matched in each mode. The frozen
Preview pin and the reviewed Runtime 2 pin both require the complete per-case
inventory. Review any new fingerprint against the recovered Preview inventory
and the emitted LLVM before qualifying it.

Keep the final sealed report, both companion receipts, and the observation
and command logs. The matched benchmark preflight consumes the full
passing support report together with the default, installed and frontend
gate records. It verifies the installed SDK trees against the receiver
attestation and records both reviewed archive hashes with the benchmark
inputs.

Run `rt1_native_inventory.py` with `--require-companions` for the
release gate so unresolved native libraries fail the phase while
retaining the JSON inventory.

### E01 installed provider, edit, and allocation evidence

Use an exact Core/Wide stage pair from the selected product commit. To qualify
the E01 row, request a separate lifecycle output directory outside the
SDK and replay trees. The lifecycle command covers all thirteen originals in
both builds, with leak checking, and may need a higher command timeout.

```bash
python3 -B "$q/support_replay.py" "$work/e01-original" \
  --core "$core" --wide "$wide" --revision "$revision" --row E01 \
  --e01-lifecycle-work "$work/e01-controls" --timeout 1200
```

The runner seals the ordinary report before running the lifecycle companion.
It accepts a passing companion only for the same product, exact Core stage,
ordinary receipt and full observation set. The closing report includes the
companion's receipt path and SHA-256. With the lifecycle option omitted, the
ordinary E01 route remains partial.

The companion verifies that the installed vector and hash sources match the
candidate and that each called shared method has one owned definition in its
provider unit. It checks the original generic body counts, exception-buffer
calls, physical owner widths and declaration denials. The budget check
rejects 256 slots for the Runtime 2 layout with eight-byte Exception
fields. The installed provider fault checks use the
canonical text input and its seal, a correctly repinned but incompatible text
input, and the required collection source on a private SDK copy. The
frozen Preview provider archive and fixed symbol role checks remain
part of the original Preview replay.

Failed warm edits and provider failures compare bytes and mtimes of the
ordinary executable, generated LLVM, native objects and build receipts.
After correction, restored and fresh products are compared separately.
The sanitizer check verifies the emitted LLVM, copies its units, and relinks
with the same verified installed archive inputs. Archive inputs remain
unmodified. ASan, UBSan and LeakSanitizer run by default. Allocation denials
must leave zero outstanding allocations. The focused vector assignment must
preserve the prior destination when either of its last two acquisitions
fails.

To replay only individual controls on an existing ordinary report, pass its
independently recorded SHA-256 and the original Core stage. Keep the report
and its ordinary build tree together. For example, on an ordinary report
containing the original managed case:

```bash
python3 -B "$q/e01_qualification.py" "$work/e01-focused" \
  --core "$core" --revision "$revision" --replay "$work/e01-original/report.json" \
  --replay-sha256 "$replay_sha256" --case managed --mode debug \
  --warm-group identity --sample
```

The focused receipt remains partial. If LeakSanitizer cannot attach on the
host, its status is `leak-check-unavailable`. An explicit
`--no-leak-check` runs the other checks and also retains partial status.
