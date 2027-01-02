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
