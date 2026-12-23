# Runtime replacement and language compatibility, G4A–G4F

Doc Status: planning

The reference is `08af731cd` on `codex/unified-generics`. The installed SDK
is opt-in. The production selection stays unchanged pending review. The
window runs from 2026-12-22 19:51:54 UTC through 2026-12-23 03:51:54 UTC.
Performance and the G4.H hash comparison remain separate.

## Review criteria

Follow calls from source admission through lowering, both emitters, linking,
execution and cleanup. Cross each provider backend with both consumers,
including applications compiled without the original provider sources.
For supported operations check diagnostics, values, failure states, argument
effects, aliasing and lifetime. Include edit, removal, recovery, clean builds,
sanitizers and independent applications that exercise a single helper.
Keep the existing preparation and lowering architecture. Record any new
source or architectural decision separately and continue other work.

| Stage | Responsibility | Integrated status |
| --- | --- | --- |
| G4A | Resolve runtime declarations against the canonical applied arguments | All 9 typed query and 2 keyed join overloads reached both emitters and passed on 4 SDK pairings |
| G4B | Compiler-created values, carrier lifetime, packs and suspension | 47 boundary probes agree, including two intentional preparation failures |
| G4C | Pin and activate optional module subsets | Twelve enabled modules, partial profiles, removal and recovery |
| G4D | Replace native boundaries with shared projections | Query, map join, filesystem, process, callback and regex projections exercised |
| G4E | Independent application coverage across preparation, emit and links | 137 standalone clients and 21 compatibility programs passed in six configurations |
| G4F | Integrated qualification and switch decision | Keep opt-in. 127 of 148 projects run across both providers. 21 remain blocked by Element |

## Switch review

The final [fixture replay](runtime_g4_fixture_runtime.md#full-inventory) joins
emission and execution by project name and release pins. Of 127 common
projects, 61 actually use a typed vector or hash. The rest are controls.
Across projects each production consumer exposed 118 vector and 109 hash
type objects. Each SDK combination exposed the same 227 as applied records
and zero native collection identities in the inspected source surface.
The scanner examined 27,120 production and 29,112 installed AST type facts
per configuration. These counts describe the selected source trees. They
cannot establish that every runtime helper is independent of native code.

The main switch decisions, in order, are

1. Establish safe relocation for records with observable destruction, or
   agree on a different contract for their storage. A requirement to accept
   existing programs rules out silently narrowing Element. In disposable
   copies, removing authored destructors let all 21 cases run in six modes.
   The [diagnostic inventory](runtime_g4_fixture_emission.md#integrated-inventory)
   identifies 20 direct record cases and one nullable payload.
   Those controls helped isolate the cause. They also exposed a native
   lifetime gap for records with vector members, fixed in `01629a4ba`.
   Removing the destructors changes program behavior. None of these 21
   modified projects counts towards qualification.
2. Decide how to distribute or build the [retained frontend's private
   dependencies](#distribution-boundary-for-the-retained-frontend). An
   ordinary installed application cannot supply arbitrary link flags.
3. Keep the distinction between exported exceptions and guard failures.
   A future private unit mixing both needs a binding that distinguishes
   the two at each throw. The current standard guard-only units work
   within the existing contract.
4. Republish the opt-in SDK when validating this branch. Older collection
   packages lack the checked initializer operation. Review the remaining
   default-suite drift and exception sanitizer qualification separately.

There are also differences in the opposite direction. The SDK supports
async boolean and floating vector parameters that ordinary lowering still
rejects. Native literal construction also lacks the nested layouts used by
[`optional_maps.phs`](../../../compiler/tests/compiler_capabilities/standard_collections/optional_maps.phs).
The new test uses an independent output oracle in all four installed
combinations. Adding native type-pair implementations solely to serve as
an oracle would duplicate the shared implementation.

The intervening checkpoints below are chronological. Initial refusals and
diagnostics identify what was investigated. Later verified outcomes supersede
them. Ordinary record permissions, public buffer errors and the production
provider selection are unchanged.

### Publication, linking and implementation counts

The isolated builders produced identical release pins and byte-identical file
sets on a second publication in another directory, 385 files for C++ and
386 for LLVM. Instrumented archives contain diagnostic paths, so the two
sanitizer publications had different checksums. Compare their behavior.

* Each provider exported 23 collection methods with three private helpers.
  The one-, four- and eight-layout probes emitted four, sixteen and
  thirty-two call sites, respectively. All used four distinct operations
  with zero typed copy or drop hooks. The forwarding probe still emitted
  four concrete client functions on every pairing. Keep that distinction
  when estimating how code volume changes with nesting.
* The overload lookup in
  [collection_io.php](../../../compiler/04_analyze/prepare/collection_io.php)
  resolves the canonical application and rechecks the selected parameter.
  This still depends on a published binding. It does not derive arbitrary
  native adapters from `Element`.
* Nested access saves selectors in evaluation order and reacquires interior
  addresses when the owner might have changed. The [guard tests](../../../compiler/tests/compiler_capabilities/standard_collections/guard_modes.py)
  cover short-circuiting before a missing inner key, key evaluation that
  invalidates an earlier lookup, and separate presence and truth.
* The final 38-group replay covered collection access, standard providers,
  optional modules, worker grants, callbacks and control cases. In addition
  the 28 boxed census cases and the 137 independent applications passed in
  all six configurations. These are overlapping suites, not a count of
  distinct language features.

### Default build on dev002

The clean default tree was built with the root presets and rechecked with
`ctest --preset default -j24` after regenerating the checked-in authored
string include. It passed 979 of 986 in 123.47 seconds. The reference
passed 978. Isolated string publication now passes. Two ownership probes
and `native_qualification_cache` passed separately with the private libc++
include path unset. They invoke ordinary Clang with its default library,
and a forced libc++ search path mixed two header sets.

Four baseline failures remain after those reruns.

* `compiler_style` reports 449 findings, down from 460. Comparing paths and
  messages without line numbers found zero additional occurrences.
* `generator_parity`, `runtime_family_contract` and `scalar_contract` differ
  from the frozen snapshots. In separate disposable captures the reference
  and integrated generator produced identical records for 54, 129 and 19
  cases. The first 54 include 17 admissions and 37 rejections. Runtime and
  scalar validation also exercised 244 and 537 expected rejections. Both
  versions passed their CLI and negative checks. No baselines were updated.

The three isolated provider export checks passed in 3.46 seconds for hash,
4.33 for vector and 3.08 for carriers. They remain in the default suite.
Application performance, allocator spacing and the G4.H hash comparison
remain separate from correctness qualification.

### Change size and integration

The implementation through `c6eeaad5b` compared with `08af731cd` touched
405 files. In a zero-context Git diff without rename detection, pair a
removed line and an inserted line in each hunk as one changed line.
Unmatched lines count as additions or removals. The documentation row
ends before this final report. Moved code can count in both directions.

| Area | Files | Added | Changed | Removed |
| --- | ---: | ---: | ---: | ---: |
| Compiler and PHS mirror | 131 | 3,981 | 785 | 942 |
| Tests | 162 | 9,743 | 395 | 225 |
| Runtime and SDK | 71 | 4,051 | 123 | 2,064 |
| Build and generator | 12 | 159 | 25 | 93 |
| Samples | 17 | 9 | 47 | 0 |
| Documentation | 12 | 1,670 | 0 | 0 |

Two examples show which decisions belong to each stage. Preparation
guards overload selection with the exact canonical argument in
[`Collection_IO::select`](../../../compiler/04_analyze/prepare/collection_io.php).

```php
$binding = $group->by_arity[$arity][$native::class] ?? null;
if ($binding === null || $binding->parameters[$group->argument_index] !== $native) return null;
```

The [lowering branch](../../../compiler/05_backend/lowering/collections.php)
accepts a presence word or place. Missing and live paths are shared
across entry types.

```php
if ($present instanceof scalar_place) $present = $this->function->load($present);
$this->function->instructions[] = new lowered_branch('eq', $present, 0, $done, $live);
```

The coordinator owned application identity, link and guard behavior,
cross-provider verification and integration. Separate worktrees covered
module publication, storage and suspension, and differential tests with
targeted repairs. Independent testing exposed cases that emission alone
missed, including duplicate-key effects, reference returns and leaked
temporary owners. Parallel work helped overlap independent build and
review queues. There is no serial control run for a speedup estimate.

## Baselines and initial gaps

* The initial 77 direct distinct signatures include 8 already mapped signatures,
  11 query and map joins, 2 filesystem results, 3 process inputs and 53 regex
  signatures. This denominator excludes boxed data, indirect fields, overload
  families synthesized outside the registry and callback-only dependencies.
* The 137-case independent corpus passed in full on both production consumers.
  Before integration, 56/137 C++ and 55/137 LLVM clients passed for either
  provider. Each pairing had 69 missing headers, 3 missing names, 7 source
  failures and 2 or 3 unresolved symbols. No completed run disagreed on output.
  A direct split inside a join exposed an archive ordering dependency otherwise
  hidden by application use of the vector methods. Both installed linkers now
  rescan the group, with the link plan included in incremental invalidation.
* The default reference run on dev002 passed 978/986. The eight failing tests
  were isolated_string_publication, compiler_style, compiler_list_initialization_ownership,
  compiler_keyed_initialization_ownership, generator_parity, runtime_family_contract,
  scalar_contract and native_qualification_cache. Separate host configuration from
  repository drift before drawing conclusions. The expanded module build also
  exposed older native frontend examples using result presence and extraction
  conventions that no longer prepare.
* A writable nullable vector reference such as
  `function change(?vector<int> &$v):void { $v = null; }` differs between profiles.
  Automatic review declined an edit broadening nullable record parameter modes.
  Do not broaden ordinary record permission as a side effect of collection work.
* The initial variadic pack edit was declined under the agent's initial scope.
  Preserve the published pack eligibility and avoid introducing a second argument
  evaluator. Track this separately from suspension and worker storage.

## Integrated checkpoints

* At `d80e304aa`, the [standalone census](../../../compiler/tests/compiler_capabilities/standard_collections/census.py)
  passed all 137 programs on both production consumers and on each of four
  installed provider/consumer pairings (822 builds and executions). Every
  installed observation matched its production exit, output and diagnostic.
  The corpus covers selected scalar text and typed collection operations.
  It does not measure optional module or boxed compatibility.
* Scalar text and builder programs passed in PHP, C++ and JS syntax across
  all four installed pairings, including ASan and UBSan. The scalar result
  fixture passed on all four with both normal and instrumented links. The
  separate 40-signature production sweep admitted 37 cases. The three
  boolean payload/sentinel collisions remain disallowed. Reusing the prepared
  native return slot fixed forwarding a string with either boolean sentinel.
* At `f76fa5cf3` the module gate covered scalar paths, ordered scan, binary
  read/write, snapshot failure, staging, timestamps and PHP sentinel wrappers.
  It passed all four pairings, including instrumented links, source edits,
  module removal and restoration, fresh output comparison and stale pins.
  See [process boundaries](collections_g4_process_audit.md) and
  [suspension and packs](collections_g4b_boundaries.md) for separate checks.
* By `e688cb298` the configured SDK also exposed filesystem locks, pins,
  stamps, I/O streams, Unix sockets, CSV writing, datetime and eight regular
  expression functions. The optional module test passed all four instrumented
  pairings with the selected PCRE2 artifact. The stream check compares CSV
  bytes directly, including CRLF and NUL. The terminal program still selects
  the ordinary provider by default.
* [Process checks](../../../compiler/tests/compiler_capabilities/standard_collections/processes.py)
  passed all four pairings on dev002, including ASan, UBSan and no-op rebuilds.
  Preparation now supplies the constructor binding used by lowering. Captured
  and interactive processes use the same synchronous argument view as the CSV
  writer. A later argument may mutate the list, so the prepared input snapshot
  must survive until launch. Process output and handle results survive ordinary
  forwarding. Fragment parsing retains a vector inside its published return
  record and remains outside this module profile.
* The optional regex provider uses the production numbered collector. The
  caller supplies its inner record layout for a table of lists. The standalone
  row, column, order, replacement, failure and retained-copy fixtures passed
  all four installed combinations with ASan, UBSan and incremental recovery.
  The same run passed stream tests, JSON documents and scalar encoders. The
  production flag-dependent and named variants need separate admission tests.
* Flagged numbered captures share the production PCRE2 visitor and generated
  binding plan. Twelve additional overload signatures cover single captures,
  matrices and both fixed orders for three cell representations. Offset split
  is a separate producer. All four SDK pairs passed the module suite with
  sanitizers. The expanded production compiler_regex_native test passed after
  moving the typed visitor. Byte positions, missing and empty cells, negative
  start, invalid patterns, retained snapshots and long captures are exercised.
* The keyed output bridge now calls the published map insertion and lookup
  methods. Each input and result projection is bound independently, including
  list-to-map filters and nested named rows and columns. The
  [capture matrix](../../../compiler/tests/compiler_capabilities/standard_collections/regex_matrix.py)
  covers 36 writable capture operations in 40 arrangements. Both ordinary
  emitters and the four installed library/client combinations passed on
  dev002. The four installed tests also passed ASan and UBSan. Separate grouped
  checks cover reentrant replacement counts, key order, duplicate group names,
  empty matches, invalid patterns, snapshot retention and offsets. These
  observations concern typed outputs. Boxed outputs need a separate provider.

## Integrated checkpoint at b60710cce

The observations above are chronological. The later checks supersede the
initial limitations on packs, nullable references, process fragments, named
regex captures and boxed output. Production still selects native collections.

* The process profile now projects the read-only parameters field through
  the installed list contract (`8b5586bfe`). [Process tests](../../../compiler/tests/compiler_capabilities/standard_collections/processes.py)
  cover retention after close, long parameter storage and denial of direct
  writes. Boxed CLI, JSON, regex, query and diagnostic output reuse checked
  boundary projections. Curl, MySQLi and GTK profiles have separate pins.
  MySQLi checks cover compilation, linking and offline behavior. The GTK
  tests run headless. Neither establishes a live service or desktop session.
* Twelve partial module combinations passed with 48 incremental checks.
  The [callback matrix](../../../compiler/tests/compiler_capabilities/standard_collections/regex_callbacks.py)
  passed 43 cases on both native consumers and four installed pairings.
  Rewrites, typed and boxed match delivery, callback state and exception
  handling are distinct from checking that an entry point links.
* The published collection identity now carries the existing permissions for
  nullable borrows, callback and interface parameters and returns. The change
  preserves ordinary record restrictions. The [nullable place replay](../../../compiler/tests/compiler_capabilities/standard_collections/nullable_places.py)
  ran 37 modes including key and RHS effects. The [worker and suspension
  checkpoint](collections_g4b_boundaries.md) records the frame and segment
  restrictions. High-bit unsigned words retain all bits in keys, values and
  traversal. This does not enable unsigned arithmetic.
* An observer test reproduced a 128-byte leak in an LLVM scalar-returning
  function that temporarily owned a shared record. The cleanup planner now
  releases outermost guards on return or escape and retains local handler
  prefixes. Both emitters passed the strict sanitizer success path. The
  exception tests on dev002 use the documented libc++abi allocator mismatch
  workaround only on processes that need it.
* [Static collection properties](../../../compiler/tests/compiler_capabilities/standard_collections/static_collections.py)
  use the prepared literal operations and compact field layouts. Four SDK
  pairings passed cross-unit reads, writes, nested snapshots, teardown and
  sanitized execution. Changing the constant, removing the populated
  initializer and restoring it produced the same emitted files and runtime
  results as clean builds. No-op rebuilds skipped linking.
* [Fixture emission](../../../compiler/tests/compiler_capabilities/standard_collections/fixture_emission.py)
  passed 57 of 78 projects in all six configurations. All 78 emitted under
  both native consumers. The other 21 require Element evidence for records
  with authored destruction or their enclosing values. Moving such a value
  cannot introduce extra observable destructor calls. Keep the relocation
  requirement intact until that proof exists.
* Executing the duplicate-key modes of hash_nested_fields exposed a
  discrepancy hidden by emission and the success path. Native typed literals
  evaluate their inputs, then reject duplicate keys. The installed surface
  test expects replacement. Track this separately from ordinary indexed
  writes, which must continue to replace.

### Typed map initialization

Resolved the duplicate-key discrepancy using the production evaluation and
failure contract. Republish the opt-in SDK to include insert_initial. The
provider now has 23 shared exported methods and three shared private helpers,
with zero concrete provider methods. See [runtime replay](runtime_g4_fixture_runtime.md).

### Executable builtin coverage

At `f0c5cc57d`, the installed profiles emitted 253 of 310 independent
builtin probes. Both profiles reject 57 cases. The native reference emitted
134, with another 43 blocked at preparation and 76 at lowering. No native
success was lost. The [grouped runtime check](../../../compiler/tests/compiler_capabilities/standard_collections/builtin_runtime.py)
executes the 253 installed cases in four programs per pairing. All four
pairings passed release, ASan and UBSan on dev002. The oracles check size,
presence, membership, emptiness and transform counts. Separate mutation
and traversal checks verify contents, effects and ordering.

The SDK replay after typed literal validation passed all 137 applications
in each of six configurations. All 47 boundary probes agree across both
profiles, including the two expected preparation failures.

### Distribution boundary for the retained frontend

The ordinary CMake frontend uses a separate compiler-private C++ adapter,
the binary64 helper, OpenSSL and explicit linker selection. Running
`compiler/main.php build` on `build/clang/native-frontend/app` with its
toolchain plus an installed SDK pin rejects the custom link flags. Removing
the flags and checkout runtime includes still rejects the dependency closure
in `Library_Build::session`. This is an intentional boundary. A complete
switch needs a qualified distribution of the private providers or a separate
decision about compiler bootstrapping. Keep the existing SDK isolation
and the ordinary frontend build until reviewed.

### Generic consumers and inferred aliases

On dev002 all 15 generic client projects in `generic_clients.py` built and ran
in six configurations. Seven integer failure paths per configuration also
checked exit status, output before failure and exact diagnostics. The nine
cross-source cases passed in the same configurations, including argument
inference through a vector import alias. Sanitized projected-record and
lifetime checks passed in all four installed pairs.

The shared representation of a projected argument supplies separate fields.
Passing those fields as one erased argument previously caused a compiler
exception. Keep the existing concrete caller fallback for that mismatch until
a whole-record address can be provided with the required lifetime. In the
C++ SDK/C++ client composed-generics fixture the distinct concrete symbols
were copy_row (3), copy_table (2), fixed (2), nested (2), relay (2) and
staged (1). These counts describe the client, separate from the SDK exports.

### Whole-value reference calls and guard propagation

The broader replay through `fixture_emission.py WORK --all` identified
126 projects emitted on all six paths, 21 missing safe relocation and
one FastCGI project requiring the expanded module build. The independent
runtime oracles now cover 54 projects. A separate set of 70 service-free
controls compares exit status and exact output across providers for a
bounded set of argument counts. The first run exposed these gaps.

* A call returning a managed record by reference produced a valid reference
  and left an unrelated temporary empty. Lowering now selects the returned
  place before copying. The existing explicit alias path still borrows it.
  `reference_snapshots.phs` checks call counts, self-assignment, aliasing,
  forwarded returns and independent copies of lists, maps and a text record.
* The installed client could catch a runtime guard at a language exception
  handler. Use the existing literal failure binding for private units whose
  only failures are standard guards (the collection library and ordinal
  helper). Reserve this binding for guard-only units. A future implementation
  needing both kinds of explicit throws in one unit requires a separate
  decision. Ordinary exports and application throws retain their language
  semantics. Carrier absent access follows its native guard contract.
* An invalid public buffer operation must remain catchable. Keep that
  distinction in the boot reason, independent of the diagnostic bytes.
  Destructuring and generator checks now observe failure after finally and
  verify their exact progress before unwinding. A source throw with the
  same message as a bounds guard is still caught. Rebuild installed SDK
  archives as well as clients for the changed LLVM handler.

The initial corrected replay passed 54 × 6 oracle builds and 70 × 6
differential builds on dev002. The separate reference checks passed both
production emitters and four installed pairs, including sanitizer runs.
All 24 guard modes passed on six configurations plus four instrumented
pairs (240 observations). Only the two instrumented fixed-array failure
modes use the dev002 libc++abi allocator mismatch workaround. The SDK
observation import test verified profile changes, no-op reuse, clean
equivalence, rollback and integrity with each publisher.
