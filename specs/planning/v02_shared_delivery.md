# Shared result delivery and callable conventions

Doc Status: planning

Baseline is `codex/writable-projections` at `5f9e7cffd`. Follow the
[generic contract](../metaprogramming_contract.md) and
[EC08 evidence](v02_element_contract_retirement.md). Runtime 2 and LLVM 2
are the sole targets. Full qualification belongs on dev002. The native
compiler port remains on hold.

## Design

During ordinary preparation settle the destination, conversion and source
storage for each return independently. A closed owner has its ordinary ABI
even when an operand needs a descriptor. Publish the binding requirements
of synthesized calls, conversions and nested operations where they occur.
A result provider accumulated for another return proves nothing about the
current source. Merge compatible ABI requirements once per declaration.
Use ordinary transfer eligibility and cleanup for fixed results. A live
borrow needs acquisition, a pending return needs independent storage, and
relocation ends the source exactly once. Preserve ordering, alias identity,
guarded publication, frame limits and explicit specialization. Use the
existing syntax and traversal.

## Sequence and acceptance gates

Paths start at compiler/. P denotes 04_analyze/prepare, L denotes
05_backend/lowering, Q denotes tests/generic_operations. Record actual
observations below. Check output, diagnostic stage, LLVM verification and
shared versus explicit definitions for focused programs at each gate.

| Phase | Owners and change | Required evidence |
| --- | --- | --- |
| SG21 | P/{prepare,operation_requirements,storage_requirements,signature_requirements,record_projection}.php, L/{elements,returns,scalar_ir,calls}.php and 05_backend/named_record_return.php. Separate result ABI from owner initialization and use the settled source. | Q/shared_owner_returns.py with local literal, append, keyed and managed records. Both return orders and outcomes, stored data, terminal transfer and single retirement. |
| SG22 | P/{input_requirements,call_requirements}.php and L/{record_values,handlers,cleanup,returns}.php. Preserve ordinary acquisition and pending delivery across producers. | Parameter, field, call, branch, forwarding, early exit, discard, throw and cancelling finally. Verify selection once and caller preservation. |
| SG23 | P/{record_projection,generic_requirements,shared_generics}.php and L/{projection_binding,requirements,structured}.php. Separate nested fixed and symbolic provider demand. | Compare nested records and owners, managed siblings, nullable and result carriers with ordinary controls. Distinguish unsupported ordinary transports. |
| SG24 | P/{input_requirements,signature_requirements,call_requirements}.php, L/{callables,calls,scalar_ir}.php and 05_backend/emit_llvm_2. Resolve callable parameters and result independently of captures. | Symbolic inputs, outputs and both, distinct widths and binders, mixed calls and descriptor order. |
| SG25 | P/input_requirements.php, L/{callables,cleanup}.php and LLVM 2 environment ownership. Select lexical borrows, copied snapshots and owned descriptors separately. | Element, collection and row captures, storage and return, throw, release, scoped writes, illegal escape and readonly controls. |
| SG26 | Review all four requirement owners against the [decision inventory](v02_shared_delivery_inventory.md). Reconcile Q/{inventory,retirement_inventory}.py and compiler tool policies. | Classify duplicate admission, missing proof, missing provider, semantic restriction or optimization. Check both directions of nested dependence. |
| SG27 | Q/shared_edits.py and focused delivery fixtures, compiler/dependencies.php, CMakeLists.txt. | Compare retained/fresh body and layout changes, removal, failure and restoration. Verify mixed and reordered binders, output, IR, definitions, strict inventories, cost and prior pending-result and NG controls. |

## Baseline

Nineteen three-mode comparisons ran locally. All 38 ordinary and explicit
controls executed. Eight shared programs executed correctly, eight declined
with `element.owner_return`, two with `element.callback_signature`, and one
accepted mixed return order produced incorrect data and aborted during cleanup.
A concrete identity helper worked for the named vector at potential copy cost.
A concrete closure returning an integer works when conversion is intended.

The [NG inventory](v02_storage_effects_ng.md) records conservative default
observers separately. Historical GC15 narrow references, specialized-child
adapters, suspending handlers, scratch budgets and metadata ownership need
current evidence before separate scheduling. Retired backend findings and
the broader native readiness backlog are outside this pass.

## SG21 and SG22 evidence

The ordinary storage predicate now applies to closed collection results and
value parameters. Preparation submits each return against the function's
declared destination. Only projected results publish a result owner provider.
The ordinary return path retains its existing last-use relocation, acquisition
and pending-result rules. A temporary field uses its prepared access policy.

All 14 SG21 and eight SG22 programs executed in all three modes. Each return
order produced 7|9 with one shared definition. Field selection produced GD7.
The parameter result stayed 7 after changing the original to 8. The caller
kept its old value after both failure and cancellation. Nine ownership cases
passed Valgrind, including both return orders, managed records, selected
fields and cancelled results. All nine shared pending controls passed.

A discarded record initially produced a reference to an undefined output
address even though fresh and retained files agreed. Direct delivery now
uses scoped record storage for that physical convention. All 15 retained
edits matched fresh builds, including two diagnostic edits, deletion and
repair. LLVM verification passed on 16 distinct modules. The discarded
managed result retired before the next statement. Both strict dependency
scans, 60 prior conventions, style and the source inventories passed.
The pre-change relay probe measured 1.197 ms and 20,880,824 peak bytes.

## SG23 through SG25 evidence

The [composed result cases](../../compiler/tests/generic_operations/shared_composed_returns.py)
cover concrete and open nested owners. Preparation publishes the destination
for each symbolic result field by declaration position. A projected value
argument may assemble split fields in private storage. Each acquired field
has a guard until the aggregate takes over. A writable reference still
requires the original address. Keyed and positional literals publish the
requirements of their synthesized initializer calls. Checked fixed results
use the source declaration when resolving the generic body.

The [entry cases](../../compiler/tests/generic_operations/shared_callable_entries.py)
vary parameter, result and capture independently. The lambda publishes
providers for symbolic slots on its existing node. A mutable parameter
receives the caller's storage descriptor at invocation. Two aliases to one
int16 changed together. Swapping byte and int16 across calls retained one
shared body and two definitions in the explicit control.

The [collection cases](../../compiler/tests/generic_operations/shared_collection_captures.py)
and [row cases](../../compiler/tests/generic_operations/shared_environments.py)
distinguish a snapshot at creation from a scoped borrow. A split row lends
or acquires each field in declaration order. The borrowed update survived
a throw and the caller observed 3. A narrow row also stored 3. A fixed
field in a scalar-only row returned 7 in all modes. Captured managed text
remained readable. Copying a field cannot substitute for a borrowed row.

The [owned cases](../../compiler/tests/generic_operations/shared_owned_captures.py)
and [multiple captures](../../compiler/tests/generic_operations/shared_multi_captures.py)
exercise returning, copying and storing closures on a shared object. A
closed shared parameter now borrows its original address or retains an
independent handle for a value argument. Opaque captures occupy aligned
storage in the environment allocation. The immutable operation table has
static lifetime. A null descriptor marks an unconstructed field. Successful
acquisition publishes its descriptor and final release retires initialized
fields in reverse order. Integer captures retain their bounded word path.
Forcing failure at the first and second acquisitions in private copies of
the emitted IR produced D1allocation_failed and D3D2D1allocation_failed
respectively. Both exited 1 and passed Valgrind. These are manual probes.

## SG26 and SG27 verification

The [decision inventory](v02_shared_delivery_inventory.md) covers 48 methods.
It identifies remaining syntax dependencies separately from confirmed failures.
The following focused checks ran locally with the staged Runtime 2 SDK and
LLVM 2 during the pass. Each comparison checks execution and output or the
expected preparation diagnostic. Successful probes verify IR and count
actual probe definitions. Counts include ordinary, shared and explicit modes.

| Comparison group | Checks | Executed | Expected rejection |
| --- | ---: | ---: | ---: |
| Owner results | 66 | 66 | 0 |
| Composed returns | 66 | 64 | 2 |
| Callable entries | 42 | 42 | 0 |
| Collection captures | 36 | 27 | 9 |
| Owned captures | 18 | 18 | 0 |
| Multiple captures | 15 | 15 | 0 |
| Row captures, record group | 27 | 27 | 0 |
| Total | 270 | 259 | 11 |

The nine collection negatives preserve readonly, by-value immutability and
borrow escape diagnostics. Selected Valgrind checks included eight composed
results, 18 collection captures, 15 multiple captures and six additional
shared field and row cases. The latter covered a throw, managed text, a
fixed field, a narrow update and direct and saved closure publication.

Run the two retained sequences with the staged SDK in the repository root.

```sh
python3 -B compiler/tests/generic_operations/shared_edits.py delivery --sdk "$sdk"
python3 -B compiler/tests/generic_operations/shared_edits.py callable --sdk "$sdk"
```

Each matched fresh compilation across 15 edits. They verified 16 and 11
distinct LLVM modules respectively, including demand removal and repair,
changed layouts, captures and descriptor order. Isolated runs took 2.61 s
and 2.47 s. Prior pending, capture, owner, result, graph and policy edits
passed, as did the cancelled-text heap check. The 16 transitive effect
edits, transitive calls and nested statements passed. Other controls included
28 shared signatures, 20 parameter cases, nine pending cases, shared layouts,
mixed providers, scratch bounds and 651 Integer calculation results.

Both strict dependency scans checked 467 units without migration sites or
errors. Inventories accounted for 182 static decisions, 173 route reasons,
1,524 live and 345 retired entries. Style checked 722 PHP files. All 60
prior convention samples matched byte for byte. Two alternating runs of
the 51-sample preparation_cost.php relay gave baseline medians of 1.011 and
1.019 ms and changed medians of 1.005 and 1.011 ms. Process peak increased
from 20,880,824 to 20,918,280 bytes. This small frontend probe establishes
no end-to-end speedup. Full qualification remains for dev002.

## Confirmed boundaries and workarounds

* Type resolution in types/resolution.php still rejects a declared
  `?vector<T>` or `result<vector<T>>` in both generic modes. A symbolic
  payload needs carrier copy and retirement providers. The fixed forms
  `?vector<int>` and `result<vector<int>>` passed. Where appropriate,
  return `vector<T>` directly and communicate absence separately.
* Input_Requirements::environment declines a defaulted symbolic entry such
  as `$f=fn(int $ignored=0):T=>$z;` with element.callback_signature.
  Removing the default and calling `$f(0)` passed. The new entry convention
  is for inferred lexical calls. Escaping environments were qualified with
  concrete callable signatures. A borrowed environment cannot escape.
* With `hash<T,string> &$a` and T constrained to Integer, `$a["k"]++;`
  fails in Storage_Requirements::indexed_update during shared preparation
  even outside a closure. The keyed read and write lack a paired update
  proof. For the tested existing constant key, `$z=$a["k"]; $z++; $a["k"]=$z;`
  stored 3 in all modes. Bind a computed key once. This test makes no
  promise about missing-key insertion or concurrent mutation.
* With `Row<T> &$r` holding a value and a string, a lexical body containing
  `$a vector<Row<T>>=[$r]; return (int)$a[0]->value;` still fails shared
  preparation in Input_Requirements::owner_literal with element.owner_literal.
  Ordinary and explicit modes passed. Direct `fn():int=>(int)$r->value`
  works for this read. It does not construct an independent vector.

The latter two are additional probes. Keep them separate from the closed
return and lexical capture regressions. Callback views, implicit adapters,
unqualified narrow references and the broader debt listed in the baseline
remain separate work. The native port stays on hold.
