# B0.1 · Legacy generated lowering contracts

Doc Status: planning

2026-12-17 · [B0](physical_descriptor_b0.md) at `7e4e1101c` · [Goal queue](physical_type_descriptors.md#goal-queue)

## Outcome

All four slices implemented and verified against B0. The active PHP compiler and generator have retired these five query families. Source admission, typed operation bodies, conversions, runtime helpers and the native ABI are unchanged. The PHS migration surface remains independent.

The old C++ expression emitter decided whether it could paste two source expressions into one C++ expression. Commit `36db302c4` removed its calls to all five queries. Both current backends consume shared lowering. The table records the previous generated surface and the dependencies reviewed before removal.

| Query | Generated methods | Lines | Previous dependency |
|---|---:|---:|---|
| `cpp_direct_binary` | 10 | 100 | Integer and string renderer, two boxed implementations and a handwritten record override. No production caller. |
| `cpp_value_helper` | 8 | 32 | Classified checked binary operations for the old emitter. The actual checked helper expressions remain live. |
| `cpp_compound_operator` | 1 | 4 | Six native assignment spellings. Replaced a negative spelling check with an admission check. |
| `cpp_binary_reorderable` | 11 | 84 | Generator tests, three compiler fixtures and an enum override. |
| `cpp_unary_reorderable` | 8 | 56 | Generator text assertion for conservative native strategy. |
| **Total** | **38** | **276** | **15,165 bytes in 12 generated PHP files** |

Counts include signatures through closing braces and their terminating newlines. The five base methods, two handwritten overrides and `independent_local_call` add **eight methods and 51 lines**. The combined 327 lines exclude comments, spacing, generator source, replacement tests and documentation. These are candidate body counts, not a measured net patch. Generated PHP is an ignored build product.

## Active paths

- [Numeric lowering](../../../compiler/05_backend/lowering/numeric.php#L322) consumes prepared execution. Integer word operations produce scalar instructions. Other operations lower inputs to values before invoking `lower_prepared_binary` on named operands. [Compound writes](../../../compiler/05_backend/lowering/numeric.php#L229) consume the old value, conversions and write-back directly. Unary and update lowering still consume their generated operation bodies.
- Keep `supports_compound`, `binary_result`, `cpp_exact_binary_result`, `lower_cpp_binary`, `lower_cpp_unary`, `lower_cpp_update`, conversion and header selection. Generated exact-argument lowering itself calls `cpp_exact_binary_result`. Keep `stable_cpp_operand` for indexed stores and `cpp_trivial_value` for copy semantics.
- The [evaluation contract](../../expression_evaluation.md) still governs grouping, lazy evaluation, failures and observable effects. The old same-spelling and sibling-call heuristics were specific to combining expression text. A future optimizer must establish safety for the representation it rewrites.

## Pre-implementation experiments

1. Re-rendered the current production publication with the default Clang target facts and context. All 39 artifacts matched the local generated tree. Screened generated declarations with PHP tokens, checked active compiler and generated calls, test and template references, the PHS mirror and the retired emitter. Searches alone cannot rule out computed dispatch.
2. In temporary metadata, setting native reorderability to false changed 25 method bodies, all within the proposed set (10 binary, 8 unary, 7 direct). Outside those five query names the generated PHP remained byte-identical. Omitting `checked_shift` or declaring checked division reorderable failed generation as expected.
3. On dev002, removed the 46 methods from an isolated B0 compiler copy and linted each edited file. Re-emitted the same 146 batches per backend and compared relative filenames and bytes with B0. All **79,606 C++** and **79,751 LLVM-side files** matched. Nine more grouped fixtures matched across **41 files**, covering carriers, record references, storage and generator finally.
4. This experiment measured emission equivalence. It did not rebuild the matrix, establish a speedup, or run the full suite against a deliberately incomplete test API. The matrix does not exercise every boxed or collection path.

## Implementation and verification

1. [Validation](../../../tools/api_generator/php/compiler_plans.php#L386) checks the 13-row [strategy vocabulary](../../../runtime/metadata/runtime.json#L1824) and required strategy coverage after planning. Native reorderability is validation-only. The generator accepts a conservative flag and rejects missing declarations, invalid types and unsafe checked operations.
2. [Rendering](../../../tools/api_generator/php/render_compiler.php#L1346) and the [boxed template](../../../tools/api_generator/templates/boxed/compiler_boxed.php.tpl) omit the queries. The compiler publication inventory advances from 58 to 59. Generated PHP stays out of Git.
3. [Generator tests](../../../tools/api_generator/tests/compiler.php#L996) cover isolated unary, identity and checked strategies, unchanged output for conservative safety, independent compound permission and checked arithmetic bodies. Three float fixtures retain checked helper and native behavior coverage. [Scalar writes](../../../compiler/tests/compiler_capabilities/scalar_local_writes.phs) now check same-variable comparison and XOR plus single evaluation of both three-way operands without prescribing sibling order.
4. On dev002, generation and freshness passed for the numeric publication (22 artifacts). The local publication passed with 39 artifacts. Both produced the same reduction. The default suite passed 952/977 in 103.86 seconds, including all 26 capability tests, boxed scalars, direct lowering and float arithmetic and compounds. All 25 failing IDs and names matched B0. The existing generator parity drift and missing `publish_record_element` diagnostics reproduced. Scalar local writes and native float arithmetic passed alone in 0.98 and 1.74 seconds. After simplifying the validator's declaration lookup, generator tests and freshness passed again on both hosts.
5. The production change re-emitted 292 batches on dev002. All 79,606 C++ and 79,751 LLVM-side files and 41 additional fixture files matched B0 byte for byte. This compares emitted files. The full matrix executables were not rebuilt or rerun. Edited PHP passed lint. The same 12 style findings remained in the edited compiler files after normalizing line numbers. No observed API retry or unexplained interval over four minutes.

## Measured change

Counts pair replacements inside each zero-context diff hunk. The inventory revision accounts for the one generated change. The 335 removed PHP lines include comments and separators, totaling 17,243 bytes.

| Area | Added | Changed | Removed | Net |
|---|---:|---:|---:|---:|
| Handwritten compiler | 0 | 0 | 65 | −65 |
| Generator and templates | 2 | 17 | 90 | −88 |
| Generated publication | 0 | 1 | 335 | −335 |
| Tests | 30 | 15 | 5 | +25 |
| Documentation including this report | 72 | 68 | 111 | −39 |

The removed base query used to return a C++ spelling. The surviving capability still controls source admission.

```diff
- public function cpp_compound_operator(binary_operator $operator): ?string
```

```php
public function supports_compound(binary_operator $operator): bool
```

## Hold for separate review

- Collection initialization, sequence append, coalescing lookup, writable iteration, classified iteration, key probes and destination append have generated declarations with few apparent consumers. Some are interface obligations or explicitly called by PHP embedded in Python tests. B0's collection failures weaken the baseline. Trace each capability from preparation through both backends before pruning.
- `byte_view_header`, `type_registry::has_cpp_type_alias` and `Cpp_Entry_Binding::header` concern publication and ABI boundaries. Verify external consumers and generator contracts independently.
- Async binding identity, vector append helpers and native export coverage remain in [B0](physical_descriptor_b0.md). B1 can proceed independently of those decisions.
