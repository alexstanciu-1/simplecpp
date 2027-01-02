# C03.1 Physical expression decisions

Doc Status: planning

Scope covers Runtime 2 and LLVM 2. The [evaluation contract](../expression_evaluation.md)
owns effects and lifetime. [Lowering](../../compiler/05_backend/lowering/README.md)
owns physical choices. Paths below are relative to that directory.

## Inputs and ownership

[Semantic_Operations::calculation](../../compiler/04_analyze/prepare/semantic_operations.php)
selects execution type, operand conversions, result and compound write-back.
The [binary occurrence](../../compiler/03_parse/structures/expressions.php)
also records numeric execution strategy. Keep those facts on the occurrence.
For shared candidates, `operation_requirements.php` records cast providers
(source for widening, target for checking), constant range obligations and
scratch demand. Replaying a demand must neither evaluate an operand nor
grant permission to use an operation.

## Decision inventory and migration targets

| Decision | Current dependencies and overlap | Target |
| --- | --- | --- |
| Value or address | `expressions.php` routes `value()` by producer, prepared access, extraction, numeric strategy and shared record storage. Projected and ordinary casts and binary expressions enter the same numeric workers through separate branches. `reference()` can materialize a stable local. | Keep source evaluation and place lifetime in the function worker. Resolve the read form once per use before dispatch. Preserve borrowing separately from value capture. |
| Projected read | `elements.php` uses `integer_element()`, binder identity and `element_descriptor()`. `element_word()` borrows an address or acquires storage, widens and releases temporary backing. Both cast planning and reading consult `record_projection::word_address()`. | Keep one address proof for scratch sizing and acquisition. Bind the actual parameter descriptor, including nonzero positions. Do not equate independent binders. |
| Conversion | `numeric.php` handles extraction and unboxing in `word_operand()`. `numeric_argument()` converts a captured input and preserves identity shift counts. `convert_word()` handles promotion, truth normalization, integer resolution and adapter fallback. Direct checked stores in `elements.php` and `collections.php` enter `integer_cast()` separately. | Share the checked target binding across captured values and direct delivery. Preserve source type, extraction flags and destination stride. A failed check must precede publication. A successful projected check can reuse the captured word. |
| Operation | `numeric_binary()` reads left then right. `compound_word()` starts with the selected old value. Both call `calculated_word()`. Integer ordering emits sign separately. `numeric_operation()` selects available power, floor and binary64 services or an adapter. | Bind one approved primitive from execution domain, operand representations and service availability. Keep service registration and instruction order with lowering. Apply compound write-back separately after calculation. |
| Width and updates | `physical_resolver.php` binds integer strategy and restoration. `physical_binding.php` carries a descriptor or fixed bits and signedness. Unary negation selects its own opcode. `control.php::updated_word()` selects add/subtract. Both paths can use `preserve_width()`. | Review arithmetic, unary and update opcode choices together. Keep truncation distinct from checked conversion. Preserve fixed shift width and projected left-shift restoration. |
| Predicate or effect | `elements.php::compares_elements()` is queried by both `value()` and `selection.php::condition()`. Integer predicates consume words, other projected equality uses ordered acquisitions and a provider. `truth_word()` materializes branch results. | Resolve the comparison route once. Keep lazy successors, discard, temporary cleanup and branch joins in control lowering. Materialize a boolean only for a value use. |

## The shared_word decision

`calculated_word()` passes `signature->shared !== null && $execution->signed_word_scalar()`
as the fourth argument to `Physical_Resolver::integer()`. This can affect a
concrete signed word inside a shared body even without a descriptor.
A descriptor independently selects wrapping add, subtract and multiply.
Multiplication also wraps before fixed subword restoration. The
[LLVM 2 encoder](../../compiler/05_backend/emit_llvm_2/instructions.php)
emits plain arithmetic for wrapping opcodes and `nsw` for ordinary ones.
[Generator words](../../compiler/05_backend/lowering/generator_words.php)
and [boxed operations](../../compiler/05_backend/lowering/boxed.php) also
call the resolver with the default flag.

Before removing the flag, establish the overflow guarantee for each execution
domain and compare identical concrete calculations in direct and shared
bodies. Record the evidence for any required distinction in the operation
binding. A shared signature alone supplies no range proof. Keep descriptor
width restoration independent of the LLVM overflow flag.

## Focused evidence for migration

Start with [resolver assertions](../../compiler/tests/physical_resolver.php)
and the [generic operation fixtures](../../compiler/tests/generic_operations/)
`integer.py`, `shared_casts.py`, `shared_expressions.py` and `shared_control.py`.
Compare verified LLVM 2 instructions and Runtime 2 effects for fixed and
projected widths, mixed expressions, failing narrowing, skipped branches
and receiver replacement. Include an affecting edit, failure and recovery
against a fresh build. This inventory records source inspection only.
