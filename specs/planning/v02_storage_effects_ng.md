# Storage effects after shared generic operations

Doc Status: planning

NG03 inventories commit `4bbc6c533`. This is a baseline for NG04 and later
work under the [evaluation contract](../expression_evaluation.md) and
[collection traversal contract](../collection_traversal.md). It updates the
[G13 audit](v02_storage_effects_g13_inventory.md). A declined proof means the
compiler lacks a guarantee. A particular program may still be safe.

## Reproductions

Run from the root with a staged Runtime 2 SDK matching the baseline.

```sh
python3 -B compiler/tests/storage_effect_inventory.py
python3 -B compiler/tests/storage_effect_baseline.py --sdk "$sdk"
```

All 12 focused PHS programs matched on LLVM 2. Seven ran with exit 8,
exact stdout and empty stderr. Their generated units passed `opt-18
-passes=verify -disable-output`. Five received the expected preparation
diagnostic. The runner accepts `--case` for one comparison.

Both examples use a fresh `struct Slot { public int $n=1; }` and a
`class Session { public vector<Slot> $rows; }`. Append one Slot to a new
Session’s rows. Each result reads the stored field after the operation.

| Case | Result and reason |
|---|---|
| NG01, `$s->rows[0]->n=wrap();` | `two():int` returns 2 and `wrap():int` returns `two()`. The coordinator reports “Cannot prove the selected element survives the call to wrap()”. The eager invocation proof has no tracking owner for the nested call. |
| NG01 controls | Calling `two()` directly or saving `$n=wrap();` before selecting and assigning `$n` both yield 2. Hoisting is valid for this inert selector and helper. Doing it generally could reorder effects or suppress a bounds failure. |
| NG02, `foreach ($s->rows as &$item) {while ($item->n<3) {$item->n++;}}` | “Cannot prove collection field stability during writable foreach”. The loop body reaches the statement default. |
| NG02 controls | The same body over a local vector yields 3. Two straight increments through the actual field item also yield 3 for this fixed input. A local vector changes ownership. Unrolling only works here because the initial value and trip count are known. |
| Other control flow | A two-step `for`, a nested traversal of independent steps `[1,1]`, and one increment each in `try` and `finally` show the same split. Each local version yields 3. Each field version receives the NG02 diagnostic. |

## Producer inventory at baseline

The current [dispatch table](v02_storage_effects_ng.tsv) lists all 107 concrete
AST classes with `observe_storage` loaded by `compiler/boot.php`. The
inventory script checks the effective PHP declaring class, including trait
methods, and records the receiver, write, selector and calculation hooks.
Review changes before using `--write`. Method presence alone cannot establish
a successful proof. Paths below are relative to `compiler/`.

| Dispatch | Count | Review finding |
|---|---:|---|
| Default unknown | 43 | `03_parse/structures/abstract.php` supplies the expression and statement defaults. Includes whole indexed stores, resets, ownership, take, interpolation, captures through lambda creation, construction, switch, loops, try, standalone throw expressions and rethrow. |
| Literal trait | 7 | Evaluation succeeds. Separate checks still govern conversion, delivery and cleanup. |
| Direct observer | 29 | Each node declares its own method. The method can return false on unsupported type, access, binding or dispatch. |
| Other inherited observer | 28 | Includes blocks, function bodies, loop transfers and named calls. Exact-class guards exclude derived locals and many synthetic calls. Index compounds and updates inherit binding checks. Inheritance does not confer admission. |

### How observers compose

* `blocks.php`, `loops.php`, `output.php` and `functions.php` cover ordered
  blocks, if arms, loop transfers, unformatted scalar output, returns,
  direct calls and the bounded direct Exception factory. Await distinguishes
  suspension from unknown. Yield reports suspension. A live iteration call
  requires the exact protected item and prior argument and callee checks.
* `expressions.php` and `match.php` use numeric execution, conversions, scalar
  truth, label and branch facts. A known Boolean shortcut can exclude the
  right side. Other possible operands must be safe. Binary operands, match
  subjects, mutation statements and nested blocks can call producers directly.
  The enclosing `Storage_Stability::observe` converts a bare false to unknown.
* `common.php` and `structs.php` distinguish reading a receiver from
  delivering a value. Name reads need an origin. Inline field writes require
  a scalar leaf and an allowed payload. Writes can target the current iteration
  item or key, independent plain locals and specific invocation parameters.
  Field and assignment guards can reject the destination before inspecting the
  RHS. First conflict currently follows proof traversal.
* `collections.php` requires stable indexed reads, receiver evidence and
  selector observation. A prepared map probe and read both need preservation,
  with no expiry erasure. Append reports structural change. The direct
  `observe_selector` entry can fail a guard without recording a conflict.
* `04_analyze/prepare/storage_stability.php` checks value retirement, defaults
  including named holes, and conversions from `types/conversion.php`. It
  accepts only established scalar transport or explicitly conditional binder
  evidence. Unknown operations fail closed. Only committed tracked proofs
  publish calls to `compiler/dependencies.php`. Fresh and incremental
  preparation validate the current implementation after publication.

### Independent checks and paths around the default observer

| Owner | Decision to preserve |
|---|---|
| `prepare.php`, `require_inline_rhs` and `prepare_inline_slot` | A store or read-modify-write protects the selected element through the RHS and conversion. Nested indices protect the prior slot through the next selector. Native and structural paths still need exact writable storage and access permission. |
| `prepare_inline_method_receiver`, `bind_projection`, `projection_root` and argument binding | Check receiver and reference modes, defaults, conversion, later arguments and callee lifetime. Indexed mutable parameters and shared fields require a callee watch. A plain local root has different alias exposure. |
| `iteration_observation.php`, `protect_field` | Only field-rooted writable traversal requests this whole-body proof. Local and borrowed traversal still enforce collection availability, alias, capture, escape and readonly rules. Key delivery must be plain. |
| `prepare.php`, `stable_operand`, lexical slots and unique borrows | These checks can run before binding. Literal keys, compound simplicity and suspension counters affect retention. Retaining an owner cannot prevent relocation inside its collection. |
| `stable_reads`, destructuring and `Iteration_Observation` optimizations | Content stability, independent snapshots, sparse keys and optional borrowing have stronger or different prerequisites than address survival. Keep these decisions separate. |
| `structures/functions.php`, body settlement | Untracked eager invocation summaries stop at nested calls. A direct scalar generic binding can use a conditional family summary. Dispatch, argument cleanup and worker safety remain independent obligations. |

## NG04 evidence requested at baseline

At baseline concrete producers report read, write, structural change,
suspension and unknown. Four enum cases lack direct production evidence.
Use prepared programs and inspect their actual nodes and conflict values.

| Effect | Candidate positive evidence | Keep conservative |
|---|---|---|
| Replacement | A settled whole-owner assignment or reset displaces the protected storage. | Distinguish initial construction and an unrelated scalar update. |
| Release | A prepared reset or ownership transfer retires a live owner. | A managed type alone says nothing about whether the last owner is released. |
| Re-entry | A selected user callback, formatter or retirement actually invokes authored code. | An unresolved target or missing summary alone remains unknown. |
| Escape | An established reference return, persistent alias or capture lets a protected address outlive its permitted scope. | Ordinary synchronous borrowing alone cannot establish escape. Keep earlier semantic escape diagnostics. |

Pair each new producer with an inert control and an unsupported form.
Check the first conflict by following a real failing producer with another
hazard and an unknown. Include nested direct-hook failures. Synthetic calls
to `effect()` test the accumulator only. Preserve conservative rejection,
source evaluation order and publication of successful proofs only.

## NG01 implementation evidence

Ordinary scalar helpers publish their direct obligations during the existing
body proof. A failed proof publishes none. Only committed roots trigger a
walk over settled edges. Validation visits a shared subgraph once per pass,
rejects active cycles and rebuilds the memo on edits. The walker reads no
foreign statements. Scoped references and receiver calls retain their
independent guarantees. A wrapper with an invalidating or indirect callee
still requires a prior evaluation, for example `$n=wrap(); $s->rows[0]->n=$n;`.
This intentionally selects the destination after the call.

All 15 storage_transitive_calls cases passed, including effect order, four
conservative rejections, saved controls and a diamond. All nine retained
changes matched fresh builds. Existing storage_call_edits, storage_effects
and the 12 baseline checks passed after changing the wrapper expectation.
Strict dependency checks, style and inventories passed. A 51-run local
sample preparing three helpers measured median 0.511 ms before and 0.525 ms
after, with process peaks of 20,556,672 and 20,569,112 bytes. One instrumented
fixture run took 7.7–15.8 ms per subsequent edit and 90.1–116.5 ms per fresh
compilation, including diagnostics. These are local observations only.

## NG02 and NG04 verification

The shared proof now observes loop conditions, initializers, discarded tests,
updates, handlers and finalizers in execution order. A nested traversal needs
fresh owned delivery, independently observable bounds and items, plain
values, and any key conversion. It retains the outer writable identity.
Temporary receivers without lifetime evidence, nested writable borrows and
unverified calls still fail. The baseline now runs all 12 programs. The
27-case nested fixture ran 16 programs and verified 11 safety diagnostics.
A return inside try saved 1 while finally updated stored state to 3. All 16
retained edit steps matched fresh builds including three nested hazards.

The updated observer table has 34 direct, 31 inherited, seven literal and 35
default-unknown entries. The prepared storage_hazards fixture verifies both
collection reset recipes, dropping slot ownership, invocation through a
callable binding and reference return after operand evaluation. Release
does not establish final destruction. Direct selector checks also preserve
the first conflict. Unknown arguments, forwarded references without a call
guarantee, scalar resets and absence retain conservative handling. All 15
call-chain checks and 27 nested checks passed again. Strict scanners,
inventories, style and the direct summary controls passed locally.
