# PHS language surface audit restart checkpoint

Doc Status: planning

Saved on 2026-12-10 in `/home/alexv/__AI/simple_cpp/simple_cpp_03`. The audit and branch-local launcher are preserved together on `codex/phs-language-surface-audit`, based on `v0.2/develop-php` at `57df4bbd8`. If recovering on another host, check out that backup branch and use its default Clang build for the launcher.

## Goal to restore

> Execute the full PHS language surface audit from specs/planning/phs_language_surface_audit/backlog.md. Reconcile PHS, JavaScript, Python, PHP, Rust and Swift inventories against primary references, verify the one-command authoring entry point, produce scored comparisons and unscored magenta designs, and read complete compiler and OpenM3 workflows with realistic edits.

Resume the paused goal in the existing Codex chat if available. If recovery requires a new chat, open this checkout and give Codex the quoted objective and this checkpoint path. The earlier Compiler - Native chat is available under `codex://threads/01a207a4-5d38-76b2-830b-a8d78de64d80?hostId=remote-wsl%3AUbuntu`.

The Simple C++ comparison uses PHP flavor only. JavaScript comparisons use ES2015 and newer and exclude prototype-oriented designs. This is the language pass. Helpers and application library APIs have their own later pass. Score clarity and correctness rather than brevity. Explicit types earn credit when the type is not locally evident. Use a black dot for zero, colored score bands for 1–100, and separate unscored magenta entries for distinctive comparator designs.

## Last verified state

- The branch-local `./scpp -` printed `42` for `echo 6 * 7;`. Recheck this first after resuming. Pause and work with the user if the branch launcher cannot run the heredoc.
- The [report](report.md) has 327 scored comparisons and 52 unscored designs. The [case index](case-index.md) matches the scores. Local link validation passed 2,458 links before this checkpoint was added.
- [Completion evidence](coverage.md#completion-evidence-by-backlog-gate) and [open checks by language](inventory.md#unresolved-feature-checks-by-language) describe outstanding work. Feature-level reconciliation is the largest remaining task.
- [Workflow evidence](workflows.md) records real compiler and OpenM3 edits, including fresh and resident comparison. The original OpenM3 blocker is documented there alongside the later repaired-branch results. [Project verdicts](findings.md) are interim.
- If still present, `/tmp/phs-audit-counts.py` and `/tmp/phs-audit-links.py` check score parity, table widths and local links. They are temporary utilities. The audit Markdown files are authoritative.

## Latest verified worktree state

The December 10 recovery commit is `0bf380838`. The current worktree is ahead of that backup and includes uncommitted audit documents, probe sources and score-dot assets. Use the current worktree when it is available. The backup restores the older counts above.

- The branch launcher again printed `42`. The inventory recount found 3,370 data rows across the six languages, with 45 PHP historical entries recorded separately.
- The report and index agree on all 361 scored comparisons and their color bands. The report has 63 unscored magenta designs.
- The [focused reconciliation checklist](inventory.md#feature-level-reconciliation-queue) has dispositions for all six checks. It covers PHS local snapshots, ECMAScript rejection tracking, Python patterns, PHP dynamic function calls, Rust reserved tokens, and Swift testing imports.
- Feature-level review of the remaining reference groups is still the largest item. The earlier percentage was withdrawn because the remaining checks do not have a verified total. OpenM3 provider and invoice builds and the full MariaDB suite passed on the repaired branch with the database-suite commands and results checked into OpenM3 at `19364a6`. The local audit checkout still has the earlier compiler. [Repaired-branch follow-up](workflows.md#openm3-verification-on-the-repaired-compiler-branch).

Recheck the branch-local launcher before advancing the [inventory closure checks](inventory.md#inventory-closure-checks). Then apply the remaining comparison, publication and verdict gates in the [completion ledger](coverage.md#completion-evidence-by-backlog-gate). If available, `/tmp/phs-audit-verify.py` checks score parity, color bands, table widths and local links.

PH01 is complete at the document-disposition level. The [measured completion sweep and parallel estimate](remaining-backlog.md#ph01-completion-timing-and-handoff) record what was reused and what disagreed with the branch.

The eight-batch PHS sweep mapped the remaining normative language contracts. [Document assignments and disposition links](inventory.md#phs-normative-document-sweep) account for all 56 documents and 418 indexed headings. The comparator and publication gates remain open.

Comparator wave one mapped JS01, PY04, HP01 and SW03. [Wave results and revised estimate](remaining-backlog.md#comparator-wave-one-results) record the four-slot measurement. Sixteen comparator batches and both workflow closure and publication remain.

Comparator wave two mapped JS02, PY02, HP02 and RS01. [Wave two results](remaining-backlog.md#comparator-wave-two-results) record the new estimate. Twelve comparator batches, workflow closure, and final publication remain.

Comparator wave three mapped JS04, PY01, RS02 and SW01. [Wave three results](remaining-backlog.md#comparator-wave-three-results) record the new estimate. Eight comparator batches, workflow closure, and final publication remain.

Comparator wave four mapped JS03, HP03, RS04 and SW02. [Wave four results](remaining-backlog.md#comparator-wave-four-results) record the new estimate. Four comparator batches, workflow closure, and final publication remain.

Comparator wave five mapped PY03, HP04, RS03 and SW04. All twenty comparator batches are mapped. [Wave five results](remaining-backlog.md#comparator-wave-five-results) record the new estimate for workflow closure and final publication.

## Completed audit

The full language-surface audit has reached its publication gates. The [final tables](report.md), [workflow evidence closure](workflows.md#workflow-evidence-closure), [publication reconciliation](coverage.md#publication-reconciliation), and [project verdicts](findings.md) are the current record. The original and repaired compiler baselines are listed in the [inventory](inventory.md#publication-baselines). Remaining execution limits are documented there and in the workflow closure.
