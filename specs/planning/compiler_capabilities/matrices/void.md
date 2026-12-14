# Void matrix

Doc Status: planning

Reviewed at `4473a1b87`. [Return contract](../../../compiler_entry_v0_2.md#no-argument-void-function-extension) ·
[Finally contract](../../../exceptions_v0_2.md#finally-and-delayed-exits)

| Area | Capability or boundary | Finding and evidence |
|---|---|---|
| Types | Return identity | A dedicated compiler type describes a callable that can complete without a result value. It has no literal or value layout. |
| Operators | Operand and result positions | A call returning void is rejected in value expressions. Operators do not act on a void result. |
| Casts and conversions | Written casts and return boundaries | Written void cast rejects. Forwarding a void expression from a void callable uses the return statement contract. Returning null as a result from a void callable rejects. |
| Calls | Invocation, forwarding and transport | A void statement call performs its effects without a value destination. Return forwarding evaluates the callee once before the ordinary exit. |
| Storage, access, and lifetime | No value slot; ordinary cleanup | Locals and value parameters cannot store void. The function can still own values with ordinary cleanup obligations. |
| Control structures | Completion and finally | Falling through, bare return and forwarding another void call are admitted. A void return crossing finally saves the pending exit while the finally body runs. |
| Declarations and binding | Signature capability and resolution | The return resolver admits `void` in the relevant signature context. Source declarations and ordinary references publish the resolved signature across files. |

| Capability | Metadata and generation | Parsing | Symbol collection and publication | Semantic preparation | Lowering | Emission and permanent evidence |
|---|---|---|---|---|---|---|
| Void identity and signature | The control-only identity is in [compiler types](../../../../compiler/types/void.php). Built-in calls can still publish native void signatures. | The function header retains the written return kind. Locals, parameters and casts use their own type positions. | Callable declarations, parameter names and cross-file bindings use ordinary collection. | The return resolver authorizes void in signature contexts. Parameters, casts, storage and expression-valued calls reject at the owning boundary. | The [signature builder](../../../../compiler/05_backend/lowering/scalars.php#L17) selects a result-free call shape. | `compiler_capabilities_void_never` checks statement calls, forwarding and a rejected value-use case. Existing [function fixtures](../../../../compiler/tests/functions.php) give C++, PHP and JS coverage for the ordinary forms. |
| Completion, forwarding and finally | Ordinary completion rules depend on source control flow. | The return AST keeps an optional expression and the try AST keeps its finally body. | The forwarding operand and finally references bind in their enclosing scopes. | Completion admits bare return and reachable end. It checks that a forwarded operand is a void call in the appropriate return context. | Lowering evaluates the call and retains an absent-value exit through cleanup. | C++ emits an ordinary void call and return; LLVM uses `ret void`. The [grouped fixture](../../../../compiler/tests/compiler_capabilities/void_never.phs) observes call effects before finally and checks the final state on both backends. |

The [shared control-flow entry](../cross_family_ledger.md#void-and-nonreturning-control-flow)
records the interaction with never and exception handling.
