# PHS language surface audit

Doc Status: planning

## Research sequence

1. **Calibrate on six cases.** Review the [comparison tables](report.md) and [evidence ledger](cases.md) together. The checkpoint ends here.
2. **Prepare the coverage backlog.** Inventory the PHS, JavaScript, Python, PHP, Rust and Swift references and define traceable audit actions. Review the [backlog](backlog.md) before execution.
3. **Assess the full language surface after discussion.** Apply the agreed rubric to everyday operations and production work across both projects. Include one complete compiler workflow and one OpenM3 workflow, each with a realistic requirement change. Conclude separately for the two projects. Select cases by coverage and consequence.

## How to assign a score

Write the operation and its success and failure conditions first. Show enough of the surrounding type or declaration to see what the author promises. Keep domain services and inputs fixed. Score the language constructs used to express the operation. Comparators illustrate possible designs. Library breadth, character count and resemblance to another language carry no points.

Start with meaning. Can the author preserve every required state, evaluation and effect? Then ask what a reader can determine locally, which promises survive an ordinary edit, and what the compiler enforces. Give explicit annotations credit when they communicate a consequential fact. Give inference equal credit when the initializer communicates it. Record the specific reason for any deduction. Prefer five-point increments and revisit the band before debating the number.

| Band | Interpretation |
|---|---|
| Black · 0 | Established inability to express the stated operation with the supported language. |
| Red · 1–24 | Substantial workaround obscures the operation. |
| Orange · 25–49 | Routine use needs substantial ceremony or invites mistakes. |
| Yellow · 50–74 | Usable, with a specific consequential rough edge. |
| Yellow-green · 75–89 | Fluent with identifiable minor friction. |
| Green · 90–100 | Natural idiom we would teach. |
| — | Evidence insufficient to score. |

Use a separate magenta table without scores for language-specific design ideas. A feature can appear in several languages. Score project operations once both producer and consumer are understood. Include the one-command authoring experience in the full audit.

Record project usage, contract evidence, preparation diagnostics and native observations distinctly. A backend failure gets its own entry. If a desired static guarantee is itself the requirement, give it a separate case from the runtime behavior. Scores describe the stated case and do not estimate project-wide coverage.

Baseline on 2026-12-10: Simple C++ at `57df4bbd8`, OpenM3 `open_m3_01` at `5b6e707`. The two cited OpenM3 PHS files matched HEAD. The comparison snippets are illustrative excerpts. The PHS probe ran locally with PHP 8.5.7 and the existing Clang build.
