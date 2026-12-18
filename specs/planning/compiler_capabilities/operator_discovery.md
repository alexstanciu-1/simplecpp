# Composition 2.1 — Operator capability discovery

Doc Status: planning

Baseline audit of `8067b01ed`. See [OD1–OD8 results](#od1od8-results) for the subsequent changes. The [baseline](baseline.md) separates language policy, preparation and physical execution. The [generic contract](../../type_use_modifiers.md) describes Equatable through same-type strict identity. This review covers how to discover an operation. Conversion policy, exhaustive operator conformance and new source permissions remain separate decisions.

## Where the answer comes from

| Stage | Current responsibility | Finding |
|---|---|---|
| Parsing | [Binary identities and compound mapping](../../../compiler/03_parse/structures/expressions.php#L7) | 30 semantic binary identities. Keep spelling, precedence, chaining and flavor distinct from operand legality. |
| Binding | [Generic promises](../../../compiler/04_analyze/prepare/generics.php#L42), nominal identities and selected module publication | A symbolic parameter promises same-type strict identity through Equatable. The [concrete check](../../../compiler/04_analyze/prepare/generics.php#L296) explicitly recognizes shared owners and otherwise queries binary_result. |
| Metadata and generation | [Runtime catalog](../../../runtime/metadata/runtime.json), [promotion families](../../../tools/api_generator/php/compiler_families.php#L311), [generated operator methods](../../../tools/api_generator/php/render_compiler.php#L1500) | Generated binary_result covers direct rules including selected cross-type identity and shift cases. Numeric promotion is already a reusable type-only calculation. Generated prepare_binary also applies expression-specific cases. Flavor permission is a separate check. |
| Preparation | [Binary routing](../../../compiler/04_analyze/prepare/prepare.php#L2798), [base admission](../../../compiler/types/definition.php#L1316), [carrier participation](../../../compiler/types/carrier.php#L225) | Lazy evaluation, result projection, coalescing, membership, owner identity, peer comparisons and boxes can decide the operation before ordinary left-side dispatch. The right operand can be the provider. |
| Writable destinations | [Compound preparation](../../../compiler/03_parse/structures/common.php#L604) and [updates](../../../compiler/03_parse/structures/common.php#L729) | Read access, left and right projection, calculation, destination permissions and write-back are distinct. A binary operation alone cannot authorize mutation. |
| Lowering and emission | [Settled facts](../../../compiler/03_parse/structures/expressions.php#L261), [branch lowering](../../../compiler/05_backend/lowering/selection.php), [numeric lowering](../../../compiler/05_backend/lowering/numeric.php) | Preserve result, execution, conversions, observation strategy and effects. A positive answer about type support alone cannot drive emission. |

## Family inventory

| Family | Discovery boundary |
|---|---|
| Signed and unsigned integers, byte, floating | Direct generated rules, promotion, execution and update queries. Keep uint64 compatibility separate from arithmetic. |
| Boolean, null, void, never | Boolean equality and truth, null identity and absence tests. Void provides no operand and never affects control flow. |
| Strings and builders | String concatenation has flavor permissions, comparison uses byte semantics. Builders expose methods and runtime calls. Their storage and text output grant no ordinary addition. |
| Integer-backed and payload enums | Nominal peers gate integer ordering before delegating to integer execution. Payload enums have separate case and binding rules. |
| Structs and inline classes | Inline truth is separate from equality. No implicit memberwise identity derived from copying or storage. |
| Shared classes, shared, unique, weak | Strong owners observe the handle for truth and null checks. Shared peers use allocation identity. Unique rejects peer equality. Weak access needs its own operations. |
| Nullable | Peer comparison, null observation, lazy selection and checked payload operation are distinct. An operator on T does not itself describe absence. |
| All three result protocols | Decide success, failure and sentinel participation first. Delegate ordinary payload operations after projection. Preserve restrictions on whole-result use. |
| Mixed and dynamic | Boxed preparation and generated domain rules cooperate. Runtime kind checks remain separate. |
| Vectors, hashes, fixed arrays, segments and position indexes | Membership, key lookup, indexing and mutation ask different receiver capabilities. Python membership dispatches on the right. PHP in_array also requires matching scalar equality and value traversal. |
| Exception and imported providers | Presence, specific methods and explicitly published operations. A native representation or a copy recipe supplies no equality promise. |
| Callback views and owning callables | Call signature and condition admission are independent. The sampled owning function supports a condition while the callback view does not. |
| Generators, async and worker boundaries | Traversal, suspension, delivery and thread access are separate. Discover ordinary payload operations at the use of the delivered value. |
| Generic parameters and applications | Check only the binder promise symbolically. Validate concrete operations after substitution. Distinguish shared identity, checked payload access and whole-value identity. |

## Focused evidence

Local PHP-flavor preparation, general API plus numeric, JSON and filesystem. For each type T use two value parameters and assign the expression to a fresh inferred local. Compare each outcome with the raw same-type binary_result query. Also prepare a condition and inspect the generic equality predicate separately. Temporary probes only.

The 37 samples were int, int8, int16, int32, byte, uint16, uint32, uint64, float, bool, string, both builders, integer and payload enums, struct S, class C, value of C, shared, unique and weak S, nullable int, float, bool, string and S, both Exception spellings, mixed, dynamic, vector of int, hash of int with string keys, callback and owning function returning int, json_document, json_pull_reader and file_stamp.

| Five operators per type, strict identity, equality, less-than, addition and concatenation | Cases |
|---|---:|
| Both admit | 47 |
| Both decline | 119 |
| Preparation admits through other rules | 18 |
| Raw rule exists but PHP spelling rejects | 1 |

The 18 comprise four shared identity/equality cases and 14 nullable cases. The reverse case is string addition. PHP uses the dot spelling. These 19 differences demonstrate different query scopes. They do not establish 19 bugs. Separately, int + float, float + int, int8 + int, nullable int + int and nullable int + float all prepared despite no raw direct rule. String + int rejected.

A second probe compared direct strict identity with a generic Copyable, Equatable function on 11 shapes. Int, integer enum, class and shared struct emitted both forms on both targets. Nullable int, bool and string emitted direct comparisons on both but failed the generic Equatable requirement. Plain struct, inline class, weak and unique rejected both forms, with unique failing Copyable first. All three result protocols with int and nullable int emitted addition on both targets. These are preparation and emission checks. No execution, linking or performance claims. The other families above include code inspection.

## Proposed order for discussion

The [PHP state-preserving comparison contract](../../expression_evaluation.md#state-preserving-carrier-comparisons--2026-10-27) treats two absences as equal, one absence as unequal, and compares two present payloads through their own comparator. Ordering instead requires checked extraction. Recommend allowing Equatable for a nullable when the whole-value strict comparator exists in the generic body's flavor, with no change to other operators. Check spelling and flavor at the declaration and substitution boundaries before extending this beyond PHP. The older failure-comparison text near line 342 disagrees with the later structured-result rule. Reconcile it against [the result contract](../../error_values_and_take.md#php-result-operations) before deriving comparison tests.

1. Preserve the observed source boundary and record independent expectations for direct rules, expression admission and generic promises. Decide separately whether nullable strict equality should satisfy Equatable, including absence and failure behavior.
2. Start with same-type strict identity. Let the type or existing family supply the comparison semantics. Use one answer in ordinary preparation and generic validation where the requested semantics match. Keep syntax and flow checks in preparation.
3. Reuse direct rules and numeric promotion for ordinary eager binary operations. Preserve operand order, promotions and checked conversion contexts. Compare generated and handwritten branches separately.
4. Audit unary and update discovery, compound write-back, truth and lazy selection, and receiver-provided operations as distinct consumers. Reuse calculation facts without widening destination permissions.
5. Verify the four flavors, symbolic and concrete forms, invalidation after edits, grouped execution on both targets and compilation cost. Keep only the grouped tests and their generator. Avoid new per-expression allocations or a type-pair table unless measurements justify them.

Do not infer generic equality solely from the existence of some legal comparison. In particular, comparing against null, extracting a payload and comparing two whole values answer different questions.

## OD1–OD8 results

Against the audit baseline on 2026-12-18. The [expression contract](../../expression_evaluation.md) and [generic contract](../../type_use_modifiers.md) were updated before implementation. The only new source admission is nullable Equatable when strict comparison observes the whole value in the declaration flavor. Existing PHP structured-result failures still throw.

| Slice | Implemented boundary |
|---|---|
| OD1 | Independent family expectations and baseline comparison of prepared operations. |
| OD2 | The canonical type answers same-type strict identity. Shared handles use their existing allocation identity rule. Generic binding no longer identifies shared records itself. |
| OD3 | Ordinary and generic nullable comparisons validate the same peer binding. Explicit and inferred calls, records and methods check the declaration flavor. Absence, false, zero, empty text and unequal present payloads remain distinct. |
| OD4 | Shared eager calculation handles direct results, generated promotion, execution and operand conversions. Sparse directional permissions stay explicit. |
| OD5 | Generated unary result queries and scalar truth permissions feed shared preparation. String truth retains its own behavior. |
| OD6 | Writable calculations independently require compound permission and write-back. Generated update permissions select a shared spelling trait. |
| OD7 | Logical operands project once. Coalescing asks the carrier for its result. Python membership asks the receiver about the needle. Evaluation order and lazy control remain in preparation. |
| OD8 | Removed duplicated handlers and registry settlement, tested partial metadata removal and compared both targets. No new AST fields, runtime tables or ABI changes. |

### Verification on dev002

- [Grouped fixtures](../../../compiler/tests/compiler_capabilities/operator_discovery/run.sh) passed C++ and LLVM with Clang 18 at -O0 and -O2. The PHP entry calls C++, JS and Python source units. ASan and UBSan cover compiled C++ code. LLVM bodies receive the address sanitizer attribute. Linked runtime archives were reused. Nine edits per target compare resident output with fresh builds, retain the last publication after rejection and check no-op reuse.
- [Independent admission matrix](../../../compiler/tests/compiler_capabilities/operator_discovery/matrix.php) with numeric, JSON and filesystem published passed 222 checks across 37 types, 89 accepted and 133 rejected. Generator tests also passed locally, including asymmetric promotion and permission removal.
- The temporary differential sweep used the ordered square of int, int8, int16, int32, byte, uint16, uint32, float, bool, string and nullable int, float, bool and string. It checked 21 binary operations and 12 compounds per pair. All 2,742 accepted fact tuples and 3,726 rejections matched. Tuples include execution and both conversions plus result and numeric strategy for expressions or final conversion for compound writes.
- All 3,427 existing field, replacement, control, class, reset and formation observations matched, including two known reset lowering failures. Default CTest with 24 jobs passed 962/990 with the same 28 failing test names as baseline. The local mechanical style comparison had the same 376 findings after line normalization.
- A separate Python probe with `2 in items` for `vector<int>` reached unsupported scalar lowering on both emitters before and after OD. Keep this for collection lowering. The grouped program exercises boxed key membership. Two sources sharing a stem also collided in C++ emission during fixture development, so the two join fixtures have distinct names.

### Dispatch and size

PHP token counts include if, elseif and non-default match arms, counting grouped labels once. They exclude ternaries, switch cases, enum cases, test code and PHP embedded in generator strings. Scope is the ten changed compiler implementation files, three generator files and all 37 generated type files under the same publication.

| Scope | Before | After | Change |
|---|---:|---:|---:|
| Handwritten compiler | 1,624 | 1,633 | +9 |
| Generator logic | 249 | 244 | −5 |
| Generated type code | 2,190 | 1,997 | −193 |

The compiler gained seven conditional branches and two update spelling arms. Its instanceof count fell by three. The new shared checks handle promotion, unary and condition validation, writable permissions and receiver diagnostics. The generated reduction comprises 53 conditions and 140 match arms. Eight copies each of binary, compound, unary and update handlers, nine scalar condition handlers and two registry settlement helpers disappeared. Eight unary result queries were added. Generated type code fell from 17,622 to 17,087 lines and from 833,589 to 809,445 bytes. The two sparse mixed true-division directions still reference concrete types in the registry.

### Measurement

Twelve alternating builds per variant on dev002, single job, Clang 18 C++23 libc++, -O2 -g0, mold, no PCH or compile cache. Reused the caller object and runtime, JSON and LLVM support archives. Times are medians in ms. Native wall includes object processing and link. Optimizer is nested in backend. Clang trace totals are cumulative across units. PHP wall includes process startup and publication. Timing movement alone does not establish a speedup.

| Target | PHP wall | Clang frontend | Backend | Optimizer | Link | Native wall | Overall wall |
|---|---:|---:|---:|---:|---:|---:|---:|
| C++ baseline | 112.16 | 26.13 | 11.62 | 5.46 | 33.38 | 101.15 | 214.80 |
| C++ OD | 106.11 | 26.04 | 11.67 | 5.48 | 32.86 | 98.87 | 207.06 |
| LLVM baseline | 110.50 | 25.08 | 18.08 | 9.10 | 32.89 | 124.87 | 240.07 |
| LLVM OD | 106.80 | 24.91 | 18.44 | 9.20 | 30.47 | 123.71 | 234.77 |

Program preparation alone on CPU 6 used 14 alternating process pairs, five warmups and 21 timed fresh preparations per process, excluding module loading. Median of process medians was 1.687 → 1.684 ms for the small module. Repeating byte increment, checked add and mixed numeric comparison 100 times within one body cost 12.296 → 12.605 ms (+2.5%). Track this synthetic overhead before extending the common calculation path. PHP peak decreased 86,608 bytes on each target.

For the unchanged source subset the emitted C++ and LLVM text matched byte for byte, 6,512 and 9,778 bytes respectively. Executables stayed at 1,024,040 and 1,034,064 bytes. The separate caller checked a sum of 3,000,000 over six functions per run. Nineteen interleaved repetitions on CPU 6 with 500,000 calls per function gave the following median ns per call. Constant arguments and the call boundary limit interpretation.

| Workload | C++ before → after | LLVM before → after |
|---|---:|---:|
| Mixed add and comparison | 1.10 → 1.10 | 2.20 → 2.20 |
| Nullable identity | 1.10 → 1.10 | 1.10 → 1.10 |
| Byte compound and increment | 1.98 → 1.97 | 4.82 → 4.82 |
| Lazy coalescing | 1.10 → 1.10 | 1.10 → 1.09 |
| Complement | 1.09 → 1.09 | 1.09 → 1.09 |
| Generic string identity | 21.73 → 21.71 | 23.91 → 23.91 |
