# Runtime 2 diagnostic output

Doc Status: planning

The [PHP output contract](../output_v0_2.md#php-diagnostic-output) publishes
`var_dump` through the structural Encoder. The prepared operand carries its
typed shape and any verified collection projections. Runtime 2 currently lacks
the binding and the LLVM 2 implementation. The older LLVM emitter uses a
native C++ visitor.

At joined pin `91c200a5e`, the installed `error_result` fixture first stops
at `var_dump`. The native fixture reports two successful integer zero
payloads, then two observations of the same stored `BookingFailure`. Each
failure includes the source class label, counted message and path, and
original line. The four observations call the producer once each. The fixture
reuses the stored value and rethrows the original error after printing.
The installed `record_result_fields` fixture also stops at `var_dump`. Its
seven other CLI outcomes match native when the two dump calls are removed
from a scratch copy. The dump case adds schema-order record fields, a packed
box, nullable text and counted bytes containing NUL.

The current exception owner stores message, file and line in the approved
private root prefix. Its derived membership table identifies types through
stable keys. It has no printable source class label. Preserve the owner and
Result value layouts. The proposed static diagnostic fact carries a counted
label from the prepared source declaration and advertises it through an
independently checked marker. Existing membership lookup and typed catches
must preserve their behavior across units. Verify exact roots and qualified
derived labels, and record the result of diagnostic observations on an
older derived owner without that fact.

Use the common prepared Encoder shape and ordinary stdout policy for portable
printing. Keep owned payloads and errors live through their observation.
Extend the Result witnesses through the record case, then replay the published
structural roots for scalar widths, absent payloads, arrays and maps in
traversal order, boxes and recursion. Record which cases run without a JSON
grant and inspect the installed manifest for application native inputs.
