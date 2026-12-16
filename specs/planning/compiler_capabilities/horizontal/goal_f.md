# Goal F — writable inline record references

Doc Status: planning

Baseline `78f078267` on dev002. [Reference contract](../../../native_reference_safety.md#writable-inline-record-parameters) · [Five reference cases](goal_f.tsv) · [Sweep](cross.py)

## Implementation and evidence

1. **Audit.** Both probes parsed and resolved to inline record storage. Declaration preparation stopped both before binding. The ordinary parameter path already selected a writable place, forwarded it and excluded borrowed storage from parameter destruction.
2. **Contract.** Direct synchronous free functions, static methods and nonvirtual instance methods can borrow stable whole storage. Multiple arguments can alias. Whole assignment follows the destination's ordinary rules. A borrow alone requires no copy permission.
3. **Preparation.** The [declaration query](../../../../compiler/03_parse/structures/functions.php) shares the direct-call lifetime restriction with whole-field arguments. [Signature preparation](../../../../compiler/04_analyze/prepare/functions.php) checks inline layout. The [existing binder](../../../../compiler/04_analyze/prepare/prepare.php) checks exact type and writability and invalidates affected storage facts after argument evaluation.
4. **Field operations.** Existing scalar and managed field paths handle updates. [Grouped source](../../../../compiler/tests/compiler_capabilities/record_references_provider.phs) covers arithmetic, remainder, power, bitwise operations, shifts, both increment and decrement forms, string append and direct writes.
5. **Replacement and forwarding.** Struct and value-class parameters use ordinary assignment. Two aliases see replacement immediately. A by-value input retains its snapshot. A shared receiver selected before a later argument replaces its holder remains alive until the call finishes. The test checks the two identical borrowed addresses and the separate snapshot in both outputs.
6. **Lifetime.** [Record lowering](../../../../compiler/05_backend/lowering/records.php) skips parameter copy and destruction restrictions for borrows. [LLVM emission](../../../../compiler/05_backend/emit_llvm/function.php) now requests owner helpers for cleanup alone. An [isolated source unit](../../../../compiler/tests/compiler_capabilities/record_references_cleanup.phs) catches a missing declaration for an empty shared field. Tests exercise failed RHS evaluation, self-assignment, release of a replaced owner, string independence and caller destruction on return and after an exception.
7. **Permanent tests.** The [driver](../../../../compiler/tests/compiler_capabilities/run.py) runs the [fixture](../../../../compiler/tests/compiler_capabilities/record_references.phs) with PHP, C++ and JS sources on both backends. [Incremental checks](../../../../compiler/tests/compiler_capabilities/record_references_incremental.php) change passing mode, remove the function, verify failed publication and restore it in each of the three flavors with mutable-reference syntax. Recovered C++ units match fresh compilation. Nine negative programs cover temporary, handle, nullable and readonly arguments, ordinary versus inline class storage, async, generator, reference return and readonly field restrictions.
8. **Replay.** Both newly admitted cases print 8 and exit successfully on both backends. Shared, unique and ordinary class controls remain identical. All five are now expected admissions. Cross-family native checks increased from 108 to 110 out of 146. The other 36 comprise 33 intended rejections and three exploratory preparation stops for enum ordering, namespace-global text writes and generator cleanup across yield.

## Measurements

Compared with [Goal E](goal_e.md), all 108 previous cross-family native outcomes, 624 writes, 1,679 matrix decisions, 35 matrix native witnesses, 12 owner probes, 46 standalone observations and four I/O observations matched. The sweeps overlap. The original matrix still contains 504 emission-only checks.

Two isolated default builds on dev002 ran `ctest --preset default -j24`. The baseline passed 949/974 and Goal F passed 950/975 with identical failing test names. A first run on a reused checkout with inconsistent sources was discarded. After extending the replacement test, all 24 capability fixtures passed again. The new fixture ran in 1.67 seconds in isolation. A separate optimized build of the original fixture also agreed across backends. The PHP style check has the same 303 diagnostics by file and message.

| Area | Added | Changed | Removed |
| --- | ---: | ---: | ---: |
| Compiler | 10 | 7 | 3 |
| Tests and registration | 243 | 4 | 0 |
| Horizontal test expectations | 0 | 1 | 0 |
| Contracts and progress | 26 | 13 | 2 |

Counts pair replacement lines in zero-context hunks and exclude this report, its ledger and unrelated changes. Compiler growth was seven lines. In changed compiler PHP, `if` increased from 1,435 to 1,437 and `instanceof` from 1,162 to 1,163. The counts for `elseif`, `case` and `match` were unchanged. Generator and generated dispatch changes were zero. There is no separate per-record or per-operator reference implementation.

The shared lifetime query is used when binding a selected field.

```php
if ($argument instanceof ast_field_expression && $target?->supports_scoped_borrow()) {
```

The layout remains necessary when borrowing. Only owned parameters require the subsequent copy and drop checks.

```php
if ($p->mode !== passing_mode::value || (!$fn->is_async && $this->function->signature->inputs[$index] === 'snapshot')) continue;
```

This work does not introduce move-only aggregate formation. A unique owner field still fails at record formation. Indirect or virtual calls, suspension, escaping references and new indexed borrow forms were outside this extension.
