# Project workflow readings

Doc Status: planning

## OpenM3 verification on the repaired compiler branch

The follow-up supplied by the user reports that OpenM3 `5b6e707` builds the original provider and invoice application on Simple C++ `v0.2/develop-php`, without the source staging and archive reordering used in this audit's original run. The reported fixes are `337866bcd` for native handles and invoice operations, `dea2c91d1` for JSON runtime linking, and `177e50f0d` for the permanent `mysqli_stmt` lifetime regression test.

The user reports a full invoice MariaDB suite pass on dev002 with reflection off, for both IR → C++ and IR → LLVM. The reported coverage includes statement reuse, rollback, retry and preservation of unrelated rows. These results resolve the reported build and production-suite blocker on the repaired branch. The current audit checkout is at `0bf380838` and does not have the three commit objects. The follow-up results have not been independently rerun from this checkout. The baseline probes below still document the earlier compiler behavior. The reported suite run does not establish that the audit's separate model-storage rename and private-setter edit were rerun as production variants.

The OpenM3 runner update `19364a6` is present on the local `main` and `origin/main` refs. Its checked-in rerun notes document C++ as the default and `--backend llvm` as the alternate. The dev002 runs used OpenM3 `5b6e707` with the runner changes and Simple C++ `177e50f0d`, included the model-reader cases, and kept reflection off. Both exited 0 with 78 verification messages that matched byte for byte. The notes document rollback, same-object retry and unrelated-row preservation. I inspected the committed record locally without rerunning the database suite. [OpenM3 runner commit](https://github.com/alexstanciu-1/open-m3/commit/19364a698f3af5aeec29c6f6be011675c70dbd9c).

## Workflow evidence closure

| Package | Evidence checked | Disposition |
|---|---|---|
| CW01 · Active compiler retained edit | The existing retained native trace ran the same consumer with outputs 7, 8 and 9 across publication edits, diagnosed duplicate and missing declarations, preserved prior artifacts on failure and matched fresh output on recovery. Import and namespace regression fixtures passed again on PHP 8.5.7. The actual namespace rename preserved the old dependency watch through failure and restored preparation after the original name returned. | Verified for the active PHP compiler consuming PHS. The typed recovery fixture separately exercised native recovery and identifies the nested traversal lowering boundary. [Native retained trace](#retained-project-verification), [Namespace edit](#renaming-an-actual-namespace-across-compiler-units), [Typed recovery](#editing-a-typed-recovery-batch-across-files). |
| CW02 · PHS mirror boundary | The branch-local symbol-state reduction passed again through stdin. The mirror has source definitions for symbol entries, scope and duplicate handling. Publication, notification and contract snapshot coordination still carry migration-stub markers. | Executed PHS reduction and source-traced mirror. Self-hosting and end-to-end retained publication by the mirror remain unverified. [Symbol state and mirror](#edit-introduce-a-second-declaration-with-the-same-name), [Mirror contract snapshot](#checking-the-mirrors-declaration-contract-snapshot), [Mirror source](../../../compiler-scpp/compiler/symbols.phs). |
| OW01 · Repaired OpenM3 baseline | Inspected committed runner notes from OpenM3 `19364a6` for dev002 with Simple C++ `177e50f0d`, the `5b6e707` application and runner changes. Both backend runs included model-reader cases and reported exit 0 with the same 78 messages. | The baseline invoice database pass is recorded on both repaired backends. R9–R12 preserve their audit-checkout scope. Aggregate statement reuse does not establish a repaired rerun of the individual constructor, typed-return or typed-hash forms. [Runner notes](https://github.com/alexstanciu-1/open-m3/blob/19364a698f3af5aeec29c6f6be011675c70dbd9c/samples/invoice/tests/README.md), [Representation cases](report.md#records-and-native-representation). |
| OW02 · Query-provider storage rename | The exact `Billing_Invoices`, `BuyerKey`, `Recipient_Links` change has a staged native provider graph result and source tracing of the dedicated provider harness. The harness asserts rebuild/invalidation, companion text, native linkage and a live query. | Exact variant verified through staged graph generation. Its full provider harness on the repaired baseline is unverified. [Graph edit](#edit-to-rename-graph-storage-without-editing-the-query), [Committed harness](https://github.com/alexstanciu-1/open-m3/blob/19364a698f3af5aeec29c6f6be011675c70dbd9c/samples/invoice/tests/query/provider/check.py#L229-L259). |
| OW02 · Regenerated writer model and storage | The model-reader case copies production model sources, changes table, sequence, owner and reference names, adds fields and regenerates the writer before running the live assertions. The committed dual-backend runs included those cases. | Production-shaped regenerated writer variant passed on both repaired backends per the runner record. Its `Bills` and the quoted line-table identifier is a separate edit from the staged provider rename. [Writer case](https://github.com/alexstanciu-1/open-m3/blob/19364a698f3af5aeec29c6f6be011675c70dbd9c/samples/invoice/tests/check_db_save.py#L1251-L1310). |
| OW02 · Address visibility edit | The production baseline still uses a publicly writable Address field and an explicit setter. The committed suite includes omitted addresses, scoped clears, late rollback and same-graph retry. The branch-local reduction reran the original and the private-setter setter path successfully, then rejected a direct write in the private-setter variant. | Baseline database policy, edited PHS reduction and source trace are verified at their own boundaries. Production-wide private-setter migration and its live rerun remain unverified. [Address edit](#openm3-owned-address-edits), [Live baseline assertions](https://github.com/alexstanciu-1/open-m3/blob/19364a698f3af5aeec29c6f6be011675c70dbd9c/samples/invoice/tests/check_db_save.py#L1394-L1417). |

## Focused T07 verification on the repaired branch

A detached checkout at Simple C++ `5c1a64cb5` emitted two C++ translation units for each independent probe. The probes declared a constructor taking `mysqli_stmt`, an ordinary instance method taking `mysqli_stmt`, and an instance method explicitly returning `mysqli_stmt`. The latter used a throw-only body to isolate the signature check. Direct `$cache hash<mysqli_stmt,string> = [];` failed with `Unavailable runtime specialization: hash<mysqli_stmt,string>` with the mysqli module selected.

A separate live probe constructed a wrapper with a statement for `SELECT 17`, passed a statement for `SELECT 73` through an instance method to replace the wrapper’s stored callback, and returned that second statement from a typed method and its caller. The outer caller executed it after both the wrapper and original locals had left scope. C++ and LLVM executables each exited zero, printed `73` and had empty stderr against private local MariaDB 10.11.14. Compiler bindings were generated from the repaired source. The probe reused locally built runtime and mysqli archives and used the LLVM support objects needed by this case. This is a focused lifetime run. The separate dev002 record covers the full production suite.

Follow-up commit `ce62beaee` adds direct `hash<mysqli_stmt,string>` storage. Its regression verifies that the hash retains the statement after the original local leaves scope and that a retrieved handle is usable after eviction on both backends.

## OpenM3 verification by workflow stage

The checked revisions are OpenM3 `5b6e707` and Simple C++ `57df4bbd8`. The invoice application stops in shared scalar lowering at `modules/orm/mariadb/batch_sql.phs:36:30`, on the `mysqli_stmt $handle` parameter of `SaveStatement::__construct`. The diagnostic is `Unsupported scalar lowering: scpp\compiler\ast_parameter_declaration`. Default C++ project compilation, explicit IR-to-C++ and the structured LLVM tool all reached the same failure for both the original and storage-edited fixtures. A constructor with an empty body reproduces the failure, as does an ordinary instance method with the same parameter. The free-function parameter control emitted. [Production declaration](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/mariadb/batch_sql.phs:36), [Lowering controls](#isolating-the-native-handle-parameter-failure), [Backend entry points](#checking-the-alternative-backend-entry-points).

| Workflow stage and edit | Verified evidence | Unverified behavior |
|---|---|---|
| Query declaration through provider generation. Rename root and relationship storage while preserving the authored query. | A staged provider with typed-local edits compiled and linked after adjusting archive order. Its native protocol verified captures, SQL and graph plans. The storage edit changed the generated SQL prefixes and preserved action and slot metadata. | Building the original provider on this branch with its original source and manifest link order. [Provider staging](#full-query-provider-build-on-the-audit-compiler), [Graph edit](#edit-to-rename-graph-storage-without-editing-the-query). |
| Application compilation and companion publication after a model edit. | Two focused invalid queries reported the expected source diagnostics. A separate retained compiler fixture verified input invalidation, recovery after invalid input, and native execution of regenerated companions. | Regenerated invoice companion publication and cache invalidation for the real model edit. The valid invoice caller reaches the shared lowering failure. [Diagnostics and storage edit](#compiler-diagnostics-and-a-storage-name-edit), [Retained compiler fixture](#compiler-invalidation-for-a-declared-provider-input). |
| Projection read. Add an optional alias while preserving SQL NULL, integer zero and empty text. | The extracted text and integer projection ran against a fixture row. Unknown required aliases, wrong kind and reading after exhaustion exercised their diagnostics. | Running the edited projection with a provider-generated query and live rows. Decimal conversion failed in the audit’s isolated lowering control. [Projection control](#native-check-of-the-projection-class). |
| Owned-address save. Enforce the setter and distinguish keep, clear and replacement. | The original and private-setter reductions ran. A direct null write bypassed the supplied bit in the original and failed at preparation in the setter-enforced variant. Explicit factory and interface alternatives ran in reductions. | Production save with both address clears, rollback after a later rejected write, retry, and preservation of unrelated rows. These assertions are traced through the generated writer and integration harness. [Owned-address edits](#openm3-owned-address-edits), [Rollback and retry trace](#from-the-queued-clear-to-rollback-and-retry). |
| Statement reuse and transaction outcomes. | A one-source caller used a private MariaDB server to observe failed prepare and reuse one successful statement twice. Separate PHS controls checked nested failure and rollback-marker ordering. | The invoice statement cache, live transaction callback execution, and graph hydration and cleanup through the full native application. [Live statement control](#native-control-with-a-private-mariadb-server), [Transaction controls](#checking-nested-failure-and-finish-order), [Hydration trace](#graph-plan-decoding-and-hydration). |

### Production source recheck on the original audit compiler

During the original recheck, the OpenM3 checkout resolved to `5b6e707` again. The statement wrapper, projection runtime, generated plan source and provider test had no worktree changes. The statement wrapper still declared a `mysqli_stmt` constructor input and captured it in the stored callable. The evidence above therefore still applies to the same checked source revision. End-to-end native verification still requires the original application build to emit and link, followed by the live save, projection and retry assertions in the integration harness. Each row above records which earlier stage was actually exercised.


## OpenM3 computed projection

At OpenM3 `5b6e707`, the provider test submits an invoice query with computed aliases and verifies both successful text and a present column containing SQL NULL. The generator produces a call to `openm3_project` with SQL, binding types and values, ordered aliases and result kinds. The runtime executes the query, buffers the result, and indexes aliases by ordinal in the constructor. Callers resolve each name with `slot`, advance with `next`, and read with `text`, `integer` or `decimal`. The accessor checks cursor position and kind before converting the dynamic cell or returning null. [Provider test](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/tests/query/provider/main.phs:107), [Plan emission](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/generator/query/plan.phs:492), [Projection runtime](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/query.phs:206).

### Edit: reorder a projection while preserving alias lookup

The reduced consumer accepted a read-only `hash<int,string>` alias table and a read-only `vector<string>` row. It checked the requested alias and indexed the row using the resolved ordinal. In the first revision the requested alias was at slot zero. In the second it moved to slot one, with a different value in slot zero. An unchanged PHS consumer returned the empty field in both revisions and caught the unknown-alias diagnostic for a missing key. PHP 8.5.7 and Rust 1.86.0 ran equivalent local row and alias inputs. All three printed `[][]missing`. The control uses fixed fixture rows at the lookup boundary. [Projection runtime](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/query.phs:206), [PHS index evidence](report.md#indexed-model-access).

### Edit: allow an optional projected alias

A report variant can omit a computed column while the shared renderer also accepts projections that include it. Preserve a required-slot API for existing callers and model optional lookup as a second method returning `?int`. Check the optional slot before reading a cell. Absence of the alias, a present first slot with empty text, and a present slot with SQL NULL each require a distinct handling decision.

The [reduced probe](probes/projection.phs) preserves the integer-valued alias hash and the accessor signature, using fixed cells in place of the database. It exited 0 through `./scpp`, verifying the three cases. Its optional lookup uses `isset($slots[$alias])` and an explicit null return. The shorthand `$slots[$alias] ?? null` received “Indexed coalescing fallback requires the entry value type”.

The checked consumer uses a typed local (`$label_slot int = $label`) before calling the accessor. Passing the guarded nullable local directly gave “Unsupported scalar lowering” on this backend. The typed extraction also compiles with the guard deleted, because it requests conversion at runtime. Supplying a missing alias in that variant failed with `carrier_no_value` and exit 1. Adding optionality therefore requires deliberate review at callers. The guard determines whether missing data is an ordinary case or an extraction failure.

### Edit to recover from a missing required alias

The production `OpenM3Projection::slot` checks the alias table and throws an authored exception whose message includes the unknown alias. The optional lookup instead returns a nullable ordinal. To test a renderer switching from optional omission to recoverable required-column diagnostics, the reduced projection kept the slot table and cell reader unchanged and wrapped the caller in an authored catch and two nested finalizers. The row and projection finalizers emitted markers for their order.

| Renderer policy | Observed branch-local result for the missing alias |
|---|---|
| Omit the field and return from the renderer. | Printed `omitted:row:projection` and exited zero. |
| Remove the guard and extract the nullable ordinal directly. | Printed `:row:projection` and exited 1 with `carrier_no_value`. The authored catch did not run. |
| Throw an authored exception on a missing alias. | Printed `Unknown result alias Missing:row:projection:after` and exited zero. The catch received the alias-specific message and the renderer continued after cleanup. |

All three runs also exercised slot zero containing empty text and a present slot containing SQL NULL. Both completed normally and retained their distinct outputs. The cleanup markers were authored in the reduced renderer. They establish unwinding order for the tested language paths. [Projection probe](probes/projection.phs), [Production required alias lookup](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/query.phs:228), [Exception runtime boundary](../../exceptions_v0_2.md#runtime-boundary), [K7 edit evidence](cases.md#missing-exit-before-nullable-extraction).

### Native check of the projection class

OpenM3 was at `5b6e707`, with the provider test, planner and runtime sources matching that revision. Its `simplecpp.rev` pins `a5cd49f849f0e10e662717d6facb28dd24e5cc15`. The branch-local compiler used for the audit was `57df4bbd8`.

I extracted the actual projection class into a temporary two-file project and exchanged `mysqli_result` for a single-row fixture. The explicit General API profile supplied `string_byte_at`. With the original closure-backed result field intact, the audit compiler rejected the indirect object result in `next()` at scalar lowering, even after explicitly typing the returned local. Replacing the result closure with a direct shared fixture field reached a second lowering error for the boxed float conversion in `decimal()`. Staging the cell in a separate local did not change that result. These are observations of the copied class with a fixture result on the audit compiler. They do not establish failure with the pinned compiler and real MariaDB type.

The executable text and integer variant kept the original cursor, alias table, required lookup and kind checks. It used the direct fixture field, omitted the decimal accessor, and added `optional_slot` with membership on a local copy of the slot table. Native execution verified a missing optional alias, slot zero with empty text, a present alias with a null cell and a present integer zero. It also checked that required lookup still threw on an unknown alias, the integer accessor rejected a text slot, and reading after exhaustion threw the cursor-position error. The independent database session, provider-generated query and decimal accessor remain outside this executable edit. No OpenM3 files were changed.

A later reduction reproduced the decimal accessor's boxed float lowering error independently of the cursor and database types. The failure occurred in both standalone and project mode. Typed nullable floats and boxed integer extraction worked in the corresponding controls. [Conversion evidence](cases.md#boxed-floating-extraction).

A second reduction reproduced the closure-backed result failure with an ordinary shared class and no database dependencies. Direct shared storage and a scalar-returning closure both worked. Returning the shared record through a local copy of the stored callable failed in standalone and project mode. A follow-up used `$result = ($this->result)();` in the extracted class. With the slot adaptation applied and the decimal accessor omitted, it compiled, linked and passed the full text and integer probe, retaining the closure-backed field. Keeping the decimal accessor with a staged cell still reached the separate boxed-to-float lowering error. [Object-result evidence](cases.md#stored-object-returning-callback).

### Edit: require exact integer payloads in the projection fixture

The OpenM3 integer accessor first checks the cursor and the declared slot-kind byte. It then maps a null row cell to null and casts a present cell to integer. The slot byte identifies the declared projection kind, while the actual cell in the fixture is boxed. To exercise a stricter payload policy, the test marked five fixture slots as integer and supplied integer zero, null, fractional 4.2, false and text `"42"`.

The extracted class with its original integer accessor printed `0,-1,4,0,` and then terminated with `boxed_scalar_kind` on text. The fixture prints −1 for an absent result. An edit to the copied accessor retained the schema-kind and null checks, required `is_int` on the remaining cell, then staged it in an integer local. The unchanged consumer printed `0,-1,wrong-kind,wrong-kind,wrong-kind,` and exited successfully after handling the three authored exceptions. Both revisions built and linked through the branch-local project compiler with the earlier alias lookup and callable invocation adaptations. The copied fixture omitted the decimal accessor, which still has its separate lowering finding.

This edit exercises a stricter consumer requirement on malformed fixture rows. The live driver's payload contract was outside the experiment. [Production integer accessor](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/query.phs:255), [Exact boxed traversal](cases.md#exact-integer-extraction-during-boxed-traversal), [Decimal extraction](cases.md#boxed-floating-extraction).

PHP 8.5.7 and Swift 6.2.3 in Swift 6 mode ran the same five inputs through standalone nullable integer accessors with exact-kind checks and recoverable errors. Both matched the edited fixture trace `0,-1,wrong-kind,wrong-kind,wrong-kind,`. Their controls cover payload admission and the caller's recovery. The PHS fixture additionally executes the projection cursor and slot checks. [Scored comparison](report.md#optional-projected-columns).

### Edit: narrow the OpenM3 query operator backing

A temporary two-file project used the complete OpenM3 query parser and a separate PHS client. The client parsed `Invoice.{ Number where Number >= 42 }`, checked the optional predicate, compared its operator against the nominal `QueryOperator::greater_equal` case, and printed its name, explicit integer projection and bind count. The baseline output was `greater_equal:5:0`.

Changing only `QueryOperator` from `int` backing to `uint8` preserved that output and the parser's nominal comparisons. The unchanged client used an explicit cast at its integer projection boundary. Changing just the greater-or-equal case to 256 then failed preparation with `Enum value is outside uint8 range`. Both compilers agreed on the diagnostic and retained output survived. Restoring backing value 5 recovered the original trace and matched a fresh build. The fixture verifies the source-level operator contract through the actual parser and client. Native layout and ABI were outside this probe. Rust 1.88.0 built a two-file unit-only enum with `repr(u8)` and rejected 256 with its default overflowing-literal lint. PHP 8.5.7 accepted 256 as an `int` backing. [Rust discriminants](https://doc.rust-lang.org/reference/items/enumerations.html#assigning-discriminant-values), [PHP backed enums](https://www.php.net/manual/en/language.enumerations.backed.php). [OpenM3 query parser](/home/alexv/__AI/open_m3/open_m3_01/modules/query/parser.phs:13), [PHS enum backing checks](phs-reference-index.md#enum-literal-backing-and-membership-boundaries).

### Edit: preserve host capture order across a comparison change

A separate two-file project ran the complete OpenM3 query parser's `fragment` entry. The source contained a host prefix, an invoice selector, two grouped comparisons and a host suffix. The PHS caller sliced the original source at the parser's half-open spans and read the typed comparison operators, bind indexes and grouping metadata.

The initial source compared `Number >= $minimum` or `Number < $maximum`. The client observed operator kinds `greater_equal` and `less`, spelled `>=` and `<` in the source. It observed capture names `$minimum` and `$maximum` at bind indexes 0 and 1, one opening parenthesis on the first comparison, one closing parenthesis on the second, and the remaining host suffix after the fragment.

Editing only the source string to `Number <= $lower` changed the first operator kind and capture span. It retained the second comparison, `or` flag, bind indexes, grouping and host suffix. Fresh and retained project builds emitted identical artifacts for both revisions, and both native traces matched the expected bytes. This check reaches the parser and the host-resume boundary before SQL plan generation. [OpenM3 fragment entry](/home/alexv/__AI/open_m3/open_m3_01/modules/query/parser.phs:683), [Provider and plan workflow](#full-query-provider-build-on-the-audit-compiler).

### Edit: reset capture state when reusing the fragment parser

A PHS client reused one unmodified OpenM3 parser instance for three inputs. The first valid fragment captured `$minimum`. The middle fragment reached its `$bad` capture and then raised the authored `query byte 41: unclosed predicate group` diagnostic. A third valid fragment captured `$maximum` at bind index zero and preserved the trailing host text. The previously returned parse tree still carried its original one-element capture list.

Removing just the capture-vector reset at fragment entry made the final tree publish three capture spans for one bind, including spans accumulated before and during the failure. The first returned tree still held just its original capture, which distinguishes parser reuse from mutation of a published vector snapshot. Restoring the reset restored the one-to-one mapping. These were temporary project edits to a copy of the complete parser.

Fresh and retained builds agreed on all three native traces. The audit's stricter file comparison exposed a delivery difference after the parser edit. The retained manifest split the parser into the main unit, three part units and a line unit, while both fresh edited and fresh restored builds listed a single parser unit. The retained build remained partitioned after restoration. Both manifests linked successfully. The matching native traces establish recovery and capture ownership for this fixture.

The partition planner explains the artifact difference. The fresh parser unit was 153,792 bytes initially and 153,630 bytes after the edit, between the planner's 131,072-byte eligibility threshold and 262,144-byte cold split threshold. The planner promoted an eligible previously whole unit when its digest changed, and it preserved an existing split plan on subsequent revisions. Restarting the resident compiler with the retained output directory reproduced identical artifacts, confirming that the split plan survived in the manifest. These controls distinguish the expected history-dependent partition layout from a difference in executed source behavior. [Partition policy](../../../compiler/05_backend/cpp_support/partitions.php#L58), [Restored partition history](../../../compiler/05_backend/cpp_support/bundle.php#L283), [OpenM3 partition measurements](../openm3_cpp_lowering.md). [OpenM3 fragment entry](/home/alexv/__AI/open_m3/open_m3_01/modules/query/parser.phs:683), [Compiler unit headers](../../../compiler/docs/unit_headers.md).

### Typed decimal encoding before projection

The query runtime also has a typed decimal input path. A temporary two-file project copied OpenM3's `openm3_sql_decimal(float $value)` and kept its authored exponent normalization. The project declared the JSON runtime module. Generation succeeded for 1.25, positive and negative zero, a large exponent and a value one representable step above one.

The emitted archive order produced duplicate collection-helper symbols when linked on this checkout. Placing the core runtime before the packed storage archive resolved the local link, and a second diagnostic control also linked with the packed archive omitted. The resulting probe printed `1.25e0,0e0,-0e0,1e+30,1.0000000000000002e0`. These link controls were local to the fixture. The emitted manifest order remains a delivery issue for that fixture. The test exercises typed query input through the real encoder. Boxed decimal extraction on the read side still fails in the observed paths. [OpenM3 scalar encoder](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/query.phs:140), [Boxed extraction controls](cases.md#boxed-floating-extraction).

### Edit: require exact text payloads in the projection fixture

A follow-up used the copied OpenM3 projection and the same two-file project path as the integer policy edit. All five aliases had text plan kinds. The injected dynamic row contained empty text, null, integer zero, Boolean false and text containing the digits 42. The original accessor's explicit string conversion printed `[],[NULL],[0],[false],[42],`. The output uses `NULL` only as a display marker for the absent return.

The edited accessor kept the cursor, plan-kind and null checks. It tested the remaining cell with `is_string`, raised an authored exception on mismatch, and returned the accepted cell through a typed string local. The unchanged consumer printed `[],[NULL],wrong-kind,wrong-kind,[42],` and exited normally. Both revisions built and linked with the branch-local compiler. This verifies two distinct policies for dynamic text reads. The exact policy accepts empty text and text containing digits while allowing the caller to handle contradictory runtime kinds.

PHP 8.5.7 and Swift 6.2.3 ran the authored null and runtime-kind checks against the same five inputs and matched the edited result. Those controls exercised cell decoding in isolation.

The temporary fixture substituted the row source, adapted alias lookup and invoked the stored callable directly. It retained the original alias and cursor behavior. The decimal accessor was omitted because of the recorded lowering discrepancy. [OpenM3 projection accessor](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/query.phs:262), [PHS boxed floating evidence](cases.md#boxed-floating-extraction).

### Edit: introduce a case-folded duplicate projection alias

The planner lowercases each alias for uniqueness while appending the original spelling, positional result kind and SQL expression to the published projection. The runtime constructor consumes the published label list and indexes it by name. A fixture bypassing the planner passed `Same,Same` and row values 7 and 42 to the extracted class. The lookup printed `1:42`, confirming that the second assignment overwrites the first in the runtime table. This fixture used the earlier projection adaptations and a buffered local row.

The staged native provider accepted `Number AS Label, LENGTH(Number) AS Size` and generated labels `Label,Size`, kinds `si` and internal SQL aliases `om3_0` and `om3_1`. Replacing only `Size` with `label` caused parsing and plan preparation to return `Duplicate projection alias label` at byte offset 47, with no plan handle. Restoring `Size` in a third snapshot generated the same body as the baseline. All three snapshots ran through the same provider process using distinct protocol source keys. A separate same-key registration was rejected as `Duplicate source snapshot`; a subsequent parse of that key still used the original text. This verifies the check at the producer boundary and the overwrite behavior if that boundary is bypassed. [Plan alias policy](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/generator/query/plan.phs:342), [Provider source protocol](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/generator/query/session.phs:115), [Projection constructor](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/query.phs:219).

A branch-local PHS reduction used a typed alias-to-ordinal hash and tested key presence before insertion. PHP 8.5.7 used an associative array with nonnull ordinals. Rustc 1.88.0 in Edition 2024 used the occupied and vacant entry variants of a typed map. On the same ASCII labels each reduction printed `Label,Size:Duplicate projection alias label:Label,Size`. The reductions exercise validation and ordered publication. The provider test above also verifies the source offset and the absence of a plan handle. [Scored comparison](report.md#optional-projected-columns).

### Edit: change only the case of a published alias

The staged native provider accepted a case-only change from `Number AS Label` to `Number AS label`, with the other alias still `Size`. Across baseline, edit and restore, only the published labels literal changed, from `Label,Size` to `label,Size` and back. The SQL, internal aliases and result kinds were identical. Each source snapshot used its own key within one provider process.

The extracted runtime fixture used the published labels and a row with empty text in slot zero. A caller requesting `Label` originally resolved ordinal zero and read the empty string. With the new metadata but the same caller, required lookup raised `Unknown result alias Label` and optional lookup returned null. Updating the caller to `label` restored ordinal zero and the empty string. The provider checks uniqueness case-insensitively and publishes authored spelling. The runtime lookup uses exact spelling. The consumer check ran on the extracted class with fixture rows, not a live generated SQL execution. [Planner and published labels](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/generator/query/plan.phs:342), [Runtime slot lookup](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/query.phs:229), [Alias comparison](report.md#optional-projected-columns).

PHP 8.5.7 and rustc 1.88.0 in Edition 2024 ran the corresponding exact-key consumer against the three label and request pairs. They matched the PHS fixture trace `0:[]:0;Unknown result alias Label:-1;0:[]:0;`. The display uses −1 as an absence marker for the nullable ordinal. Those controls cover lookup and payload selection on fixture data. The PHS provider separately verifies the generated metadata change. [Scored comparison](report.md#optional-projected-columns).

### Edit: change the projected expression while preserving its alias

The staged native provider generated `Number AS Value` with the published label `Value`, internal alias `om3_0` and kind `s`. Replacing the expression with `LENGTH(Number) AS Value` kept the published label and internal alias at slot zero, and changed the kind to `i`. Restoring the original expression recovered the original generated body in the same provider process.

The extracted runtime fixture supplied an empty text cell for the first plan, then integer zero and null cells for the edited metadata. The unchanged alias resolved slot zero in all cases. The stale text accessor raised `Incorrect projection slot or result type` against both edited cells, including null, because it checks the planned kind before interpreting the payload. Switching to the integer accessor returned zero and null respectively. A renderer that wrote an opening bracket in the same `echo` as the text read emitted the bracket before the exception. Staging the read in a typed string local before printing removed that partial delimiter. This is native execution of the copied class with fixture rows and the earlier projection adaptations. [Projection checks](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/query.phs:247), [Prior integer-policy edit](#edit-require-exact-integer-payloads-in-the-projection-fixture).

PHP 8.5.7 and rustc 1.88.0 in Edition 2024 ran the corresponding slot-zero fixture. The PHP reduction checked a separate declared kind before reading the cell. The Rust reduction represented each kind as an enum variant wrapping its own optional payload. All three printed `0:[];0:Incorrect projection slot or result type;0:Incorrect projection slot or result type;0:0;0:-1;`. The numeric absence marker in the trace represents a null return and is not part of the accessor contract. [Scored comparison](report.md#optional-projected-columns).

### Full query-provider build on the audit compiler

The OpenM3 provider manifest and its declared sources were staged with the project's `tool_project` into a temporary directory. The source checkout was at `5b6e707`. The branch-local compiler was `57df4bbd8` and used its Clang build's layout facts. OpenM3 pins `a5cd49f849f0e10e662717d6facb28dd24e5cc15`. The provider manifest, staging helper and model reader used for this check matched the OpenM3 checkout revision. [Provider manifest](/home/alexv/__AI/open_m3/open_m3_01/query-provider.module.json), [Tool staging](/home/alexv/__AI/open_m3/open_m3_01/tools/tool_project.py).

| Staged source | Branch-local `compiler/main.php project` result |
|---|---|
| Unedited provider manifest and source | Exit 1 and zero emitted C++ units. The first diagnostic was `Unsupported scalar lowering: scpp\compiler\ast_call_expression` at the `json_node_has` call in the model reader's first guard. |
| Direct positive guard with an else return | Same lowering diagnostic at the same call. Removing negation alone did not get past it. |
| Typed boolean local followed by an early-return guard | The original guard passed. Emission stopped at another `json_node_has` condition in the same source, at original line 97. Exit 1 and zero emitted C++ units. |
| Typed locals for all six membership calls in conditions | Preserved conditional evaluation for the alternate type-name lookup and the structural-reference check. The compiler advanced through earlier guard sites and stopped at `$field->reference_home = $home;` with `Unsupported scalar lowering: scpp\compiler\ast_field_assignment`. Exit 1 and zero emitted C++ units. |
| Also extract the guarded reference-home string into a typed local | Advanced to the previously unreached right-hand lookup in the structural-reference check. Assigning the JSON result directly to an existing boolean local failed at `ast_assignment_statement`. |
| Also initialize a fresh boolean local for the right-hand lookup, then copy it into the existing local | The lookup stayed inside the fallback branch. Emission advanced to `$model->model_namespace = $ns;`, another guarded nullable-to-required field write. |
| Also extract the validated namespace into a typed string local | Emission advanced past construction of `ModelDefinition` to `$predicate->parameter = json_node_string($name);` in the predicate reader. Direct helper-to-field assignment failed at `ast_field_assignment`. Exit 1 and zero emitted C++ units. |

| Also stage the predicate parameter through a typed string local | Emission advanced to the direct `json_node_int($left)` assignment to `body_start`. Same lowering diagnostic. Exit 1 and zero emitted C++ units. |
| Also stage the start offset through a typed integer local | Emission advanced to the direct `json_node_int($right)` assignment to `body_end`. Same lowering diagnostic. Exit 1 and zero emitted C++ units. |
| Also stage the end offset through a typed integer local | Branch-local project emission succeeded and produced 15 C++ files. |

The three predicate edits retain the original call order and store each result immediately after extraction. The string and integer assignments show that the observed lowering failure spans both scalar types in this reader. The staged full project reaches emission with all these edits. All 15 generated translation units compiled with Clang and libc++. The manifest order failed to link because the packed-storage and runtime archives supplied duplicate collection symbols. Moving the runtime archive ahead of boxed and packed storage linked the staged provider without omitting archives. This was an audit-only link-order adjustment. The reduced field probe independently ran a typed string extraction before storing the field. The independent one-source project linked and ran the typed-local guard form. Both source checkouts retain their contents. [Field writeback evidence](cases.md#guarded-optional-name-written-into-a-required-field), [Reduced guard evidence](cases.md#direct-result-predicates-versus-typed-staging), [Predicate field writes](/home/alexv/__AI/open_m3/open_m3_01/modules/model/json_reader.phs:168), [Provider integration harness](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/tests/query/provider/check.py:137).

### Native provider protocol

The OpenM3 harness's `protocol()` ran against the linked provider with the full staged invoice fixture manifest. It checked PHP and JS parse framing, UTF-8 capture byte offsets, typed capture errors, generated SQL and cursor access, and three graph plans. The same projection with a renamed capture produced the same graph literal. Selecting a different field changed it. The provider exited successfully when the harness closed stdin. The separate `--diagnostics-only` entry exceeded the 15-second local observation limit and produced no final confirmation. The focused compiler checks and the storage-name edit below were run separately. The remote validation host `dev002` did not resolve from this environment during this check. [OpenM3 protocol and diagnostics harness](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/tests/query/provider/check.py:19).

### Compiler diagnostics and a storage-name edit

With the linked provider installed for the staged invoice application, two focused compiler checks reproduced the OpenM3 harness assertions. A projected invoice number reused as an ID capture failed at line 2, column 43 on the capture, with `Expected integer capture for id, got string`. Selecting a missing field failed at line 2, column 27 on the field name, with `Expected a mapped scalar at App.Invoices.Missing`. Both runs exited 1.

A separate run kept `Invoices.{Number WHERE Id=$id}` and its typed integer capture unchanged while editing only the JSON model's `storage.table` from `Invoices` to `Billing_Invoices`. Fresh native provider sessions generated the corresponding `FROM` table in each revision and preserved the parameterized ID predicate. These were staged fixture edits. With the valid query, the full application compiler reached lowering in both revisions and stopped at the `mysqli_stmt` constructor parameter in `SaveStatement` with `Unsupported scalar lowering: scpp\compiler\ast_parameter_declaration`. Compiler publication of regenerated companions, cache invalidation for the edit, and MariaDB execution remain open. [Storage-edit harness](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/tests/query/provider/check.py:232), [First caller-side lowering failure](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/mariadb/batch_sql.phs:36).


### Edit to rename graph storage without editing the query

The native provider generated a graph for `Invoices.{Number, Customer.{Name}, Recipients.{Name, Email} WHERE Id=$id}` against the original staged invoice model and again after the three storage renames used by the OpenM3 integration harness. Both requests used the same PHS query, result property and typed integer capture.

| Site in generated graph plan | Original mapping | Edited mapping |
|---|---|---|
| Root query table | `Invoices` | `Billing_Invoices` |
| Column joining the invoice row to `Customers.Id` | `CustomerId` | `BuyerKey` |
| Junction query table for recipients | `InvoiceRecipients` | `Recipient_Links` |

Both generated plans retained the root `r.Id = ?` predicate and its typed capture binding, and the junction kept its owner filtering by `InvoiceId`. Each provider session exited cleanly. The native protocol check covers authored query parsing, model binding and graph generation through the emitted companion body. It does not execute that body against MariaDB or verify publication through the full invoice build. [Authored graph query](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/tests/query/provider/main.phs:18), [Storage edit fixture](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/tests/query/provider/check.py:235).



### Graph plan decoding and hydration

Decoding the original and edited generated plan literals yielded the same graph identity and two steps. The only modified field in either step was its SQL prefix. The root step kept integer capture index 0 and cursor layout `isis`. The recipient step kept owner column 3 and layout `issi`. The action and slot arrays were identical, so the table and join-column edit did not change the generated hydration contract. [Graph plan generator](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/generator/query/graph.phs:478).

The runtime registry keys the plan by the whole serialized shape, including SQL. A new shape is decoded into typed step and layout records on first use. Execution allocates owner-key maps per read, consumes the root cursor, then supplies collected owner IDs to child queries in batches. The generated invoice reader reuses invoice objects by ID and uses the same customer reader for the optional Customer and the Recipients list. It records relation loading state separately from a null Customer or empty Recipients list. Required-field nulls fail in the generated reader instead of returning a partially hydrated root. [Plan registry](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/graph.phs:323), [Graph execution](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/graph.phs:246), [Generated invoice hydrator](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/generated/Invoice.graph.phs:16).

If the graph owns the snapshot transaction, its failure path rolls back and propagates the error. A caller-owned transaction is left with the caller. The companion assigns the generated root property after execution returns, so this path has no return of an incomplete graph. The production integration source asserts both shared Customer identity and relation membership. These runtime guarantees are source-traced here. The equality of generated step metadata across the edit was checked on the actual native provider output. [Graph cleanup](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/graph.phs:292), [Integration assertions](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/tests/query/provider/main.phs:145).

### Schema refresh at the provider process boundary

One native provider process parsed and generated the invoice graph before the storage edits. After editing the staged model on disk, the same process received the unchanged query under a second source identity and still generated `Invoices`, `CustomerId` and `InvoiceRecipients`. A new process in the same staged directory received that second source identity and generated `Billing_Invoices`, `BuyerKey` and `Recipient_Links`. All three plans retained the integer capture and parameterized predicate.

The OpenM3 process loads its mapping on the first parse and keeps it for the life of that pipe. A new source or parse handle does not reset the mapping. The compiler contract requires changes to declared inputs to invalidate parse and generation records. The manual protocol test verifies the provider's session boundary and the fresh process's response to the edit. The valid invoice caller still fails before publishing a companion, so this edit has no compiler-side cache invalidation result for the full invoice build. [OpenM3 schema loading](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/generator/query/session.phs:39), [Compiler input invalidation contract](../../expression_provider_protocol.md#reusing-blocks-within-an-edited-source).


### Compiler invalidation for a declared provider input

A temporary copy of the compiler's companion fixture declared `schema.json` as a provider input. Its emulator read an integer offset from that file at startup and added the offset to each generated typed call. The PHS and JS source files, provider executable and project manifest were held constant during the edit. The baseline offset was 0 and the updated offset was 13.

| Disk build | Source frames | Parse frames | Generate frames |
|---|---:|---:|---:|
| Initial build | 2 | 3 | 3 |
| Unchanged rebuild | 0 | 0 | 0 |
| Change only the declared input | 2 | 3 | 3 |
| Unchanged rebuild after the edit | 0 | 0 | 0 |

Only the two generated companion C++ files differed after the edit. The candidate published successfully, and its C++ sources and headers matched a fresh build byte-for-byte. Both bundles compiled and linked through Clang and the published runtime archives. The original executable printed `7 11 19`. After the input-only edit it printed `20 24 32`, verifying the new value in the PHS list projection, PHS root projection and JavaScript consumer. This focused compiler fixture verifies input invalidation and companion publication as separate stages of the OpenM3 workflow. The full invoice application still cannot reach publication on this compiler. [Compiler companion fixture](../../../compiler/examples/query_companion/emulator.py), [Provider input contract](../../expression_provider_protocol.md#reusing-blocks-within-an-edited-source).


### Retained recovery after an invalid provider input

A retained compiler session ran the same companion fixture with the emulator configured to reject a negative offset while parsing. The first valid build sent two source frames, three parse frames and three generation frames. Editing only the declared input to −1 produced a diagnostic at `lookup.js:2:22` after one source and one parse frame. The compiler sent no generation frames, and the published manifest, C++ sources and headers remained byte-for-byte unchanged.

Restoring the original input reused the retained successful publication with zero protocol frames. Editing the input to the valid offset 13 then sent two source frames, three parse frames and three generation frames and produced output identical to a fresh build. The fixture verifies invalidation, failure isolation and recovery through one retained compiler session. [Retained service harness](../../../compiler/tests/app_namespace_native.py#L17), [Provider publication contract](../../expression_provider_protocol.md#compiler-behavior).

### Rejecting a generated body with the wrong result

A temporary copy of the compiler's OpenM3-style companion fixture changed only a declared provider input. On the invalid revision, source and parse replies were still successful and reported the original `App` root shape. Each generate reply supplied a body returning the string literal `"wrong generated result"` instead of the assigned `App` object. The PHS and JavaScript callers were unchanged.

| Retained session revision | Outcome |
|---|---|
| Initial valid input | Two source frames, three parse frames and three generation frames. The bundle published successfully. |
| Generated return changed to string | The same frames completed. Preparation rejected all three generated return statements as `Unsupported explicit conversion from string to App`. The two PHS sites and one JavaScript site were reported in their logical generated source files. |
| Restore the original input | The compiler reused the successful publication with zero protocol frames. |
| Publish a different valid offset | The three companions regenerated. The emitted C++ and headers matched a fresh build byte-for-byte. |

The failed generation preserved the previous C++ sources, headers and manifest byte-for-byte. This exercises the compiler fixture with a syntactically valid generated body and a wrong result type. It extends the earlier parse-rejection check to preparation of the returned companion. [Companion fixture](../../../compiler/examples/query_companion/emulator.py), [Provider generation and publication contract](../../expression_provider_protocol.md), [Swift attached body comparison](cases.md#attached-body-and-generated-companion).

### Isolating the native-handle parameter failure

Each row used an independent one-source project with the mysqli runtime module selected, the checkout's Clang layout facts and `compiler/main.php project`. The declarations were sufficient to exercise emission without a server or a live statement. Success below means C++ emission.

| Declaration tested | Branch-local result |
|---|---|
| Free function with an empty body and a `mysqli_stmt` parameter | Emitted successfully. |
| Constructor or ordinary instance method with an empty body and a `mysqli_stmt` parameter | Both stopped at `ast_parameter_declaration`. |
| OpenM3-style constructor storing a closure that returns its `mysqli_stmt` parameter | Same parameter diagnostic. The version using `int` throughout emitted successfully. |
| Constructor directly storing the statement in a `mysqli_stmt` field | Stopped earlier at `ast_instance_field`. |
| Empty constructor taking `mysqli` or `mysqli_layout` | Both stopped at `ast_parameter_declaration`. An empty constructor taking `int` emitted successfully. |

An empty instance body reproduces the first caller failure. Replacing the closure with direct native-handle storage reaches a separate field-lowering diagnostic. These tests establish a project-emitter boundary for the tested native types and declaration positions. Owner retention, DB execution and cleanup were outside these declaration-only probes. [Resource module contract](../../database_desktop_modules.md), [OpenM3 statement wrapper](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/mariadb/batch_sql.phs:34).



### Rechecking the production statement wrapper at the current checkout

The OpenM3 checkout remained at `5b6e707`. The current checkout had local C++ edits, and the audited PHS statement and transaction files matched that revision. The compiler branch tip was `0bf380838`, whose parent `57df4bbd8` was the original audit compiler revision.

A new temporary module selected mysqli and copied the exact current `SaveStatement` class from `batch_sql.phs`. Its compilation failed at the `mysqli_stmt` constructor parameter with `Unsupported scalar lowering: ast_parameter_declaration` and emitted zero C++ units. An empty constructor reproduced the same error. A free function with that same native type as input and a version of the production wrapper using integers each emitted two C++ units. These checks reproduce the current boundary without a database or a full invoice build. [Production statement wrapper](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/mariadb/batch_sql.phs:34), [Earlier native-handle controls](#isolating-the-native-handle-parameter-failure).

A second pass at those same revisions repeated the exact extracted class under both default and explicit IR C++ project generation. Both failed on the constructor's native parameter and emitted zero C++ units. The empty constructor failed identically, and static-method and free-function parameter controls each emitted two units in both modes. Making the constructor input nullable failed earlier with `Unavailable runtime specialization: nullable<mysqli_stmt>`. These are fresh module emission checks. They leave the full invoice build and MariaDB execution at the previously recorded verification boundary.

### Checking a callable-only statement wrapper

A follow-up kept the existing mysqli module selection and tested whether a callable parameter could carry the native handle across the constructor boundary. Each case used an independent one-source project and the branch-local Clang layout facts. Successful cases reached C++ emission.

| Source shape | Branch-local result |
|---|---|
| Pass an existing `function<mysqli_stmt()>` to a constructor and store it in a callable field | Emitted successfully. The constructor itself did not create the callable or obtain a statement from it. |
| Create the capturing callable in a free function accepting `mysqli_stmt`, then pass it to the constructor | Stopped at `ast_lambda_expression`. Initializing a typed callable local first produced the same diagnostic. |
| Declare a free function returning its `mysqli_stmt` input | Stopped at `ast_function_declaration`. |
| Declare an instance method with a `mysqli_stmt` result | Stopped at `ast_function_declaration` both for a throw-only body and for a body returning the stored callable's result. |
| Pass the handle from a free function to a static method with a `mysqli_stmt` parameter and an empty body | Emitted the static definition and its call. Both generated signatures used `scpp::mysqli_stmt&` for the parameter. |

Moving the callable creation out of the constructor gets past the initial parameter diagnostic for the wrapper declaration. The free factory and instance return boundaries independently prevent this substitution from implementing OpenM3's existing prepare, cache, and return flow. The static parameter control establishes emission for that signature shape. It leaves ownership, execution, and cleanup unverified. [OpenM3 statement wrapper](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/mariadb/batch_sql.phs:34), [Resource module contract](../../database_desktop_modules.md).

### Checking statement-cache storage and the prepare guard

The production cache keys prepared statements by SQL. On a miss, the caller prepares a statement, checks for failure, extracts a typed handle and saves a wrapper in the cache. To test removing the wrapper, separate one-source mysqli projects tried the cache storage and the prepare-result check independently. They used the branch-local compiler and Clang layout facts.

| Edit | Branch-local result |
|---|---|
| Use a local `hash<mysqli_stmt,string>` to store the statement by SQL | Preparation reported `Unavailable runtime specialization: hash<mysqli_stmt,string>`. |
| Store the native statement or the raw prepare result in `hash<dynamic,string>` | Both forms reported the unavailable specialization for that hash. The prepare-result variant with `hash<mixed,string>` reached the same specialization check. |
| Keep the statement local and preserve the original `!$result` check | The saved result name in the condition failed scalar lowering. |
| Keep the statement local and change the guard to `$result === false` | Emitted C++ for the check, typed extraction and close. A separate direct typed extraction from `$db->prepare(...)` also emitted. |

The strict comparison matches the published handle-or-false prepare contract. It clears the guard-lowering boundary in the reduced project. The typed hash replacement still has a separate specialization failure, and these checks establish C++ emission only. [OpenM3 cache lookup and fill](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/mariadb/batch_sql.phs:80), [mysqli prepare contract](../../database_desktop_modules.md#mysqli).

#### Native control with a private MariaDB server

The [one-source PHS control](probes/mysqli-statement-reuse.phs) was built through the branch-local project compiler with the mysqli module, then linked with the inputs from the published manifest. The test substituted the socket path of an isolated temporary MariaDB server for `@SOCKET@`. Preparing a query against a missing table returned false and left a nonzero connection error. The same connection then prepared `SELECT 42`, passed the strict failure guard, extracted a typed statement and executed it twice. Both fetched rows contained 42, after which the caller closed the statement and connection. The server log confirmed one prepare and two executions for the successful query.

This run verifies the guard and statement reuse for a local owner. It leaves SQL-keyed storage, the OpenM3 wrapper and the production invoice write path outside the executed control. [Private database fixture](../../../compiler/tests/database_desktop_native.py#L94).

### Checking the alternative backend entry points

The staged invoice caller and the storage-name edit were each passed to `compiler/main.php project ... --ir-cpp` and to `compiler/tools/lowered_ir.php structured-llvm` with the explicit staged `module.json`. Both commands failed in both revisions at `batch_sql.phs:36:30` on `ast_parameter_declaration`, matching the default project run. The latter command completes the lowering publication before dispatching to an emitter. The shared diagnostic and identical location place the observed failure before C++ or LLVM text generation for this caller. The LLVM command here is the checked-in developer tool, so these checks establish lowering behavior and do not test an LLVM integration build. [Project CLI](../../../compiler/host/program.php#L57), [LLVM tool and lowering publication](../../../compiler/tools/lowered_ir.php#L31), [Shared diagnostic](../../../compiler/05_backend/lowering/scalars.php#L14).


## Compiler verification by workflow stage

The active compiler reads PHS sources and implements the publication and preparation workflow in PHP 8.5. The PHS mirror supplies the corresponding source representations, with migration stubs at the coordinator boundary. The checks below distinguish execution of the active compiler from native execution of reduced PHS models.

| Stage and edit | Verified evidence | Scope of the evidence |
|---|---|---|
| Collect, publish and bind a declaration. Add duplicates, remove the first declaration, then remove the remaining conflict. | Retained builds diagnosed the conflicting source locations and reused the stable symbol slot. Failed runs preserved the last successful artifacts. Recovery matched a fresh build byte-for-byte. The earlier two-provider edit linked and ran the recovered caller. | The active compiler ran this workflow. The PHS reduction ran the missing, unique and ambiguous states through one typed slot. [Publication edits](#retained-project-verification), [Three-declaration edit](#edit-to-remove-the-head-of-a-three-declaration-collision). |
| Prepare a consumer against an edited provider signature. Add a required input, then exercise a default and a renamed public label in separate edits. | Preparation diagnosed the stale call and stale label. After repair, the preserved import alias selected the edited provider in native execution, with resident and fresh output in agreement. | The typed contract exercises the native PHS call boundary. The mirror’s contract snapshot and notification methods still contain migration stubs. [Required input edit](#edit-make-the-imported-rate-depend-on-a-required-input), [Default edit](#edit-to-add-a-defaulted-provider-input), [Mirror snapshot](#checking-the-mirrors-declaration-contract-snapshot). |
| Consume the namespace separator policy after an enum grows. | The PHS three-source fixture silently selected the default for the added case until the dispatch was edited. Rust and Swift diagnosed the unchanged exhaustive consumer when the same case was added in separate controls. | The added flavor is a hypothetical policy edit. The actual namespace rename fixture separately checked normalized identity, publication and retained dependency watches. [Separator edit](#edit-to-add-a-flavor-with-a-dot-separator), [Actual namespace rename](#renaming-an-actual-namespace-across-compiler-units). |

The focused active-compiler fixtures `compiler/tests/imports.php` and `compiler/tests/namespaces.php` passed again, and the branch-local launcher ran the PHS symbol-state probe. [Import fixture](../../../compiler/tests/imports.php), [Namespace fixture](../../../compiler/tests/namespaces.php), [PHS symbol-state probe](probes/symbol-states.phs).

## Compiler symbol publication

The frontend collects a file with a declaration sink. The publication coordinator waits for the successful file inventory, associates the declaration candidates with a scope, and gives that scope to program preparation. Preparation settles declarations and signatures before preparing bodies. The prepared program is then available for lowering. [Frontend](/home/alexv/__AI/simple_cpp/simple_cpp_03/compiler/compiler/frontend.php:92), [Publication](/home/alexv/__AI/simple_cpp/simple_cpp_03/compiler/compiler/symbols.php:37), [Program preparation](/home/alexv/__AI/simple_cpp/simple_cpp_03/compiler/04_analyze/prepare/program.php:16).

### Edit: introduce a second declaration with the same name

Through `./scpp -`, a call to a unique `value(): int` ran successfully. Adding a second `value(): int` caused exit 1 and a diagnostic on the second declaration that pointed to the first. Removing both declarations produced an unknown-function diagnostic at the call. A unique callable, ambiguity, and absence therefore produce distinct outcomes on the actual entry path.

The PHS mirror has a related local representation. A stable symbol entry holds a weak interface reference and an ambiguity bit. Diagnostic code can inspect the first declaration, while normal resolution reports ambiguity. The surrounding scope creates duplicate chains and prepares publication before replacing the live inventory. The mirror's coordinating publication and preparation methods contain migration stubs. The native authoring test reduces their local state transition into a stand-alone PHS example. [PHS symbol entry and scope](/home/alexv/__AI/simple_cpp/simple_cpp_03/compiler-scpp/03_parse/collect/structures.phs:9), [PHS coordinator](/home/alexv/__AI/simple_cpp/simple_cpp_03/compiler-scpp/compiler/symbols.phs:7).

The [symbol-state probe](probes/symbol-states.phs) exited 0 after observing missing, unique and ambiguous states through the same slot. A nullable interface return handles absence and allows a guarded interface call. Ambiguity is an exception, which callers may choose to intercept. If the task changes to require callers to handle ambiguity explicitly, the return signature alone cannot enforce that requirement. The typed alternatives question belongs to the existing magenta enum-payload entry.

### Retained project verification

The branch-local compiler’s retained project session used an unchanged PHS entry importing `Billing\rate`. With one provider, it emitted and ran a native executable printing 7. Adding a second provider produced a duplicate-function diagnostic naming both files. Because publication orders declarations by path, the newly added `conflict.phs` was the first declaration in that diagnostic and `origin.phs` was the duplicate. The failure left the previously emitted C++ and headers byte-for-byte unchanged.

Removing the original file made the other provider resolve, and the next native build printed 8. Removing that last provider produced an unknown import diagnostic at the unchanged consumer. Restoring one provider with a new body made the same session generate an executable printing 9. The recovered C++ sources and headers matched a fresh project emission byte-for-byte. This exercises the active compiler's publication and preparation through the normal project path. The equivalent PHS mirror coordinator still contains migration stubs. [Resident project fixture](../../../compiler/tests/incremental_executable.php), [Publication ordering](../../../compiler/compiler/symbols.php).


### Edit: rename a field-bound constructor argument through inheritance

A three-source PHS project published a base record with `public private(set) int $revision`, a constructor binding `set:$revision`, and a reader. A second source declared a child with no constructor. The entry called `new Derived(revision: 0)` and printed zero.

Renaming the base field, binding and reader's field access to `version` changed the effective constructor signature visible through the child. The retained build and a fresh build reported the same unknown named argument at the unchanged consumer. The failed revision preserved the previous generated artifacts. Changing the caller to `new Derived(version: 0)` recovered without restarting the retained compiler. Its source and header artifacts matched a fresh build byte-for-byte, and both successful revisions ran the native check with value zero. [Field-binding preparation](/home/alexv/__AI/simple_cpp/simple_cpp_03/compiler/04_analyze/prepare/functions.php:338), [Effective constructor and label contract](../../compiler_entry_v0_2.md#typed-value-parameters-and-returns), [Constructor comparison](report.md#constructor-parameters-bound-to-fields).

PHP 8.5.7 reproduced the caller transition with a base constructor's promoted parameter and an inheriting child. The stale call raised `Unknown named parameter $revision` when executed. Swift 6.2.3 in Swift 6 mode compiled the base and child in a provider module, then rejected the unchanged importing caller with `incorrect argument label in call`, naming the expected `version:`. Both comparator programs printed zero before the edit and after repairing the caller. [Scored comparison](report.md#constructor-parameters-bound-to-fields).

### Edit to remove the head of a three-declaration collision

An unchanged PHS consumer imported `Billing\rate`. Starting with `b.phs`, the retained session emitted the same output as a fresh build. Adding `c.phs` and `d.phs` produced two diagnostics, each pointing to `b.phs` as the first declaration. Removing `b.phs` left one diagnostic on `d.phs`, now pointing to `c.phs`. Failed revisions preserved the last successfully emitted C++ sources and headers. Removing `d.phs` restored successful publication for `c.phs`. The output changed and matched the fresh build byte-for-byte. This follow-up checked diagnostics and artifacts. The earlier retained verification above also executed the recovered programs.

The PHS mirror's scope implementation constructs a typed map of candidate heads and collects only invalid extras in weak slots. Its publication pass keeps stable entries, compares the previous and proposed extra sequences by identity and order, and updates the slot's head and ambiguity state before replacing the live maps. Diagnostic lookup can inspect the first declaration and each extra. Consumer lookup treats an ambiguous occupied entry as failure. The mirror coordinator still has migration stubs, so the three-declaration edit executes through the active PHP-authored compiler. [PHS scope publication](../../../compiler-scpp/03_parse/collect/structures.phs#L126), [Mirror coordinator](../../../compiler-scpp/compiler/symbols.phs#L28), [Singular relationships contract](../../../compiler/docs/singular_duplicates.md).

### Checking the mirror's declaration contract snapshot

The active coordinator snapshots signatures before it rewrites declaration chains. For a symbol key, an absent entry means no declaration, a present null means ambiguity, and a present string describes a unique contract. Notification compares both payload and key membership. It also checks parameter names separately when a positional signature stays equivalent. The PHS mirror has the typed `hash<?string,string>` signature, while its snapshot and notification methods are still stubs.

A branch-local reduction passed the typed contract table by read-only reference, tested membership with `hash_contains($contracts,$key)`, then read the nullable string and extracted it into a typed local. Editing one key from absent to `"int"`, then to null, then to `"string"` printed `missing,int,duplicate,string,`. The same lookup expression used `isset($contracts[$key])` in a negative control and failed during lowering at `ast_index_expression`. The member call `$contracts->has($key)` also failed at `ast_call_expression` in that standalone probe. The HK5 follow-up added a present empty string and ran in both stdin and project mode. Both native outputs were `missing,[int],duplicate,[],[string],`. The PHP 8.5.7 control observed the same states. The successful lookup exercises the representation used by the mirror's signature and distinguishes ambiguity from absence without a per-entry object. Sorting, dependency notification and publication remain properties of the active compiler workflow above.

[Active notification and snapshot](/home/alexv/__AI/simple_cpp/simple_cpp_03/compiler/compiler/symbols.php:160), [PHS mirror snapshot signature](/home/alexv/__AI/simple_cpp/simple_cpp_03/compiler-scpp/compiler/symbols.phs:90), [PHS indexing contract](../../index_operator.md).

### Edit: make the imported rate depend on a required input

The two-file fixture publishes `Billing\rate(): int` and calls it as `unit_rate()` from namespace App. The baseline generated three native units and exited zero. Changing the provider to `rate(int $units): int { return 7 * $units; }` left the named import valid and produced “Argument count mismatch for function: Billing\rate” at the existing call site.

The repaired caller supplied `unit_rate(units: 1)` and kept its alias. Reusing the earlier output directory and compiling the repaired program into a fresh output directory both succeeded, and both executables exited zero. The generated C++ units and entry source were byte-identical across those two builds. That check covers output reuse and fresh equivalence. The focused import fixture also covers resident incremental recovery in the active implementation. [Multifile commands](cases.md#multifile-imports), [Import fixture](../../../compiler/tests/imports.php).

Rust 1.86.0 in Edition 2024 verified the required-argument comparison with a separate provider module and an unchanged `use billing::rate as unit_rate` alias. Adding the argument produced E0061 at the caller. Passing the new positional input restored output 14. [Rust arity diagnostic](https://doc.rust-lang.org/error_codes/E0061.html).

### Edit to add a defaulted provider input

A two-file native fixture extended the compiler import workflow with `Billing\quote(int $units)` imported as `unit_rate`. The caller selected the parameter by name. This is a reduced edit to the source contract, using a rate object to make default construction visible.

| Provider or caller edit | Native output or diagnostic |
|---|---|
| Baseline calls for two and three units | `1421` |
| Append `Rate $rate = new Rate()`; default constructor prints `D` | `D14D21` with the original caller |
| Change the default rate from 7 to 8 and constructor trace from `D` to `E` | `E16E24` with the original caller |
| Pass an explicit rate of 4 for the first call | `E8E24`. The first `E` comes from constructing the explicit value. Only the second call constructs its default. |
| Rename provider parameter `units` to `quantity` | `Unknown named argument: units` at the unchanged caller |
| Update both labels without modifying the import alias | `E8E24` |

For each edit, resident and fresh project results agreed. The harness checked generated artifact identity for successful edits and preserved prior outputs when the stale label failed. PHP 8.5.7 ran the changed provider and the original caller to print `E16E24`, then raised an unknown named parameter error when a caller executed after the label rename. Swift 6.2.3 ran a two-file integer-rate analogue in Swift 5 and 6 modes. Keeping the external `units` label while renaming the local parameter preserved the original call. A default function printed its marker once for the omitted rate, and the explicit rate skipped it. Renaming the external label to `quantity` produced an extra-argument diagnostic on `units` in the unchanged caller. [Resident/fresh harness](../../../compiler/tests/collection_goal_native.py), [PHP named arguments](https://www.php.net/manual/en/functions.arguments.php#functions.named-arguments), [Swift labels and defaults](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Functions.md).

### Edit to add a defaulted input to a stored callable

A two-file native fixture extended the signature-edit comparison to a stored callable. The caller bound `$op function<int(int)> = amount(...)` and called `$op(2)`. The original unary provider returned 14. Adding `int $rate = 7` to that provider failed preparation at the binding with `Callback target signature mismatch`. Updating the stored signature to two inputs then failed at the unary invocation. Supplying both positional inputs recovered 14. Trying the target's labels through the stored callable failed with `Typed callback calls require positional arguments` in the standalone control.

A provider-only repair published the new two-argument implementation under `amount_with_rate` and restored `amount(int $units)` as a unary forwarding declaration. The original caller then ran unchanged. Changing only the new default to 8 updated the caller's result to 16. The project fixture matched resident and fresh diagnostics or generated artifacts at each revision. PHP 8.5.7 verified that its first-class `amount(...)` closure accepted an omitted default and accepted named arguments. In both Swift language modes the original unary binding failed after the provider gained the defaulted input. Binding the two-input function type and omitting the rate at invocation failed for missing parameter #2. The unary forwarding closure compiled and produced 16 with the revised default. [PHS callable defaults](../../compiler_entry_v0_2.md), [PHP first-class callables](https://www.php.net/manual/en/functions.first_class_callable_syntax.php), [Swift function types](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Functions.md).

### Edit: change the return type of an exception factory

A two-file PHS project modeled a compiler lookup whose integer result can be absent. Its caller used `return $input ?? throw make_missing();` and caught the failure at the reporting boundary. The original factory in a separate source returned `Exception`. The branch-local project compiler and native runner printed `0,make,missing` across a present zero and an absent input. The factory ran once.

Changing only the factory's return type and body to `int { return 7; }` invalidated the unchanged caller. The retained compiler and a fresh compiler agreed on the diagnostic requiring the core Exception or a shared descendant. The retained build preserved the prior emitted artifacts. Restoring the exception return type with a new message produced identical fresh and retained artifacts and native output `0,make,unavailable`.

This edit exercises type propagation from a provider declaration into a caller whose fallback is conditional. The return type states the failure contract at the declaration. Execution of the fallback remains conditional on absence. [Throwing fallback contract](../../exceptions_v0_2.md#throwing-fallbacks), [Standalone admission controls](phs-reference-index.md#throwing-fallback-formation-and-effects), [Retained and fresh build runner](../../../compiler/tests/collection_goal_native.py).

### Edit: change the payload of an interface slot

A three-file PHS project modeled a compiler slot with an interface-typed reader and writer, a separate implementing class and an unchanged caller. The initial integer slot printed 42. A declaration-only edit replaced the integer parameter and result in the interface with a nominal `CheckedPayload` record. The retained and fresh compilers diagnosed both stale overrides.

Updating the implementation exposed the stale integer argument in the unchanged caller. Both compilers reported the unsupported conversion from `int64` to `CheckedPayload`. During the final repair, coalescing a nullable shared field with a throwing fallback also produced the same shared-handle coalescing diagnostic in both compilers. An explicit null check with an authored throw admitted the intended getter. Updating the caller to construct the checked payload and read its field restored native output 42.

The two incompatible signature revisions preserved the retained output. The repaired build emitted identical retained and fresh artifacts. These results connect the declaration change to both override checking and caller checking. [PHS inheritance contract](../../inheritance_v0_2.md), [Related fixed-payload interface probe](systems-reference-index.md#swift-constrained-existential-payloads), [Retained build verifier](../../../compiler/tests/collection_goal_native.py).

A standalone follow-up used a `public private(set) ?Reader` field, an owner method to publish a `Reader`, and a getter returning a required `Reader`. The getter read the field into a typed nullable local once, then checked for null. A call before publication reached the caller's catch. After publication the getter returned the same object and its interface method returned 42. The trace was `missing,42`. The [interface fallback controls](phs-reference-index.md#supplied-ancestor-in-shared-coalescing-and-elvis) also isolate the operator failures from the project edit.


A second standalone edit kept the owner and published field but supplied a default reader instead of throwing on absence. Before publication the fallback factory ran once and returned 7. After publication the getter returned the installed reader and skipped the factory, producing `F7,42`. The getter's explicit branch returned the narrowed local directly. Rewriting just the getter as a guarded full ternary failed during name-expression lowering. Rewriting it as coalescing failed in preparation at carrier admission, and Elvis failed during ternary lowering. All three expressions used the same field snapshot and factory. The explicit branch covers the lazy default-reader design on the tested branch. [PHS shared-handle selection contract](../../conditional_expression_matrix.md#v02-shared-handle-joins).

The PHS branch version and the PHP 8.5.7 coalescing version both printed `F7,42,1` when a final getter call checked strict identity with the installed reader. The Swift comparison uses a class-bound protocol existential, `(any Reader)?`, and a required existential fallback. The reference specifies short-circuit evaluation of the fallback. The exact Swift getter was not executed. [Swift nil-coalescing rule](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/BasicOperators.md#nil-coalescing-operator), [Swift existential spelling](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0335-existential-any.md), [Scored comparison](report.md#selecting-an-implementation-at-runtime).

Node 22.23.1 and CPython 3.12.3 also printed `F7,42,1`. JavaScript used a private field and `this.#reader ?? fallback()`, with no nominal reader check. Python used a `Reader | None` attribute annotation, a local snapshot, an `is not None` conditional and the `is` identity check. The Python run verifies the trace, with its annotations left unchecked. These additional controls use the same installed and unpublished states as SW5.

### Edit: make a module metadata read suspend

A two-file PHS fixture modeled a metadata-provider boundary. The entry printed a preparation marker, called `read_module_version()` in a separate source and printed its typed integer result. The initial native trace was `prepare,read,42`.

The provider-only edit added `async` while keeping the result type `int`. It also added a suspension between start and resume markers. The unchanged caller failed with `Async call requires await`. Adding `await` at that call site restored compilation and produced `prepare,start,resume,42`. Restoring the provider's synchronous declaration then rejected the still-awaited call with `Await requires an async function`. Removing the stale await restored the initial native trace.

Retained and fresh compilers agreed on both diagnostics and produced identical emitted artifacts in each successful revision. Both failed revisions preserved the retained output. The edit exercises the same typed declaration boundary in both directions.

Swift 6.2.3 ran the corresponding two-file example. The provider-only async edit failed at the synchronous call. Adding await restored 42. A provider-only revert produced a redundant-await warning and the binary still ran. For Python, mypy 1.19.1 rejected the asynchronous provider's coroutine as a return value in an `int` consumer, accepted adding await, and rejected awaiting the restored synchronous integer. The Python diagnostics came from static checking. The JavaScript counterpart verified that the ordinary caller receives a promise after the edit, and that awaiting the restored plain integer still schedules the continuation. [ECMAScript await control](script-reference-index.md#ecmascript-await-and-asynchronous-return-boundaries). [Swift concurrency](https://docs.swift.org/latest/documentation/the-swift-programming-language/concurrency/), [Python coroutines](https://docs.python.org/3.14/reference/compound_stmts.html#coroutines). [Direct-call contract](../../async_await.md), [PHS admission controls](phs-reference-index.md#async-expression-and-exit-dispositions), [Retained build verifier](../../../compiler/tests/collection_goal_native.py).

## OpenM3 owned-address edits

A real partial-update producer and consumer exist at OpenM3 `5b6e707`. The invoice integration fixture first saves existing parents without setting Address and checks that both existing owned rows survive. It next calls `set_Address(null)` on the customer and invoice, introduces a later invalid edit, and checks that rollback restores both rows. It corrects the later edit and retries. [Integration fixture](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/tests/db_save.phs:1608).

The generated setter records both the value and a supplied bit. The generated writer checks the relation's selection, reads the address and skips an absent unsupplied field. A supplied null for an existing owner creates an explicit clear edit. A nonnull value goes through the address binder. With no existing parent ID, a null address is skipped. [Generated setter](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/generated/Invoice.phs:69), [Generated writer](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/generated/writer_records.phs:93).

The [native PHS reduction](probes/address-edit.phs) preserves the public nullable field, private supplied bit, setter and consumer branch. It verified keep, clear and replacement, and the no-existing-owner path. The current public field also permits an assignment that bypasses the setter. Replacing the explicit clear call with direct null assignment compiled, then the probe failed because the operation meant keep. Changing the field to `public private(set)` caused the edited caller to fail preparation with “Cannot modify private(set) property address”. That variant tests the language's ability to enforce this writer policy. It would also affect direct field assignment elsewhere in the project. No production model or writer was edited.

A follow-up isolated how the generated writer's value check interacts with the supplied bit. On a fresh object, a direct nonnull field write produced a replacement even though the supplied bit was still clear. A subsequent direct null write meant keep. After one setter call marked the field supplied, a direct null write instead meant clear. The branch-local trace printed `new,0,keep,clear`. The [address probe](probes/address-edit.phs) now asserts this sequence in both file and stdin entry. Adding `private(set)` let the setter-only portion run and rejected the first direct write during preparation. This explains why restricting the setter changes existing nonnull direct writes too, and why the same null assignment can have different effects after an earlier setter call.

### Carrying the requested address action

Swift 6.2.3 in Swift 6 mode and Rust 1.86.0 in Edition 2024 each ran a reduced address policy with three named enum cases. Only replacement carried an address. Both controls kept the existing record for omission, selected clear for explicit null with an existing owner, selected keep for clear with no existing owner, and preserved an empty street on replacement. Adding a fourth case triggered a compile-time diagnostic naming the missing case at the consumer. These checks cover edit representation and dispatch. The PHS production-shaped check uses a supplied bit paired with a nullable field, and its private-setter variant enforces the route that updates them together. [Swift associated values](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Enumerations.md), [Rust exhaustive match diagnostic](https://doc.rust-lang.org/error_codes/E0004.html).

The [explicit PHS action probe](probes/explicit-address-action.phs) used a final class with a private constructor, public private-set fields and a named factory for each action. Only the replacement factory accepts an address. The writer received one typed edit and produced `keep,clear,keep,replace:`, preserving the empty street. The branch-local compiler rejected direct construction of a replacement with null, calling the replacement factory with null, and an external payload write. Inside the writer, the payload still has a nullable type and requires an explicit check. Adding a fourth case and factory compiled with the existing consumer and reached its authored `Unknown address edit` exception when called. [Constructor access contract](../../inheritance_v0_2.md).

The [interface-dispatch probe](probes/address-action-dispatch.phs) gave each action its own class and passed it an `AddressWriter` interface. `Replace` stored a required `Address` and invoked the writer’s nonnullable replacement parameter. The branch-local launcher produced the same four results, and project mode emitted C++. Null construction failed preparation. Adding a fourth action that called the existing keep method ran without changing the writer. Adding a new required method to the writer interface failed at the existing writer declaration. This places enforcement on the writer operations that the interface publishes. The action interface remains extensible. [PHS interface contract](../../inheritance_v0_2.md).

### From the queued clear to rollback and retry

`Orm::db_save` wraps the graph save in a typed `OrmTransaction` callback. The generated writer routes customer and invoice addresses to their respective owned tables. For each route, `save_owned_one_batch` validates the owner IDs, locks the parents and reads the stored address identities under lock. A clear queues the existing owner/address pair for removal. A replacement must match the stored owner and address ID before field updates can be collected. The batch flush consumes these typed lists inside the transaction. [Graph save entry](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/write/runtime/invoice_writes.phs:1390), [Owned-address batch](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/write/runtime/owned_one.phs:61).

The integration harness installs a constraint on the invoice address street and expects the SQL log to contain child-note and address deletes for both owners, then the rejected update, then rollback. The PHS test reads the two original address IDs after the failure. It corrects the invalid street and saves the same graph twice. The harness verifies that the two targeted addresses and their notes are gone, while both unrelated addresses and their notes survive. At the transaction boundary, a failed callback removes the active group, finishes it with a failed status, rolls back and propagates the exception. [Transaction boundary](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/mariadb/transaction.phs:80), [Database assertions](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/tests/check_db_save.py:1357).

The visibility edit moves enforcement to the caller's assignment site. It preserves the typed nullable read and the setter's ability to pair the value with its supplied bit. Branch-local stdin execution confirmed exit 0 for the setter path, exit 2 when a direct write silently left the existing address in place, and the private-setter diagnostic at that same write after the visibility edit. The rollback, retry and SQL ordering are source-traced integration assertions. This rerun executed the isolated PHS edit through the branch-local launcher.

### Checking nested failure and finish order

OpenM3 looks up a transaction group by its database session key. A nested call on the same connection uses the shared outer group. A failure marks that group failed before propagating it, so even a caller that intercepts the nested error cannot make the owner commit through the ordinary success path. The outer owner publishes the group after beginning the transaction, then removes it at the outcome boundary. Successful commit precedes the success callbacks. The failure path removes the group and calls the failure callbacks before attempting rollback. The generated writer uses those callbacks to release insert claims and to restore removed relationship records when a save fails. [Transaction owner](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/mariadb/transaction.phs:56), [Insert claim completion](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/write/runtime/invoice_writes.phs:92), [Restore queued relationship removes](/home/alexv/__AI/open_m3/open_m3_01/samples/invoice/write/runtime/invoice_writes.phs:1032).

A PHS reduction passed a typed shared group into nested work. Its failure path set the group's private-set failed bit and rethrew. The outer consumer intercepted the nested exception, read the same group's bit, and printed `nested,rollback`. A separate failure-path reduction preserved the ordering of removal, finish, and rollback. Successful finish printed `remove,finish,rollback,write`. Editing the finish operation to throw printed `remove,finish,observer`. The branch-local execution skipped the rollback marker and propagated the finish failure. A variant placing the rollback marker in a finally printed `remove,finish,rollback,observer`. The X3 variant caught the finish failure inside the outer write-error handler, ran rollback in finally and bare-rethrew the original write error. This behavior ran in both authoring paths. [X3 evidence](cases.md#rollback-after-an-observed-completion-error). X4 traced the rollback-failure branch and ran a separate typed diagnostic edit with two named message fields. [X4 evidence](cases.md#preserving-both-write-and-rollback-diagnostics). The output only establishes source control flow. Database state was not involved.

An authored callback-list reduction used the production `vector<function<void(bool)>>` field shape. Calling a foreach binder, an explicitly typed local copied from an index, or the indexed callable directly each stopped at `ast_call_expression` during standalone lowering. The execution traces above therefore use ordinary marker functions. A separate interface-vector reduction preserved registration order and the typed outcome in both stdin and project mode. [MB5 control](cases.md#invoking-ordered-transaction-completion-actions). The production finish callbacks and rollback remain source-traced because the invoice build already stops earlier at the native statement handle boundary. [Production finish loop](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/mariadb/transaction.phs:49), [Earlier native-handle reduction](#isolating-the-native-handle-parameter-failure), [PHS exception contract](../../exceptions_v0_2.md#finally-and-delayed-exits--v02).

### Rejecting late completion registration

The production transaction marks itself inactive before invoking its completion actions. Registration checks that bit before appending. On the success path the database commit and registry removal precede `finish(true)`. An action failure at that point propagates outside the write-error handler. The production loop clears the list after all callbacks return, so an exception skips that clear and the remaining callbacks. [OpenM3 registration and completion](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/mariadb/transaction.phs:43), [Commit and failure paths](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/mariadb/transaction.phs:84).

A branch-local PHS reduction passed the completion owner explicitly to an interface action. On the success path its first action attempted to register another action during delivery. The trace was `commit,remove,first-commit,inactive,inactive`. The next scheduled action was skipped, and registration remained rejected even after the caller caught the failure. The first two markers represented the source ordering of commit and registry removal. The probe did not access a database.

Additional callable-list controls tested a parenthesized indexed invocation, then changed the callback's result from void to integer and bound the result to a typed local. Both still failed at `ast_call_expression`. The tested boundary therefore persists across those changes to the call site and result type. The interface reduction exercises the ordering and owner state before the production native-handle integration can run. [Earlier completion action comparison](cases.md#invoking-ordered-transaction-completion-actions).

### Edit to clear completion actions when an observer throws

An isolated PHS interface-action vector made the skipped clear observable through a typed count method. The first action logged the committed outcome and threw `observer`. The second action would have emitted a separate marker. Clearing the vector after the loop produced `commit,observer,2` at the caller. Moving only the clear into `finally` produced `commit,observer,0`. In both runs the exception reached the original caller and the second action was skipped. This verifies queue cleanup independently of rollback placement. The probe used statically typed interface calls because the production function-vector call still fails lowering. [OpenM3 finish source](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/mariadb/transaction.phs:49), [PHS finally contract](../../exceptions_v0_2.md#finally-and-delayed-exits--v02).

A separate policy edit caught each observer failure inside the loop and continued delivery, then cleared the queue and reported the first failure's message after delivery. A nullable exception local failed preparation with `Unavailable runtime specialization: nullable<Exception>`. A nullable string narrowed by an explicit guard still failed the exception constructor's string check. A required string plus a boolean recording whether a failure had occurred ran on both outcomes. An empty first message survived a later nonempty message. The traces were `first,commit,last,[],0` and `first,rollback,last,[],0`. The two failure markers and success marker establish delivery order, and the final zero establishes the cleared queue. The final throw constructs a new exception with the retained message, so this edit proves diagnostic retention only. It was executed with interface actions and no database connection.

A follow-up with direct calls tested preservation of the exception itself. A required `Exception` local with no initializer failed at `ast_struct_default` during lowering. Initializing it to a placeholder exception and tracking assignment separately with a boolean admitted the retention pattern. After the later error and finally marker, the caller caught the original descendant type and changed its integer field from 42 to 43. The source handle observed 43, establishing shared identity. The no-failure run reached its caller normally without throwing the placeholder. The trace was `first,middle,last,clear,42,43,middle,clear,done`. This form constructs a placeholder even on success. A separate interface-action control storing a required `Exception` on an action failed at instance-field lowering, so the object-preservation evidence uses direct control flow. [PHS exception transport](../../exceptions_v0_2.md#construction-and-transport).

A structured-result variant removed the placeholder allocation in the direct control. A helper returning `result<int>` initialized the accumulator with successful zero. A second helper returned the caught `Exception` as a failed `result<int>`, using the result return conversion. The loop policy retained the first failure, and after the finally marker, structured extraction supplied the diagnostic to `throw`. The branch-local run reproduced `first,middle,last,clear,42,43,middle,clear,done`. The typed catch and shared field mutation again verified subtype and identity. Successful zero remained a success on the no-error path. This represents the saved failure as a typed carrier. It still uses direct control flow for observer execution. [PHS structured result extraction](../../carrier_slice.md#php-take-outputs).

The result carrier also ran inside the interface-action loop. The first action constructed and threw a source-defined exception with a typed code field, the middle action observed the outcome, and the last action threw a different exception. The queue cleared before the caller received the first exception subtype and read its code. The commit and rollback traces were `first,commit,last,42,0` and `first,rollback,last,42,0`. Trying to supply a preconstructed exception as an additional parameter on the interface action instead failed at parameter lowering. The successful action-loop probe therefore verifies subtype and payload. The direct control above supplies object-identity evidence. Both variants are isolated authoring tests without a database connection. The [reproducible queue probe](probes/completion-first-failure.phs) ran through file and stdin entry with identical traces and exit status 0. A final success-only delivery printed `commit,0`, establishing that a successful result clears the queue without a throw.

PHP 8.5.7 ran the same three-action policy using a callable array and a nullable saved exception. The two traces were `first,commit,last,42,1,0` and `first,rollback,last,42,1,0`. The extra `1` confirmed strict identity with the original first exception. The Swift sketch uses an optional error existential and a nested scope with deferred queue cleanup. Its exact queue implementation was not executed. [Swift error handling and deferred actions](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/ErrorHandling.md), [Scored comparison](report.md#cleanup-across-exits).

Node 22.23.1 and CPython 3.12.3 ran the same ordered failure policy with an empty first error message. JavaScript saved the caught `Error` with `first ??= failure`. Python used an explicit `is None` test on an `Exception | None` local. Both cleared the pending actions in finally and then threw the saved object. On commit and rollback each confirmed object identity, the empty message and an empty queue. The Python annotations were not checked in this run.

## Compiler namespace separator dispatch

The compiler's `flavor` enum selects a namespace notation for each source. `Namespace_Syntax` chooses the separator in its constructor, stores it on the parser, and uses it to recognize qualified references and consume path segments. The active PHP implementation lists the four flavors explicitly. The PHS mirror has separate PHP and JavaScript arms and uses a default for C++ and Python. Its default currently has the same behavior as the two explicit scope-separator arms in PHP. [Active selector and path consumer](../../../compiler/03_parse/namespaces.php#L42), [PHS separator selection](../../../compiler-scpp/03_parse/namespaces.phs#L42), [PHS flavor declaration](../../../compiler-scpp/compiler/flavor.phs#L11).

### Edit to add a flavor with a dot separator

A three-source project kept the enum, separator policy and caller in separate files. The policy was reduced from the PHS mirror to textual separator names. The new Lua case was a hypothetical source flavor used to test edit safety. No parser or actual language flavor was added.

| Edit | Observed branch-local result |
|---|---|
| Baseline. Select Python through the current policy. | Printed `scope`. |
| Add Lua to the enum. Keep the existing caller and dispatch. | Build succeeded. The existing caller still printed `scope`. |
| Switch the caller to Lua without updating the dispatch. | Build succeeded and printed `scope`. The requirement called for `dot`. |
| Add the Lua arm. | Build succeeded and printed `dot`. |
| Remove the default. | Preparation rejected the match, even though its intended domain is the declared enum. |

The focused project harness checked that resident and fresh diagnostics or generated artifacts agreed for each revision. A separate PHS probe used `default => unexpected()` with a throwing helper. It produced a deliberate runtime failure when called with the unhandled flavor. PHP 8.5.7 ran a version with explicit existing arms and no default. Calling it with the new case raised `UnhandledMatchError`. The Rust and Swift controls used three source files each, with the enum, separator policy and caller kept apart. Rust 1.86.0 in Edition 2024 and Swift 6.2.3 in Swift 6 mode both printed `scope` at baseline. Adding Lua to the enum alone failed at the unchanged policy while the caller still selected Python. Rust reported E0004 and named `Flavor::Lua`. Swift reported an incomplete switch and named `.lua`. Adding a wildcard or default and calling with Lua compiled and printed `scope` in both languages. Replacing that fallback with an explicit Lua arm printed `dot`. [Resident/fresh harness](../../../compiler/tests/collection_goal_native.py), [PHS match contract](../../match_v0_2.md), [Rust exhaustiveness diagnostic](https://doc.rust-lang.org/error_codes/E0004.html), [Swift switch reference](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Statements.md).

### Removing an unused import target

A fresh and a retained two-source PHS build used a provider declaring a function and a constant. The unchanged consumer called the function before its two identical import declarations and imported the constant without reading it. The repeated function import was accepted. Removing the constant moved both builds to the same diagnostic at the surviving consumer import. Replacing the constant with a same-named function produced the same diagnostic because the import requested a constant. The retained build kept its successful native sources and headers through both errors. Restoring the constant recovered byte-identical output and matched a fresh build.

PHP 8.5.7 ran a separate source that imported the same absent constant without referencing it and printed 42. The PHS trace above checks preparation and generated artifact publication. [PHS import contract](../../namespaces_v0_2.md#imports), [PHP import semantics](https://www.php.net/manual/en/language.namespaces.importing.php), [Existing cross-file binding probe](cases.md#multifile-imports).

### Renaming an actual namespace across compiler units

The active frontend fixture follows a rooted call from source spelling to native emission. PHP-flavor `\Lib\ping()`, C++-flavor `::Lib::ping()` and JS-flavor `\Lib.ping()` retain their source spans and normalize to the same rooted AST name. Preparation resolves the callable to `Lib\ping` independently of the caller's `App` namespace. The native emitter uses `fn_Q_3_Lib_ns_4_ping` for the prototype, definition and invocation. The fixture also admits an authored `Lib_ns_ping` as a distinct unqualified function, which verifies that the two identities survive native name encoding.

The retained-project fixture applies three sequential edits to the provider source in each of the three flavors and leaves the caller text fixed.

| Provider edit | Observed compiler result |
|---|---|
| Append a comment to the original `Lib` provider. | One unit prepared and one was reused. The caller retained the same AST object. |
| Move `ping` to `Elsewhere`. | Publication added the new function key and marked the old key removed. The unchanged caller produced `Unknown function`, and its watch remained attached to the old slot. |
| Restore the provider's original namespace. | The original symbol slot became live again. Both units prepared successfully. |

`php compiler/tests/namespaces.php` passed on PHP 8.5.7. The test checks emitted C++ text and retained project preparation. The dot-separator case addition above separately exercises PHS authoring and the match default that a flavor change must review. [Namespace contract](../../namespaces_v0_2.md), [Active namespace fixture](../../../compiler/tests/namespaces.php#L88), [Retained edits](../../../compiler/tests/namespaces.php#L156), [Match extension case](cases.md).

## Editing a typed recovery batch across files

A focused three-file PHS project exercised the nested-vector boundary on the same resident, fresh and native paths used by the repository's collection proof runner. The entry supplies recovery rows, `scan.phs` owns traversal, and `first.phs` owns the nullable row result. An empty row returns null and a row beginning with zero returns zero. The caller maps null to −1 only at output.

| Revision | Resident and fresh project result |
|---|---|
| Typed batch passed across the entry boundary | A `vector<vector<int>>` containing an empty row and a row beginning with 42 compiled. The scanner used an indexed loop with a caller-provided count. Clang linked the emitted units and the program printed `-1,42,`. |
| Read the batch count in the scanner | Replacing the explicit loop bound with `count($rows)` failed at the nested vector name with `Unsupported scalar lowering`. |
| Let foreach select each typed row | Replacing the indexed loop with foreach failed with `Unsupported scalar lowering` at the foreach statement. |
| Restore indexed traversal | The resident recovered, matched fresh generated artifacts, and the linked program again printed `-1,42,`. |
| Remove the type from the entry's batch binding | The call failed with `Unsupported boxed conversion`. The unannotated binding did not inherit the type from the later call. |
| Supply the literal directly and add a row beginning with zero | Calling `scan([[], [42], [0]], 3)` compiled and printed `-1,42,0,`. The typed parameter furnished context for the literal. |

Every rejected revision preserved the previous emitted C++ and headers. The successful revisions matched fresh generated artifacts and ran natively. This is a reduced compiler workflow with a typed batch, a cross-file consumer and an edited source boundary. The explicit count is a constraint of the successful probe and can drift from the actual batch length. [Standalone comparison](phs-reference-index.md#nested-vector-literals-and-traversal-on-the-standalone-path), [Project proof runner](../../../compiler/tests/collection_goal_native.py).

## Edit to validate projection metadata before publishing a layout

At OpenM3 `5b6e707`, the projection constructor builds its alias-to-ordinal table from a comma-separated label string and keeps the kind string separately. The cell reader checks positional state, the selected ordinal and its kind when reading a row. The proposed edit checks that the label count matches the kind count before publishing a layout. This is a new validation rule for the experiment.

The [PHS reduction](probes/projection-layout-construction.phs) preserves the label split, ordinal mapping and required-slot behavior. A private constructor builds the layout. A named factory returns `?ProjectionLayout`, rejecting a count mismatch before invoking the constructor. The reduction has no database handle and does not run the row reader.

| Fixture revision | Resident and fresh native output |
|---|---|
| Compare valid `Label,Size` with kinds `si` against the same labels with only `s` | `0:-1`. The valid layout published the first alias at slot zero. The count mismatch yielded absence, rendered as −1 by the caller. |
| Edit the second label string to `Label` while keeping kind `s` | `0:0`. Both layouts published the first alias at slot zero. |
| Restore the mismatched label string | `0:-1`. The unchanged factory again rejected the mismatched input. |
| Remove the guard from the factory | `0:0`. The mismatched input published a layout and the selected first alias still resolved, so the lookup alone could not detect the missing second kind. |

The four revisions ran in a two-file project. Resident and fresh generated artifacts matched, and all four compiled and linked natively. This verifies the proposed metadata boundary on the extracted shape. The production database path remains at the integration boundary recorded earlier. [Production constructor](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/query.phs:219), [Production kind check](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/query.phs:248), [Checked factory comparison](cases.md#checked-cursor-construction).

### Check the second slot after publication

The saved projection probe now includes the follow-up that retains the production ordinal and kind checks in the reduced layout. The direct launcher and a two-file project both ran it with the check enabled and with the count guard removed. A third project revision restored the guard and recovered the original trace. Resident and fresh generated artifacts matched at every revision. It used a one-byte substring for the ASCII kind tag because the production byte helper was unresolved on the standalone path. This follow-up exercised metadata and slot selection without a database result.

| Labels | Kinds | Validation at construction | Observed result |
|---|---|---|---|
| Label,Size | si | Enabled | Slot zero resolved and the second slot passed the integer kind check. |
| Label,Size | s | Enabled | The layout was rejected before either lookup. |
| Label,Size | s | Removed | Slot zero resolved. Reading the second ordinal took the caught bounds failure. |
| Label,Size | ss | Enabled | Slot zero resolved. The second ordinal was in bounds and took the caught kind failure. |

The count guard detects truncated metadata at publication. The later accessor still enforces the requested kind after the layout has passed its structural check. [Projection cursor and kind check](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/read/runtime/query.phs:247), [Earlier native fixture revisions](#edit-to-validate-projection-metadata-before-publishing-a-layout).
