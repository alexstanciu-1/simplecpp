# Runtime 2 typed catch qualification map

Doc Status: planning

The WSL baseline is `7d8dccbfb`. These checks use the PHP forms of [exceptions_native.py](../../../compiler/tests/exceptions_native.py) and [finally_native.py](../../../compiler/tests/finally_native.py), with reductions that isolate earlier failures.

| Priority | Boundary | Baseline evidence |
| --- | --- | --- |
| 1 | Throw a prepared exact-root value | The first frozen finally program stops in `throw Exception::make("caught")` at line 7. A factory call evaluated as a value succeeds. Direct construction in a throw, catch of that root object, and the same finally program with constructor syntax produce the expected traces. Named throws, throwing the reassigned binding, and throwing an empty handle reach `Unavailable runtime service: exceptions`. |
| 1 | Rethrow and cleanup | Bare rethrow after assigning a new catch value produces `new:F:old`. A bare throw from a finally lexically inside the catch reports `first` even during a second unwind. A sibling finally has no rethrow context. A finalizer's new root error replaces the pending error and an enclosing catch receives it. |
| 1 | Guard and host failures | Division by zero and an owned sequence bounds diagnostic both bypass the root catch, print the finally marker and exit 1. Injected allocation failure when constructing the language error follows the same route with `allocation_failed`. |
| 2 | Nominal identity and first matching arm | The frozen hierarchy stops constructing `Diagnostic` at line 1, column 62 with `Unavailable runtime service: exceptions`. A fieldless descendant throw and a descendant catch around a normal body independently reach that gate. An ancestor arm followed by its descendant already rejects as shadowed during preparation. |
| 3 | Descendant fields and retained views | The frozen hierarchy also needs shared field-backed origin, weak observations, widened root throw and recovery after an ancestry edit. The independent `exception_field` fixture first reports `storage:exception` for `Job.failure`. Qualify field storage and typed views separately from basic matching. |

## Independent exact-root value throw

Use the existing exact-root owner and pending failure word for the ordinary synchronous throw statement. Evaluate the prepared operand once. Acquire a temporary hold for borrowed storage, then transfer that hold to the pending edge. Empty handles use the allocation-free, noncatchable `absent_exception` diagnostic. A bare throw continues transferring the original pending object. Existing cleanup releases catch bindings before their sibling finally and releases superseded pending exits.

The first useful test is the frozen finally program with its factory spelling intact. Pair it with a named value that survives the throw, explicit throw of the reassigned binding, an empty required or nullable root handle, and an allocation failure during construction. These use the existing root type, catch matching and protected exit representation.

## Follow-up nominal matching

A later fieldless-descendant proof can use canonical, module-qualified declaration identities and immutable prepared ancestry. A catch must test the first matching prepared arm in source order. The language-object discriminator must separate authored objects from built-in controls and allocation-independent diagnostics, even when both use the same owned propagation tag. The disposal callback serves lifetime; separate nominal evidence should govern matching. Equal short names in different namespaces must stay distinct, and ancestry edits must invalidate the affected producer and match sites.

Keep one pending owner throughout widening, catch and bare rethrow. Bind a separately retained view after matching, preserve the original object for bare rethrow, and skip sibling handlers when an arm exits exceptionally. Existing pending-state cleanup can remain the transport. Start with fieldless descendants, unrelated-first and ancestor-versus-root arms, a cross-unit ancestry edit, and nested finally. The full frozen hierarchy also requires its exact field, view and lifetime evidence.
