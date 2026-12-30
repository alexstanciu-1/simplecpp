# Expression evaluation order debt

Doc Status: planning

Decision: 2026-11-04. Defer further evaluation-order enforcement work in the PHP
bootstrap compiler. Its implementation complexity and development cost are
displacing more useful compiler work.

Keep the existing lowering behavior for now. Do not proceed with the proposed
statement-based expression splitting, lambda elimination for sequencing, or
additional effect/reference analysis solely to enforce evaluation order. New
feature slices should record ordering gaps here rather than expand sequencing
machinery as an implicit prerequisite.

Decision on 2026-11-08: eager binary operand order follows the native C++ implementation.
The [expression evaluation contract](../expression_evaluation.md) records
the decision. Existing sequencing tests can verify a particular lowering. Checked
integer division and remainder now pass safe, identity-converted operands directly
to the runtime helper. The enclosing emitter still treats the call as potentially throwing.

Current implementation: [direct scalar lowering](../../compiler/docs/direct_lowering.md).
No compiler code, structures or existing tests change with this deferral.

Vector replacement now uses a direct native member call. The index and RHS can
execute in either order, including when one throws. Bounds checking and mutation
remain inside the member, after both arguments succeed. See the
[native lowering inventory](native_cpp_lowering.md).

## Generic equality across an operand mutation

Decision on 2026-12-29 (B05). Keep the current eager evaluation contract. Revisit
this case when reviewing evaluation order for a future language version.

In this Simple C++ PHP-flavor example, the right operand changes the caller's
variable and returns its previous value.

```php
function replace<T>(T &$key, T $next): T {
    $old = $key;
    $key = $next;
    return $old;
}

function compare<T>(T &$key, T $next): bool where T: Element, Equatable {
    return $key === replace<T>($key, $next);
}

$key = "before";
echo compare<string>($key, "after"), "|", $key;
```

On joined Alpha `e004042c1`, the generic comparison observed the rebound
left slot and returned false. The equivalent concrete string comparison
observed the original left value and returned true in the paired Debug and
Release witness. Explicit separate statements reproduced each outcome by
choosing when to read the left operand. In each case the variable ended with
the replacement value. Both eager orders are permitted by the current contract.

A future review should decide whether to sequence value reads across backends
and whether overlapping read and write borrows need a separate rule.
`Equatable` grants comparison without copy permission. Any proposed value
snapshot needs an existing copy capability and a defined failure and cleanup
path. [Current eager operand order](../expression_evaluation.md#current-eager-operand-order-2026-11-08)
· [Generic capability contract](../metaprogramming_contract.md)
· [Audited lowering](https://github.com/alexstanciu-1/simplecpp/blob/e004042c1fb3a6f213b33c4e367ada74a2d4e019/compiler/05_backend/lowering/elements.php#L443)

## Alternative to evaluate later: GNU statement expressions

GCC/Clang statement expressions could replace sequencing lambdas without moving
prerequisite statements out of their expression positions:

```cpp
({ auto left_value = a(); auto right_value = b(); left_value + right_value; })
```

This sequences the statements inside the block. Separate statement expressions
used as sibling operands or call arguments do not establish their relative order;
an ordered call would need argument evaluation and invocation inside one block.

This is a compiler extension, not portable standard C++. GCC documents by-value
C++ results and temporary-lifetime differences, so strings, reference-valued
results, copies/moves and destruction require explicit verification. Keep required
conversions, runtime checks, reference binding and lazy branch behavior intact.
See [GCC statement expressions](https://gcc.gnu.org/onlinedocs/gcc/Statement-Exprs.html)
and [Clang extensions](https://clang.llvm.org/docs/LanguageExtensions.html).

The potential benefit is less frontend/optimization work from eliminating lambda
closure types and call operators. Existing optimized lambdas may already have no
runtime abstraction cost; neither runtime nor compile-time improvement is proven.
Explicit sequencing still permits optimizations that preserve observable behavior.

If resumed, start with an isolated scalar-result experiment and compare generated
size, Clang frontend, LLVM, linker and native wall times, plus ordering/correctness
checks. Do not blindly replace all lambdas or extend this experiment to object and
reference results. This is an option for later, not an approved implementation or
benchmark task; current lowering and the specification remain unchanged.
