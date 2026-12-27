# Runtime 2 promotion checks

Doc Status: supporting

Freeze independent expectations in a full checkout before changing candidate code.
Keep the generated file outside both installations. The replay needs only Python,
the frozen file and a staged compiler. Use [the installation instructions](../README.md)
for each compiler. The baseline uses the R2-15 tree. Use dev002 for complete runs.

```bash
q=runtime_2/qualification
python3 -B "$q/inventory.py" "$work/static"
python3 -B "$q/replay.py" freeze "$work/cases.jsonl"
python3 -B "$q/replay.py" run "$work/cases.jsonl" "$baseline" "$work/before"
python3 -B "$q/replay.py" run "$work/cases.jsonl" "$candidate" "$work/after"
python3 -B "$q/replay.py" compare "$work/before/report.jsonl" "$work/after/report.jsonl"
```

For focused local checks use a fresh destination and pass a regular expression,
e.g. `--select '^module\.'`. A run collects all observations, including failures.
Comparison reports transitions and fails on lost successes, incorrect admissions,
crashes, timeouts, invalid native output or semantic mismatches. Remaining
diagnostics still require review. The harness distinguishes the native build
from execution and uses observed diagnostic classes to triage earlier failures.
It cannot determine parser versus preparation ownership from every message.

The release group stages the existing capability fixtures with their original
module requests, plus the arity client. A rejection of a module leaves its entire
body untested. Focused witnesses exercise smaller independent contracts. Expected
rejections never count as successful executions. Inventory references include
guards and annotations. Missing explicit mentions can still use a shared path.
Use the separate integrated runner for sanitizers, libraries and incremental tests.

Run `replay.py run MATRIX SITE DEST --select '^text\.(split|join)$' --fields`
in a separate output directory to exercise the optional installed source package.
This uses the frozen sources and expected output. Keep this supplemental result
separate from ordinary collection-only coverage.
