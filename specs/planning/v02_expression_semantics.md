# C03.1 · Prepared expression inventory

Doc Status: planning

The [evaluation rules](../expression_evaluation.md#expression-composition) and
[reference rules](../native_reference_safety.md#selecting-a-destination-or-a-reference)
govern all five proposed C03.2 paths. This inventory covers the active PHP
compiler with Runtime 2 and LLVM 2. The path names describe uses, not five
new AST types.

## Existing evidence

[Preparation_Expressions::value](../../compiler/04_analyze/prepare/expressions.php)
passes an `expression_use` and an optional contextual type during traversal.
The request is transient. The [occurrence](../../compiler/03_parse/structures/abstract.php)
retains its type, constant knowledge, access, projected delivery, checked
result, required payload and presence or truth proofs. Its producer supplies
completion, delivery and receiver lifetime. The same occurrence can serve
more than one use, as in the condition and true result of short ternary.

| C03.2 path | Current producer and request | Evidence the consumer needs |
|---|---|---|
| `read_value` | `value` for literals, names, fields, indexes, calls and operators. `condition` for guards and logical operands. | Keep `type_def()`, `operand_type()`, `operand_conversion()` and truth preparation distinct. Preserve a committed snapshot across later writes and the old value for postfix. |
| `borrow_value` | `arguments.php` maps passing mode to `readonly_reference` or `mutable_reference`. `bind_reference()` checks each returning leaf and scoped projections. | Preserve exact storage type, origin, access, duration and escape checks. A checked replacement alone offers no stable address. |
| `select_destination` | `assignments.php` and `prepare.php` select `replacement` or `update` for locals, fields, keyed paths and branch writes. | Keep the receiver and keys from one evaluation. Update also needs a read. Preserve invalidation checks, per-arm conversion and write-back before retiring the old value. |
| `construct_value` | Contextual literals, constructors, initializers, by-value arguments and returns use a destination type or delivery demand. There is no construction case in `expression_use`. | Distinguish fresh construction, copy and explicit consumption. Keep initialization separate from replacement of live storage. |
| `discard_expression` | `statements.php` and loop clauses request `discard`. A `void_return` checks that no returning arm supplies a value. | Preserve reached calls, checks, mutations, short circuit and cleanup. A noncontinuing path supplies no result. Only a proven effect-free literal can use the existing literal shortcut. |

[Conversion contexts and codes](../../compiler/types/conversion.php) distinguish
casts, typed destinations, assignment, inference, compound write-back, value
arguments and written declarations. [Preparation_Conversions](../../compiler/04_analyze/prepare/conversions.php)
handles generic integer pairs and delegates scalar selection to the destination.
Operator promotions have their own rules. Preserve the selected operation and
carrier flags on the consuming edge, including argument and arm conversions.

[Delivery and replacement](../../compiler/types/definition.php) distinguish
copy from an indexed path, construction by default, borrowing by parameter
mode and explicit transfer. Receiver lifetime distinguishes slot, temporary,
returned and locked owners. Member retention, `with_unique_borrow()` and
[Storage_Stability](../../compiler/04_analyze/prepare/storage_stability.php)
cover different hazards, including later arguments, conversions and defaults
that could invalidate a selected place.

## Repeated decisions to trace in C03.2

- `selection.php::ternary()`, `prepare.php::selection_result()` for match and
  coalescing in `operators.php` each interpret completion and caller demand.
  Share the returning-arm rules while preserving Elvis reuse, presence tests
  and path-local effects. Check all arms and execute only the selected one.
- [Lowering](../../compiler/05_backend/lowering/expressions.php) dispatches
  `value()`, `reference()` and `assignable_place()` separately.
  `control.php::discard_expression()`, `record_values.php::initialize_record_value()`
  and `strings.php::initialize_string()` revisit producer shapes. Reuse prepared
  permissions and conversions while keeping physical places and cleanup in lowering.
- [Symbolic demands](../../compiler/04_analyze/prepare/semantic_requirements.php)
  record ordered input, output, delivery, mutation and lifetime events against
  existing sites. `demand_replay.php` and `input_requirements.php` consume them.
  Preserve binding-specific requirements and existing publication order.
  Reuse the same facts for ordinary and shared bodies without a second walk
  or a single mutable use field that overwrites an earlier request.
