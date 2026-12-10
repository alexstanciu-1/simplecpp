# Project verdicts

Doc Status: planning

These verdicts apply to the audited revisions and workflows. The six-language inventory tracks the remaining feature-level reconciliation separately. [Coverage ledger](coverage.md), [Comparison tables](report.md).

## Compiler

**PHS can express the tested compiler state and API contracts fluently. Self-hosting remains unverified.** Nominal interfaces, stable weak handles, private setters, and typed nullable tables express symbol identity, visibility, and the difference between a missing symbol and an ambiguous one. The active PHP-authored compiler demonstrated source-located diagnostics, preserved artifacts after a failed edit, and produced fresh-equivalent output after recovery. PHS reductions exercised the corresponding local representations. The PHS mirror’s publication and preparation coordinators still contain migration stubs. [Compiler verification by stage](workflows.md#compiler-verification-by-workflow-stage).

The most consequential language gap in the compiler workflow is extension safety. Adding a source flavor silently selected the existing default in the namespace policy. Rust and Swift diagnosed the unchanged exhaustive consumer for the same edit. PHS two-arm class unions work for a fixed pair of node types. Broader alternatives and reusable typed algorithms still incur extra modeling work where the tested authored generics are unavailable. [Enum extension edit](workflows.md#edit-to-add-a-flavor-with-a-dot-separator), [Typed alternatives](report.md#joining-object-contracts), [Generic admission cases](report.md#reusing-type-information).

## OpenM3

**PHS expresses the tested projection and edit models. The audit branch cannot deliver the full invoice application.** Explicit nullable fields, exact keys, and typed factories preserved omitted aliases, SQL NULL, slot zero, and empty text in the tested projections. Private setters enforced the producer’s obligation to update the address value and supplied bit together. Named action factories preserved intent at construction. Interface dispatch gave the replacement writer a required address. [Projection control](workflows.md#native-check-of-the-projection-class), [Owned-address models](workflows.md#carrying-the-requested-address-action).

The full invoice application stops in shared scalar lowering at `batch_sql.phs:36:30`, on the `mysqli_stmt` constructor parameter. The staged provider ran through its native protocol after typed-local edits and an archive-order adjustment. Its storage rename changed generated SQL without changing hydration metadata. The separate private MariaDB control verified failed prepare and reuse of one successful local statement. Full invoice companion publication, live graph hydration, rollback and retry remain unverified. [OpenM3 verification by stage](workflows.md#openm3-verification-by-workflow-stage).

The recurring authoring cost is the need to stage values through typed locals at certain lowering boundaries, including model-reader guards and writes. Other reproducers isolate boxed decimal extraction and a stored callable returning a shared record. The latter worked in the extracted text and integer projection once the callable field was invoked directly with parentheses. A direct typed hash of native statement handles still failed specialization. [Provider staging](workflows.md#full-query-provider-build-on-the-audit-compiler), [Projection lowering](workflows.md#native-check-of-the-projection-class), [Statement-cache controls](workflows.md#checking-statement-cache-storage-and-the-prepare-guard).

The extracted integer projection also supported an edit from coercive casting to an exact kind guard plus typed extraction. Its unchanged consumer preserved null and zero and recovered from each unexpected fixture value. The separate text edit distinguished empty text, null and text containing digits from nontext values. The live driver's payload policy remains unverified by these edits. [Exact text projection](workflows.md#edit-require-exact-text-payloads-in-the-projection-fixture). [Exact integer projection](workflows.md#edit-require-exact-integer-payloads-in-the-projection-fixture).

## Recurring consequences in the sampled edits

The middle column identifies where each consequence recurred. The workflows were selected for language coverage, so these observations describe the sampled edits.

| Consequence | Where it recurred | Effect on authoring |
|---|---|---|
| A signature catches a stale caller | Compiler argument addition and label changes, plus OpenM3 capture checks. | Explicit types and labels identify the affected site before a new artifact is published. A retained compiler session can keep its last successful output while reporting the failed edit. [Compiler edits](workflows.md#compiler-symbol-publication), [OpenM3 capture diagnostics](workflows.md#compiler-diagnostics-and-a-storage-name-edit). |
| A newly introduced state can slip through an existing branch | The compiler mirror's separator dispatch and OpenM3's public address field. | A default match arm accepted a newly added enum value without a case-specific decision. Direct assignment could bypass OpenM3's supplied bit. The private setter variant moved that second mistake to preparation. [Flavor dispatch](workflows.md#compiler-namespace-separator-dispatch), [Owned-address update](workflows.md#openm3-owned-address-edits). |
| Typed staging is required before execution | Several OpenM3 model-reader conditional calls and scalar field writes, plus a guarded optional projection slot. | An explicit typed local sometimes serves as an emitter workaround even when the needed type is already clear at the destination. The staged provider emitted and ran with those edits. [Model-reader reductions](workflows.md#full-query-provider-build-on-the-audit-compiler), [Projection edit](workflows.md#openm3-computed-projection). |
| Some admitted declarations stop in lowering | OpenM3 native-handle parameters and the separate inherited destructor control. | The failure prevents a native program from being produced. The native-handle case reproduces in shared lowering before C++ or LLVM emission. [Native handle reduction](workflows.md#isolating-the-native-handle-parameter-failure), [Base destructor reduction](cases.md#authored-base-destructor-lowering). |
| Runtime guards and domain errors have different recovery paths | Byte narrowing, integer power, division, and remainder, alongside authored exceptions. | Finally can observe an unchanged destination after a failed operation. A source Exception catch handles the tested authored failures, while the tested runtime guards reach the entry boundary. [Compound arithmetic failures](cases.md#compound-power-failure), [Checked byte writeback](cases.md#runtime-byte-narrowing-and-writeback). |

## Verification status

- The checkout's `./scpp -` prints 42 for the requested stdin source. Malformed input and an authored nonzero exit were also verified.
- An earlier replay passed 24 standalone audit probes. Later probes record their focused verification in the case notes.
- The report currently has 327 scored rows. The report also has 52 unscored design rows. Each score describes a stated operation or guarantee. An average would not describe either project's remaining work.
- Selected comparators ran locally in all five comparison languages. Python checker-specific outcomes remain reference-based.
- The reference maps and action ledger cover all six languages at chapter or action level. A complete feature-by-feature disposition and comparator reconciliation remain open.
