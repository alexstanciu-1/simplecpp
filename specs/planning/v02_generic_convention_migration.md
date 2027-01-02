# C01 · Delay generic implementation selection

Doc Status: planning

Start from `ce185f387` on `codex/compiler-stage-skeleton`. Target the PHP
compiler, PHS, Runtime 2 and LLVM 2. Keep the native port separate.
See the [Stage 3 handoff](v02_compiler_stage_migration.md).

## Invariants

Prepare each symbolic body once. Retain the identity of each operand, binder,
conversion, destination and lifetime obligation. Use the existing AST for
settled facts. Keep ordered requirements for decisions awaiting binding.
Select physical conventions from committed facts after semantic publication.
Traverse requirement edges when resolving transitive demand. Never walk the
body again to reconstruct demand. Keep ordinary operations ordinary when the
binding is irrelevant. Only an explicit specialization can request a private
concrete implementation. Preserve source diagnostics and failed-generation
recovery, including provider removal and changes to immutable imports.

## Increments

Each row ends with an independently checked commit. The preparation worker
owns producers, the physical worker owns convention and provider consumers,
and the test worker owns differential and retained checks. Integration owns
the graph, publication timing, policy reconciliation and release of each gate.

| Step | Files in compiler | Change and acceptance |
|---|---|---|
| C01.1 | tests/generic_operations/{shared_cases,shared_comparisons,shared_mixed_add}.py, graph_edits.php | Freeze signature, body visit, output, failure and actual definition controls. |
| C01.2 | 04_analyze/prepare to 05_backend/lowering, signature_requirements.php, generic_requirements.php, record_projection.php, operation_requirements.php, input_requirements.php, storage_requirements.php, scratch_requirements.php, call_requirements.php | Move physical decision owners with their existing timing. Require identical signature observations and verified modules. |
| C01.3 | prepare/{body,semantic_requirements,statements,expressions,closures}.php, 03_parse/structures/functions.php | Publish occurrence requirements alongside current consumers. Check identity, order, scope and reset. |
| C01.4 | prepare/{prepare,control_flow,body}.php, lowering/demand_replay.php | Collect independently of convention. Bind only settled operations. Verify late semantic errors and selected delivery, including captures. |
| C01.5 | prepare/{program,generics,shared_generics}.php, lowering/generic_planning.php | Separate semantic body discovery from reachable physical binding. Check calls, methods, recursion, exports and multiple substitutions. |
| C01.6 | prepare/{incremental,structures,generics}.php, compiler/dependencies.php, lowering/publication.php | Reuse watched identities and compare physical contracts. Check unchanged callers, changed ABI, errors, removal, repair and no-op builds. |
| C01.7 | prepare/semantic_operations.php, lowering/{physical_resolver,physical_binding,numeric,arguments,returns}.php | Share operation resolution across fixed and symbolic inputs. Check mixed signed widths, conversions, borrowing and delivery. |
| C01.8 | tools/check_stages.py, dependency policies, generic inventories and stage guides | Remove transitional calls, audit all eight action boundaries. Run supported SDK defaults, shared and storage matrices and preparation measurements on dev002. |

Through C01.7 use focused local checks only. Compare shared and specialized
definitions, output, ownership and diagnostics. Verify generated LLVM. Retain
the 2,048-byte scratch bound and the original source-to-physical mapping.

## Evidence

### C01.1

`add_mixed<T>(T $x, int $y): T where T: Integer` computes the sum before
checked delivery. A wide second operand and narrow result must remain legal
when the sum fits. All six success and overflow controls passed across
ordinary, shared and specialized delivery, with one shared definition for
two bindings and two explicit definitions. The overflow diagnostic was
`integer_cast_out_of_range`. The symbolic body recorded one statement,
three expressions and two lookups. Its one-call entry including the final
return recorded two statements, four expressions and one lookup.
All 60 existing signature observations and 12 Unit LLVM module hashes matched.
The graph edit sequence, mixed providers, stage publication, strict scans
and both inventories passed before the move.

### C01.2 Move convention and projection planning to lowering

Moved eight physical owners while retaining the existing invocation timing. Extended the route scanner to lowering and relocated live inventory references. All 256 static decisions, 174 route reasons and 1,752 live retirement sites remain accounted for. The baseline gate passed, including body visits, retained graph edits, checked overflow, signature and module equality.

### C01.3 Publish ordered demands with each symbolic body

Recorded the same settled occurrences alongside the old collector for comparison. Publication seals the sequence, reset detaches it, and ordinary bodies allocate no sequence. The new identity and write-after-publication tests passed. Baseline visit counts, signatures, verified IR, graph edits and inventories matched.

### C01.4 Bind published operations in occurrence order

Removed the parallel collector and all producer-side convention calls. Lowering consumes sealed operations, including lexical boundaries, without a second syntax walk. The baseline gate and retained capture edits passed. The temporary per-body invocation moves to the joined barrier next.

### C01.5 Settle generic plans after semantic publication

Lowering drains newly published bodies before receiver validation and export demand. Unused bodies get summaries without graph roots. Retained work survives a failed sibling. Body reset clears the summary while preserving the previous published ABI for comparison. Preparation publishes the terminal transfer proof, removing the recursive proof from physical replay. The baseline gate, standalone unused declaration, one exported definition with two imported bindings, mutually recursive methods and sibling recovery passed.

### C01.6 Verify retained convention changes and recovery

Five mixed edits and ten cast edits matched fresh builds. A same-signature body edit re-emitted only its defining file. Introducing an extra descriptor re-emitted both files while preparing just one body. Recovery restored original caller IR. Repeated joins preserve summary identity. At least five distinct mixed modules verified with opt-18. The baseline gate passed.

### C01.7 Resolve checked Integer delivery through physical bindings

The physical resolver now shares width restoration and conversion decisions across fixed and projected delivery. Checked stores retain the captured word. Native adapter fallback remains available for operations outside the word domain. The resolver, six ordinary/shared/explicit mixed cases, five retained edits and the baseline gate passed.

### C01.8 Validate the stage boundary

The action inventory moved from 32 pending to 24. All 15 M04 actions
are verified, including the new replay action. M05 still has one unrelated
action pending. See the [preparation guide](../../compiler/04_analyze/prepare/README.md)
and [lowering guide](../../compiler/05_backend/lowering/README.md).

#### Decision owners

The previous body worker began a physical candidate before visiting the
first statement. Semantic producers now publish ordered, borrowed references
to the existing nodes. Ordinary bodies retain only their existing facts.

```php
$syntax->settle_preparation($this->statement_visits, $this->expression_visits, $this->name_lookups,
	$target, $demands);
if ($generic) $dependencies?->publish_demands($syntax);
```

The program coordinator joins new bodies and templates. Lowering starts
a candidate, applies the sealed uses and finalizes a plan or records a
decline. A separate reachability pass resolves transitive requirements.
A decline does not authorize implicit specialization. Physical publication
compares against the previous ABI even after an invalidation.

```php
if ($contract && self::apply($fn, $demands, $contract, $failure))
	$summary = Generic_Routes::attempt(static fn() => $contract->summary($fn), $failure);
$fn->summarize_generic($summary, $failure);
```

Binding and interned-header eligibility still consult parameter modes,
receiver contracts and provider availability. Installed plans already
carry their convention. Existing candidate heuristics still distinguish
compact, collection and projected signatures. This pass changes when
authored conventions settle and who settles them. It does not search
every possible convention or expand source capabilities. The cost of the
new sequence is two parallel lists proportional to symbolic uses plus
one optional terminal proof. No second whole-body walk was added.

#### Verification

The 60 physical signatures and 12 inferred Unit LLVM module hashes matched
the starting branch. The integrated checkout passed prepared access,
physical ABI, resolver and physical qualification checks. Both strict
dependency scans passed across 516 PHP units and templates. The inventories
cover 256 static decisions, 174 route reasons and 1,791 live contract sites.
The staged compiler wired 3,484 declarations and methods.

The first default run found a test assuming unqualified source names.
The mixed edit fixture now derives both identities from the published entry
and checks the exact set of re-emitted sources. It passed with both
`main.phs` and `app/main.phs`. The 4,870 staged inputs matched by SHA-256
after that repair and before final documentation changes.

On dev002 all 16 supplementary checks passed in 1.59 seconds and all 52
on-demand shared and storage tests passed in 227.51 seconds. Five fresh
preparation probes reported medians of 0.643–0.661 ms and a process peak
of 21,709,072 bytes. These measurements include frontend collection and
publication for a small relay. They do not measure retained builds or
end-to-end performance. The prior M15 runs recorded 0.631–0.645 ms and
21,663,680 bytes. No performance gain is claimed.

All 19 initial slow defaults passed in isolation. Seven remained above
three seconds, the same suites as M15. Generic policy took 3.73 seconds,
projection effects 6.60, methods 6.35, ensure 3.89, generics 3.70,
loop 4.80 and roots 4.10. No thresholds or suite membership changed
for these tests.

The final 24-job rerun passed all 152 Runtime 2 SDK defaults in 13.81
seconds. Two additional tests crossing three seconds under load passed
individually in 1.42 and 1.87 seconds. This scope excludes retired
backends and unrelated repository targets.

#### Changes since ce185f387

Paired lines within zero-context hunks count as changes. Documentation
includes both inventories and their refreshed locations.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler and tooling | 848 | 208 | 393 |
| Tests and registration | 176 | 19 | 0 |
| Documentation and inventories | 287 | 1,330 | 2 |
