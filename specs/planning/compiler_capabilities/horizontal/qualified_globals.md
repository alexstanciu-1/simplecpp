# Qualified namespace-global mutation

Doc Status: planning

Baseline `7a6a76164` on dev002. [Contract](../../../namespaces_v0_2.md#qualified-namespace-global-mutation) · [Global outcomes](global_writes.tsv) · [Permanent tests](../../../../compiler/tests/compiler_capabilities/global_writes.phs)

## Findings

The [worker validator](../../../../compiler/04_analyze/prepare/mt_safety.php) visits named and inline jobs and follows direct helpers once per body. The traversal visits assignment and compound targets and rejects unaudited property updates. Global reads and writes therefore remain unavailable in workers. [Incremental tests](../../../../compiler/tests/incremental_mt_workers.py) compare direct writes and edits two calls below each launch with fresh preparation, including recovery.

The parser recognizes rooted single names and PHP paths ending in a variable. Preparation resolves qualified writes through the existing watched static destination. The storage declaration supplies the type. Static property conversion, update, snapshot and cleanup paths already handle these slots. No generated dispatch, per-type branches, lowering or ABI changes were needed.

The grouped PHP, C++ and JS sources check cross-file mutation, local shadowing, nominal enum replacement, embedded NUL, self-append, reentrant RHS, checked write-back, failure effects and lazy fallback. Writable global references and general expression initializers remain excluded.

## Measurements

- [Write sweep](writes.py) passed 702/702 on each backend. All 78 global cases matched the corresponding static property exit status, stdout and stderr. This covers int, nullable int and byte, float and nullable float, string and nullable string with their respective operator sets.
- [Cross-family sweep](cross.py) passed 112 native witnesses per backend, including all 111 previous outcomes. Preparation rejected 34 intended negatives including the original bare append. The qualified append printed `ab`. The remaining exploratory stop is generator cleanup across yield. The grouped harness preserves explicitly declared witness namespaces so rooted targets keep their meaning.
- All six focused tests passed. The grouped fixture took 1.52 s in the focused run. All 25 capability fixtures passed in the full run. Default CTest with 24 jobs passed 950/975 before and 951/976 after, with the same 25 failing test names. The PHP style check retained 303 findings after normalizing line numbers.
- Handwritten compiler changes added two lines net across the parser and preparation. No additional compiler stage, generated case or runtime helper was introduced.

Reproduce with the [horizontal commands](README.md#reproduction) and the default CMake preset. The original TSV files remain historical evidence. The new table records the global subset from this run.
