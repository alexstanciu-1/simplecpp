# C03.1 · Expression decisions at LLVM 2 emission

Doc Status: planning

This inventory covers Runtime 2 and LLVM 2. Follow the [evaluation contract](../expression_evaluation.md)
and [emission contract](../../compiler/05_backend/emit_llvm_2/README.md).
Paths below are relative to [lowering](../../compiler/05_backend/lowering/) (L)
and [LLVM 2 emission](../../compiler/05_backend/emit_llvm_2/) (E).

| Path | Decision reaching emission | Encoding to retain and migration target |
| --- | --- | --- |
| Ordinary arithmetic | L/numeric.php `integer_calculation` consumes the resolved primitive and width restoration. L/scalar_ir.php carries scalar opcodes and a separate truncating `integer_quotient`. Floor division and remainder have distinct opcodes. | E/instructions.php `instruction` and `operation` encode wrapping versus `nsw`, bit operations and floating instructions. Keep E/numeric.php divisor guards, safe MIN/−1 handling and floor correction. Preserve the selected quotient mode across all callers. |
| Conversions and shifts | L/numeric.php passes bits or descriptor name, signedness and optional count by argument position. Floating power carries an integer-exponent flag. | Make these choices explicit at the lowered instruction boundary. E/numeric.php `integer_width_operation` currently recognizes projected width by a string. Keep descriptor loads, count checks before shifting, range guards before `fptosi`, truncation and extension in LLVM. |
| Storage and conditions | L/scalar_ir.php supplies narrow load and store widths and load extension. Branches carry predicates. | E/control.php and E/instructions.php `integer_widen` validate widths and encode loads, stores, predicates and branches. Preserve the existing M06 boundary and evaluate only the selected arm. |
| Generator words | L/generator_words.php supplies `generator_word_binary` opcodes. L/generators.php also synthesizes cursor increments and decrements. | E/generators.php `cursor_local_word` duplicates the ordinary add/subtract/multiply mapping and appends `nsw`. Share the primitive encoding for the admitted subset. Keep frame reads, left then right evaluation, cursor failure edges and prepared helper calls local to resume. |
| Descriptor integers | L/numeric.php `apply_integer_width` and `store_checked_binding` select element actions. L/element_collections.php supplies `lowered_slot_input`. | E/descriptors.php `element` dispatches the action. Keep runtime width switches, signed extension from the descriptor lower bound and equal-width borrowing in `slot_input`. Preserve the distinction between logical bounds in `checked_element` and destination width in `store_element_word`. A failed check must precede any store. |
| Boxed operands | E/boxed.php still reads `binary_operator` in `private_boxed_comparison` and both numeric calculation helpers. It chooses predicates and negation, quotient versus remainder, floating opcodes and signed 64-bit shift arguments. | Bind each admitted alternative in lowering, including promotion and result-kind checks. Keep runtime tag dispatch, guarded execution and packing in LLVM. Reuse ordinary primitive encoders without constructing replacement scalar instructions in emission. |

For review, trace a narrow result into a wider enclosing expression and compare
ordinary and shared execution. Check signed and unsigned shifts at the count
boundary, a rejected checked store, and generator arithmetic across suspension.
Verify generated IR and observable results, including failure and skipped effects.
