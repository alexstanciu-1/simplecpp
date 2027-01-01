# SG35–SG42 operation selection and expression delivery

Doc Status: planning

Use codex/writable-projections at 490bc1a8d, preserving SG28 through
SG34 and subsequent fixture fixes. See the [previous qualification](v02_shared_input_conventions.md),
[generic contract](../metaprogramming_contract.md) and
[evaluation rules](../expression_evaluation.md). PHS, Runtime 2 and
LLVM 2 only. The native port and oversized hash staging remain separate.

## Approach

Collect requirements as ordinary operations are prepared. A candidate
convention must represent every demanded binder and preserve every source
argument's evaluation, conversion, ownership and cleanup. An omitted place
does not omit these obligations. Reuse prepared decisions for values,
addresses and selected destinations. Preserve direct construction, live
borrows, explicit specialization and the existing publication boundary.
Do not add a second body traversal.

## Sequence and gates

Paths start in compiler/. P is 04_analyze/prepare, L is 05_backend/lowering
and Q is tests/generic_operations. Verify each step before the next.

| Step | Decision owners | Verification |
| --- | --- | --- |
| SG35 | Q/shared_equality_conventions.py, P/signature_requirements.php, record_projection.php and operation_requirements.php | Freeze ordinary, shared and explicit observations, initial convention, binder requirements, lifetime, first failure and IR. Separate probes from confirmed differences. |
| SG36 | P/signature_requirements.php, record_projection.php, input_requirements.php and shared_generics.php | Qualify narrow conventions against operation needs. Compare true and false, references, unrelated inputs, binder order, callback and receiver variants. Keep copy and equality independent. |
| SG37 | P/record_projection.php, L/function.php, field_places.php and calls.php | Keep fixed results ordinary. Exercise zero, one and several places, repeated fields, forwarding, lexical calls and drops. Preserve the vector in the 7:1 and 2:1 controls. |
| SG38 | Preparation and L/expressions.php, calls.php, selection.php and collections.php | Trace representation, conversions, borrowing, temporary lifetime, destination and cleanup. Merge duplicate decisions with evidence. |
| SG39 | Q delivery comparisons and identified producers | Compare equivalent named and inline returns, arguments, receivers, selected arms, captures, stores and discarded results. Check order, direct construction and ownership. |
| SG40 | P/storage_requirements.php, L/collections.php and selected destinations | Share read, compute and write decisions. Verify the 33 hash control, computed keys, inactive arms, prior value, missing keys, invalidation and insertion. Never reacquire an invalid interior borrow. |
| SG41 | Q lifetime, rejection and retained edit tests | Check partial failure, early returns, exact drops, missing capabilities, readonly and escapes. Compare failure, deletion and recovery with fresh builds. |
| SG42 | Root CMakeLists.txt, Q comparisons, policies and inventories | Run focused local checks, supported default suite and long matrices on dev002 at 24 jobs. Verify emitted LLVM, actual definitions, diagnostics, output and cleanup. Report rules removed, remaining checks and a new composition. |

## SG35 baseline

For same returning x === y with C constrained only to Equatable,
both value parameters and const-reference parameters gave the following
results on the staged compiler. The integer calls compare 3 with 3 and 4.

| Inputs | First divergence in preparation | Observable result |
| --- | --- | --- |
| C, C | Single binder summary requires supports_value_copy before considering the comparison | element.copy_binding |
| int, C, C | A fixed parameter selects projected places. C requests its value and equality providers | truefalse, opt-18 verified, d0 eq0 p0 p1 p2 out |
| A, C, C | Boolean result with multiple binders has no single element selected in begin | element.no_element |

The comparison itself permits strict identity for the same binder.
Equatable grants no copy, loose equality, ordering or hashing. A source
argument passed by value still needs a transfer strategy. Test caller
delivery separately from operations inside the body. An unused A has
its own implicit Element contract.

Across the 15 baseline cases, ordinary and explicit controls matched
all expectations. Shared failed 11 legal cases. Two fixed-prefix programs
and both semantic negatives passed. A comparison between different
symbolic binders remains illegal even when both are later bound to int.
A second baseline gap surfaced during inventory. Selecting a vector
local with a conditional in a nullable or checked vector return can
reach an invalid field read in lowering. Treat this as the first SG38
delivery case and retain the equivalent two-return control.

## SG36 decisions

Keep a compact copy worker when it can represent its binder's operations.
An independent equality provider or an unavailable compact copy contract
uses projected inputs. The prepared binary operation requests equality
for the actual binder. No constraints were added to Equatable. The caller
can supply an integer value directly. Forwarding an existing symbolic
value by value needs Copyable, while forwarding a const reference does
not. A closed receiver with open method arguments still needs those
providers. Both preparation and lowering consult ordinary_receiver.
Lexical input transport checks mode and copy requirements separately
from the body comparison. The worker receives the equality descriptor.

All 84 comparisons passed across focused runs. They include free calls,
methods, closures, explicit controls, managed text, missing copy and
cross-binder negatives. The original 60 physical signatures matched.
The shared layouts, semantic, requirement, Integer guarantee and mixed
binder edit checks passed.

## SG37 findings

The 7:1 and 2:1 controls preserved the vector, including a fixed helper,
lexical scalar calculation, reversed relay and extra string and byte
inputs. The 21 shared input cases, 18 argument cases, member suite,
nine pending cases and retained input edits passed.

A more serious divergence first appeared in lowering. With a managed
data row and an identity function declared to return its binder,
`$row=$rows[0];$out=id<Row<T>>($row);` supplied a null result address.
LLVM verification succeeded but execution faulted. The callee writes one
whole value even when the caller uses separate fields. record_projection
now identifies that result contract and the canonical indexed row.
The caller supplies one guarded destination, then projects demanded
fields through descriptor offsets. Split arguments charge one scratch
slot per copied field. Selected rows construct their fields lazily.
All 16 shared row checks passed definition and destination assertions,
LLVM verification, execution and Valgrind, including tag replacement.

## SG38 decision inventory

| Owner | Decision retained | Duplicate or missing decision |
| --- | --- | --- |
| P/prepare.php, input_requirements.php | Prepare each condition and lazy operand with its own conversion and published inputs | A whole parameter delivered by a selected arm needs the same owner read as direct delivery. |
| P/storage_requirements.php | Request construction, copy providers and scratch for the destination | Local and return paths independently recognized direct owner producers. |
| L/expressions.php, selection.php | Evaluate scalar values and branch on the prepared selector once | Selected arms must inherit the destination and their prepared conversions. |
| L/calls.php, field_places.php | Bind addresses and direct results through the chosen signature | A whole row can feed projected fields without changing the callee ABI. |
| L/collections.php, elements.php | Resolve slots, widths, descriptors and guarded acquisition | Value snapshots cannot stand in for live borrows. |
| L/returns.php, optional_records.php | Preserve pending state through finalizers | Projected payload construction was only available at the outer return, leaving nested arms to copy compact headers as ordinary record fields. |

## SG38 and SG39 results

Lowering now uses the fresh carrier initializer at every selected arm.
It handles a transferred payload, a literal with guarded construction,
an acquired value and a direct carrier call. Replacement of a live
carrier retains its own retirement rules. The same owner source decision
serves projected initialization and return. A terminal local can still
transfer its headers. A pending return preserves the original through
the finalizer. A parameter must survive a copy and is never consumed.

With `$a vector<T>=[$z];$b vector<T>=[(T)8];`, the expression
`return choose((int)$z)?$a:$b;` previously failed in ordinary field
copying with an unknown word0 for both ?vector<T> and result<vector<T>>.
A plain vector result or named selection failed earlier in preparation.
The 31 shared delivery cases now match their controls, including match,
lazy calls, managed text, mutable caller state after a borrowed input,
and the exact nullable destructor trace `SD8SD2|2|8D8D2`. Both managed
checks passed Valgrind. Fixed results still use ordinary layout.

Preparing a whole row only at a top-level return or argument missed
the offsets for arms of a selection. Publishing the same requirements
at value delivery also covers local initialization and replacement.
For example, the following composes an indexed read, a shared call,
a conditional and a projected return.

```php
data struct Row<X> {public X $value;public string $tag;}
function id<X>(X $x):X where X:Element {return $x;}
function pick<T>(bool $flag,vector<Row<T>> &$rows):Row<T> where T:Integer {
    return $flag?id<Row<T>>($rows[0]):$rows[1];
}
```

All 25 focused shared row cases passed, including a byte binding.
A split initializer replacing a whole row builds a guarded independent
row before committing the replacement. The identity and replacement
checks also passed Valgrind. The existing member, call, capture, temporary
owner, discarded result, pending result and failure cases remain controls.

## SG40 and SG41 results

Scalar provider statements, native integer statements and subword
updates now use indexed_write_value like consumed updates. This removes
independent read, calculation and commit sequences. indexed_word_destination
retains provider-specific address, width, probe and presence checks.
Boxed values and text require guarded destinations. Coalescing insertion
and stable interior references retain distinct lifetime rules.

The 11 new operations and five existing keyed controls passed in each
mode. The calculated update printed `SKR9|SOR15|9|15`. An absent entry
skipped the RHS and removal during the RHS failed the replacement
check. An invalidating interior borrow remained a preparation error.
Six shared update traces passed Valgrind. The 33 control still returns
and stores 3. No new rewrite of the selector or hidden specialization
was required.

The unchanged caller fixture now exercises provider order, missing
equality, restoration, a whole-row call, conditional fields, selected
nullable delivery and recovery. The original 16 edits verified 12
distinct LLVM units and the new seven verified ten independently.
Combined execution took 3.78 to 4.09 seconds in isolation. Two default
checks retain both histories with local times of 2.77 and 1.80 seconds.

## Boundaries

- Equatable alone cannot copy an existing symbolic value into a new
  by-value callback input. Borrow through a const reference or require
  Copyable when copying is part of the operation.
- A raw literal such as `return [$z];` in a result<vector<T>> context
  lacks the ordinary collection initialization capability. Use
  `$items vector<T>=[$z];return $items;`. A checked vector of managed
  objects also requires a published carrier. Managed strings are covered.
- Compact single-receiver and callback conventions still select their
  own ABI. The first parameter has meaning in the single-receiver ABI.
  Projected signatures keep explicit source positions. This pass retains
  the compact optimization where its obligations fit.
- The 4,120-byte RuntimeHash provider, unrelated method-name collision
  in the separate standalone runner and native port remain separate.

## SG42 qualification

The baseline is 490bc1a8d. Focused preparation samples using
Q/preparation_cost.php took a median 1.279 ms before and 1.238 ms after.
Process peak rose from 20,956,024 to 20,967,408 bytes. Five dev002
medians under matrix load ranged from 0.737 to 1.155 ms. These are
frontend samples. No end-to-end speedup is inferred. All 60 earlier
physical signatures matched byte for byte.

Both strict local dependency scans covered 467 units with zero migration
sites and errors. The ledgers account for 194 static decisions, 173 route
reasons, 1,599 live sites and 354 retired sites. PHP style covered 723
files. The updated policy entries document physical row access, producer
dispatch and lexical providers. The inventories track decisions separately
from execution tests.

Seven additional shared exception probes passed Valgrind. The two
throwing owner selections preserved the caller and produced
`SD8SD9D3stop|2D2`. A managed first field followed by a throwing
second initializer left the original row intact. This last case now has
a permanent comparison named partial in Q/shared_row_delivery.py.
It passed all three modes locally and separately on dev002 after the
initial 25-case row matrix. The final row fixture has 26 cases.

On dev002 use the default preset with PHP 8.5 and the host flag override
from SG34. Publish scpp_runtime2_sdk, then select the default tests whose
commands use that SDK. All 129 passed at 24 jobs, followed by all 15
additional generic, policy and scanner checks. This scope excludes the
retired backends and the independent standalone runner.

All 39 on-demand shared and storage suites passed at 24 jobs in
143.64 seconds. These include the general comparison suite, the four
new matrices and the SG28–34 regressions. The four new fixtures cover
288 comparisons across ordinary, shared and explicit modes including
the three separate partial-construction checks.
