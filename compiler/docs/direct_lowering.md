# Direct scalar lowering

Doc Status: supporting

[Expression evaluation](../../specs/expression_evaluation.md) defines source
semantics. Eager operands can be sequenced by the backend. Lazy operators must
keep their conditional evaluation. Grouping, checked failures and single
evaluation of each required operand apply in both backends.

## How lowering selects an operation

Preparation settles the operator, execution and result types, conversions and
write-back. The generator provides admission and operation bodies from the same
operator plans. [Shared numeric lowering](../05_backend/lowering/numeric.php)
consumes those facts.

- `numeric_binary` emits a scalar instruction for integer word operations.
  Otherwise it lowers the two inputs and asks `lower_prepared_binary` for the
  operation on named values. A three-way comparison can inspect those values
  twice without evaluating either source expression twice.
- `numeric_unary` uses the converted input for unary plus, scalar instructions
  for word negation and complement, and a typed adapter where required.
- `scalar_compound` reads the selected destination, applies the prepared input
  conversions, executes the operation and converts the result for write-back.
  A failed conversion or checked operation must prevent the final store.

The C++ and LLVM emitters consume the lowered instructions and adapter calls.
The former expression emitter used per-type queries to combine source text
and guard against repeated spellings. Shared lowering can instead give each
operand its own value. For example, `$x ^ $x` retains two source reads.
A future optimization that combines reads must account for intervening effects,
exceptions and borrowed storage.

## Metadata and verification

[Lowering safety declarations](runtime_bindings.md#copy-semantics-and-lowering-safety)
are checked during generation. The native reorderability flag has no effect on
emitted expressions. Copy semantics remain an independent capability.

[Scalar write tests](../tests/compiler_capabilities/scalar_local_writes.phs)
exercise same-variable comparison and XOR, side-effecting three-way operands,
compound RHS mutation and failed write-back. The [direct lowering fixture](../tests/direct_lowering.php)
covers calls, snapshots and conversions across flavors. The [lowering catalog](php_lowering_catalog.md)
preserves examples from the earlier emitter.
