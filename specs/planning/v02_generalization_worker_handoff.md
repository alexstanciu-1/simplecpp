# Simple C++ v0.2 — Generalization audit and worker handoff

Doc Status: planning

Target `v0.2/develop-php`. Evidence from [323cfa58f](https://github.com/alexstanciu-1/simplecpp/commit/323cfa58fe7d4618e2edb322f90fffa2e9fb93c5), after general operations (#253). Review against the current target before editing. All implementation paths below start at `compiler/` on that revision.

## Combined writable projection work

The original 66 observations below belong to the merge baseline. The
implementation branch is `codex/writable-projections`, based on that same
merge. Keep the appendix runnable against both revisions. The paired
regressions in [writable_projections.py](../../compiler/tests/writable_projections.py)
have explicit outcomes. The baseline appendix is an observation tool.

| Handoff | Related work | Decision and qualifying evidence |
|---|---|---|
| G1 | WP07–08 | Extend expression-owned survival evidence. Arithmetic, unary operations, primitive casts, ordinary inline reads, checked element reads and scalar selections compose through their operands. Unknown helpers, suspension and possible relocation remain conservative. Exercise both branches, later selectors, managed siblings and repeated edit failure and repair. |
| G2 | WP09, WP11 | Retire the immediate assignment shape check. A loop's live slot grants field updates through an inline chain. It does not grant escape, a borrow of an arbitrary subfield or structural mutation. |
| G3 | WP08, WP11 | Retain a named shared owner and admit synchronous writable iteration of its checked collection field when the body preserves the selection. Check alias replacement, append, helper and closure effects, visible-key reassignment, break, return, throw and release. |
| G4 | WP09–13 | Use checked native storage or the provider's key-to-position operation. A missing key fails before a field update. Only explicit `??=` initializes a missing row. Reacquire the checked path after a fallback using saved keys. A method receiver or reference needs a stronger call-duration proof. |
| G5 | WP14–16 | Bind generic record members and key values through descriptors. Compare native and staged publication, stored mutation and returned result. Removing an expression restriction must leave checks on representation, readonly access and lifetime in place. |

### Additional evidence from the writable path investigation

* **Retired shape checks.** A keyed record can supply an actual place. Key
  literals, parameters, local snapshots and shared generic key results use
  the required borrow or materialization. Explicit specialization cannot
  change source permissions. Field increments and compounds on a writable
  iteration element no longer require a plain field assignment parent.
* **Generalized proofs.** `prepare_inline_slot` supplies the live selection,
  `assignable_place` consumes it, and `with_field_write_destination` scopes
  the mutation. Field stores, compounds and method receivers must agree on
  selected storage. At baseline `bump()` returned 3 but left 2 in a keyed
  record on both backends and in a vector on LLVM 2. Compare the observed
  stored value after the call, independently of the return value.
* **Preserved restrictions.** A checked read can trap. An interior address
  cannot survive arbitrary code, structural mutation or an incompatible
  parameter representation. Retained shared identity does not stabilize
  the containing collection. A writable destination does not confer an
  escaping reference. The 24 narrow-reference cases in
  [GC15](general_operations.md#gc15--qualification-on-dev002) remain separate.

### G6–G12 follow-up

See [storage effects and qualification](v02_storage_effects.md) for the
subsequent checked reads, writable iteration and scoped call changes. The
local checkpoint below predates these changes.

### Boundaries and remaining work

The handoff cases `invalidating` and `readonly` remain negative. The
`rhs_fn` and `call` examples still require a saved value until a trustworthy
call effect is available. The `*_loop_ref` cases require a separate proof
for borrowing a subfield of a live iteration binding. Checked fields of shared owners can now supply
a scoped receiver or reference when remaining operands, omitted defaults
and a direct callee summary prove the borrow. A retained owner alone
cannot grant this. The field loop proof presently covers direct named shared owners
and bodies with bounded effects. Unknown helpers and closures remain
unsupported even when an author knows they will be harmless.

The native C++ backend still lacks the outer layout for
`hash<hash<Item,string>,string>` with inline records. A declaration-only
control fails before the inner write. The staged provider can handle this
shape. The nested fallback fixtures separately cover supported scalar, text,
nullable and three-key layouts. Ordinary non-generic calls in shared
generic bodies still require a call binding. The returned-key control uses
a shared generic function. No implicit specialization was introduced.

Keep the G5 review open for other provider combinations, slots that span
suspension, and a complete rerun of the 66 observations on dev002. Focused
local probes and strict dependency counts cannot establish exhaustiveness.

### Local checkpoint

The eight groups in `compiler/tests/writable_projections.py` cover 34 cases
per backend, including 17 diagnostic controls and two runtime missing-key
checks. C++ compares resident and fresh compilation. The staged LLVM 2
runner checks generated units with `opt-18`. The unique owner test covers
preparation queries before the conditional or match type is settled.
Mutable string reference keys use the address of the physical key place.
A selected reference argument checks every alternative and evaluates only
the chosen one. Changing field effects, introducing an invalidating call and
restoring the safe expression passed the retained and fresh edit checks.

The 21 focused functional CTests and the two strict dependency CTests
passed locally. The two scans also passed against the staged publication.
Eleven selected appendix programs ran with the numeric module. Nine ran
successfully and the invalidating and readonly controls were rejected.
This checkpoint is open to further consolidation. No full suite was run.

## Assignment

**First deliverable: make the same safe expression work inline and through a local when writing a field of an inline vector element (G1).** Then generalize the destination itself (G2–G4). Audit other consumers in G5. Work in individually reviewable slices with focused evidence, following the target's AGENTS.md. Keep the v0.3 compiler port on hold. The v0.2 goal is to support ordinary compiler code without teaching authors to rearrange expressions to satisfy incidental implementation checks.

Use one semantic decision wherever the operation, capabilities, conversions, lifetime and observable effects agree. Separate physical implementations are appropriate for genuinely different storage. A saved local may change evaluation order, lifetime or aliasing. Test equivalence before using it as a control.

This handoff covers generalization. Numeric APIs, new union syntax, new ownership schemes, performance projects and porting work are separate. Passing this audit alone does not establish full bootstrap readiness.

## Evidence at the merge

66 focused PHS programs ran through the staged Runtime 2 SDK with the numeric module in the default configuration. 33 executed and 33 were rejected. These include deliberate negative controls and multiple cases stopped by the same earlier check. **The rejection count is not a defect count.** The appendix reproduces the cases. No full matrix or cross-backend rerun was performed for this audit.

| Priority | Observed difference | Classification | First owner |
|---|---|---|---|
| G1 | Local integer accepted, identity cast and harmless conditional rejected in the same store | Incomplete storage-survival proof | Expression preparation |
| G2 | Immediate field assignment works through a loop binding, compound, postfix and deeper writes fail | Explicitly limited contract and separate admission path | Writable element and readonly checks |
| G3 | Local vector and hash allow writable traversal, a session's vector field fails before the body | Explicitly limited root and alias tracking | Foreach preparation |
| G4 | Inline hash field assignment works through a loop binding, fails by key | Keyed projection needs distinct evidence | Collection binding and lowering |
| G5 | Generic and ordinary value reads and callback variants passed | Preserve controls and audit remaining consumers | Cross-phase review |

## G1 — Prove storage survival from operations

Each line below is an independent replacement in the same program. Slot contains an integer, a string and a nested record. The destination is an existing element.

```php
$x Slot;
$x->n = 1;
$a vector<Slot> = [$x];
$z = 2;
$flag = true;

$a[0]->n = $z;                // passes
$a[0]->n = 1 + 1;             // passes
$a[0]->n = (int)$z;           // rejected, expect 2
$a[0]->n = -$z;               // rejected, expect -2
$a[0]->n = $flag ? 2 : 3;     // rejected, expect 2 or 3
$a[0]->n = $x->n + 1;         // rejected, expect 2
$a[0]->n = $a[0]->n + 1;      // rejected, expect 2 for this stable read
```

All rejected examples above report that the selected inline vector element may not survive the RHS. The literal-only conditional also fails. A conditional passed as a whole value argument works. This isolates a destination-specific proof gap.

**Trace.** `04_analyze/prepare/prepare.php::require_inline_rhs` (7353) is used at 1621, 2378, 3082, 3135 and 3265. The next-key check at 2340 uses the same predicate. Start at `03_parse/structures/abstract.php::preserves_inline_storage` (453 and 643), `common.php` (220) and `expressions.php` (288). The conservative default is false. Literals, lexical reads and some numeric binaries provide positive evidence. A valid new producer can fall through to false. Inspect prepared conversions and implicit operations as well as the visible operands.

**Work**

1. Inventory callers, overrides and alternative effect checks. Determine whether each needs survival of a selected address, a retained owner, a saved key for checked replacement, or a call-duration borrow. Reuse prepared facts and distinguish those requirements.
2. Compose survival evidence through primitive unary operators, conversions, direct field reads, checked reads and branch selection. Cover conditions and all reachable operands, including conversions, cleanup, implicit calls and exceptional exits. A possible trap does not by itself relocate storage. Preserve short-circuit evaluation. Keep unknown effects conservative.
3. Use the same evidence for later keys, plain and compound writes, selected destinations and result-consuming contexts. Avoid adding AST allowlists at each call site. Verify that edit invalidation covers any new dependency.
4. Separately assess a no-argument helper returning 2. It currently fails inline. An arbitrary call may re-enter or invalidate storage. Use a settled effect guarantee or a contractually equivalent checked operation if available. Do not inspect foreign executable bodies or infer safety from a function name. Record the remaining proof gap if unresolved.

**Acceptance** — Test both branch directions, a nonconstant condition, failure in the chosen branch, a skipped side effect, nested keys and a managed sibling. Count receiver, keys and RHS exactly once. An out-of-bounds destination fails before the RHS. A failed conversion leaves the field unchanged. A helper that clears or replaces the selected collection must never permit a stale write. Retain the negative controls in `tests/writable_inline_edits.php`. Test removal and restoration of any newly trusted evidence.

## G2 — Use the same field operation through a writable loop binding

```php
$a[0]->n += 1;                // passes on a vector
foreach ($a as &$item) {
    $item->n = 2;             // passes on vector and hash
    $item->text = "B";        // passes on both
    $item->n += 1;            // rejected on both
    echo $item->n++;          // rejected on both
    $item->meta->n = 2;       // rejected on both
}
```

Run each body independently. `04_analyze/prepare/readonly.php:74–77` inspects the parent assignment and `03_parse/structures/structs.php::selected_record_element` (884) requires an immediate named receiver. This is a concrete syntax restriction inside a permission check. The current `specs/collection_traversal.md` explicitly describes the narrower behavior. Revise the contract and tests together if extended.

Prepare the selected iteration slot once, project the field chain, then apply the ordinary field operation. Preserve readonly, private setters, conversions, element origin and the ban on structural changes through aliases. Verify prefix, postfix, assignment result, discarded result, earlier value copies, managed replacement, mutation visible before throw and cleanup on break. A reference to the projected field is a separate capability.

## G3 — Admit stable collection roots by proof

```php
$s->rows[0]->n = 2;                       // passes
foreach ($s->rows as &$item) { $item->n = 2; } // rejected at the loop
```

`04_analyze/prepare/prepare.php::foreach_loop` (1179–1187) requires a named local or parameter even when writable iteration is available. Contrast `prepare_inline_slot` (2297–2355), which already retains certain shared receivers. A loop needs protection for longer than a single store. Retaining the owner alone cannot prevent an alias from clearing its vector.

First qualify a synchronous writable field on a retained owner. Track collection identity, replacement and structural mutation through another handle, helper and closure. Test return, break, throw and release. Keep unstable roots rejected until the necessary proof or runtime protection exists. A copied local vector changes the mutation target and is an invalid substitute. Update the traversal contract if extending it. The field-loop probes currently say nothing about the body because the root check fails first.

## G4 — Generalize keyed inline projection

```php
$rows hash<Slot,int>;
$row Slot;
$rows[0] = $row;
$rows[0]->n = 2;                           // rejected
foreach ($rows as &$item) { $item->n = 2; } // passes
```

The same direct store on a hash of shared objects passed in the readiness audit. Shared identity survives selection independently. An inline record lives in collection storage.

- `04_analyze/prepare/prepare.php::prepare_inline_slot` excludes keyed structural projections at 2325–2329. Inspect the actual provider grants and the fallback in `writable_property`. The current generic local-storage diagnostic obscures the missing projection.
- `05_backend/lowering/expressions.php::assignable_place` (131) selects a dense slot or uses a list projection. Compare `lowering/collections.php::provider_slot` (69) which can use a bound position probe and a map projection. Establish missing-key and lifetime semantics before reuse. Removing the preparation guard alone is unsafe.
- Enable scoped projection only with verified access, writable fields and stable storage. A provider with checked read and replacement alone may support a distinct update when observably equivalent. It cannot grant an address. Never silently copy the entire record back over changes to siblings.

Test existing and missing integer and string keys, lookup and RHS effects, replacement, erase, rehash, sibling mutation, failure and destructor re-entry. No implicit insertion for an existing-element update. Keep the selected shared object's identity when its entry is replaced. Follow `specs/array_semantics.md` and `specs/expression_evaluation.md`.

## G5 — Find remaining duplicate decisions across the compiler

Run this review alongside each slice, then expand beyond collections. The following are review targets, not confirmed defects.

| Compare | Inspection and required evidence |
|---|---|
| Ordinary assignment vs numeric update vs result-consuming assignment | Trace `lowering/owners.php::with_field_write_destination`, `expressions.php::field_write_destination` and `control.php::apply_slot_mutation`. Identify who chooses the receiver and when. Share selection policy. Keep distinct physical commit, snapshot and resumption mechanics where necessary. |
| Inline vs named vs returned value | Exercise calls, argument positions, return, assignment, conditional, match, coalescing, short-circuit and discarded use. Compare with equivalent effects. Preserve tested generic and concrete record reads, inline, local and named callbacks. |
| Concrete vs generic vs installed | Compare equivalent grants across authored, generated and hybrid providers. Include ordinary shared and explicitly specialized bodies. Remove one capability, restore it, check fresh and retained outcomes. Track the known 24 narrow-reference specialization cases separately. Never widen a borrowed slot by copy-back. |
| Plain vs managed vs nullable payloads | Exercise initialization, selected replacement, forwarding and cleanup on both success and failure. Do not derive permission from matching layout. Check for duplicate retain, drop or hidden detach. |
| Direct vs selected vs suspended destination | Audit parent, argument-position and named-root tests. Preserve selected owner, key and branch across legitimate suspension. A scoped address must not outlive its storage. Do not expand async support incidentally. |

Use `docs/expression_dependencies.md`, `docs/type_dependencies.md` and the existing policy inventories. Trace each suspicious check from syntax through preparation, lowering and `05_backend/emit_llvm_2/`, including generated implementations. Inspect `managed.php`, `mutation.php` and `buffers.php` when storage changes. No emitter defect was established by the preparation failures above.

Record each candidate with location, equivalent pair, first divergent phase, contract, owning fact, action and regression. Classify as syntax ownership, semantic restriction, missing proof, duplicate decision, physical implementation or optional optimization. Retire obsolete checks and allowances together. Disable an optimization to prove the general route works. Strict scanners passing does not prove equivalence.

## Worker exit criteria

- Report each case as generalized, intentionally restricted with the precise rule and negative control, or unresolved with an owner and reproducer. Flag any remaining compiler-author workaround before recommending the port. A newly documented limitation is still a gap if the compiler needs that operation.
- Add permanent positive and negative tests alongside `tests/expression_composition/`, `tests/writable_inline_edits.php`, `tests/inline_vector_field_write.phs` and `tests/writable_foreach_native.py` as applicable. Compare execution, diagnostics, evaluation counts, lifetime and exception behavior. Include affected flavor checks and retained edit → failure → retry → repair against fresh compilation.
- Run focused checks locally. After publication run both `php compiler/tools/check_expression_dependencies.php --strict` and `php compiler/tools/check_type_dependencies.php --strict` for the relevant generated profiles. Verify Runtime 2 LLVM 2 IR and compare C++ behavior. Reserve full matrices, sustained measurements and `ctest --preset default -j24` for dev002.
- Hand back the tested commit, checks removed or retained and why, contracts changed, remaining restrictions and evidence. Keep release and bootstrap decisions separate.

## Appendix — Reproduce the baseline

Save the Python block as `pairs.py`. Supply the staged Runtime 2 `scpp` executable with the numeric module. Each case uses a private temporary project. Example focused run:

```sh
python3 pairs.py /path/to/sdk/scpp rhs_local proof_cast proof_test vec_loop_compound map_loop_set invalidating readonly
```

Omit case names for all 66 on dev002. The script prints exit status, stdout and diagnostics for comparison. It is an observation tool, not a passing test oracle. For the focused run expect 2 from rhs_local, :2:0:A from map_loop_set and five diagnostics at baseline. After G1 the cast and conditional should both print 2. After G2 the loop compound should print :2:0:A. Keep the invalidation and readonly controls negative under the current contract.

```python
from pathlib import Path
import subprocess, json, sys, tempfile
sdk = Path(sys.argv[1]).resolve()
head = 'struct Meta { public int $n; }\nstruct Slot { public int $n; public string $text; public Meta $meta; }\nclass Session { public vector<Slot> $rows; }\nfunction owner(Session $s):Session { echo "O"; return $s; }\nfunction val():int {echo "V"; return 2;}\nfunction inc(int &$x):void { $x++; }\nfunction get<T>(const vector<T> &$v): T where T: Element { return $v[0]; }\nfunction read(const vector<Slot> &$v): Slot { return $v[0]; }\n'
cases = {}
for k, t, r in [('vec', 'vector<Slot>', '$a'), ('map', 'hash<Slot,int>', '$a'), ('field', '', ' $s->rows')]:
    init = ('$a ' + t + '; ' if t else '$s=new Session(); ') + '$x Slot; $x->n=1; $x->text="A"; ' + r + ('[]' if k != 'map' else '[0]') + '=$x; '
    end = ' echo ":",' + r + '[0]->n,":",' + r + '[0]->meta->n,":",' + r + '[0]->text;'
    for m, b in [('set', '@->n=2;'), ('compound', '@->n+=1;'), ('post', 'echo @->n++;'), ('deep', '@->meta->n=2;'), ('text', '@->text="B";'), ('ref', 'inc(@->n);')]:
        cases[k + '_' + m] = init + b.replace('@', r + '[0]') + end
        cases[k + '_loop_' + m] = init + 'foreach (' + r + ' as &$item) { ' + b.replace('@', '$item') + ' }' + end
    if k == 'field':
        for m, b in [('owner', 'owner($s)->rows[0]->n++;'), ('call', '@->n=val();'), ('temp', '$i=val(); @->n=$i;'), ('read', 'echo read($s->rows)->text;'), ('generic', 'echo get<Slot>($s->rows)->text;'), ('saved', '$v=get<Slot>($s->rows); echo $v->text;'), ('copy', '$v=@; $v->n++;')]:
            cases[m] = init + b.replace('@', r + '[0]') + end
base_cases = set(cases)
base_head = head
head += '\nfunction apply<T>(T $x, callback<T,T> $f):T where T: Copyable {return $f($x);}\nfunction add(int $x):int {return $x+1;}\nfunction two_value():int {return 2;}\nfunction accept_slot(Slot $v):string {return $v->text;}\n'
for name, expr in [('inline', 'fn(int $x):int => $x+1'), ('local', '$f'), ('named', 'add(...)')]:
    cases['cb_' + name] = ('$f=fn(int $x):int => $x+1; ' if name == 'local' else '') + 'echo apply<int>(1,' + expr + ');'
for name, expr in [('literal', '2'), ('arith', '1+1'), ('branch', 'true ? 2 : 3'), ('fn', 'two_value()'), ('local', '$z'), ('paren', '(2)'), ('member', '$x->n+1')]:
    cases['rhs_' + name] = '$x Slot; $x->n=1; $a vector<Slot> = [$x]; $z=2; $a[0]->n=' + expr + '; echo $a[0]->n;'
for name, expr in [('inline', 'read($a)'), ('generic', 'get<Slot>($a)'), ('indexed', '$a[0]'), ('local', '$x'), ('branch', 'true ? $x : $a[0]')]:
    cases['arg_' + name] = '$x Slot; $x->text="A"; $a vector<Slot> = [$x]; echo accept_slot(' + expr + ');'
for name, expr in [('local_member', '$x->n'), ('test', '$flag ? 2 : 3'), ('neg', '-$z'), ('cast', '(int)$z'), ('read_index', '$a[0]->n+1'), ('trap', '1 / $z')]:
    cases['proof_' + name] = '$x Slot; $x->n=1; $a vector<Slot> = [$x]; $z=2; $flag=true; $a[0]->n=' + expr + '; echo $a[0]->n;'
cases['invalidating'] = 'function clear_rows(Session $s):int {$s->rows=[]; return 2;} ' + cases['call'].replace('=val()', '=clear_rows($s)')
cases['readonly'] = cases['vec_set'].split('$a[0]->n=2;')[0] + 'function deny(const vector<Slot> &$v):void {$v[0]->n=2;} deny($a);'

requested = set(sys.argv[2:]) or set(cases)
if requested - cases.keys():
    sys.exit("Unknown cases " + str(requested - cases.keys()))
with tempfile.TemporaryDirectory() as tmp:
    for name, body in cases.items():
        if name not in requested:
            continue
        d = Path(tmp) / name
        d.mkdir()
        manifest = dict(name="testapp", general_api=True, entry="main.phs",
                        sources=["main.phs"], dependencies={"runtime": {"modules": ["numeric"]}})
        (d / "module.json").write_text(json.dumps(manifest))
        (d / "main.phs").write_text((base_head if name in base_cases else head) + body)
        p = subprocess.run([sdk, "run", d], capture_output=True, text=True, timeout=60)
        print(name, p.returncode, p.stdout.strip(), p.stderr.replace(str(d), "").strip(), flush=True)
```
