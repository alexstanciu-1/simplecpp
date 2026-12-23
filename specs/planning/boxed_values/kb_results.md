# K-B verification on dev002

Doc Status: planning

[Goal](goal_kb.md) · [K-A](ka_results.md) · [K-C follow-up](goal_kc.md)

Baseline `463a6ac5a`, contracts `39f35afee`, integrated implementation and tests `280cecbda`. No changes to native layouts, existing function signatures, generic permissions or production defaults. The two new native equality functions require rebuilding the matching runtime. Both families remain eligible for Element only among the generic constraints discussed here.

## Checkpoints

- B2 passed the four installed producer/consumer combinations for the C++ and LLVM backends. Seven published integer widths per family round-tripped. Tested typed destinations, casts, argument and return conversion, indexed values, optional integers, six rejection cases, and three runtime failures with effects. uint64 stays deferred.
- B4 passed the operator and update drivers in all four combinations, including instrumented consumers. Snapshot before RHS, alias rebinding, stored numeric kind, missing keys, named fields and indexed collection updates were checked. Corrected C++ string result scope and the indexed collection cast path. The focused CTest set passed 156/156 after building its native test targets.

## Final integrated checks

With numeric enabled, build the compiler publication, runtime, JSON, LLVM support and named native test targets in the default preset. Publish both collection SDKs in release and sanitizer configurations as described in [fields.py](../../../compiler/tests/compiler_capabilities/standard_collections/fields.py). Run the following from the checkout with WORK pointing to their parent directory.

```bash
php compiler/tests/compiler_capabilities/boxed_kinds/kinds.php
python3 -B tools/api_generator/tests/collection_access.py
ctest --preset default -j6 -R 'boxed|mixed|dynamic|kind_predicate' --output-on-failure
for test in boxed_conversions boxed_operations boxed_compounds boxes numeric; do
    python3 -B "compiler/tests/compiler_capabilities/standard_collections/$test.py" "$WORK" --sanitize --libcxxabi-workaround
done
```

All passed, including 156 focused CTests. The dev002 libc++abi workaround disables allocation/deallocation mismatch reporting only in selected expected-exception subprocesses. Grouped instrumented checks use ASan and UBSan. The exhaustive equality matrix uses ordinary executables.

| Coverage | Observed |
|---|---|
| PHP equality and inequality | 6 × 6 ordered combinations of null, bool, integer, float, string and table, two operators and two families. 144 per SDK pairing, 576 executions. Invalid comparisons failed for both operators. |
| Result types | Exact writable argument types confirmed int64 bitwise/shift, string concatenation and bool comparison. Numeric promotion retains the box. |
| Nested operations | Successful floating-only addition excludes integer bitwise use. Determined kind predicates still evaluated their operand once. |
| Incremental | Each pairing reused the unchanged build without relinking, rejected an impossible edit and recovered with a valid edit matching clean execution. |
| Other flavors | C++ and JS syntax exercised both families through both emitters. Existing Python and provider variation checks kept their separate permissions. |
| Collections | Both production backends agreed. SDK checks covered mixed detachment, dynamic aliasing and named access, labels, null bootstrap, nested writes, clean and clear. |
| Optional numeric module | Missing-module rejection and enabled widths passed. |

## Decisions and counts

The following excerpts are from the shared compiler queries and operation preparation.

```php
if ($value instanceof ast_binary_expression && $value->result_kinds) return $value->result_kinds;
$value->settle_binary($this->boxed_result($value->operator), $this, result_kinds: $kinds);
```

The generated compiler previously repeated 16 peer predicates and 16 result branches in each family. All 64 generated branches are gone. One generated table has 17 operator entries, with inequality negating checked equality. A shared handwritten result selection handles fixed scalar outputs. The numeric-enabled generated boxed compiler file went from 476 lines after B2 to 411 after B5 and final integration. Generated runtime implementation volume remains a separate K-C measurement.

Lines added, changed and removed from baseline through the tested implementation, pairing replacements inside zero-context diff hunks, exclude this planning report and tracker updates.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler | 191 | 53 | 40 |
| Generator | 58 | 14 | 43 |
| Runtime metadata | 1 | 1 | 0 |
| Tests | 398 | 3 | 0 |
| Contracts | 38 | 3 | 0 |

Mechanical style output matched the 448 baseline lines after path and line normalization. Three isolated contributors handled conversion, write-back and provider policies. Shared kind discovery, binary semantics, review and dev002 integration stayed with the coordinator. Parallel work surfaced the SDK cast interaction early. No serial control run was available to quantify speedup.

## Remaining boundaries

Kind sets refine successful expressions. No flow-sensitive narrowing of a mutable binding or generic constraint inference was introduced. Implicit truth, whole-box coalescing, strict box-to-box comparison, scalar-peer ordinary equality, tuple comparison and cross-family operators remain outside this extension. Ordinary boxed power still needs a canonical integer peer. Physical family discovery, transport, generated scalar bindings and temporary box extraction for integer and text results remain for K-C. No release-suite or performance claim is made.
