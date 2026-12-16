# Goal 1 — Semantic coverage architecture

Doc Status: planning

Reviewed 2026-12-16 at `6e9a1eab7`. This is a proposal for review before the pilot.
The [family matrices](matrices/README.md) describe scope. The [stage checklist](audit_checklist.md)
describes the decisions we need to see. Source contracts own the answers.

**Exhaustive within a declared scope** means every reachable decision in a finite,
reviewed table has an independent expectation and fresh evidence for every required
stage and outcome. Publish the exact table, assumptions and exclusions with the
claim. Programs, input values, alias graphs and execution histories remain
unbounded. Report sampled interactions separately.

## What we have

| Asset | What can be reused | What it cannot currently establish |
|---|---|---|
| [PHS conformance package](phs-conformance-matrix/README.md) | 87 capabilities, profiles, six stage tables, stable case IDs, explicit witnesses and expected-file checksums | Stage prose and implementation links alone do not prove a specific decision ran. The [crosswalk](phs-conformance-matrix/build_crosswalk.py) uses name patterns. |
| [Expected cases](phs-conformance-matrix/cases-expected.tsv) | Independent scalar expectations, including directional promotion and write-back | [Python](phs-conformance-matrix/build_expected.py) mixes policy functions with expansion and rendering. Extract reviewed decision rows incrementally. Retain the old cases as comparison data. |
| [Observer](phs-conformance-matrix/observe.php) and [comparison](phs-conformance-matrix/build_comparison.py) | Stage boundaries, parsed operators, selected prepared facts and two emitters | Only the last main statement's compound or first echo operand is inspected. A rejection at the right stage can have the wrong cause. Lowering success and nonempty output do not establish strategy, ordering or native behavior. |
| [Horizontal sweep](horizontal/README.md) and [native runner](horizontal/native.py) | Move one operation across destinations, group programs for compilation, isolate execution and compare process outcomes | [Writes](horizontal/writes.py) select native cases after emission. A regression can remove a required runtime case. Keep failed prerequisites visible. |
| [Permanent fixtures](../../../compiler/tests/compiler_capabilities/README.md) | Adversarial behavior, diagnostics, multiple flavors, incremental edits and recovery | A passing fixture needs links to the assertions that establish individual obligations. One fixture can cover many decisions. |

### Inventory measurements

All nine entries in [expected.sha256](phs-conformance-matrix/expected.sha256)
verified locally. Of 1,733 rows, 1,694 contain source, spanning 57 of the 87 IDs.
The remaining 30 IDs need a link to other evidence or an explicit disposition.
The 39 rows without source include contract-level work. These are counts of the
base file only. Supplementary probes and fixtures can cover the same rules.

- The source rows specify 1,144 rejections, 506 admissions, 42 runtime cases
  and two open questions. These are expectations. The [Goal E replay](horizontal/goal_e.md)
  used a narrower selection. Historical reports and current inputs have different revisions.
- Of 548 admission/runtime rows, 148 have no AST selector, including all 16
  admitted update rows. The 432 compound rows include 63 admissions with
  execution, both conversions and write-back, plus 369 preparation rejections.
  The comparator checks populated columns. It does not enforce the free-text
  obligations or compare the cast observer's standalone conversion field.
- [Qualified globals](horizontal/qualified_globals.md) records 702 native passes
  per backend. [Protected suspension](horizontal/generator_finally.md) records
  113 native and 34 negative cross-family cases. The older checked-in
  [writes.tsv](horizontal/writes.tsv), [writes-native.tsv](horizontal/writes-native.tsv)
  and [cross.tsv](horizontal/cross.tsv) have 624, 311 and 146 rows respectively.
  Preserve these snapshots. Bind future runs to exact inventories.
- The 702 writes cover nine places with 78 cases each. In 63 plain assignments
  the new value equals the initial value. All 36 coalescing assignments start
  present with an equal, pure fallback. Those final values cannot distinguish
  an omitted assignment or eager fallback. Discarded steps observe the final
  store only. Value-producing forms require their own assertions where admitted.

### Existing combination generator

The local experiment at `experiments/phs-combination-generator/generate.py`
is untracked. Reviewed SHA-256 `b6f44dea041f5bc85f4e2399148c67a3a1e79aee620231698a4850c7a7772f96`.
A clean checkout cannot rely on its presence.

- Enumerated 68 unique IDs and 68 distinct sources. Two operators times four
  ordered int/float pairs give eight numeric decisions. Native result and
  explicit int cast across initializer, return, argument and indexed write
  yield 64 positives. Four more place the same string addition rejection in
  each context. These contexts can expose binding or conversion bugs.
- The five documented smoke cases passed locally through the C++ launcher
  from `0bf380838` using this checkout's compiler and build. No full replay.
  The runner compares exit and streams, with a diagnostic substring on failure.
  It cannot locate a rejection stage or compare LLVM. Exact fractions work
  for these inputs. Python integer truncation and 15-digit printing need
  independent boundary expectations before extending the domain.
- Keep the deterministic operand and context templates, readable IDs and
  single-case replay. Validate uniqueness before dictionary insertion.
  Move expected type, cast permission and outcome into independent data.
  Use the shared observer and grouped native runner without a Git-history dependency.
  Preserve provenance if the experiment is promoted into tracked tests.
- Map 48 positives and three negatives to future expression/context coverage.
  Keep all 17 vector-index cases visible as deferred. None exercises a compound
  or step. A typed initializer is distinct from replacement of a live local.

## Proposed separation of responsibilities

1. **Declare scope independently.** Version a small catalog of semantic families,
   members, spellings, profiles, legal syntactic forms, places and state partitions.
   Map the seven audit areas to existing capability IDs, allowing many-to-many links.
   Keep the compiler's type names and generated handler names out of rule identities.
2. **Declare decisions from contracts.** Each rule cites a section and records
   applicability, admission or rejection, prepared facts, effects and required
   evidence. Each concrete outcome has its own expected values or diagnostic.
   Review the decisions before looking at observations. Resolve conflicting
   amendments explicitly. Record unresolved policy as open.
3. **Expand the independent domain first.** Join finite sets by named axes.
   Each in-scope key must match exactly one decision per question. Zero matches
   is a hole. Multiple matches are an ambiguity even when answers agree.
   Use disjoint partitions and explicit exclusions with reasons. No default
   rejection, first-match precedence or compiler queries in the expander.
4. **Render witnesses separately.** Templates receive inputs, context and a
   target locator. Keep stable semantic IDs separate from source variants and
   backend runs. A missing renderer, unavailable provider or unexpressible source
   remains visible. A negative should differ from a valid control in one relevant
   dimension and reach the intended construct.
5. **Observe and compare.** Freeze expected rows before compiling. Join by ID
   and require exact sets, including failed and blocked attempts. Check each
   backend against the independent answer. Agreement between backends is an
   additional observation. A disagreement opens a finding for contract, test,
   observer or compiler review. Never regenerate expected facts from actuals.

Use the existing TSV convention. A minimal design has four logical tables.

| Table | Required information |
|---|---|
| Domain | Version, family and member ID, flavor/profile, axes, partition membership, constraints, exclusions and clause |
| Decisions | Rule and question ID, axis selectors, disposition, expected stage/reason or semantic facts, required checks and clause |
| Witnesses | Rule links, variant, locator, input and state, expected output or failure, ordered effects, final storage and applicable backends |
| Observations | Run, witness, stage and backend IDs, actual facts, diagnostic location, process outcome, artifact link and verdict |

Distinguish required, inapplicable with reason and unmeasured facts. A blank
required fact fails validation. Keep the table language limited to membership,
equality and references to named partitions. Use explicit boundary examples
when an algorithm would duplicate the compiler.

### Worked decision

[Integer compound write-back](../../compiler_scalars_v0_2.md#integer-compound-write-back--2026-11-06)
and [compound ordering](../../expression_evaluation.md#compound-updates--2026-10-10)
give a useful example. An illustrative PHS row would read as follows.

| Question | Independent expectation |
|---|---|
| Place and operation | Existing writable byte local, eager add assignment, ordinary int RHS |
| Preparation | Admit, widen old byte to int64, keep RHS, execute in int64, checked conversion to byte |
| Normal witness | 254 plus 1 stores 255 once |
| Failure witness | 255 plus a runtime 1 raises `integer_cast_out_of_range`. Observe the RHS effect once and the old 255 in the handler when the RHS leaves the slot alone. |
| Adjacent rules | Byte RHS selects byte arithmetic. A step preserves width. A nullable destination adds a presence check and rewrap. |

A focused local replay of five existing rows confirmed the observer sees the
byte/int checked conversion, int/int identity, float/int promotion for add and
remainder, and preparation rejection for int/float add assignment. This checked
stage visibility only. The new boundary witnesses above remain proposed.

### What each stage must show

| Stage | Evidence |
|---|---|
| Metadata and generation | Compare independent membership with [runtime metadata](../../../runtime/metadata/runtime.json), [family expansion](../../../tools/api_generator/php/compiler_families.php) and published definitions. Flag additions, removals, alias drift, overlapping grants and unavailable profiles in both directions. Include handwritten language rules separately. |
| Parse | Identify the intended occurrence by file, enclosing declaration, span and role. Assert form, operator, fixity and target. Missing or ambiguous matches fail observation. |
| Symbols | Assert destination binding, identity, mutability, visibility and provider where applicable. Compare edited and cold publication for binding changes and recovery. |
| Preparation | Inspect the chosen operation, projected payload, conversions, checked access, transfer and write-back as applicable. [Assignment facts](../../../compiler/03_parse/structures/common.php) guard compound getters. Plain stores, lazy updates and steps need distinct readers. |
| Lowering | Check observable obligations such as retained receiver, old-value snapshot, check before publication and cleanup. Record shared physical routes separately. Where internal facts are unavailable, mark the gap and link behavioral evidence. Avoid matching exact instruction text. |
| Emission and execution | Record emission, verification/build and native execution separately for C++ and LLVM. Compare values, stdout, stderr, exit, failure category, order, counts and surviving state. Include unwinding and abandonment where relevant. |

For rejections require success up to the owning stage, then the intended diagnostic
category and source location. Use a reviewed message fragment where stable codes
are unavailable. An internal exception, timeout or unrelated diagnostic fails.
Later stages are inapplicable for a correctly rejected program. For an unexpected
rejection they remain blocked.

## Reporting and maintenance

- Count unique decisions, concrete witnesses and stage obligations separately.
  Publish total candidate keys, exclusions with reasons, deferred, open,
  admitted and rejected counts. Checked runtime failure is an admitted state.
  Show missing and ambiguous keys even before sources exist.
- For each stage and backend report matched / required alongside mismatched,
  missing, blocked and stale. Each required cell has one status. A decision is
  complete only when all required cells match. Never divide by emitted programs.
- Record contract and catalog digests, expanded IDs, source hashes, compiler
  revision and dirty diff, generated files, runtime, runner, toolchain and flags.
  Reject stale evidence for affected cells. Keep historical runs immutable.
- Enumerate all members for small semantic tables and validate every family
  member's eligibility. Split witnesses where width, signedness, representation,
  ownership, failure or evaluation differs. Use pairwise sampling only for
  incidental dimensions. Require explicit higher-order interactions such as
  receiver replacement during RHS evaluation with checked write-back.
- Test the checker itself by dropping a row, duplicating a selector, swapping
  operand direction, hiding a backend, changing the expected diagnostic and
  suppressing an effect. Each fault must be reported in its own category.

## Pilot for review only

1. Freeze the 702 existing PHS write IDs as a compatibility run. Partition them
   into 243 plain int/float, 414 nullable numeric and 45 string cases across
   nine places. Preserve original sources and add stronger variants separately.
2. Start the independent table with basic scalar replacement, eager compounds
   and prefix/postfix steps. Include bool, byte, enabled signed/unsigned widths,
   floating values, denied operations and profile gates. Keep uint64 arithmetic
   deferred. Distinguish statement and value contexts. Track nullable writes,
   lazy fallback, result RHS and strings as explicit adjacent partitions.
3. Reconcile existing compound and update rows, generator templates and grouped
   fixtures by semantic ID. Require observable replacement, boundary failures,
   RHS order, alias effects and old/new results. For lazy writes exercise both
   presence states with a counted fallback. Record missing coverage before fixes.
4. Keep permanent tests in [compiler_capabilities](../../../compiler/tests/compiler_capabilities/README.md).
   Group compatible cases and isolate process failures. Run focused checks locally
   and full sweeps on dev002. Review gaps before changing compiler behavior.

PHS is the initial source flavor. Other flavors require their own availability
and syntax rows. Generics, vectors, hashes, mixed and dynamic remain deferred.
Review the pilot boundary, rule partitions and required observation depth before
implementation. No source contract or compiler change is part of Goal 1.
