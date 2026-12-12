# Remaining language audit backlog

Doc Status: planning

Prepared December 11, 2026. All language, workflow and publication packages now have dispositions. The estimates below record the planning and execution history. The [original backlog](backlog.md) still defines the scope and acceptance gates.

The starting point is the current evidence, including **2,737 reference-index rows**, **361 scored comparisons**, **63 unscored magenta designs**, **five mapped PHS normative documents**, existing executable probes, and the OpenM3 runner's committed results. Reuse the [inventory](inventory.md), [case index](case-index.md), [report](report.md), [workflow evidence](workflows.md), and [completion ledger](coverage.md). The original execution backlog contained 33 packages. Current dispositions appear in the task list.

## Scope and completion

- Keep PHS as the sole Simple C++ comparison flavor. Use the [existing reference baselines](inventory.md), with the original audit checkout and the repaired OpenM3 compiler identified separately. Retain ES2015+ ECMAScript through 2025 and the prototype-oriented exclusion. Keep the recorded PHS revisions, ECMAScript 2025, Python 3.14 and the typing specification, PHP 8.5, Rust Edition 2024, and Swift 6.2.3. Record the exact reference snapshots at B01 for the living Rust, typing and Swift sources. Preserve newer findings already in the ledgers with their version labels.
- Each task has a bounded source assignment. A leaf rule may link to an existing scored or unscored example, documented equivalent, scope disposition, or a specific unresolved question. Assign a newly noticed clause to its owning task during the sweep. Beyond the pinned sources, change the backlog and estimate explicitly if the finding affects the deliverable.
- Prefer existing evidence. Where it is inadequate, start with a representative control and a meaningful boundary. Add another combination only when it can change a disposition, score, or project verdict. Record executed, source-traced and reference-based evidence distinctly. The helper/API pass stays outside this backlog.
- A reference task closes when the assigned range is accounted for, with no silent unmatched clauses. A workflow task closes with a documented evidence boundary for the requested edit and explicit unresolved items if execution is unavailable. F01 reports those items before any completion decision. A score describes language fit. A size estimates remaining work to reach the listed exit.
- B01 is a capped alignment task inside the audit. It covers conflicting status text, baseline attribution, and the launcher gate. It does not require a separate cleanup goal or a rewrite of the study.

## Ranking and estimate

**P0** is the start gate. **P1** covers the highest-impact language and workflow conclusions. **P2** completes the rest of the required scope and publication. Use task order within each rank. The workflow reviews can begin as soon as B01 settles the revisions. F01 follows the language and workflow rows. F02 follows F01.

| Size | Focused hours | Typical evidence work |
|---|---:|---|
| S | 0.5–1 | One controlled evidence check or a narrow consistency pass |
| M | 1–1.5 | A bounded reference review with mostly existing evidence |
| L | 1.5–2.5 | Several related clause groups or a workflow edit and its comparison |
| XL | 2.5–4 | Several interdependent contracts with more than one evidence boundary |

These were the baseline planning estimates. The PH01 calibration results below record the first timed sample. Time a complete work package before extrapolating across the full backlog. The estimate includes review, focused probes and report edits. Queueing, access to dev002 or other toolchains, and implementation of any new compiler fixes are excluded. The latter are separate engineering work if required. The estimates assume existing evidence settles most clauses and that unresolved findings can be accurately recorded under R1.

| Area | Remaining tasks | Focused hours |
|---|---:|---:|
| Setup | 1 | 0.5–1 |
| PHS | 6 | 9–14.5 |
| JavaScript | 4 | 4.5–7 |
| Python | 4 | 5–8 |
| PHP | 4 | 5–8 |
| Rust | 4 | 5–8 |
| Swift | 4 | 5–8 |
| Compiler workflow | 2 | 2–3 |
| OpenM3 workflow | 2 | 2.5–4 |
| Publication | 2 | 3–5 |
| **Total** | **33** | **41.5–66.5** |

At six focused hours per workday, that is about **6.9–11.1 workdays**. This row-sized estimate supersedes the earlier rough 2–4 day estimate. The two main uncertainties are the number of clauses that lack reusable evidence and access for the remaining workflow-specific reruns.

## PH01 calibration results

This batch covered the full scalar-forms contract and the full-ternary subsection of the conditional selection contract. Of ten review units, six closed using existing evidence and four used new probes. The latter covered Boolean/null operations, narrow unary and shift behavior, ternary extraction proofs and lazy scalar Elvis. The batch ran ten stdin cases beyond the launcher check. Review, execution, evidence mapping and integrity verification took about 2 minutes 25 seconds of elapsed time. The scalar-forms document is now mapped. The conditional selection document remains partially reviewed, and PH01 remains open. [Calibration ledger](phs-reference-index.md#ph01-calibration--scalar-forms-and-full-ternary).

The sample supports evidence-first batching. It does not sample the longest or least mapped parts of PH01. Keep the other PHS package sizes and revise remaining PH01 to **1–2 focused hours**, down from 1.5–2.5, for **8.5–14 focused hours total** across the PHS packages. The four-lane elapsed estimate remains **4–6 hours**, including integration. If eight workers can actually run concurrently, splitting PH01 into scalar/numeric and condition/evaluation lanes and PH03 into object/dispatch and ownership/reference lanes gives a provisional **3–5 elapsed hours**. These elapsed ranges are planning estimates, with no measured parallel throughput yet. They exclude toolchain wait time and compiler fixes.

For parallel execution, give each lane exclusive ownership of its source documents and a separate results file. Keep shared report, inventory, and verdict writes for one integration pass. Use the same frozen revision and entry command. A lane can close a clause with existing evidence, execute a new control when it affects the outcome, or record a specific discrepancy. The lane split keeps one owner per clause and leaves the 33-task denominator intact.

## PH02–PH06 execution results

PH02–PH06 are mapped in the [PHS reference index](phs-reference-index.md#p1--storage-and-carriers). The batches covered 41 content documents. The specification map and release procedure were reviewed as reference context, closing the 43 documents left after PH01 and bringing the PHS inventory to 56 of 56 documents across 418 indexed headings.

| Wave | Batch | Documents | Existing evidence | New probe-assisted groups | Probe launches | Batch elapsed |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| 1 | P1 · Storage and carriers | 6 | 21 | 3 | 11 | 4m 06s |
| 1 | P2 · Collections and traversal | 5 | 19 | 4 | 9 | 2m 56s |
| 1 | P3 · Objects and dispatch | 4 | 21 | 4 | 16 | 4m 51s |
| 1 | P4 · References and ownership | 4 | 8 | 3 | 13 | 1m 33s |
| 2 | P5 · Control, failure and suspension | 5 | 9 | 6 | 15 | 4m 06s plus one confirmation |
| 2 | P6 · Author entry, text and diagnostics | 4 | 12 | 7 | 23 | 4m 57s |
| 2 | P7 · Namespaces, providers and selectors | 4 | 13 | 6 | 28 | 3m 15s |
| 2 | P8 · Native layout and module boundaries | 9 | 16 | 2 | 6 | 2m 38s |
| | Total | 41 | 119 | 35 | 121 | |

The four slots included the coordinating session. Independent probe pools used up to two concurrent branch-local compiler processes per batch. Launch counts exclude launcher smoke checks and include eight P7 repeats to recover output. Batch elapsed times overlap and include evidence review and write-up.

## PH01 completion timing and handoff

The follow-up mapped the seven remaining PH01 documents, including the rest of the partially reviewed conditional selection contract. The first scalar-forms document had already closed in calibration. The completion sweep reviewed **31 clause groups**: **25 reused evidence or reference dispositions**, and **six needed new probes**. There were 24 exploratory stdin invocations and six final file/stdin confirmation invocations. The remaining sweep took approximately **4 minutes 25 seconds** from launcher verification through the integrity check, or **6 minutes 50 seconds** including the earlier calibration. The two principal discrepancies are nullable-to-required local writes and the incompatible documented policies for absent string concatenation. The claimed successes are scoped to the original audit compiler. PH01 is closed as a reference mapping, with those discrepancies recorded. [Completion ledger](phs-reference-index.md#ph01-completion-sweep).

This measurement replaces the PH01 forecast. Only PH01 has a measured package duration. The remaining estimates discount the earlier sizing based on evidence reuse, with more time allowed for broad packages, less-mapped clauses, and separate project evidence.

| Remaining PHS work | Focused minutes |
|---|---:|
| PH02 · Storage, carriers and iterable collections | 20–40 |
| PH03 · Records, dispatch and ownership | 30–55 |
| PH04 · Control, failure and suspension | 15–25 |
| PH05 · Author entry, text, diagnostics and generated source | 20–40 |
| PH06 · Native layout and module language boundaries | 15–25 |
| PHS integration and verification | 15–25 |
| **Total** | **115–210** |

For execution, split PH02 across storage/carriers and collections, PH03 across records/dispatch and references/ownership, and PH05 across entry/text/diagnostics and namespaces/providers/selectors. PH04 and PH06 each retain one batch. That gives eight independently owned batches, keeping the five backlog packages and a single integration pass. With four concurrent slots, plan **55–100 elapsed minutes** across two waves and integration. With eight actual workers, plan **40–65 elapsed minutes**. These ranges assume consistent launcher access, no shared build-output mutations, and useful evidence reuse. External waits and implementation fixes are excluded. They are planning ranges, with parallel throughput still unmeasured.

## Comparator wave one results

| Batch | Existing evidence or disposition | New reference checks | New probe-assisted groups | Probe launches | Batch elapsed |
| --- | ---: | ---: | ---: | ---: | ---: |
| JS01 · Values, syntax and evaluation | 23 | 0 | 4 | 6 | 2m 32s |
| PY04 · Python typing specification | 19 | 0 | 7 | 6 | 4m 03s |
| HP01 · PHP syntax, names, expressions and control | 15 | 0 | 6 | 6 | 1m 24s |
| SW03 · Swift errors, concurrency and isolation | 10 | 7 | 2 | 4 | 2m 22s |
| Total | 67 | 7 | 19 | 22 | |

The wave took approximately 4m 45s end to end, including integration and validation. The evidence columns classify groups by their primary disposition. The Python sweep also checked all 26 chapters against an immutable upstream revision, and the other batches checked their assigned references. Probe pools used up to two concurrent processes per batch. JavaScript includes a confirmation of an existing finding. The Python pool ran CPython 3.12.3 runtime contrasts and reused existing checker evidence. Swift's new probes ran on the PHS side and its Swift-side dispositions use primary references and prior Swift 6.2.3 evidence.

Four of the twenty comparator batches are mapped. Allow **25–40 elapsed minutes** for the sixteen remaining batches across four slots, including integration and extra time for the larger or more version-sensitive packages. The first wave's package times and the PHS run support the reduction from the prior 45–75 minutes for all five comparator waves. Allow **15–30 minutes** for workflow closure and **15–25 minutes** for publication. The remaining audit estimate is **55–95 minutes**, assuming any required dev002 reruns are available. Compiler fixes are separate.

## Comparator wave two results

| Batch | Existing evidence or disposition | New reference checks | New probe-assisted groups | Probe launches | Batch elapsed |
| --- | ---: | ---: | ---: | ---: | ---: |
| JS02 · Functions, classes, modules and fundamental objects | 12 | 4 | 9 | 8 | 2m 32s |
| PY02 · Python data model | 14 | 1 | 6 | 6 | 1m 35s |
| HP02 · PHP types, callable boundaries and references | 16 | 0 | 6 | 8 | 1m 56s |
| RS01 · Rust lexical, module and declaration rules | 17 | 4 | 2 | 4 | 2m 39s |
| Total | 59 | 9 | 23 | 26 | |

The wave took approximately 4m 0s end to end, including integration and validation. Each probe pool ran up to two concurrent processes. Python probes used CPython 3.12.3 against the Python 3.14 chapter map. Rust dispositions retain existing Rust release and edition attribution. The fresh comparisons ran on the branch-local PHS compiler because rustc was unavailable.

Eight of twenty comparator batches are mapped. Allow **15–30 elapsed minutes** for the twelve remaining batches across four slots, including integration and extra time for the larger or more version-sensitive packages. Allow **15–30 minutes** for workflow closure and **15–25 minutes** for publication. The remaining estimate is **45–85 elapsed minutes** assuming any required dev002 reruns are available. Compiler fixes are separate.

## Comparator wave three results

| Batch | Existing evidence or disposition | New reference checks | New probe-assisted groups | Probe launches | Batch elapsed |
| --- | ---: | ---: | ---: | ---: | ---: |
| JS04 · Collections, memory, control protocols and annexes | 16 | 4 | 6 | 6 | 2m 10s |
| PY01 · Python lexical rules, scope and imports | 13 | 1 | 6 | 6 | 1m 51s |
| RS02 · Rust types, traits and patterns | 18 | 3 | 2 | 6 | 1m 46s |
| SW01 · Swift lexical forms, expressions, statements and patterns | 15 | 4 | 3 | 12 | 2m 20s |
| Total | 62 | 12 | 17 | 30 | |

The wave took approximately 3m 24s end to end, including integration and validation. Each probe pool ran up to two concurrent processes. SW01 launch counts include five repeats after correcting a probe control. PY01 ran CPython 3.12.3 against the Python 3.14 chapter map. The fresh RS02 and SW01 probes ran on the branch-local PHS compiler. Rust and Swift rules use primary references and prior executable evidence because rustc and swiftc were unavailable locally.

Twelve of twenty comparator batches are mapped. Allow **10–20 elapsed minutes** for the eight remaining batches across four slots, including integration and extra time for the larger or more version-sensitive packages. Allow **15–30 minutes** for workflow closure and **15–25 minutes** for publication. The remaining estimate is **40–75 elapsed minutes** assuming any required dev002 reruns are available. Compiler fixes are separate.

## Comparator wave four results

| Batch | Existing evidence or disposition | New reference checks | New probe-assisted groups | Probe launches | Batch elapsed |
| --- | ---: | ---: | ---: | ---: | ---: |
| JS03 · ECMAScript numbers, text and regular expressions | 4 | 2 | 7 | 11 | 2m 32s |
| HP03 · PHP objects, enums and lifecycle | 18 | 2 | 5 | 7 | 1m 16s |
| RS04 · Rust macros, attributes, configuration and editions | 11 | 6 | 2 | 4 | 1m 35s |
| SW02 · Swift types, declarations and ownership | 15 | 4 | 3 | 12 | 2m 44s |
| Total | 48 | 14 | 17 | 34 | |

The wave took approximately 4m 15s end to end, including integration and validation. Probe pools each used up to two concurrent processes. Launch counts include five exploratory Node runs that preceded the six final controls and six Swift-batch PHS repeats after control corrections. JS03 used Node 22.23.1 and HP03 used PHP 8.5.7. RS04 and SW02 used branch-local PHS for their fresh comparison probes. Rust and Swift rules retain their primary-reference and prior-toolchain attribution because rustc and swiftc were unavailable locally.

Sixteen of twenty comparator batches are mapped. Allow **5–10 elapsed minutes** for the last four batches across four slots, including integration and room for version-sensitive checks. Allow **15–30 minutes** for workflow closure and **15–25 minutes** for publication. The remaining estimate is **35–65 elapsed minutes** assuming any required dev002 reruns are available. Compiler fixes are separate.

## Comparator wave five results

| Batch | Existing evidence or disposition | New reference checks | New probe-assisted groups | Probe launches | Batch elapsed |
| --- | ---: | ---: | ---: | ---: | ---: |
| PY03 · Python expressions, statements and input grammar | 20 | 0 | 1 | 6 | 1m 55s |
| HP04 · PHP namespaces, Fibers, attributes, diagnostics and compatibility | 14 | 2 | 6 | 6 | 2m 23s |
| RS03 · Rust expressions, ownership and representation | 17 | 5 | 2 | 4 | 2m 03s |
| SW04 · Swift attributes, generation and grammar | 10 | 4 | 3 | 18 | 2m 55s |
| Total | 61 | 11 | 12 | 34 | |

The wave took approximately 5m 47s end to end, including integration and validation. Probe pools each used up to two concurrent processes. Python launch counts include five confirmations of existing findings. Swift-batch launches include twelve exploratory runs while refining the PHS control. PY03 used CPython 3.12.3 and HP04 used PHP 8.5.7. Fresh RS03 and SW04 runs used branch-local PHS. Rust and Swift rules retain their primary-reference and prior-toolchain attribution because rustc and swiftc were unavailable locally.

All twenty comparator batches are mapped. The remaining estimate is **30–55 elapsed minutes**. Allow **15–30 minutes** for the four workflow packages and **15–25 minutes** for provenance and coverage reconciliation, final tables and project verdicts. The estimate assumes any required dev002 reruns are available. Compiler fixes are separate.

## Task list

### Setup

| ID | Rank | Size | Scope | Close with |
|---|---|---|---|---|
| B01 | P0 | S | Baseline and evidence cleanup · closed | [Reference and revision provenance](inventory.md#publication-baselines). |

### PHS

| ID | Rank | Size | Scope | Close with |
|---|---|---|---|---|
| PH01 | P1 | L | Values, scalars and evaluation · mapped | [Completion ledger](phs-reference-index.md#ph01-completion-sweep) covers all eight assigned documents and records discrepancies at their source boundaries. |
| PH02 | P1 | L | Storage, carriers and iterable collections · mapped | P1 and P2 cover storage, carriers, collections and traversal. |
| PH03 | P1 | XL | Records, dispatch and ownership · mapped | P3 and P4 cover records, dispatch, references and ownership. |
| PH04 | P1 | M | Control, failure and suspension · mapped | P5 covers branches, loops, exceptions, generators and async. |
| PH05 | P1 | L | Author entry, text, diagnostics and generated source · mapped | P6 and P7 cover authoring, diagnostics, namespaces, providers and selectors. |
| PH06 | P2 | M | Native layout and module language boundaries · mapped | P8 covers native layout and module language boundaries. |

### JavaScript

| ID | Rank | Size | Scope | Close with |
|---|---|---|---|---|
| JS01 | P1 | M | ECMA-262 §§1–14 · mapped | [JS01 wave-one ledger](script-reference-index.md#js01--values-syntax-and-evaluation). |
| JS02 | P1 | M | ECMA-262 §§15–20 · mapped | [JS02 wave-two ledger](script-reference-index.md#js02--functions-classes-modules-and-fundamental-objects). |
| JS03 | P1 | M | ECMA-262 §§21–22 · mapped | [JS03 wave-four ledger](script-reference-index.md#js03--ecmascript-numbers-text-and-regular-expressions). |
| JS04 | P2 | L | ECMA-262 §§23 onward and annexes · mapped | [JS04 wave-three ledger](script-reference-index.md#js04--collections-memory-control-protocols-and-annexes). |

### Python

| ID | Rank | Size | Scope | Close with |
|---|---|---|---|---|
| PY01 | P1 | M | Language Reference chapters 1–2 and 4–5 · mapped | [PY01 wave-three ledger](python-reference-index.md#py01--python-lexical-rules-scope-and-imports). |
| PY02 | P1 | L | Language Reference chapter 3 · mapped | [PY02 wave-two ledger](python-reference-index.md#py02--python-data-model-chapter-reconciliation). |
| PY03 | P1 | M | Language Reference chapters 6–end · mapped | [PY03 wave-five ledger](python-reference-index.md#py03--python-expressions-statements-and-input-grammar). |
| PY04 | P1 | L | Typing specification · mapped | [PY04 wave-one ledger](python-reference-index.md#py04--python-typing-specification). |

### PHP

| ID | Rank | Size | Scope | Close with |
|---|---|---|---|---|
| HP01 | P1 | M | Syntax, names, expressions and control · mapped | [HP01 wave-one ledger](script-reference-index.md#hp01--php-syntax-names-expressions-and-control-reconciliation). |
| HP02 | P1 | L | Types, callable boundaries and references · mapped | [HP02 wave-two ledger](script-reference-index.md#hp02--php-types-callable-boundaries-and-references). |
| HP03 | P1 | L | Object, enum and lifecycle rules · mapped | [HP03 wave-four ledger](script-reference-index.md#hp03--php-objects-enums-and-lifecycle). |
| HP04 | P2 | M | Modules, attributes, errors and remaining chapters · mapped | [HP04 wave-five ledger](script-reference-index.md#hp04--php-namespaces-fibers-attributes-diagnostics-and-compatibility). |

### Rust

| ID | Rank | Size | Scope | Close with |
|---|---|---|---|---|
| RS01 | P1 | M | Lexical, module and declaration rules · mapped | [RS01 wave-two ledger](systems-reference-index.md#rs01--rust-lexical-module-and-declaration-rules). |
| RS02 | P1 | L | Types, traits and patterns · mapped | [RS02 wave-three ledger](systems-reference-index.md#rs02--rust-types-traits-and-patterns). |
| RS03 | P1 | L | Expressions, ownership and representation · mapped | [RS03 wave-five ledger](systems-reference-index.md#rs03--rust-expressions-ownership-and-representation). |
| RS04 | P2 | M | Macro, attributes and edition closure · mapped | [RS04 wave-four ledger](systems-reference-index.md#rs04--rust-macros-attributes-configuration-and-editions). |

### Swift

| ID | Rank | Size | Scope | Close with |
|---|---|---|---|---|
| SW01 | P1 | M | Lexical rules, expressions, statements and patterns · mapped | [SW01 wave-three ledger](systems-reference-index.md#sw01--swift-lexical-forms-expressions-statements-and-patterns). |
| SW02 | P1 | L | Types, declarations and ownership · mapped | [SW02 wave-four ledger](systems-reference-index.md#sw02--swift-types-declarations-and-ownership). |
| SW03 | P1 | L | Error, concurrency and isolation · mapped | [SW03 wave-one ledger](systems-reference-index.md#sw03--error-concurrency-and-isolation). |
| SW04 | P2 | M | Attributes, generation and remaining grammar · mapped | [SW04 wave-five ledger](systems-reference-index.md#sw04--swift-attributes-generation-and-grammar-closure). |

### Compiler workflow

| ID | Rank | Size | Scope | Close with |
|---|---|---|---|---|
| CW01 | P1 | M | Close the cross-file edit trace · closed | [Retained edit verification](workflows.md#workflow-evidence-closure). |
| CW02 | P1 | M | Separate active compiler and mirror claims · closed | [Mirror evidence boundary](workflows.md#workflow-evidence-closure). |

### OpenM3 workflow

| ID | Rank | Size | Scope | Close with |
|---|---|---|---|---|
| OW01 | P1 | M | Reconcile baseline backend and native-handle claims · closed | [Repaired baseline and native handle scope](workflows.md#workflow-evidence-closure). |
| OW02 | P1 | L | Close production edit evidence · closed with scope limits | [Model edits and execution limits](workflows.md#workflow-evidence-closure). |

### Publication

| ID | Rank | Size | Scope | Close with |
|---|---|---|---|---|
| F01 | P2 | L | Bidirectional coverage and exception ledger · closed | [Source assignments and unresolved evidence](coverage.md#publication-reconciliation). |
| F02 | P2 | L | Finalize tables and project verdicts · closed | [Published scores](coverage.md#published-score-bands) and [project verdicts](findings.md). |

## PHS document assignments

Each of the 56 normative documents belongs to exactly one package or to the already-mapped baseline. These assignments were checked against the current set of documents marked normative. The per-document ledger in [the inventory](inventory.md#phs-normative-document-sweep) remains the place to record clause review.

- **PH01** · [values_slice](../../values_slice.md), [compiler_scalars_v0_2](../../compiler_scalars_v0_2.md), [integer_slice](../../integer_slice.md), [floating_slice](../../floating_slice.md), [numeric_module](../../numeric_module.md), [expression_evaluation](../../expression_evaluation.md), [conditional_expression_matrix](../../conditional_expression_matrix.md), [type_use_modifiers](../../type_use_modifiers.md).
- **PH02** · [array_semantics](../../array_semantics.md), [boxed_results](../../boxed_results.md), [boxed_slice](../../boxed_slice.md), [carrier_slice](../../carrier_slice.md), [collection_traversal](../../collection_traversal.md), [count_empty_isset_contract](../../count_empty_isset_contract.md), [dynamic_storage](../../dynamic_storage.md), [dynamic_types](../../dynamic_types.md), [hash_slice](../../hash_slice.md), [mixed_storage](../../mixed_storage.md), [vector_slice](../../vector_slice.md).
- **PH03** · [data_initialization](../../data_initialization.md), [destructors_v0_2](../../destructors_v0_2.md), [inheritance_v0_2](../../inheritance_v0_2.md), [instance_methods_v0_2](../../instance_methods_v0_2.md), [language/closures](../../language/closures.md), [native_reference_safety](../../native_reference_safety.md), [ownership_slice](../../ownership_slice.md), [static_members_v0_2](../../static_members_v0_2.md).
- **PH04** · [async_await](../../async_await.md), [conditional_statements_v0_2](../../conditional_statements_v0_2.md), [exceptions_v0_2](../../exceptions_v0_2.md), [generators_v0_2](../../generators_v0_2.md), [loop_statements_v0_2](../../loop_statements_v0_2.md).
- **PH05** · [compiler_entry_v0_2](../../compiler_entry_v0_2.md), [expression_provider_protocol](../../expression_provider_protocol.md), [expression_providers](../../expression_providers.md), [namespaces_v0_2](../../namespaces_v0_2.md), [output_v0_2](../../output_v0_2.md), [selector_writers](../../selector_writers.md), [string_interpolation](../../string_interpolation.md), [v0_2_preparation_diagnostics](../../v0_2_preparation_diagnostics.md).
- **PH06** · [compact_layout_types](../../compact_layout_types.md), [database_desktop_modules](../../database_desktop_modules.md), [datetime_module](../../datetime_module.md), [fastcgi_module](../../fastcgi_module.md), [filesystem_module](../../filesystem_module.md), [json_module](../../json_module.md), [packed_storage](../../packed_storage.md), [regex_module](../../regex_module.md), [stream_process_curl_modules](../../stream_process_curl_modules.md).
- **B01** · [git_workflow_release_procedure](../../git_workflow_release_procedure.md), [spec_map](../../spec_map.md).
- **Mapped** · [error_values_and_take](../../error_values_and_take.md), [index_operator](../../index_operator.md), [integer_power](../../integer_power.md), [match_v0_2](../../match_v0_2.md), [metaprogramming_contract](../../metaprogramming_contract.md).
