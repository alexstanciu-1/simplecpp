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
- [Completion evidence](coverage.md#completion-evidence-by-backlog-gate) and [open checks by language](inventory.md#unresolved-feature-checks-by-language) describe outstanding work. The last user-facing estimate was about 80% of effort completed. Feature-level reconciliation is the largest remaining task.
- [Workflow evidence](workflows.md) records real compiler and OpenM3 edits, including fresh and resident comparison. The full OpenM3 MariaDB application path remains unverified beyond the documented native-handle parameter lowering failure. [Project verdicts](findings.md) are interim.
- If still present, `/tmp/phs-audit-counts.py` and `/tmp/phs-audit-links.py` check score parity, table widths and local links. They are temporary utilities. The audit Markdown files are authoritative.

## First check on resume

Reconcile the remaining ECMAScript regex grammar combinations in the [script index](script-reference-index.md#ecmascript-unicode-regex-folding-and-set-operations). A focused Node 22.23.1 probe ran immediately before the pause request, and the results have not been added to the reference ledger. It observed longest-first string-set matching with backtracking to shorter members, empty string membership, string intersection and subtraction, rejection of mixing intersection and subtraction at the same nesting level, rejection of negated multi-character sets, acceptance of a negated single-code-point set, and rejection of `uv`. It also verified that `RGI_Emoji` matched both 😀 and 🇷🇴 under `v`, while `u` and its negative property form were rejected. Recheck the primary grammar and add precise dispositions before counting those rows. The PHS `/[a&&b]/v` literal probe was rejected at the slash.

Leave the goal active after resuming until the backlog's reference reconciliation, comparison, publication and workflow evidence gates are satisfied. Record remaining uncertainty at the owning gate.
