# Runtime 2 boxed table materialization

Doc Status: planning

The opt-in `private-boxed-materialized-proof-v1` profile tests whether ordinary boxed tables can keep packed history on the table owner. The box and table payloads remain 24 bytes each, with 8-byte alignment. The shared control retains its existing descriptor pointer at offset 16. The materialized descriptor has the same finish callback as the packed descriptor and carries one canonical membership key in the existing membership slot. Readers can identify that key across application and archive units.

A dense append leaves an ordinary table packed. A sparse or text-key append marks the committed owner. A successful ordinary integer removal marks the committed owner, including removal of its final row. An absent key leaves the owner and shape intact. A mixed write that detaches copies the marker, and a failed detach leaves the pre-existing owner and rows intact. Dynamic aliases see the same marker and changes in place. Clearing resets the owner to packed, including through dynamic aliases. Rebinding gives the local its new owner and leaves other aliases on the previous owner. The private boxed inspector presents the ordinary materialized table to the existing writer as object-shaped and retains the explicit list and object behavior.

The native `keyed-history-alias` oracle produces `[90]|{"0":90}` for mixed and `{"0":90}|{"0":90}` for dynamic. Native clear produces `[]`. The installed proof matches those cases and adds absent removal, in-place clear as seen by both aliases, rebinding, and a provider-produced owner received across the archive boundary. The ABI-level regression also observes a retained nested owner moved during row removal and released once.

## Generation verification

The three-unit ABI proof linked the current emitted implementation, a descriptor-aware reader, and the unchanged prior-v4 mutators. The older mixed detach lost the marker and the older in-place clear retained a stale marker. The package boundary therefore treats these semantics as a distinct canonical value ABI. Existing strict package compatibility applies to all ordinary packages selected by this profile, including scalar-only and companion archives. They must be republished for a new installation. The existing v4 profile and default profile remain separately selectable.

| Publication | Exact generation |
| --- | --- |
| Proof boxed JSON | `e25ae53db7d2ac7f36809e8afe9ef3997fe0c5b39dd38dec9b14f91ace3e7aba` |
| Proof private removal and owner provider | `b3f97152ebc998a5dd3dd9b73bf51599d2921c0d7771f6a654be2fec09216f1f` |
| Prior v4 mixed/dynamic mutation provider | `72b655beb7c197c1589db224d4f4d41be1f5126cbab719032d065495eb9bbb54` |
| Scalar JSON under the default staged profile | `e599b98cc82cd46ac10cecdc6d448e0f267b5860593f43edd6aa5f5be01c214c` |

The proof canonical value ABI is `runtime_2-8f94d91841846e0ced8f5b9d975a754535918ea89d2042def370cc23d1144b36`. The prior v4 ABI remains `runtime_2-3a20754b44193f41ad577e50fe01c571d2b66ff839bf6e76030852d372bb310f`. The default scalar value ABI remains `runtime_2-fe9a29abd77abbef21cc7bf1ecfe4a5dc2a3eb309ec29660aa93aa950a68a83e`.

## WSL proof

Local working evidence is retained in `/tmp/scpp-r2-boxed-owner-proof.1Y7H86NV`. The relocated launcher ran debug and release applications linked against the relocated JSON and private proof archives. `qualify.py` checks both archive inputs and excludes source fallback in the link manifest. `boundaries.py` checks both incompatible archive directions, repeated compatible runs on warm caches, default scalar JSON, and the public removal denial.

The focused emitted-IR replay (`audit.py`, output in `audit.log`) ran with ASan, LSan, and UBSan. All seven allocation denials finished with zero live blocks. Injections 4 and 5 denied the new mixed owner and row buffer and preserved both previous tables through the application finally. The three-unit ABI probe recorded 25 acquisitions, 25 releases, and zero live blocks, including the managed row and clear/rebind controls.

The initial private hook exercised ordinary nonnegative integer keys.

## Ordinary source removal under the opt-in profile

The follow-up publishes `remove(key)` from the generated member bindings for PHP, C++, and JS source when the installation selects `private-boxed-materialized-proof-v1`. Its exact int64 and readonly string inputs reuse the existing packed range and text normalization. The emitter mutates the selected writable slot and preserves entry order. The mixed receiver detaches only on a hit. It acquires both replacement blocks before retaining rows or changing the slot. Dynamic aliases observe removal in place. A null receiver or an absent key returns false. Ordinary keyed and packed tables and explicit JSON objects share the row removal operation. Explicit JSON arrays reject text arguments and return false for an in-range integer miss.

The separate `runtime_2/qualification/boxed_json/removal_check.py` witness stages both profiles. It compares one unchanged four-unit PHP, C++, and JS source fixture against the native reference and the installed Debug and Release applications. It also checks separately an expression receiver, the opt-in source admission without a JSON module grant, invalid inputs, the detached ordinary mutator and archive rejection under prior v4. The relocated LLVM 2 application uses a detached JSON archive and never links reference application objects.

ASan, LSan, and UBSan covered all 40 counted allocation denials. Requests 13 and 14 preserve the prior heap-backed key and value in both mixed handles through the caller's finally. A missing text key on a shared mixed owner adds zero allocations. The earlier opt-in profile still publishes its exact JSON archive pin `6f2b932688f39ccbc91439624c5c281e529a320a2b966e10fc8aa0028680d2fc`. The materialized profile still publishes `e25ae53db7d2ac7f36809e8afe9ef3997fe0c5b39dd38dec9b14f91ace3e7aba` and uses the same canonical value ABI as the initial proof. The detached ordinary mutator pin is `bd2fafdecc5c00bde556205c683357bb14160931f5def01cae4dcdcff17086d0`. The archive consumer binds a caller-owned string local through the existing readonly-reference rule.

## Decoded JSON array removal

The native preview matches the published JSON contract. Removing an existing integer index shifts the logical keys of surviving entries by one and preserves array identity through alias writes, clearing, and reusing an empty array. An in-range miss returns false before acquiring or moving anything. The packed-range and text-key diagnostics still apply.

The materialized profile now selects a dense position directly. After any checked mixed detach succeeds, it releases the erased value and moves each surviving suffix value to its new integer key. Owned rows move as raw slots with the existing live-count boundary, so each surviving value retains one owner in that table. The array can again accept an append at its new length. The ordinary and tagged-object operations keep their original keys and order.

The installed Debug and Release fixture matched the native preview for reindexing, owned suffix values, mixed isolation, dynamic alias visibility, clearing, and repopulating empty arrays. All 55 array allocation denials left zero live blocks. Requests 19 and 20 denied the detach owner and row buffer and preserved both arrays in the caller's finally. The allocation counts for integer misses and successful dynamic alias removal match controls without the removal. The original 40-denial keyed witness also passed.

The prior v4 and materialized JSON archive pins remain `6f2b932688f39ccbc91439624c5c281e529a320a2b966e10fc8aa0028680d2fc` and `e25ae53db7d2ac7f36809e8afe9ef3997fe0c5b39dd38dec9b14f91ace3e7aba`. An early materialized-profile archive may still return its original reindex denial. The detached archive `c40d2dac35bc53d10d1fd4c8095e5ad22d2ed778e633bfa247abaeec6e2de8fc` verified that diagnostic under both builds. Rebuild such archives to enable array removal in those bodies.

Boxed storage in presently unsupported instance or global slots and promotion to the Alpha profile remain open.

## Boxed SDK observation and admission replay

The materialized profile now admits `count`, `empty`, and `has` for the published mixed and dynamic forms. `count` requires a table. `empty` observes a table's entry count or a boxed string's byte length and reports `invalid_empty_operand` for other tags. `has` checks key presence, including entries storing null. It uses the same integer range and text-key normalization as indexing. A readonly `has` call selects the boxed handle before evaluating the key. If the key expression rebinds the local, the call still observes the original handle. The existing writable `remove` receiver follows its selected binding. The installed allocation observer reports zero extra allocations for cardinality and membership on existing values.

The unchanged PHP case generated by `standard_collections/boxes.py` now prints `31111023133111102210` in installed Debug and Release. The cross-flavor native-matched witness in `runtime_2/qualification/boxed_json/observations/` checks both families, presence of null, embedded NUL, numeric strings, large text keys, temporary receivers, receiver rebinding, boxed byte length, and the empty-table alias after clear. The earlier v4 JSON pin and the materialized JSON pin both reproduce exactly.

The replay began at `7b94e8d39`. The table records the first remaining stops after the observation slice. These are points to reduce independently before any default change.

| Published coverage | Installed materialized stop |
| --- | --- |
| `boxes.py` boxed method fixture for C++ and JS | The replay originally stopped at positional literals and bracket keys. Those now pass in opt-in v5. The unchanged full method fixtures first reject `clear` on mixed in both flavors. |
| `boxes.py` full boxed workload | After admission of the six kind predicates, the unchanged predicate prefix reaches the missing PHP `cli_args()` alias. The larger workload also includes boxed arithmetic, structured casts and callbacks. |
| `boxed_operations.py` and `boxed_conversions.py` | Binary boxed operators are rejected. The conversion workload first rejects checked boxed extraction to `int16`. |
| `boxed_policies.phs` | Coalescing assignment stops at the simple indexed assignment restriction. |
| `boxed_elements.phs`, `boxed_elements_buffer.phs`, and `boxed_elements_collections.phs` | Generic boxed value transport is unavailable. Some fixtures first reach the literal restriction. A reduced existing empty-table binding still fails `Element` for `buffer<mixed>`, `vector<mixed>`, and `hash<dynamic,string>`. |
| `boxed_elements_records.phs` and reduced field/global declarations | Instance and static fields reject boxed types. A dynamic namespace global also rejects its storage type. |
| Reduced `isset(box[key])` and `box[key] === undefined` | The replay reached compiler fatals in the legacy lowered boxed probes. The focused v5 qualification below now passes. |

Raw baseline and reduced observations are retained under `/tmp/scpp-r2-boxed-coverage.YwamCs5L`. The installed witness and compiler-emitted allocation replay run through `runtime_2/qualification/boxed_json/removal_check.py`.

## Boxed indexed presence

The two original repros were `$box mixed=[]; $box["key"]=0; echo isset($box["key"]);` and `$box mixed=[]; echo $box["key"] === undefined;`. The former reached the legacy boxed null test and the latter reached the legacy C++ membership adapter. Materialized v5 now uses the existing inline kind test, checked key lookup, and membership operation. The ordinary box, owner, archive, and kind layouts retain their previous definitions.

The installed probe compares seven traces with the native preview in Debug and Release. A null `isset` receiver skips the key. A reached key expression runs once before the receiver check, which precedes key normalization. A scalar with a negative integer key therefore reports `boxed_expected_container`. An `undefined` comparison always evaluates the key, including for a null receiver, and applies the packed range check before the receiver check. A negative key reports `packed_integer_key_limit`. Both failures unwind through `finally`. Stored null is absent for `isset` and present for either `undefined` comparison. False, zero and empty text remain present. A receiver rebind during key evaluation preserves a mixed snapshot, while writes through a retained dynamic alias remain visible.

The detached installed probe uses the v5 inline representation with an empty archive and native link-input inventory. A synchronous probe borrows an already live text key. The counted checks found zero additional allocations and zero live blocks after all eight injected failures. The prior v4 and materialized JSON archive pins remain `6f2b932688f39ccbc91439624c5c281e529a320a2b966e10fc8aa0028680d2fc` and `e25ae53db7d2ac7f36809e8afe9ef3997fe0c5b39dd38dec9b14f91ace3e7aba`. The WSL witness is `runtime_2/qualification/boxed_json/presence/main.phs`, run by `runtime_2/qualification/boxed_json/removal_check.py`.

## Boxed kind predicates

Materialized v5 publishes the native PHP identities for `is_null`, `is_bool`, `is_int`, `is_float`, `is_string`, and `is_array`. PHP accepts both boxed families. The existing general source overload takes exact mixed, with general API selection for JS. Ordinary declarations keep their own function identity. The emitter observes the existing scalar tags or table owner. Both decoded JSON objects and arrays have the container kind. Empty arrays are containers, and false, zero, and empty text retain their scalar kinds.

The native PHP kind requires a value with a published kind. A bare nullable or Result has no PHP-kind admission. An explicitly extracted payload uses its existing checked conversion and then its own kind, so a failed extraction preserves the caller's destination and runs finally even when preparation knows the result tag. The installed fixture checks nullable bool, integer, float, and text payloads and checked integer, text, mixed, and dynamic results. It also checks once-only value production, discarded predicates, mixed snapshots, dynamic aliases, and shared tables through PHP, C++, and JS source calls.

The installed Debug and Release witness compares four complete traces with native preview, including three `carrier_no_value` exits. The source fixture and sanitizer harness are `runtime_2/qualification/boxed_json/kinds/` and `runtime_2/qualification/boxed_json/kind_check.py`. Prior v4 and materialized v5 retain their exact boxed JSON package pins.

The unchanged published predicate prefix reaches `cli_args()`, which still lacks its boxed CLI publication. A direct static vector still lacks the kind observation in this installation, and a nonempty boxed literal reaches the existing standalone literal restriction. These are separate admission gaps. The general non-PHP dynamic overload and bare carrier predicates are denied by native preview. Advancing either would change the published language surface.

## C++ and JS positional tables

Materialized v5 admits positional boxed lists and exact integer or string bracket keys for the C++ and JS source flavors. C++ retains contextual typing. JS retains its ordinary inferred dynamic family. The fresh literal gathers each prepared element once in source order before obtaining the table and row storage. It inserts the snapshots using existing boxed slot ownership and the dense keys implied by the literal. Nested same-family positional lists use the same path. An indexed write uses the existing checked named-slot operation.

The matching native witness covers mixed detachment, dynamic shared writes, encoded string keys, missing-key tests, and key expressions that rebind a local. A direct lookup follows the replacement local after the key expression. A prior lookup in a nested chain keeps its selected child across the next key effect. Plain writes evaluate the RHS before the key in the qualified preview path. A rejected key preserves the original destination and runs its finally. The two installed Debug and Release flavors reproduce all three native traces with no native link inputs. The earlier published cast-and-nested-index witness prints `21` and exits 8 in both flavors.

Each ASan, LSan, and UBSan allocation witness denies four acquisitions. The two replacement failures occur after all three element evaluations and preserve the original table through finally. All eight failures leave zero live blocks. V4 and V5 retain their exact JSON publication pins and there is no new carrier layout.

The changes cover positional literals. Nonempty keyed and object literals still need their separate duplicate-key publication. The full C++ and JS method witnesses now reach the existing `clear` admission gap. The standalone append statement and nested stores are separate lowering gaps. The installed witness is `runtime_2/qualification/boxed_json/positional_check.py`.

## Boxed clear across source flavors

The opt-in materialized profile publishes the existing writable-receiver, zero-argument `clear()` method for both `mixed` and `dynamic` in C++ and JS source. The PHP spelling continues to use the same operation. Lowering still uses the existing checked clear, which publishes a new empty table when a shared mixed owner must detach and clears a dynamic owner in place. The storage and archive pins stay the same.

The detached installed Debug and Release witness compares seven traces with native preview. It checks all three source spellings, the unchanged mixed copy and its insertion order, clearing a shared dynamic table during PHP traversal, retained current values, reuse and rebinding. It also checks decoded array and object identity after clear and repopulation, plus six scalar/null failures that run finally. The unchanged PHP, C++, and JS published method batteries all produce `31111023133111102210`. The v4 control retains its PHP method and denies the C++ and JS spellings. Independent C++/JS traversal and temporary receivers remain outside this slice.

Run the installed and counted allocation witness with `runtime_2/qualification/boxed_json/clear_check.py`.

ASan, LSan, and UBSan found zero live blocks after all 36 acquisition denials across the C++ and JS witnesses. In each flavor, the last of ten mixed allocation sites is the detach attempted by clear. Its failure leaves both prior values visible in finally. The dynamic clear adds zero acquisitions to its eight-allocation setup.

## Boxed instance fields

The opt-in materialized profile admits `mixed` and `dynamic` instance fields in ordinary records and classes. Both use the existing 24-byte, 8-aligned boxed slot. Preparation marks their enclosing value records managed without granting boxed Element or carrier evidence. LLVM 2 emits the same type as local boxes, initializes inactive fields to canonical null and uses the existing boxed reset for heap member cleanup. Prepared whole-field assignment and record copy use the common box assignment and ownership operations.

The installed PHP-flavor witness covers null-defaulted classes, explicit data-record inputs and constructor assignment, a boxed field returned after its object dies, mixed detachment, dynamic alias mutation and rebinding. It checks cross-unit record replacement, a checked RHS failure preserving the prior field, and a field-layout edit, source deletion and recovery against a fresh build. Debug and Release match native preview. Prior v4 and materialized archive pins retain their exact values. The native lowered comparison rejects declaration initializers on boxed instance fields, including `= null`. Indexed mutation on a boxed field still needs the prepared holder/key path and remains separately gated. Static properties and globals keep their existing admission.

Run the installed and counted allocation witness with `runtime_2/qualification/boxed_json/instance_field_check.py`.

ASan, LSan, and UBSan report zero live blocks after 13 record and 9 constructor acquisition denials. Two record-copy failures preserve the old mixed field, dynamic field and label. Failure to allocate a replacement object and failure to initialize its later text member both preserve the prior owner. The prior authored destructor runs once and an incomplete replacement has no authored destructor call. The unchanged larger boxed-records preview witness now reaches record Element admission at its first vector declaration and the existing PHP keyed literal restriction.

## PHP boxed keyed literals

The opt-in materialized profile admits nonempty PHP bracket-keyed literals and brace objects for mixed and dynamic. The qualified keys are integer and string literals, including the implicit string names in brace objects. Each value and its prepared conversion finish once in source order. The emitter validates the entire saved key sequence before checking for duplicates during insertion. It reuses the ordinary table, key normalization, row ordering and materialization rules. A partially constructed table remains private until every entry is inserted.

The native preview and detached installed Debug and Release match eight traces. A duplicate normalized key reports `duplicate_initializer_key`, including `"0"` with `0` and repeated brace keys. All otherwise successful values have run when a duplicate is reported. An out-of-range key anywhere takes precedence over duplicates. A failure during value evaluation skips later values and key validation. All three diagnostics bypass source catches, run finally and preserve the prior destination. The success trace covers numeric-string and binary keys, exact insertion order, packed shape, nested input, and an owned snapshot preceding a rebind.

ASan, LSan, and UBSan report zero live blocks on the ordinary duplicate failure and all 19 injected acquisition failures. Source deletion, warm recovery, C++ and JS positional controls, PHP empty forms and the exact prior pins passed. The larger unchanged `boxed_elements_records.phs` now reaches only its two implicit record Element checks. Computed and unary-negative boxed literal keys remain outside the preview's lowered admission.

Run the installed and counted allocation witness with `runtime_2/qualification/boxed_json/keyed_check.py`.

## Composed Element lifetime for boxed fields

An admitted opt-in v5 instance field contributes its existing nonthrowing boxed copy, relocation and destruction facts to its enclosing record. The range descriptor uses the settled member layout and composes its existing record operations with boxed retain, assignment and reset. The leaf callbacks share the same 24-byte slot geometry for mixed and dynamic. The field transport keeps mixed value semantics and dynamic alias identity. Records still need the ordinary copy and range evidence for every other member. A standalone boxed collection element keeps its previous admission.

The unchanged `boxed_elements_records.phs` passes with the matching installed preview C++ and LLVM collection SDKs and detached Runtime 2 Debug and Release. It exercises an implicit shared-generic snapshot, vector growth and copying, nested vectors, hash replacement, and buffer cleanup through a catch. A separate cross-source case qualifies vector suffix rollback, buffer initialized-count preservation and hash destination rollback with boxed fields preceding a fallibly copied string. The focused runner also checks ABI pins and source deletion and recovery after a record layout edit.

The native comparison in `runtime_2/qualification/boxed_json/element_check.py` takes the preview compiler checkout and the directory containing its matching `sdk-cpp` and `sdk-llvm` publications. The uninstalled native-reference profile alone does not publish the collection path used by the frozen fixture.

ASan, LSan, and UBSan found zero live blocks after all 44 acquisition denials. Five failures during vector growth and suffix construction preserve the old size and prefix, two buffer failures preserve the initialized count, and two hash failures preserve the old boxed values and managed label.

## Indexed writes through boxed fields

The opt-in materialized profile admits plain bracket assignment through an existing writable boxed instance field. Direct field stores retain their holder and match the preview's RHS-before-key trace. A nested store retains the selected holder and snapshots each key in source order before the RHS. It descends through the current contents of that field after the RHS, even when the holder variable or the field was rebound. The existing boxed store performs the final insertion. Mixed writes commit private child copies back from the leaf, and dynamic writes reach the existing shared child.

The cross-unit fixture matches ten native traces in detached installed Debug and Release. It shows the last selected holder retiring after the write, an owned text key surviving a later rebind, mixed copy isolation, dynamic shared visibility and separate absent, null and scalar intermediate outcomes. The nested missing-key diagnostic uses private ID 292. Warm source-edit and deletion recovery and both prior profile pins pass. Computed and named dynamic writes, append, compound operations, and independent nested-local writes retain their prior admission.

ASan, LSan, and UBSan report zero live blocks on all 23 mixed and 12 dynamic acquisition denials. Late failures across the three mixed detach levels preserve the original field and external mixed copy. Dynamic key-owner and row allocations fail without publishing a partial write through either alias.

Run the exact qualification with `runtime_2/qualification/boxed_json/indexed_field_check.py`.

## Indexed writes through boxed locals

Opt-in materialized v5 also admits plain nested bracket assignments through a prepared local or parameter binding. The same path operation uses the address of the binding. Keys are saved in source order before the RHS, and descent uses the value in that binding after RHS evaluation. An instance-field path instead retains the previously selected holder. Both forms use the existing checked path and mixed or dynamic publication behavior.

The three-source fixture covers PHP reference parameters, C++ mixed and JS dynamic locals, key and RHS rebinding, saving a heap-backed key across RHS mutation, a missing or null intermediate and an RHS failure. Detached Debug and Release match native preview. The failure paths preserve already completed RHS effects while leaving aliased boxes untouched. Warm edit and deletion recovery and the exact prior pins pass. Computed and named writes, append and compound assignment keep their earlier admission.

All 30 mixed and 17 dynamic injected allocation failures leave zero live blocks. A failed late mixed detach preserves the root rebound by the RHS and its independent previous owner. Dynamic leaf growth leaves both old and newly selected aliases unchanged when the store fails. Run the exact local qualification with `runtime_2/qualification/boxed_json/indexed_local_check.py`.

## Boxed bracket compound assignment

Materialized v5 admits eager checked bracket compounds and the PHP conditional `??=` spelling on qualified locals, reference parameters and retained instance fields. An eager operation saves keys and snapshots the existing leaf before the RHS. It applies the prepared scalar operation to that snapshot, checks that the result has its old kind, and requires the same leaf in the current path before committing. A valid RHS removal stays removed. Mixed publishes private copies from the leaf back to the root, and dynamic updates the selected shared table. Numeric operations use the existing signed-word and binary64 arithmetic and guards. Text uses the authored append provider and acquires the final boxed string only after concatenation succeeds.

The conditional path skips its fallback for a present non-null leaf, including false. A direct mixed null binding can acquire a table. A direct dynamic null and a noncontainer intermediate reject before the fallback. If the fallback runs, commit resolves the saved path again through the selected holder or current local binding. Computed and named dynamic writes, append, and standalone indexed updates keep their earlier activation boundaries.

Fifteen traces match the native C++ reference, the matching installed preview C++ SDK, and detached Runtime 2 Debug and Release. They cover all eager integer compound operators, the admitted binary64 arithmetic, PHP text concatenation, C++ and JS text addition, an RHS replacement and removal, and conditional short-circuiting. The existing installed legacy LLVM preview matched 14. It exits with signal 11 and empty output when the RHS calls `remove` on the compound's selected leaf. The separate `remove` control succeeds. The exact reduced compound prints `R|true` and reports `boxed_missing_key` on the installed C++ preview and Runtime 2. That legacy comparator is tracked separately.

ASan, LSan, and UBSan report zero live blocks on 27 eager and 14 conditional allocation denials. Thirteen reached eager failures leave the original text and alias intact. Dynamic fallback insertion failures preserve the old row and alias count. Both adjacent plain path qualifiers and the exact v4/v5 pins pass. Run `runtime_2/qualification/boxed_json/indexed_compound_check.py` for the focused regression.

## Boxed append

Materialized v5 admits ordinary `[]=` append on prepared local and retained instance-field paths. Nested append saves every path key before the RHS, then reads the selected root's current contents. It uses the same private-child write-back as indexed stores. Mixed detaches copies, and dynamic siblings retain shared visibility. Mixed can bootstrap a null direct receiver. Dynamic null and invalid nested containers use their existing diagnostics.

The reached table supplies the next key. Packed tables and decoded arrays use the dense length. Materialized tables inspect live integer rows, so removing the previous highest key allows that position to be reused. Text rows never advance the integer key. The checked insertion receives a known fresh key and skips duplicate lookup. Key exhaustion is `packed_append_key_limit` on private diagnostic 293. The existing boxed slot, table layout, and archive pins stay the same.

Six native C++-reference traces match detached installed Debug and Release. The three-flavor fixture covers locals and fields, RHS and key rebinding, decoded array/object shape, sparse keys, the exact maximum key and exhaustion, null and noncontainer failures. The 25 mixed and nine dynamic injected failures leave zero live blocks. Mixed detachment and dynamic growth failures preserve the previous field and alias state. Warm recovery, prior pins and computed append denial pass. Run `runtime_2/qualification/boxed_json/append_check.py`.

The separate installed legacy LLVM comparator traps on materialized removal even without append. The reduced `$value mixed=["s"=>4,7=>1]; $value->remove(7); echo count($value);` exits with signal 11 and empty output. Installed preview C++ and Runtime 2 both print `1`. The legacy LLVM comparator passes the other five JSON-independent append traces. The separate historical remove finding leaves the append qualification based on the C++ and Runtime 2 results.
