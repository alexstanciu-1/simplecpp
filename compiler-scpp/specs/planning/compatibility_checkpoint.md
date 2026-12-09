# Compatibility branch declaration checkpoint

Doc Status: planning

Measured the mirror from `dev/scpp@3187016bd` against the handwritten PHP compiler at `codex/php-native-compatibility@23c8e751d`, before integrating bootstrap changes. The donor previously parsed 144 staged declaration files and reported 214 grouped preparation diagnostics.

## File and symbol parity

The [symbol inventory](probes/declarations/parity.tsv) covers 148 PHP files. All 144 donor paths have a PHP counterpart. Four missing mirrors account for 27 classes and 204 named entries including their members.

| Missing mirror | PHP classes |
| --- | ---: |
| 01_prepare_inputs/project_records.phs | 5 |
| 01_prepare_inputs/provider_records.phs | 11 |
| 05_backend/cpp/bundle_records.phs | 5 |
| host/build_records.phs | 6 |

Among the 144 paired files, 32 match the declaration-shape comparison and 112 need review. The inventory finds 286 PHP-only named entries across 45 file pairs, 200 native-only entries across 37 and 674 differing same-name shapes across 104. The file groups overlap. These counts exclude synthetic AST labels for imports, trait uses and similar entries. Constructor promotion counts as declaring a property. A promoted PHP property represented by an explicit native field counts as a shape difference. A typed native collection, explicit override or changed signature can also produce a difference. Inline hints and order have separate columns. A shape match does not establish behavioral parity.

## Local PHP bootstrap

The [first failure per staged file](probes/declarations/bootstrap_parse.tsv) records 82 passes and 62 failures. Counts group the first rejection by the source construct at that location. Later blockers within the same file remain unmeasured.

| First rejected construct | Files |
| --- | ---: |
| Collection field initializer, including static | 21 |
| Field-backed constructor parameter | 11 |
| Readonly class | 9 |
| Typed file call directive | 6 |
| Keyword-named enum case in a declaration or use | 5 |
| Constant table or initializer | 3 |
| Private setter | 2 |
| Static enum method | 2 |
| Qualified constant expression | 2 |
| Static interface method | 1 |

The combined project stops at the readonly class in `01_prepare_inputs/expression_provider.phs`. Preparation and C++ generation were not reached. The local project diagnostic is a parse failure; there is no local preparation count to compare with 214.

## Reproduction and port order

Refresh the branch's generated PHP bindings with `cmake --build build/clang --target scpp_compiler_publication` after switching branches. Stale generated scalar signatures from the donor can prevent the local compiler from starting. Run `php compiler-scpp/specs/planning/probes/declarations/inventory.php compiler compiler-scpp` for the TSV, then `php compiler-scpp/specs/planning/probes/declarations/whole.php /tmp/NEW_DIRECTORY` for individual parses and the combined project. The probe stages typed stub bodies and normalizes namespace wrappers. The location column refers to those staged files.

Start bootstrap integration with collection field initializers, followed by readonly classes and field-backed constructors. The first group accounts for the most visible failures, and the second includes the combined project's first blocker. Retry every affected file after each group. Reconcile the four missing record files and the paired symbol inventory separately. Once all files parse, rerun combined preparation before prioritizing type mappings.

## After field initializers, readonly classes and field-backed constructors

| Bootstrap checkpoint | Previous failures retried | Newly parsing | Total parsing |
| --- | ---: | ---: | ---: |
| Collection instance and static field defaults | 62 | 12 | 94 / 144 |
| Readonly classes and field-backed constructor parameters | 50 | 25 | 119 / 144 |

A full staged run confirmed 119 passes. The combined project now stops at the private setter on `Pipe_Provider::$files` in `01_prepare_inputs/pipe_provider.phs`. Preparation remains unmeasured. The [updated per-file results](probes/declarations/bootstrap_parse_after_fields.tsv) retain the first rejection for each of the 25 remaining files. Private setters and typed file calls each block six files, keyword-named enum cases five, constant tables three, qualified constants and static enum methods two each, and a static interface method one.

The native tests exercised field default storage and cross-file edits, readonly inheritance and construction, and field-derived parameter types and defaults. The bootstrap emitter uses this branch's typed C++ declaration requirements during collection default lowering.

## After public reads with private setters

Ported the PHP bootstrap support from `3e88200dd`. All six files previously blocked by `public private(set)` passed that declaration. Five now parse throughout; `03_parse/cursor.phs` reaches its keyword-named method `Syntax_Cursor::take`. Retrying the 25 prior failures left 20, and a full staged run confirmed **124 of 144 files parsed**. The combined project now stops at the fixed enum table `Tokenizer::PUNCTUATION` before preparation.

The native regression covers owner writes and outside reads, subclass and external rejection of writes and mutable-reference binding, and resident/fresh agreement when a field changes from private-set to public and back.

## After fixed enum constant tables

Ported the bootstrap implementation from `2a03b96a4` using the compatibility branch's typed declaration requirements and layout records. Of 20 prior failures, three files now parse throughout: `02_tokenize/tokens.phs`, `compiler/dependencies.phs` and `host/qualification.phs`. The latter reaches parsing through the shared fixed-array constant syntax; its string table still needs separate preparation verification. The full staged run confirms **127 of 144 files parsed**. The first combined failure is the keyword-named enum case in the default `member_visibility::public` in `Constant_Syntax::read`.

A focused native fixture using the mirror's two table declarations returned all 59 punctuation cases and all four dependency helper cases in PHP order, with identical names and backing values. Both tables lowered to inline constexpr arrays. With optimization disabled, both symbols were visible in read-only sections with no startup initializer. The native regression also checks write rejection and fresh/resident agreement on a cross-file case rename and recovery.

## After keyword-named enum cases

Ported PHP enum case spellings from `d6e98bc88`. The native regression verified all five names through `enum_name`, the omitted `Visibility::public` default, a table initialized with `self::empty`, and `Leaf::class` as a type marker. Renaming a case in another file produced the same diagnostic in resident and fresh builds. Restoring it recovered the original output.

Five of the 17 previously failing files now parse. The full staged run confirms **132 of 144 files parsed**, with no previously passing file regressing. The combined build stops at the declaration of `Syntax_Cursor::take` in `03_parse/cursor.phs` before preparation.

## After batch A

The take method spelling, static enum methods, qualified member constants/defaults and static interface contracts each passed their native regression. The full mirror parses 138 of 144 files. Each remaining file first rejects the typed file signature; the combined build stops in `05_backend/cpp/bundle.phs`.

## After batch B

All 144 staged declaration files parse. The combined build reaches declaration preparation and reports its first error on the 11-element string table `ENVIRONMENT` in `host/qualification.phs`. The current bootstrap accepts the fixed-array declaration syntax and prepares enum elements only. The diagnostic is `Enum table requires a nominal enum element`. Grouped preparation reporting has not been ported, so this is the first visible error and further errors remain unmeasured.

The focused typed file call and module tests verified argument order, retry after a throwing argument or body, skipping arguments after successful initialization, fresh state on repeated application entry, dependency visibility, and void-only once calls. Separate resident/fresh revisions checked misplaced and entry-point file signatures and recovery. The four missing PHP record mirrors remain outside this 144-file count.

## After fixed string tables and grouped declaration diagnostics

The actual 11-element `Qualification_Cache::ENVIRONMENT` table compiled in the native regression, matched PHP in order and contents, and used constexpr string views without a startup initializer. Invalid elements, private access, and cross-file edit/recovery were checked.

All 144 staged files parse. Fresh preparation reports **214 visible diagnostics across 78 files**, with 35 distinct messages. The [site inventory](probes/declarations/compatibility_preparation.tsv) assigns each diagnostic to one group and records its staged source line. Independent field and signature errors are collected before bodies; signatures depending on invalid layouts and the four absent record files are outside this count. The resident regression reports three distinct roots, removes exactly the corrected field's error on edit, and recovers byte-identical fresh output.

| Common fix | Sites | Scope |
| --- | ---: | --- |
| Collection and record mappings | 147 | 73 field, 35 parameter, 31 return and 8 optional array sites. Align with the current PHP symbols and shape hints before translating dense lists, keyed maps and named records. Preserve absent versus empty. |
| Identity and weak storage | 12 | Five SplObjectStorage, five WeakMap, one WeakReference and the static weak-valued shapes cache. Choose ownership for keys and values separately. |
| Lexical self | 12 | Resolve the declaring class in fields, parameters and returns, preserving optionality. |
| Member-constant field defaults | 9 | All nine initialize integer fields with value_conversion::identity. Reuse typed constant lookup, visibility and conversion checks. |
| Runtime publication | 7 | Missing specializations of vector, hash and nullable for compact integer or enum payloads. |
| Optional enum fields | 6 | Admit the optional representation for token_kind and four other enum types in field storage. |
| Callable signatures | 5 | Replace PHP Closure/callable inputs with the appropriate typed invocation and lifetime contracts. |
| Exception hierarchy | 3 | Resolve two diagnostic base declarations and a RuntimeException parameter to a compatible native exception contract. |
| Generated enum declaration | 3 | Supply value_kind from the registry generator in the native declaration surface. |
| Nonreturning helpers | 3 | Preserve the termination contract of throwing helpers currently declared never. |
| Reference output defaults | 2 | Preserve omitted output arguments at the two namespace parser APIs. |
| Deferred field initialization | 2 | Establish when Preparation receives its symbols and owner. |
| Traversal, bridge and host input | 3 | One each: migrate the generator traversal, supply the external generator interface, and type the decoded qualification-cache object. |

## Replay against the compatibility branch

The 143 mappings from the donor were already present at the 214-diagnostic checkpoint. This pass used the current PHP declarations and inline hints first, then the audited native mappings for matching declaration sites. It includes the four previously missing record files and the ordered traversal signatures from `e656da715`. The two file-local import indexes already store positions. The fixed-array interner has weak values under string keys, and the callable signature leaf has one weak handle. Weak-key interning still requires a key-lifetime contract.

All **148 of 148** handwritten file pairs are present and all staged native declarations parse. The symbol inventory found zero missing or extra named entries in each of the four newly mirrored files. The [current preparation inventory](probes/declarations/compatibility_preparation.tsv) contains **199 diagnostics in 72 files**. Of these, 172 come from the original 144 paths and 27 from the four added paths. Lexical class `self` and the six obsolete PHP generator signatures no longer account for any diagnostics. The earlier tables above are historical checkpoints.

The remaining array diagnostics include external provider, bundle and host report formats as well as internal indexes. Keep a wire-format adapter distinct from its in-memory record. Preserve legacy module-definition input for reached dependencies, and preserve key-driven expiry where a PHP WeakMap owns its value. A missing runtime specialization or a rejected empty parameter default is a preparation limitation even when the element type and ownership are already settled.

## Runtime specializations and empty parameter defaults

All 148 files parse. Fresh preparation reports **179 diagnostics across 66 files**. All 19 specialization failures and all six empty-default failures from the previous checkpoint cleared. Five previously hidden array signatures became visible, four returns in the record files and one tokenizer parameter. The [site inventory](probes/declarations/compatibility_preparation.tsv) records those locations.

The native regression covers compact vector storage, nominal enum vector and hash elements, record lookup with the maximum uint32 key, nullable string entries, optional signed and unsigned integers, and an independently copied optional string hash. Repeated omitted vector and hash arguments start empty on every call. An invalid default edit leaves the previous output intact, and restoring the declaration reproduces the fresh build byte for byte.

## Scalar member constant field defaults

All nine instance field initializers using `value_conversion::identity` now pass preparation. The 148-file rerun reports **171 diagnostics in 66 files**, down from 179. It exposed one additional `never` return in `04_analyze/prepare/readonly.phs`. The native cross-file regression checks integer and string constants, private access, removal, narrowing failure and recovery against fresh output.

## Nullable enum instance fields

All six optional enum fields now pass preparation. All 148 files parse. Grouped preparation reports **167 diagnostics in 62 files**. Two array declarations in `03_parse/structures/functions.phs` became visible after the enum fields cleared. The native regression distinguishes absence from a present zero and compares resident and fresh builds across a backing-width change, case removal and recovery.

## Disposition of all 167 visible diagnostics at 11d2ab8a8

A fresh grouped preparation reproduced all 167 path, line and message triples in 62 files. All 148 staged files parsed. The [site-by-site disposition](probes/declarations/diagnostic_dispositions_11d2ab8a8.tsv) records the current PHP declaration or its absence and one primary action per diagnostic. Counts describe the first visible failures at this revision. One signature can expose another failure after its first unsupported parameter clears.

| Disposition | Sites | Implementation evidence |
| --- | ---: | --- |
| P · Mapping tried in isolation | 21 | A disposable staged mirror with all 21 replacements cleared every targeted location. Two array return signatures in `03_parse/structures/functions.phs` became visible, at staged lines 637 and 657. Total diagnostics fell to 148. This tests declaration preparation only. |
| S · Replay current PHP or generated declarations | 26 | Examples include `source_location`, `preparation_counts`, the selector records, the ordered interpolation interface and split overload maps. The old worker-root inventory and nominal parameter-contract cache have changed upstream. Replay their producers and consumers together. The three `value_kind` sites need a single declaration generated from the registry metadata. |
| M · Known type or lifetime rule | 42 | Includes secondary indexes, identity maps, synchronous callbacks and per-body preparation context. Check non-ownership, order and reset with the relevant producer and consumer. Native collection specialization coverage still needs verification. |
| B · Agreed external boundary | 56 | Provider and bundle records already define their wire shapes. Preserve those layouts at the codec boundary. Other cases include host reports, legacy module input, pipes and generator interfaces. The adapter policy is settled; the individual native APIs and their compatibility fixtures still need work. |
| Q · Qualify a native representation | 13 | Six optional collection or combined signatures must preserve absence versus empty; five helpers must preserve unconditional termination; two namespace parser methods accept omitted writable outputs. |
| D · Review a design choice | 9 | Four live weak-key sites need expiry or explicit retirement; two lock-scoped callbacks return caller-specific results; three exception declarations share one catch and reporting contract. |

For the first implementation batch, apply P in the authored mirror, sync related signatures and migration tags, and compare the grouped run with the disposable result. Then replay S from the current PHP declarations. In particular, adding data records to their existing mirror files preserves symbol parity. Do not revive the obsolete worker-root class or the single parameter-contract cache merely to make their fields prepare.

Evidence for the policies comes from the [per-commit sync rule](upstream_sync.md), [ownership and collection decisions](../../../specs/planning/php_native_rewrite_audit.md), and current PHP declarations identified in each ledger row. No performance claim follows from the disposable compile.

## Verification of the 89 agreed declarations

Fresh grouped preparation parsed 148 handwritten files and the generated `value_kind` file. Comparing diagnostics by file, enclosing declaration, member and diagnostic message, including multiplicity, clears **all 89 selected sites**. All 78 other baseline diagnostics remain visible. Preparation reaches **90 additional sites**, giving **168 current diagnostics in 48 files**. The [frozen 167-site ledger](probes/declarations/diagnostic_dispositions_11d2ab8a8.tsv) identifies the original sites by ID. The [new inventory](probes/declarations/compatibility_preparation.tsv) records every current diagnostic at its new staged line.

| Original disposition | Cleared | Change |
| --- | ---: | --- |
| P | 21 | Scalar lists, maps and record declarations use the audited types. |
| S | 26 | Replayed named result records, selector and reflection records, nominal enum cases, ordered syntax roles, split overload maps and the current worker and nominal-cache declarations. |
| M | 42 | Applied the agreed ownership and identity rules to inventories, reverse indexes, callbacks and per-body context. File-local first bindings use ordered vector positions. Pending delivery retains its recipients. |

Weak vector elements and uint64 hash keys use the bootstrap's collection recipes. The [nominal cache probe](probes/declarations/nominal_pair_slots.py) compiles both weak slot layouts, keeps two same-name generations live, expires the result and component independently, then checks a rejected layout edit and recovery. Implementing lookup, sweeping and retirement in the compiler mirror remains part of its executable-body port. The grouped probe verifies declaration preparation with staged stub bodies.

## Whole-tree declaration type inventory

The [slot inventory](probes/declarations/type_slots.tsv) starts with the PHP source AST. The [file totals](probes/declarations/type_slot_files.tsv) cover all 148 handwritten pairs, including the three files with zero named slots. Generated files participate in grouped preparation but are outside the handwritten denominator. Reproduce both tables from the repository root with `python3 compiler-scpp/specs/planning/probes/declarations/type_inventory.py compiler-scpp/specs/planning/probes/declarations/type_slots.tsv`.

| PHP slot | Verified | Known mapping to apply | Needs a decision | Total |
| --- | ---: | ---: | ---: | ---: |
| Fields | 815 | 150 | 74 | 1,039 |
| Parameters | 3,303 | 423 | 100 | 3,826 |
| Returns | 1,931 | 151 | 67 | 2,149 |
| Constants | 59 | 9 | 1 | 69 |
| Enum cases | 197 | 0 | 0 | 197 |
| **Total** | **6,305** | **733** | **242** | **7,280** |

Count each source-declared slot once. A promoted constructor argument contributes both a parameter and a field. Constructors have an implicit result slot. Named methods and functions include interface and trait declarations. Anonymous functions inside bodies, local variables, inherited copies and synthesized declarations are outside this pass. Enum cases are counted separately from ordinary constants. The row checks the case's nominal type. Initializer values, defaults and executable bodies require their own checks.

The `preparation` column records a settled fact read from the actual declaration or successful independent lookup of that slot's written type in the published project scope. The probe checks its grouped diagnostics against the CLI by source, offsets, message and multiplicity. A type can resolve even when a sibling prevents signature or layout preparation. The `status` column separately compares the PHP type, native hint, transport mode and reviewed mappings. A narrower PHP width hint can therefore keep a successfully prepared native `int` in the worklist. Seven verified PHP slots have differently named native counterparts: five getter-only interface properties and two source-path descriptors. Their basis identifies the replacement.

“Known mapping to apply” includes matching spellings still awaiting type qualification and clear types whose containing symbol needs mirroring. “Needs a decision” includes sites where the evidence does not establish a safe mapping. Review these by common contract, especially persisted and host formats, weak ownership, and disagreements over collection keys and ordering. The counts measure type slots, not the number of design questions. The 182 mirror-only slots are listed separately to support the reverse parity check.

The first corrections use `vector<ast_file_declaration>` for file diagnostic inputs and `vector<ast_record_member>` throughout the parser's writable member-list path. The current PHP producers append methods, constants and static properties; those all implement the member interface. All five parameter types resolved independently. The 149-file grouped run still exposes the same 168 diagnostics. Two fresh inventory generations produced byte-identical TSVs.

## C++ emitter declaration requirements

All 55 emitter, generator and record codec parameters now take the same mutable `cpp_declaration_requirements` class handle. Its two string-keyed indexes hold weak links to syntax and canonical types owned by the active compilation. The nine new field, parameter and result slots mirror the PHP record. Method bodies remain declaration stubs.

The fresh grouped run parsed all 149 files and reported 122 diagnostics in 46 files, down from 168. Of the 55 parameters, 40 settled during preparation and 15 resolved independently in the same scope. All nine slots of the record settled. The handwritten denominator remains 7,280, with 6,369 verified, 669 known mappings and 242 requiring review.

### Frozen known mappings at add99a5d2

The [frozen scope](probes/declarations/known_slots_add99a5d2.tsv) has 669 PHP slots. Grouped preparation or independent resolution in the same scope verifies 577 directly. Of the other 92, 31 have an established native equivalent, 30 retain a wider input or counter, and 31 have an unresolved dependency or incompatible contract. The [exception inventory](probes/declarations/known_mapping_exceptions.tsv) identifies each slot and its reason. Run `python3 compiler-scpp/specs/planning/probes/declarations/known_mapping_check.py` after regenerating the type inventory.

The fresh report staged and parsed 149 files and recorded 118 declaration diagnostics in 45 files. The comparable starting point was 122 diagnostics in 46 files. Of the 7,280 PHP-authored slots across 148 handwritten file pairs, 6,947 are now verified, 92 have a separate disposition and 241 are classified for decision. Mirror-only helper declarations are outside this denominator. Preparation checks staged stub bodies and does not establish executable compiler parity.

Compact conversion codes retain the low-byte conversion ID and the extract/wrap flags. Token spans use the bounded source domain. Signed validation inputs retain negative and oversized values until checked. Preparation generation numbers and aggregate counts retain a wider representation wherever a wrap could reuse a stale revision or corrupt a work report. The native source-size fixture checks default zero and a stored key with its high bit set. The async trait, return-target and formatter probes exercise shared trait storage, parameter identity, and weak-link reset and expiry.

### Independent signature diagnostics

The same mirror now reports 159 preparation diagnostics in 46 files, up from
118 in 45 files, after collecting independent written types within a signature.
All 149 staged files parse. The 41 additional diagnostics are listed in the
[preparation inventory](probes/declarations/compatibility_preparation.tsv).
The frozen 669-slot mapping dispositions are unchanged.

### Internal collection declarations and obsolete helpers

The 18-site batch reduced the fresh grouped report from 159 diagnostics in 46
files to 141 in 44 files. All 149 staged files parsed. The PHP producer for
`take_paths` uses object identities from `take_guard`; its signed integer key
matches `take_ready`. The position-index allowlist uses uint32 token positions.
The publication contract map distinguishes a missing key from a stored null.

### Optional collection storage qualification

The [optional storage probe](probes/declarations/optional_collection_storage.py)
checks eight payloads at three independent PHP-flavor declaration positions.
Run it on demand from the checkout with the Clang preset publication and runtime.
The native executables distinguish absence, a present empty collection, and a
populated collection after assignment. They also check snapshot independence,
assignment back to null and passing an absent value to a by-value parameter.
The resident probe restores the original generated artifacts after invalid edits.

| Optional payload | Local | Instance field | By-value parameter |
| --- | --- | --- | --- |
| `hash<string,string>` | Pass | Pass | Pass |
| `vector<string>` | Pass | Pass | Pass |
| `hash<int,string>` | Pass | Pass | Pass |
| `hash<bool,string>`, `hash<uint16,string>` | Pass | Pass | Pass |
| `vector<ast_node>`, `vector<ast_field_assignment>` | Pass | Pass | Pass |
| `hash<ast_function_declaration,string>` | Pass | Pass | Pass |

The production publication now admits the optional string-vector instance field
and publishes the nullable string-keyed integer hash. The mirror uses these
for published parameter names and the incoming initialization join state.
The AST function hash shares the optional storage used by owner vectors.
Omitted writable outputs require a separate call contract.

### Optional publication and synchronous backend visitors

With the two production metadata changes, all 149 staged files parsed and
preparation reported 139 diagnostics across 44 files. Mapping the four
synchronous visitors reduced this to 135 across 43 files. The two remaining
Closure diagnostics belong to the bundle's lock operations.

The three signature and layout traversals share one stateful type visitor.
Its second argument defaults to false. The PHP emitter supplies true for
nominal collection-slot dependencies so the header collector can recognize
them. The binding traversal dispatches locals and foreach bindings separately.
Neither traversal retains the visitor. The [native contract probe](probes/declarations/synchronous_visitors.py)
exercises all four mirror signatures, shared visitor state, both binding kinds
and recovery after an interface edit. Traversal bodies remain part of the
later executable port.

### Ordered provider generation fields

The capture, generation payload and its flattened destination now write typed
fields in protocol order. PHP materializes one generation object for the
existing serialized fingerprint and appends the process handle after the cache
check. The mirror carries the writer declarations. All 149 staged files parse,
with 132 preparation diagnostics across 43 files.

The [provider cache comparison](../../../compiler/tests/provider_cache_compatibility.py)
compares raw request bytes and published site digests with an independent
baseline. Against `e3d1252dd`, both file and block caches reused all three
baseline sites on an unrelated edit and on the subsequent no-op.

### Ordered provider cache records

The six G1 cache record declarations now publish through the ordered field
writer. The bundle comparison against `46f29a35b` matched the serialized
provider-site records in file and block modes, including field order, sparse
byte-offset keys, capture lists and empty maps encoded as `[]`. An unrelated
edit and a subsequent no-op reused all three pre-change sites without a source,
parse or generate request. All 149 staged files parse. Grouped preparation
reports 126 diagnostics across 43 files. Six G1 storage and restore diagnostics
remain.

### G1 cache storage and restore

The six remaining declarations use typed source records keyed by provider
identity and logical source. Resident snapshots copy the mutable source maps
and share immutable leaf records. On disk import the reader selects a file by
digest or a block-cache source by flavor before decoding its records.

The provider comparison restored a bundle from `06df37058` in both modes.
An unrelated edit and a subsequent no-op reused three sites with zero source,
parse and generate requests. The persisted records matched byte for byte,
including sparse offsets and empty maps. A cross-file capture-type edit
regenerated one site and recovery restored the baseline. All 149 staged files
parse. Grouped preparation now reports 120 diagnostics in 43 files, closing G1.

### G2 provider requests and replies

The request envelope pairs a source location with a source, parse or generate
operation. The exchange loop checks ordered IDs and provider errors before the
operation consumes its reply. Generation publishes bodies after the entire
batch succeeds. The remaining G2 diagnostic is the host pipe-handle array.

Against `2ed525862`, the provider compatibility check matched the raw JSON
frames and reused the pre-change bundle with zero requests in file and block
modes. A two-site provider withheld the first body until both requests arrived.
A missing body and an incorrect ID each reported the second site and preserved
the published manifest. Recovery matched the baseline with distinct bodies
in their original slots. All 149 staged files parse. Grouped preparation now
reports 116 diagnostics across 42 files.

### G2 provider process channel

The provider holds a nullable process channel. The Linux process publication
supplies the native handle and the bootstrap adapter owns PHP stream resources.
Enable the process module for the grouped mirror check. All 150 staged files
parse. Preparation reports 115 diagnostics across 41 files and closes G2.
Compared with `7f8ded106`, both cache modes preserved request bytes, pre-change
bundle reuse and recovery after a rejected second reply.

### G3-A persisted records and partition hints

Eight declarations share the ordered bundle record writer. The emitter accepts
restored partition plans keyed by source. Rebuilds can use individual valid
hints; whole-bundle reuse requires every persisted partition to restore.

Against `c915a6479`, the bundle comparison verified both partition forms,
version-5 field order, and omitted, null and empty representations. The candidate
reuse check opened the producer's output in place with independently recaptured
producer inputs. Manifest bytes and nanosecond artifact timestamps stayed
identical. The CLI tracks the compiler installation among its inputs, so its
first run from a different checkout rebuilt once; its next run reused the
same directory without rewriting the manifest or artifacts.

All 150 staged files parse. Grouped preparation reports 106 diagnostics in
40 files, down by nine. G3-B (four provider-site handoffs) and G3-C (ten
manifest and snapshot sites) remain.

### G3-B provider-site publication

The three bundle write methods and the build metadata field carry typed source
cache records keyed by provider identity and logical path. The build metadata
writer encodes the records in order at publication. Removing the last site
omits the field even when the provider remains registered.

Against `2c33d2de9`, file and block modes reused all three sites from a
pre-change bundle after an unrelated edit, with zero source, parse or generate
requests. The subsequent no-op also made zero requests. Editing the capture
type issued one request of each kind and changed one site's code. Restoring
the type issued one request of each kind and recovered the original sites.
The persisted provider records matched the baseline byte for byte.
All 150 staged files parse. Grouped preparation reports 102 diagnostics
across 39 files. The ten G3-C manifest and snapshot diagnostics remain.

### G3-C manifest contents and pinned snapshots

The manifest reader returns one contents record with the format, source root,
translation units and headers. It retains the ordered decoded document for
strict content checks, optional build metadata and timestamp confirmation.
Disk reads validate owned paths before returning a snapshot. A missing manifest
has an empty inventory. A prior snapshot checks device and inode under the
publication lock; an expectation supplied by contents compares decoded values.

The focused publication checks rejected unsafe and legacy-invalid paths before
modifying existing files. Stale lowering, metadata and artifact stamps each
prevented reuse while keeping the inventory available for rebuilding. An
identical-content replacement invalidated its pin, and confirmation rejected a
manifest symlink pointing to the pinned inode. Version-1 and version-2
inventories remained readable. Against `f935c11e2`, both partition forms reused
the existing version-5 build inputs in place and the CLI no-op preserved
manifest bytes and artifact timestamps. File and block provider caches also
reused the pre-change bundle. All 150 mirror files parse; grouped preparation
reports 92 diagnostics in 39 files. This closes all 23 G3 diagnostics.

### G4-A and G4-B inspection output

Syntax, collection and preparation inspection share the host inspection writer.
The writer preserves insertion order and exposes the materialized fields to PHP
callers, including the compiler panel. The PHP-flavor mirror maps those output
fields to boxed presentation values. The CLI loads the inspectors on demand.

Against `091162a8f`, the raw stdout, stderr and exit status matched in all 39
parse, collect and prepare comparisons. The fixtures cover all four flavors,
empty output collections, named arguments, declaration rows, exact scalar
formatting, duplicate declarations, syntax errors and unresolved calls. A
shutdown probe observed the writer on parse and verified that ordinary C++
emission did not load it. Reproduce with
`python3 -B compiler/tests/inspection_output_parity.py BASELINE_CHECKOUT`,
using the same generated compiler files and configured native layout facts.

All 151 mirror files parse. Grouped preparation reports 80 diagnostics in
37 files, down from 92 in 39. The twelve removed sites account for all of
G4-A and G4-B. Thirteen of the original 25 G4 diagnostics remain.

### G4 build reports and structured diagnostics

Project and native build handoffs retain their typed reports until presentation.
The resident compiler returns a report containing preparation counts, ordered
emitted sources and the manifest path. PHP array views keep their keys and
types. The CLI requests object encoding for the project change map, including
an empty map. A diagnostic uses the ordered writer only for structured output.

Against `d044edaa7`, the cold, warm, forced, explicit-inventory, native success,
native failure and structured-error CLI runs matched on raw stdout, stderr and
exit status. The native CLI test used a controlled build driver and clock.
Serialized PHP views matched for project, native, graph-only, point and span
diagnostics and resident builds. A no-op prepared zero bodies, a helper edit
prepared one, an invalid edit failed, and the repaired generation matched the
complete set of lowered C++ sources and headers from a fresh compilation.
Reproduce with `python3 -B compiler/tests/build_report_parity.py BASELINE_CHECKOUT`.

All 151 mirror files parse. Grouped preparation reports 70 diagnostics across
34 files. The three remaining G4 sites are the frontend status fields, service
request result and service message write parameter.

### G4 frontend-service messages

The service uses the same ordered inspection writer for outbound commands,
error frames and status replies. The client decodes a successful response once into a frontend service
reply. Its PHP array view preserves field order, extension fields, nested arrays
and integer versus floating-point JSON numbers. An error frame raises the
server's message. A successful frame must carry a boolean `running` field.

Against `2c9cdc315`, 13 observations matched across both ends of local Unix
sockets. They included an absent daemon, live status, full and reused
generations, stop, an unknown command, a truncated request and reply, and
serialized PHP views. The comparison used deterministic PID and clock values.
Reproduce with `python3 -B compiler/tests/frontend_frame_parity.py BASELINE_CHECKOUT`.

All 151 mirror files parse. Grouped preparation reports 67 diagnostics in 32
files. The three removed sites close the original 25-site G4 group.

### G5 native toolchain configuration

The file loader validates decoded fields once and returns a readonly
`native_toolchain_configuration`. The bound PHP build APIs also accept an
associative array at entry. The bundle reader and graph builder receive the
typed record. An invalid toolchain file fails before project publication.
Validation copies flag values out of PHP reference slots, so later mutations
cannot invalidate a retained record.

Against `665078d93`, 22 cases compared graph output or failure messages and
exit status. The graph comparison substituted only the checkout-specific path
to the qualification script. Defaults, explicit nulls, repeated flags, job
bounds, reserved PCH flags, unknown keys, missing files and malformed JSON
were covered. A reused configuration survived mutation of a referenced input
flag. The native build smoke test and build-report parity test passed.
Reproduce with `python3 -B compiler/tests/toolchain_input_parity.py BASELINE_CHECKOUT`.

All 151 mirror files parse. Grouped preparation now reports 62 diagnostics
in 31 files. Five of the original 11 G5 diagnostics are resolved.

### G5 manifest activation and provider registration

The manifest cache retains a module name, ordered default activations and a
submodule map. Each node releases its pending JSON dependency object on first
expansion. This preserves edge validation order and avoids retaining whole
documents for dependencies. Explicit source maps validate their flavor labels;
explicit lists and discovered paths share the path-to-flavor conversion. The
native definition map uses module_definition values. PHP still adapts legacy
definitions when their module is reached.

Each provider loads from a validated registration in authored order. Its
effective transport options are available for installation. The existing
selection fingerprint still sees the original JSON object, including omitted
keys, explicit nulls and key order.

Against `1bd69990a`, 26 manifest comparisons matched on inventory bytes,
activation order, namespace, diagnostics and eight distinct provider
fingerprints. File and block caches reused pre-change sites with zero requests,
and capture-type edits and recovery matched the baseline. Reproduce with
`python3 -B compiler/tests/manifest_input_parity.py BASELINE_CHECKOUT` and
`python3 -B compiler/tests/provider_cache_compatibility.py BASELINE_CHECKOUT build/clang`.

All 151 mirror files parse. Grouped preparation reports 57 diagnostics across
28 files. The qualification-cache reader is the last of the 11 G5 sites.

### G5 qualification cache

The PHP reader validates the paired schema-2 index and qualification record under
the request lock. Its mirror signature returns the verified context key as
`?string`. The native-build regression reused a valid key with the Python
helper disabled. A truncated index and an array in place of the record each
ran the probe again, published a newer test timestamp and allowed a warm hit
on the following build. All 11 G5 diagnostics are resolved. All 151 staged
files parse, with 56 remaining preparation diagnostics across 27 files.

### G6 namespace parser outputs

Both compilers declare a parsed value path with its canonical name and one of
four kinds. The expression parser opts into selector syntax; the object-cast
target parser only accepts a type marker. String-only callers keep the path
entry point. Against 3cd7f38c2, twelve probes across the four flavors matched
on names, classification, next token positions, byte offsets and diagnostics.
All 151 files parse. Exactly four namespace diagnostics cleared, leaving 52
preparation diagnostics in 26 files.

### G6 scoped C++ emission

`record_declaration()` and `join_scoped()` return the existing
`cpp_scoped_declaration`. Private layout assembly retains that result directly;
header, partition and unit writers consume its text. Empty and mixed-scope
output use an empty scope. Sparse keys and inferred forward-declaration scopes
retain their original behavior. Five direct comparisons and all 66 artifacts
from the namespace regression matched 426662bde byte for byte. Namespace and
partition checks passed. All 151 staged files parse; exactly the two output
defaults cleared, leaving 50 diagnostics across 26 files.

### G6 operand ordering and prerequisite statements

Text-only consumers call `value()`; consumers deciding whether operands may be
evaluated unsequenced receive an explicit boolean from `value_with_order()`.
`name_value()` fills the same required output. The proof is local to lowering.
A caller can supply `cpp_statement_setup` to collect prerequisite statements
in the enclosing scope. Inline and reference-return calls keep their existing
cleanup boundaries. The same buffer reaches invocation and staged-call emission.

Against 23c2483e2, generated C++ matched byte for byte for the order fixture
and all 66 namespace regression artifacts. Both order-fixture binaries printed
`21123454abcdabcd` and exited successfully, covering reversed named arguments,
statement calls, a reference return, concatenated calls and a skipped RHS.
Arithmetic argument order, comparisons, PHP interpolation order, namespaces
and native file calls passed. All 151 staged files parsed. Two reference
defaults and two optional-array diagnostics cleared, leaving 46 in 26 files.

### G6 retained receiver storage

Only method invocation consumes the inline-storage flag. It now requests a
required boolean from `retained_place_with_storage()`; other consumers use
`retained_place()` for the expression alone. Checked fixed-array indexing
explicitly reports false so the selected element is bound before later arguments.
Against e7ee6dd09, the inline-field and owner-replacement fixture and all 66
namespace artifacts emitted identical C++. Both binaries printed
`33RD55N0D0`: the original owner's destructor observed 5 and the replacement
still held 0. Field borrowing, qualified receivers, last-owner writes and
namespaces passed. All 151 files parsed; 45 diagnostics remain in 26 files.
The grouped report has no visible reference-default diagnostic; the argument
parser's optional label array still shares its signature with writable defaults.

### G6 parsed argument lists

Calls and constructors pass explicit label and unpack permissions. The transient
`parsed_arguments` result keeps operands in written order, sparse labels by
operand position and the trailing unpack flag. Only labeled constructors create
a named binding. The mirror fields prepare as `vector<ast_expression>`,
`hash<string,uint32>` and `bool`. Twelve PHP/Python parser comparisons matched
4af94fed8 on token spans, label positions, cursor positions and diagnostic text.
The parser, native named-argument and focused constructor checks passed.
The retained-frontend named-arguments fixture still fails in Clang converting
a Translation_Diagnostic pointer to exception_payload; the baseline reproduced
the same generated adapter error. All 151 files parse, leaving 44 preparation
diagnostics across 26 files. The optional label-array diagnostic cleared.

### G7 string-keyed boolean and uint16 hashes

The hash publication supplies both optional carriers through the existing
nullable hash recipe. The mirror now uses them at all five Batch A sites.
The resident native probe checked absent, present-empty and populated locals,
fields and by-value parameters. Replacing an existing source value and adding
a second key preserved the snapshots; reset to null preserved the source.
An invalid field-type edit for each payload preserved published artifacts;
restoring the type reproduced the original C++ and passed native execution.

All 151 staged files parsed; grouped preparation reports 41 diagnostics in 25 files. All five target diagnostics cleared. Two diagnostics
became visible: the fresh-object default for `Parser::__construct($availability)`
and the writable empty-map default for `Record_Syntax::members($aliases)`.
The existing writable old-function map in symbol publication is still open.

### G7 optional vectors of AST nodes

`Mt_Traversal::children()` and `Destination_Plan::writes()` use optional vectors
of required class handles. The vector owns its optional type identity for the
lifetime of its declaration generation. The native probe distinguishes absent
and present-empty returns. Replacing a source slot leaves the returned vector
pointing at the original node, including subsequent mutations to that node.
For each return type, an incompatible signature edit preserved the previous
artifacts and recovery reproduced the fresh C++ byte for byte.

All 151 files parsed. Grouped preparation fell from 41 diagnostics in 25 files
to 39 in 23. Both return slots are verified in the declaration inventory.

### G7 optional declaration hash

The old-function inventory in `Symbol_Publication::declaration_contracts()`
uses `?hash<ast_function_declaration,string>`. Its native snapshot owns the
string-keyed slots and retains the declarations they contained. The native
probe checks absent and present-empty returns and replaces a populated source
entry before reading the original declaration through the snapshot. An invalid
cross-file return-type edit preserved the published artifacts. Recovery matched
a fresh compile byte for byte and passed native execution.

All 151 files parsed. Grouped preparation still reports 39 diagnostics in
23 files. The old-function inventory now reports the deferred reference default
at the same site where its array type previously failed. All G7 payloads are
qualified. The omitted writable argument belongs to G6.

### G6 explicit publication and trait-parser outputs

Both publication paths fill the old-function map before replacing declarations
and preserve it when reading current contracts. On a cross-file parameter
rename, the named caller received the unknown-label diagnostic and the
positional caller stayed prepared. Restoring the name recovered the named call
through both full and changed-source publication.

Record parsing requires an alias map. Trait-body reparsing supplies its own
empty map. The PHP-flavor native regression exercised a working direct alias,
the diagnostic for an alias block inside a trait, and recovery matching a
fresh compile. All 151 files parsed. The two writable-default diagnostics
cleared, leaving 37 grouped preparation diagnostics across 21 files. G6 is complete.

### G8-A JSON runtime metadata

The declaration mirror maps the encoder bindings to `hash<runtime_function,string>`.
The schema walk borrows that table. The decoder contract maps generated vector
type-class keys to bulk-reader method names with `hash<string,string>`.

The [JSON metadata probe](probes/declarations/json_metadata.py) compares two
JSON-enabled compiler publications. Against a6401d325 it checked the ordered
ten encoder keys and their headers, both bulk-reader keys, and the selected
bool, int, float and string calls. The integer and string vector fields used
bulk reads, while the child-record vector used the element loop. All seven C++
artifacts matched byte for byte. The unsupported hash field produced the same
source diagnostic and location. The regular declaration profile parsed all
151 files and reported 34 preparation diagnostics across 21 files. All three G8-A
sites cleared.

### G8-B and G8-C regex runtime metadata

Rewrite preparation borrows the published operand type map. Callback rows use
their canonical source names as keys. The subject result, pattern input, and
row-specific header maps use the generated PHP type-class keys. The mirror now
declares the same row record as the bootstrap, including its signed 32-bit flags.

The [regex metadata probe](probes/declarations/regex_metadata.py) compared
regex-enabled compiler publications against 57ceeb1df. Scalar, list, integer-
keyed and string-keyed rewrite inputs and all nine callback rows across four
subject types produced 45 byte-identical C++ headers and translation units.
Four invalid programs produced identical diagnostics and locations for a bad
key, incompatible replacement collection, unsupported row and unsupported
subject. All 151 mirror files parsed. Grouped preparation reports 30 diagnostics
in 20 files. The four remaining G8 sites cleared.

### G9-A named-argument positions

The prepared slots map each written argument to its declaration position and
include omitted source defaults. Call lowering and parent-constructor forwarding
read the original parameter at that position. The bootstrap and declaration
mirror no longer need either generic permutation method.

The named-argument native check exercised the three-position cycle, side effects
in written order, mutation of the three original reference arguments, and parent
forwarding with an omitted middle default. The named variadic checks also passed
for empty and unpacked tails, including parameter renames and recovery. All 151
files parsed. The four G9-A diagnostics cleared, leaving 26 diagnostics across
19 files. Both G9-B diagnostics remain on the inputs to `join_scoped()`.

### G9-B scoped C++ fragments

Every caller of `join_scoped()` supplies an ordered list of the existing
`cpp_scoped_declaration` records. Header publication still sorts and deduplicates
by symbol before building the list, and partition emission retains definition
ordinals for its placement decisions.

The namespace regression checked exact text and returned scope for empty input,
adjacent declarations in one scope, a return to a previous namespace and an
intervening global declaration. All 66 generated artifacts matched 833631b01
byte for byte. The partition regression passed. All 151 mirror files parsed,
with 24 grouped preparation diagnostics across 18 files. G9 is complete.

### G10 exception hierarchy and layout failure storage

The three layout parameters share a string-keyed map of compiler diagnostics.
Single and grouped diagnostics have a common base with a typed text accessor.
The PHP CLI retains its runtime-exception catch boundary. The mirror uses the
native Exception root for its reporting parameter.

The [layout probe](probes/declarations/layout_failure.php) requested the same
invalid layout twice for both failure kinds and checked object identity, source
ownership, offsets, error order and active-path cleanup. The
[native transport probe](probes/declarations/diagnostic_transport.py) tested
shared map entries, virtual message dispatch and typed rethrows. CLI stdout,
stderr and status matched 312cf3d0f byte for byte in text and JSON for single,
grouped and host failures. All 151 mirror files parsed. The six hierarchy
diagnostics cleared, leaving 18 preparation diagnostics across 15 files.

### G10 explicit throws at diagnostic call sites

The seven helpers return a diagnostic. All 65 PHP callers throw it, including
the null fallback in method compatibility. The typed-functions regression
checks that an exact override shares its slot, an admitted covariant return
keeps the original base method as its adaptation target, and an incompatible
return raises the signature diagnostic. Focused failures also exercised trait
conflicts, invalid object access, missing readonly initialization, worker
provisioning and safety, and ambiguous Python construction.

All 151 mirror files parsed. The seven nonreturning-helper diagnostics cleared,
leaving 11 grouped preparation diagnostics across 9 files. G10 is complete.

### G11 weak identity keys

The dependency coordinator and cycle validator share the same reference-call
graph. Both callers and targets are weak keys. Retirement explicitly removes a
caller's edges even when an older session still owns it. Callable signature
trie children and hash family buckets use the same native weak-key map, with
weak canonical results. The PHP bootstrap uses PHP WeakMap at each boundary.

The native weak_key_map fixture checks cross-interface identity, nested
edges, opportunistic cleanup and canonical reuse and expiry. The incremental
preparation regression retains the old session through retirement, failure
and recovery. All 151 files parsed. Seven preparation diagnostics remain
across six files, with no remaining G11 sites.

Against d384a237a, a pinned local PHP 8.5 process prepared 120 functions
after each of five edits. Each measurement used three alternating baseline
and candidate pairs after warm-up. In the final run the median preparation
CPU per edit was 9.68 to 9.40 ms without reference-return roots and 9.87 to
10.63 ms with 120 roots. Median process peak RSS increased 128 and 256 KiB,
respectively. Both local runs were slower with roots. dev002 was unavailable
for an independent timing.

### G12 scoped bundle reservations

PHP retains both callback entry points. Native operations hold a
`cpp_bundle_reservation` in the scope that reads or publishes artifacts and
return their own typed results. The filesystem provider waits in the kernel
for the shared or exclusive lock. A reader of an absent output directory
owns no descriptor. An existing directory gets a persistent lock file even
when its first visitor is a reader.

The native reservation regression keeps the reader process alive while a
competing writer acquires after return or throw. It also checks a partition
read ending before exclusive acquisition in the same process. Grouped
preparation parsed 152 files and reported five diagnostics in five files.

### G13-A required native availability

The native frontend, parser and file-root constructors take the required
selection immediately after the source or tokens, before optional parameters.
Standalone callers construct a fresh selection. Parser-created roots inherit
the parser's selection, and reparses inherit the held file's selection. The
PHP signatures retain their authored defaults and positional order.

The focused native probe compiles the authored boundary methods with a small
parse body. It checks distinct standalone selections, explicit module and API
settings, retained token and selection identity, and rejection of omitted
and null arguments. The PHP probe runs the actual file-body replacement path
when adding and removing an implicit body. All 152 files parsed. Two grouped
diagnostics remain, on the generator interface and the value-header union.

### G13-B PHP generator interfaces at the embed boundary

The native descriptor borrows its settled type through a weak handle and
supplies namespace-relative spelling, ordered headers, nullable capability
answers and optional key operations. The existing libphp bridge copies the
prepared facts into a PHP object implementing both generator interfaces.
The compiler mirror's emission orchestration is still a declaration stub.

The native facts probe checks forwarding and expiry. The embed probe compares
both recipes with the active PHP compiler adapter. The ordinary async header
matched all 3,141 bytes and the application hash matched all 6,793 bytes.
Unknown capability answers preserve the native static checks. A known negative
answer rejects the recipe. A missing hash expression and a missing equality
expression each reject the keyed recipe, while a supplied empty expression
crosses the boundary as the empty string.

All 152 mirror files parsed. Grouped preparation reached nine diagnostics in
six files. Eight share one newly visible pattern: a nullable token_kind
parameter defaults to token_kind::semicolon. A control on 65d489134 removing
only the external implements clause produced the same eight diagnostics and
the previously visible header union diagnostic.

### G13-C typed public header publication

Record callers use `publish_record()`. The complete collection header is
published by `publish_collection_header(application_collection_type ...)`;
internal collection-layout dependencies keep their existing publisher.
Against 84385f5b2 the Point record header and all seven files published for
a vector of Invoice owners matched byte for byte. Separate translation units
included only their respective public headers, linked and read the record
field and the vector element's field after the original owner left scope.

All 152 mirror files parsed. The header union diagnostic cleared. The eight
nullable enum defaults across five files remain.

### Nullable enum parameter defaults

Shared parameter preparation resolves a named case for a nullable enum
destination through the existing enum resolver and stores the ordinary
typed-destination conversion. A native PHP-flavor fixture checks the omitted
zero-backed case, explicit null, a different case and an omitted null default.
A foreign enum with identical backing is rejected. Renaming a case invalidates
the unchanged signature and repairing the default matches fresh compilation.

All 152 mirror files parsed. All eight optional terminator diagnostics cleared.
Grouped preparation now reports one missing override on Cpp_Grammar::function_header.

### Grammar interface overrides

The C++, JS, PHP and Python grammar classes now mark all three
`statement_grammar` methods as overrides. All 152 files parsed. Grouped
preparation next reports `Pipe_Provider::bind`. Both `bind` and `parse`
implement `expression_provider` and lack the modifier.

### Expression provider overrides

Both Pipe_Provider methods implementing `expression_provider` now declare
`override`. All 152 files parsed. Grouped preparation next reports a missing
`override` on `Symbol_Publication::discovered()`, the sole method in
`declaration_sink`.

### Grouped method and record contracts

All 152 mirror files parse. Preparation reports 291 distinct diagnostics across
33 files in this pass. Of these, 147 interface implementations and 34 inherited
virtual methods require an override. The other 110 declarations hide a
nonvirtual method and need review of the base declaration and intended dispatch.
A failed ancestor can still block dependent checks. Body preparation follows
successful declaration contracts.

### Explicit overrides and nonvirtual base methods

All 181 previously reported missing overrides cleared. There are 148 modifiers
on existing methods and 33 consumer-owned override stubs for trait contributions.
The trait declarations stay reusable. Each consumer stub names the originating trait
in its migration comment for the body port.

All 152 files parsed. Grouped preparation now reports 135 diagnostics across 23
files. The 120 hiding diagnostics resolve to 41 base methods via the prepared
base type's method lookup. The [base-method inventory](probes/declarations/nonvirtual_method_groups.tsv)
lists the derived declarations and an example PHP call per group. Of these, 100
sites resolve to 33 methods on type_definition. The AST accounts for 19 sites
on seven base methods, and borrowed_slot_function hides runtime_function::is_reference.
The remaining diagnostics are nine newly visible missing interface overrides
and six incompatible override signatures. See the [diagnostic ledger](probes/declarations/compatibility_preparation.tsv).

### Virtual source spans

All three ast_node span queries dispatch through the base handle. Twelve overrides
cover interpolation names and token slices, indexed and field insertions, and the
joined closing-angle type reference. The two trait consumers forward through private
aliases of the same range implementation. The focused ast_spans.py probe compiles
the mirror methods with a small lexical fixture and compares twelve observations
against actual PHP parser nodes. For indexed and field insertions PHP returns the
inner expression's byte bounds but the enclosing quoted token as source_text().
The joined type ends before the assignment byte in the shared >= token.

All 152 files parsed. Preparation cleared exactly the twelve span diagnostics,
leaving 108 hiding errors on 38 base methods, nine missing interface overrides
and six incompatible override signatures.

### Type-definition virtual methods

All 33 reviewed base methods have concrete PHP specializations. Preparation and
lowering use the selected type descriptor for operations such as condition
admission, storage support and operator lowering. The mirror now declares the
base methods virtual and marks same-slot declarations throughout the handwritten
descendants. Trait-provided overrides forward to shared implementations. The
nested async traits share a protected helper because a direct consumer can alias
only an ordinary method declared by its directly used trait.

All 152 files parsed. All 100 previous hiding diagnostics for these slots cleared.
Grouped preparation now reports 36 diagnostics across 14 files (123 previously).
One newly visible mismatch belongs to this batch: carrier_type_definition adds
an optional fourth snapshot argument to lower_cpp_update. PHP calls that form
only after narrowing to a carrier. Review a separate carrier operation while
retaining the common three-argument override. Six newly visible hiding diagnostics
refer to other type_definition methods and are indexed in nonvirtual_method_groups.tsv.

### Carrier update result

The three-argument carrier override delegates with snapshot disabled. The two
carrier-specific emitter calls use lower_cpp_carrier_update with an explicit
snapshot flag. The existing write fixture produced byte-identical C++ across the
change. Native checks cover discarded updates, returned old and new values,
write-back, and extraction failure.

All 152 files parsed. The carrier update signature diagnostic cleared. Preparation
reached two carrier descendants and exposed 15 more diagnostics there: seven
missing overrides each and one hidden lower_cpp_borrow on application_optional_type.
The ledger now contains 50 diagnostics.

### Carrier descendant overrides

Both application_optional_type and record_result_type_definition declare the
seven required overrides. The encoder asks a carrier_type_definition for its
payload borrow. A base-typed PHP probe confirmed that a nullable enum emits
(slot).value() and a record result inherits (slot).checked_ref(). The mirror
therefore declares lower_cpp_borrow virtual and overrides it on application_optional_type.

All 152 mirror files parsed. All 15 targeted diagnostics cleared. Preparation
now reports 36 diagnostics, including one newly visible hiding error on
nullable_enum_type_definition::dispatch_label_type.

### Declaration overrides and nullable enum label dispatch

All 13 previously visible missing overrides cleared. The two weak_hash_type
write methods forward to private aliases of the existing trait implementations.
Switch and match request dispatch_label_type through the subject's type_definition:
ordinary types select themselves, and a nullable enum selects the underlying enum.
The mirror now marks the base method virtual and the nullable enum method override.
A focused native switch/match fixture compiled with the PHP bootstrap distinguished
a present zero-backed case, a different case and an absent subject. A match label
from another enum with the same backing value was rejected.

All 152 files parsed. The 14 targeted diagnostics cleared and two interface
overrides became visible on ast_dependent_constant: dependency_source_key and
invalidate_dependencies. Grouped preparation now reports 24 diagnostics.

### Dependent constant and remaining hiding diagnostics

The dependent constant now explicitly implements both dependency_watcher operations.
All 152 files parsed; the two targeted diagnostics cleared and no additional
diagnostics surfaced. The remaining 22 include 14 hiding sites grouped under 11
base methods in nonvirtual_method_groups.tsv. All 11 need virtual dispatch for
PHP parity. The weak hash's iteration_output_type returns the base default
(null), but generated constructed-value vectors return their concrete iteration
output storage name. Hash-key admission is also called by generated family
selection, and runtime-function reference modes are consumed during argument
lowering. These dispatch changes remain pending.

### Remaining virtual base methods

The 11 reviewed base methods now declare virtual dispatch and all 14 previously
reported hiding sites cleared. The weak hash already marked iteration_output_type
as an override. The indexed update and the shared-owner hash-key methods forward
to their existing trait implementations through private aliases.

All 152 mirror files parsed. Grouped preparation reports nine diagnostics:
seven incompatible signatures, one override without an inherited target and
one newly reached missing override on ast_index_compound::reset_preparation.

### Indexed compound reset and signature review

The compound node now forwards reset_preparation through the same private trait
alias as the update node. All 152 files parsed. The only diagnostic removed was
the missing compound override; eight remain. Two arity implementations declare
uint32 where argument_binding_target declares int. Five collection methods narrow
an optional descriptor return to a required one (four cardinality_result methods
and constant_table_type::iteration_key_type). The eighth diagnostic is a trait
hook implementation, weak_hash_type::lower_cpp_write, marked as an override
without an inherited virtual slot.

On a temporary copy of the staged mirror, aligning the two arity methods and
their shared trait to int, matching the five nullable return contracts and
removing the unsupported override cleared all eight diagnostics. The next
reported error was an uninitialized readonly providers property in the staged
expression_provider.phs. These trial changes are not in the mirror.

### Signature alignment and constructor staging

The arity, optional return and weak-hash trait-hook changes cleared all eight
previous diagnostics. All 152 files parsed. The first visible body diagnostic
is now the uninitialized readonly providers field in Expression_Providers.
PHP assigns providers, inputs and fingerprint after processing registrations.
The authored mirror constructor throws. The declaration probe strips its body
and emits an empty constructor, creating a successful fallthrough path. Restoring
only that throw in a temporary staged project cleared this diagnostic; the next
reported field was modules in 01_prepare_inputs/modules.phs. The readonly
contract and the actual probe are unchanged by this batch.

### Throwing constructor stubs

The probe retains the authored constructor body when it contains an explicit
throw, including its original conditions and source lines. The focused
constructor_staging.py control accepts an unconditional throw and reports
the missing readonly field on both normal and conditional fallthrough paths.
All 152 mirror files parsed. The providers diagnostic cleared. Grouped
preparation now reports an argument-count mismatch in pipe_syntax: its stub
has no parent constructor call and provider_syntax requires three arguments.
The PHP implementation forwards end, captures and handle explicitly.

### Pipe syntax parent forwarding

The mirror forwards end, ordered capture offsets and the parser handle to
provider_syntax. Box absent handles explicitly as null: directly converting
a nullable string to mixed extracts the string payload. The native capture
probe reads the inherited fields for a nonempty string, an empty string and
null. Constructor staging preserves parent-qualified calls.

All 152 files parsed. The parent arity diagnostic cleared. Grouped preparation
next reports Scope_Collection::$scope. Its authored constructor initializes
the readonly field; the staged constructor omits the assignment.

### Constructor field initialization in declaration staging

The probe keeps each authored constructor body so preparation can check its
actual initialization paths. Both Scope_Collection::$scope and
parsed_name_path::$name now pass. The focused probe accepts a direct readonly
assignment and an unconditional throw, and rejects an uninitialized normal
return, a conditional-only assignment and a conditional-only throw.

All 152 files parsed. The first visible preparation diagnostic is now Parser::$root
in 03_parse/parser.phs. The mirror declares a required ast_file_node and its
constructor completes without assigning it. The PHP parser creates the root later,
after determining the namespace.

### Parser root lifetime

Both parsers declare a nullable owning root. Whole-file parsing creates a fresh
root after reading the optional namespace. Method fragments retain their lexical
file scope, and standalone JS fragments get individual roots. The PHP frontend
and parser checks cover these identities. The mirror retains its declaration-only
parse stub. Its required-root accessor also passed a focused PHP-flavor compilation.

All 152 files parsed. Grouped preparation now reports one visible diagnostic in
the ast_storage_write constructor stub, which omits the parent span arguments.

### Storage write construction

The mirror forwards the token span to the parent and initializes the readonly
name. A native probe ran the authored constructor with a recording base in
place of the still-stubbed ast_node constructor and observed 17:259:counter.
All 152 files parsed. The next visible parent-constructor arity diagnostic
is in ast_statement_block in 03_parse/structures/blocks.phs.

### Statement block construction

The mirror forwards the span, attaches children in source order and stores the
four fields as PHP does. A PHP check verified both child identities and parent
links, scope identity and span. All 152 files parsed. Preparation clears the
parent arity diagnostic and stops at passing the block itself to attach during
construction. Native execution of this constructor remains blocked. An existing
type-reference probe attaches children through the completed owner after construction.

### Independent body diagnostics

Fresh and resident preparation collect source diagnostics across eligible
ordinary bodies and the entry after declaration settlement. A failing body
stops at its unsafe statement. Demanded static implementations and graph
validation retain their downstream phase barriers. The two-file regression
compares structured diagnostics on both paths through three failures, repair
of one sibling, and full recovery.

All 152 mirror files parsed. The current ledger records 132 diagnostics in 32
files: 130 parent constructor argument-count errors, one constructor owner
handoff, and one uninitialized readonly field. The 58 ast_node parent calls
break down by the work in the corresponding PHP constructor:

| Constructor work | Count |
| --- | ---: |
| Forward the span and initialize fields without child attachment | 8 |
| Attach individually named children, including optional ones | 35 |
| Attach ordered child collections, sometimes alongside individual children | 11 |
| Special handling for continued comparisons, enum publication, deferred function ends or sibling-chain traversal | 4 |

The ledger names each affected constructor. The first eight can proceed
independently of the completed-owner design. Copy each PHP span expression:
a single-token node can use start + 1 and other nodes derive boundaries from
children. Preserve conditional attachment, ordering and non-owning indexes.

### Child-free AST constructors

All eight Batch A constructors now forward their PHP token bounds and initialize
their fields. The PHP-flavor member parser accepts the declared field name
`namespace` after an ordinary instance access, allowing produced bindings to
initialize their readonly namespace to null. The leaf_constructors.py native
probe runs the mirror constructors against a span-recording base and compares
the results with live PHP nodes, including selector occurrence identity and order.

All 152 files parsed. Grouped preparation reports 124 diagnostics across 30
files, down from 132 across 32. The 50 remaining ast_node arity sites consist
of 35 individual-child, 11 ordered-collection and four specialized constructors.
The other 74 comprise 72 parent arity errors, one constructor owner handoff and
one uninitialized readonly contract field.

### Declaration-only statement block and child-bearing constructors

The statement block and all 46 Batch B/C constructors now forward their token
spans and initialize their fields. Each has a searchable
`###:migration_issue:child_attachment` tag naming the deferred attachment.
Grouped preparation checks constructor admission and definite initialization;
child-to-parent links remain work for the executable-body port.

All 152 files parsed. The 47 targeted diagnostics cleared without new ones,
leaving 77 across 24 files: four specialized ast_node parent calls, 72 other
parent-constructor argument mismatches and one uninitialized readonly contract.

### Specialized ast_node constructors

Binary expressions use the left start and right end. Type references keep
their first-child and sibling links. Functions forward the header end with
defer_end enabled. The enum constructor keeps the supplied name, namespace,
backing and cases, initializes an empty method index and explicitly throws
until its canonical definition can be built with the completed owner. Child
attachment and enum publication are tagged for the executable-body port.

All 152 files parsed. All four ast_node constructor arity errors cleared. The
73 remaining diagnostics are 72 other parent-constructor arity errors and the
uninitialized readonly contract field.

### Constructors forwarding to type_definition

All 22 mirror constructors now supply a string argument to the base constructor.
Two callable constructors reserve signature spelling in typed throwing helpers.
Four constructors explicitly throw pending checked fixed-array layout or
publication of owner-dependent enum, record and exception descriptors. The
declaration pass does not exercise those runtime behaviors.

All 152 files parsed. The 22 targeted errors cleared, leaving 51 diagnostics
across 13 files: 50 other parent-constructor arity errors and one uninitialized
readonly contract field.

### Runtime function and call-expression constructors

The seven runtime descriptor subclasses forward their signature metadata. The
six call-expression subclasses forward the span, call name and operands; provider
names widen to expression handles in source order. Generated type lookup, regex
callback parameter construction and attachment of an inline job's iteration
binding are tagged for the executable-body port. A focused preparation run
also retained the new helper bodies and produced the same diagnostic inventory.

All 152 files parsed. All 13 targeted errors cleared, leaving 38 diagnostics
across 13 files: 37 other parent-constructor arity errors and the uninitialized
readonly contract field.

### Overload tables, type references and repeating statements

Five runtime overload constructors now forward their arity tables and selection
metadata. Four type-reference constructors forward token spans, names and
available child links. Three loop constructors forward their bodies and
initialize their own fields. Generated regex list-context lookup, checked int64
extent decoding and the three loops’ child attachments remain tagged for the
executable-body port.

All 152 files parsed. The 12 targeted errors cleared, leaving 26 diagnostics
across 11 files: 25 other parent-constructor arity errors and the uninitialized
readonly contract field.

### Final parent-constructor forwarding batch

All 25 remaining parent calls now supply the mirror base signatures. Record and
trait construction pass their field maps to ast_field_owner. Child attachment,
record member indexing and owner-dependent record definition publication are
tagged for the body port. The staged project enables the general API for the
file-body symbol’s SHA-256 digest. The PHP-flavor parser admits the declared
field name weak after ordinary instance access.

All 152 files parsed. Grouped preparation and a run retaining the four new
helper bodies both reported only method_adaptation::$contract. Its constructor
is empty and also declares a readonly weak implementation link.

### Method adaptation weak links

The constructor initializes both readonly links from their corresponding declaration
arguments using `weak()`. All 152 staged files parsed, grouped preparation reported
zero diagnostics, and the project command completed C++ publication. Executable
body parity and native compilation are outside this declaration probe.

### Native object compilation

The private record layout walk now follows optional field storage to its payload
before collecting declarations. In the regenerated mirror the only changed
translation unit was `03_parse/structures/structs.cpp`, which now includes
`enum_dependency_use.hpp` for `ast_nullsafe_member::$enum_property`.

All 152 staged sources parsed and prepared without diagnostics. Clang 18.1.3
on dev002 compiled all 153 manifest entries to fresh objects with C++23, libc++
and `-O2`, without a forced include.

At `b344d05c8`, Clang and mold linked those same 153 objects on dev002 with
the three manifest archives (filesystem, process and runtime) and the matching
static libc++, libc++abi and libunwind libraries. With no arguments the
executable exited 0 with empty stdout and stderr. The staged entry creates
a file invocation and returns 0. This verifies linkage and startup; compiling
a source file with the native executable remains a separate milestone.

See the [declaration mirror ergonomics audit](mirror_ergonomics.md) for the
source-level issues visible at this checkpoint.

### Owner-written properties in both implementations

The PHP compiler and PHS mirror now use private setters for externally readable
owner-written fields, including fields previously covered by a readonly class.
Private storage stays private. AST argument and field inventories initialize
in their declaring base. PHP file completion explicitly rejects a second
publication, including an empty one.

The mirror's 152 files parsed and prepared without diagnostics. On dev002 the
153 translation units compiled, linked and the staged entry exited 0. The final
regeneration produced byte-identical C++ sources and headers to that native run.
This change to write access does not yet construct canonical descriptors that
need a completed owner.
