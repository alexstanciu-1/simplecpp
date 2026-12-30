# Simple C++ v0.2 hotfix 9.5 — compiler diagnostics only

Doc Status: planning

## Assignment

Improve the compile-time errors an application developer sees when PHS
code encounters an unsupported operation in the Runtime 2 / LLVM 2 compiler.
Use the v0.2 integration checkout agreed with the release coordinator.
Record the exact commit and SDK profile. The observations below are from
`555d1f4a6c5a`. Reproduce them before deciding which messages still need work.

**Keep the set of accepted programs unchanged.** Change diagnostic reporting,
the source context needed to produce it, and focused regression tests only.
The seven examples below are diagnostic fixtures. Their implementation
belongs to separate hotfixes.

- Preserve parsing, admission rules, evaluation order, ownership, async frame
  layout, generated program behavior and runtime errors.
- Do not add support for new expressions, types or suspension paths. If a
  case now compiles, record it as supported and keep it passing.
- Keep the broader v0.3 diagnostics work separate, including JSON/LSP,
  general recovery, suggestions, runtime stack traces and a new framework.
- Report unrelated defects separately. Leave other agents' changes intact.

## What developers should see

Use the existing `path:line:column` format. Point at the authored expression,
parameter or declaration. Name the operation and relevant source type or
variable when known. State the actual limitation. An example of suitable output
for a confirmed unsupported local across suspension is

```text
report.phs:12:5: Cannot keep $items of type vector<Customer> across await in this compiler version.
```

For an awaited field assignment, a suitable message is

```text
order.phs:18:30: This compiler version cannot assign an awaited string directly to the selected field.
```

Wording is illustrative. Avoid generated type identifiers, private task names
and LLVM storage terminology in ordinary source diagnostics. Offer a workaround
only when verified to preserve the same target, effects and failure behavior.
For example, save the receiver **before** awaiting if the producer can replace it.

## Reproduction matrix

Use independent, minimal programs so one rejection cannot mask another.
Put the async examples in an async function, call it through `async_wait`
from the entry point, and make the producer suspend with `await async_sleep_ms(1);`.
Use an ordinary shared class for Customer with a public string name.

| Case | PHS expression or setup | What the diagnostic should identify |
|---|---|---|
| 8.3 | `$order->customer->name = await get_name();` with a non-nullable string field | The awaited field assignment. Compare an explicit local receiver and result. |
| 8.4.A.D | `add($total, await amount());` where synchronous `add(int &$total, int $amount)` mutates a named local | The awaited argument in this call. The reference belongs to a synchronous function. |
| 8.4.B.2 | `$list->items[$id]->name = await get_name();` | The indexed receiver and field write. Try string and nullable string separately. |
| 8.4.B.3 | `$cart->qty[0] += await adjust($cart);` with a populated `vector<int>` | The indexed compound update. Moving the read after the await can change the result. |
| 8.4.B.5 | After suspension, assign `$list->items = [];` for a vector and a hash field | The empty collection assignment and source collection type. Compare a synchronous helper. |
| 8.4.C.2 | `foreach ($items as $item) { await async_sleep_ms(1); }` over customers | Try a collection field, a named local copied from it and a by-value async parameter separately. Distinguish traversal, local storage and parameter admission. Compare a `vector<int>` parameter. |
| 8.4.D.7 | `$lock = fs_lock_empty(); $ok bool = fs_lock_try($lock, $path);` before an await | The originating lock call or result conversion. A synchronous helper returning a handle worked. Avoid claiming all lock handles are unsupported. |

## Reproduction environment

Follow the repository and [compiler instructions](../../compiler/AGENTS.md).
Use a cooperative SDK. An ordinary SDK can fail earlier with an unpublished
async result, masking the intended case. From the repository root, an isolated
setup for these probes is

```sh
work=$(mktemp -d)
bash runtime_2/stage.sh "$work/sdk" --cooperative-async
mkdir "$work/app"
```

Use this `module.json` in the app directory. Put the entry point in
`main.phs` and the functions under test in `producer.phs`.

```json
{
  "name": "diagnostic_probe",
  "entry": "main.phs",
  "general_api": true,
  "sources": ["main.phs", "producer.phs"],
  "dependencies": {"runtime": {"modules": ["numeric"]}}
}
```

For 8.4.D.7 publish the filesystem module in the isolated SDK with
`php8.5 "$work/sdk/publish_filesystem.php"` and add `"filesystem"` to
the modules list. Compile each probe with `"$work/sdk/scpp" build "$work/app"`.
Repeat with `--release` for affected profile-specific paths. Check the
[cooperative SDK fixture](../../runtime_2/qualification/authored_scheduler/check_sdk.py)
and [filesystem lock fixture](../../runtime_2/qualification/filesystem_lock/check.py)
if staging has changed on the integration branch.

## Where to start

Follow the [preparation diagnostics contract](../v0_2_preparation_diagnostics.md)
and [async contract](../async_await.md). Reuse the existing
[source diagnostic and span support](../../compiler/compiler/diagnostics.php).
Search by wording because integration may have shifted line numbers.

| Observed wording | Starting point |
|---|---|
| `Private direct task await requires a standalone delivery` | [Expression preparation](../../compiler/04_analyze/prepare/prepare.php). Check both rejection sites. |
| `Static traversal requires a synchronous named PHS collection` | [Traversal preparation](../../compiler/04_analyze/prepare/prepare.php). Check the actual receiver and context. |
| `Async parameters require a supported owned by-value type` | [Signature preparation](../../compiler/04_analyze/prepare/functions.php). Use the authored parameter and source type. |
| `Private direct task has no typed frame slot` | [Task frame lowering](../../compiler/05_backend/lowering/task_frame.php). Trace the value back to its source and determine whether an established restriction explains the failure. |

Keep invalid source distinct from an implementation limitation. Use the
existing semantic decision where available. Do not duplicate backend type
lists in preparation, classify failures by matching exception strings, or
convert arbitrary internal exceptions into unsupported-feature messages.
If an admitted operation violates a compiler invariant, preserve the internal
error classification and technical evidence. Add reliable source context
where possible and report the underlying defect separately. Runtime guards
remain runtime guards.

## Acceptance and handoff

1. For each case record the baseline outcome, rejecting stage, revised
   message and source location, or note that the case already passes.
2. Add focused regression checks for the relevant location, meaningful
   operation and source type, and absence of generated names in ordinary
   diagnostics. Include a genuinely invalid source case and a valid
   neighboring case. Check that internal defects remain distinguishable.
3. Verify that accepted and rejected cases retain their status. Check a
   failing edit followed by recovery against a fresh build. Run focused
   checks locally and leave full matrices and release checks to dev002.
4. Hand the release coordinator a diagnostics-only diff or commit series,
   before/after examples, test evidence, remaining release checks and any
   separate compiler defects. List any case that needs wider work rather
   than expanding this hotfix.

## Focused replay

The v0.2 decision keeps cooperative async limited. Missing functionality stays
documented in the [SDK limitations](../../runtime_2/README.md#cooperative-async-limitations).
No new operations are part of this hotfix.

The local baseline used `cc1d53be6498f90da8c52094bdb40e3c8a170a66`, PHP 8.5.7,
the installed cooperative SDK and filesystem publication for the lock case.
Debug and Release each retained 14 successful programs and 16 rejected programs
across the seven cases and their controls. All successful outputs and LLVM files
matched with identical fixture inputs, including the lock path. All rejections
now include an authored location.

| Case | Baseline | Updated diagnostic in producer.phs |
|---|---|---|
| 8.3 | Standalone delivery | 5:30 names the direct awaited assignment and string field. |
| 8.4.A.D | Standalone delivery | 5:17 identifies the awaited argument to `add()`. |
| 8.4.B.2 | Standalone delivery or writable local storage | 6:31 identifies the indexed string write. 6:5 identifies the nullable field write. |
| 8.4.B.3 | Standalone delivery | 4:22 identifies the indexed compound assignment. Reading before or after suspension produced 42 or 102 in the two controls. |
| 8.4.B.5 | Missing slot without a location | 5:5 identifies assignment of `[]` and the declared vector or hash type. |
| 8.4.C.2 | Traversal rejection, missing slot or generated parameter type | 4:14 identifies either the collection field or the local initializer. 2:22 names the parameter and `vector<Customer>`. |
| 8.4.D.7 | Missing slot for `result_bool_t` without a location | 3:16 identifies the initializer using `fs_lock_try()`. |

Missing frame slots remain internal compiler errors. The chained exception
retains the physical type. The [focused check](../../runtime_2/qualification/authored_scheduler/check_diagnostics.py)
also verifies an invalid field name and compares recovered LLVM with a fresh
build in both profiles. Full release qualification remains separate.
