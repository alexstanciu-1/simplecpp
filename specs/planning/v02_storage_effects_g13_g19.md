# v0.2 storage effects, G13–G19

Doc Status: planning

Continue [G6–G12](v02_storage_effects.md) on `codex/writable-projections`
from `8d3c3ea6b`. Use focused local Runtime 2 SDK checks and verify LLVM 2
IR. Keep the v0.3 compiler port, obsolete emitters and runtimes, nested
hash layout and generic specialization questions outside this pass.
Each gate must pass before starting the next.

| Phase | Change and files under compiler/ | Exit gate |
|---|---|---|
| G13 | Inventory storage producers in 03_parse/structures and consumers in 04_analyze/prepare. Record failed observations in storage_stability.php. | Separate missing evidence from hazards. Check first conflict and retained conservative behavior. |
| G14 | Use prepared truth operands in structures/expressions.php, match.php and blocks.php. | Local and field stores, writable iteration, both outcomes, skipped and reached effects, traps, invalidation and single evaluation. |
| G15 | Publish eager guarantees for eligible direct bodies in structures/functions.php. | Check safe arithmetic and literal returns, unsupported calls, indirect effects and invalidation. Do not follow nested calls when summarizing. |
| G16 | Consume direct calls in storage_stability.php, structures/functions.php and prepare.php. Reuse compiler/dependencies.php validation. | Inline versus saved, arguments, defaults, conversion, cleanup, unknown calls, body edits and recovery versus fresh. Register only successful protected proofs. |
| G17 | Extend exact live iteration projections in prepare.php, readonly.php, iteration_observation.php and structures. Revise specs/collection_traversal.md. | Local and field vector/hash calls, stored effects versus return, throws, later arguments, escapes and aliases. |
| G18 | Review duplicate admission in prepared observers and destination consumers. Consolidate supported paths and document remaining restrictions. | Compare expression versus statement, composed forms and retained negative controls. Check strict dependency policies. |
| G19 | Run focused tests under tests/ with staged LLVM 2, opt verification and incremental checks. | Report coverage, retained recovery, cost of eager summaries and validation, and outstanding restrictions. |

Only a direct synchronous implementation with established transport, cleanup
and body evidence may supply a new guarantee. Revalidate after preparation
settles. Preserve selector evaluation, active slot identity, short circuiting,
readonly and missing-key behavior. Never recover an invalidated borrow by
looking up its index again or copying back a temporary.

## Local evidence

- G13 passed the semantic conflict checks and all five LLVM 2 effects cases.
  The [inventory](v02_storage_effects_g13_inventory.md) records the baseline.
- G14 passed eight LLVM 2 effects cases and independent local and shared
  comparisons. Checked constant shortcuts, dynamic side effects, skipped
  remainder by zero and reachable invalidation. Verified generated IR.
- G15 passed the six eager body checks and 13 method cases. The observer
  rejects nested calls while summarizing, and excludes managed argument cleanup.
- G16 passed 14 effects, six conditional insertion and 13 method cases.
  All three retained edit sequences matched fresh results and recovery.
  Isolating the ordinary helper in its own file prepared one body, reused
  46 and re-emitted only that source on repair.
- G17 passed 13 loop cases, 14 effects cases and five retained histories.
  All four root combinations returned 13 and 25 and stored 3 and 5.
  The exception handler saw 4 and 7. Expression-qualified static receiver
  effects, reference escape, readonly and invalidating arguments remain guarded.
- G18 passed the 15 method and composition cases, semantic checks, both
  strict generated dependency checks and PHP style. Nested selectors,
  receiver arguments and later reference arguments consume direct helper
  evidence. Watch a shared RHS once per caller and call identity. Named
  binding appends omitted defaults after written slots, so only the written
  prefix establishes supplied arguments.
- G19 passed 68 focused cases against the staged Runtime 2 SDK. Groups
  comprised 14 effects, 13 loop, 15 method, 10 root, three reference,
  five generic, two missing-key and six conditional insertion cases.
  The count includes expected rejections and runtime failures. Successful
  builds and missing-key checks passed opt-18 verification. A separate
  reached logical RHS emitted the expected prefix then raised modulo_by_zero.
  The inline edit history also passed with a safe helper index and an
  invalidating index. Five callee histories matched fresh results, retained
  the last successful output on error and recovered. Verified 60 IR units
  across their retained and fresh outputs, counting repeated units.
  Both strict checks inspected 462 units with no errors or migration sites.
  No full suite or remote run.

## Cost and scope

For 100 generated integer functions returning their argument plus one,
median frontend collection and preparation over five warm samples was
14.66 ms at the baseline and 15.01 ms with these changes. The distributions
overlapped. A separate traversal of all 100 bodies took 0.19 ms on the
updated compiler. Checking 100 live ordinary call sites averaged 16.7–17.1
microseconds per validation pass over 100 repetitions. After an invalidating
body edit and repair, the 100-site caller still reused 46 bodies and prepared
one, emitting only the helper unit. These are local synthetic observations.
They do not estimate whole-project throughput.

Logical conditions, eligible direct helpers and scoped iteration calls are
generalized within the verified contracts. An unknown implementation, hidden
qualifier effects, an escaping reference, unproven cleanup or suspension
cannot establish storage survival. Body summaries deliberately stop at
nested calls. This can reject safe wrappers until transitive dependencies
are supported. The same conservative default applies to unobserved statements
such as a general while loop. Specific release, replacement, re-entry and
escape events still rely on separate guards or unknown evidence where
preparation cannot classify the hazard.

Two shared generic restrictions reproduce on both 8d3c3ea6b and this pass,
independent of RHS effects. With `struct Slot {public int $n=1;}`, instantiate
each function with an integer argument and a populated vector where needed.

```php
function localSlot<T>(T $z):int where T:Integer {
    $x Slot; $a vector<Slot>=[$x]; $a[0]->n=5; return $a[0]->n;
}
function fixedSlot<T>(vector<Slot> &$a,T $z):int where T:Integer {
    $a[0]->n=5; return $a[0]->n;
}
```

The first requires shared record locals (`element.record_local`). The second
requires the concrete record assignment operation in a shared body
(`element.statement_form`). Track these separately under G5. The
`shared_logical_store` fixture using a projected `Slot<T>` returned and
stored 5 then 6. No specialization fallback was introduced.
