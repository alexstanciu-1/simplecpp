# R2-10 · Generic collection factories and managed return delivery

Doc Status: planning

Baseline [R2-9](runtime_2_r29_results.md), commit `2226727d2`. Audit only. The existing opt-in collections source resolves vector to an applied RuntimeVector record. The production provider is unchanged.

## Reproduction and observations

Focused local PHS probes in a staged R2-9 installation used Clang -O1, runtime_2 and runtime_sources containing collections. Counts distinguish owned fn_g definitions from ordinary concrete generic bodies. Diagnostic tracing in a disposable copy recorded early exits during preparation. The first failing operation does not prove that later operations work.

```php
function wrap<T>(T $x):vector<T> {
    $a vector<T>;
    $a[]=$x;
    return $a;
}
```

| Probe | Observed |
|---|---|
| wrap with 4 and a 26-byte string in the same unit | Correct values, two concrete factory bodies |
| wrap with vector of int, then mutate the input | Returned 5 independently, concrete |
| wrap with a record containing a string | Returned abc, concrete |
| Relay through wrap | Returned 8, both relay and factory concrete |
| Return a const vector parameter by value, then mutate original | Independent result, concrete |
| Return a nonempty literal directly | Returned 1, concrete |
| Empty factory, second binder as result element, record method building a vector | Correct, concrete |
| Change local declaration to explicit empty literal | Unsupported lowered_owner_construct for wrap, nested and record inputs, empty factory and record methods. Two-binder example remained concrete |
| Whole-value identity with T bound to vector of int | One shared identity body, printed 3 |
| Assignment from a factory reading destination element | Preserved long string on ordinary concrete path |
| Clear source in finally after selecting return | Returned count 1 on concrete path |
| Fail in finally after selecting heap-string collection | Old destination remained visible, division_by_zero, exit 1. Focused ASan and leak check produced no sanitizer diagnostic |

## Where the paths diverge

1. [Free binding](../../../compiler/04_analyze/prepare/generics.php#L309) stopped at line 363 for int and string, 325 for nested vector and record, and 349 for the const-vector parameter. The symbolic query at line 776 walks native dense and hash types and binders. It does not traverse applied record arguments. Recursive substitution already takes scope and dependency watches for methods at line 170. The free request has those inputs at line 488. A rejected lightweight binding can still share a body through the later demand at line 600. Measure signature instances and implementation bodies separately.
2. [Element observation](../../../compiler/04_analyze/prepare/element_contract.php#L391) requires an explicit empty collection initializer for an owned collection local. Tracing a factory method confirmed rejection here. Lines 432–434 accept an initialized local return only. Reuse prepared default construction evidence. An absent initializer alone cannot prove a live owner. The older vector_output path concerns native vectors and does not explain the applied-record failure.
3. [Record projection](../../../compiler/04_analyze/prepare/record_projection.php#L190) already requests an independent result initializer and qualifies owner fields. [Physical storage](../../../compiler/types/physical_storage.php#L107) limits offsets to published compact buffer owners. [Local lowering](../../../compiler/05_backend/lowering/function.php#L427) creates a guarded slot and projects fields. [Return lowering](../../../compiler/05_backend/lowering/returns.php#L37) transfers a local into fresh output. Preserve this distinction from copying a borrow.
4. [LLVM 2 operations](../../../compiler/05_backend/emit_llvm_2/renderer.php#L355) only initialize source-less sequence owners. The shared record path also needs element owner initialization, field addresses from lowered_owner_member and consuming delivery. [Descriptor binding](../../../compiler/05_backend/lowering/scalar_ir.php#L519) requests init_ while [LLVM 2](../../../compiler/05_backend/emit_llvm_2/descriptors.php#L37) resolves element and buffer projections. The latter gaps follow from inspection. The old emitter's per-type initializer calls scpp_record_move. Do not import it.
5. The shared signature already carries a final output address and returns failure status. Concrete record functions put the result address first. Keep both conventions behind existing call interfaces. Use [recursive composition](../../../compiler/05_backend/emit_llvm_2/composition.php), descriptor retirement and existing [pending return rules](../../exceptions_v0_2.md#L135). A returned value is selected before finally. A later failure discards it without replacing the caller's live destination.

## Proposed stages

1. Qualify compact owner initialization and transfer through existing projections. Resolve initialization as descriptor context in LLVM 2, share a physical operation, use validated offsets, restore transferred sources to empty and preserve capacity. Do not assume every Element is zero-initializable or relocatable by bytes. Checkpoint one requires explicit empty factories and method producers, no concrete helpers per element and safe rejection of unknown layouts.
2. Unify equivalent prepared default and empty local facts. Reuse scoped applied substitution, binder identities, dependency watches and demand propagation for free functions, methods and forwarding. Count bodies, bindings and fallback signatures separately. Checkpoint two covers reordered binders, direct and relayed outputs, nested elements, records, handles and strings.
3. Route fresh calls, literals and borrowed returns through existing construction, acquisition and cleanup. Forward directly only into unobservable fresh slots with no outstanding failure or alias obligation. Otherwise stage the result. Test repeated self-reads, reallocation, branch selection, finally reading or changing the source, failing cleanup, allocation failure and final release. Keep unsupported shared control flow on the safe existing route and report it.
4. Run integrated runtime_2 verification on dev002, including sanitizers, injected failures, incremental edits to fields and factory bodies, clean IR equivalence, dependencies, counts, allocation and timing comparisons. Include the R2-9 controls. Keep the 24-byte fixed temporary limit separate from caller-owned output size. Hash publication, arbitrary scratch, installed generic ABI expansion and production switching remain separate decisions.
