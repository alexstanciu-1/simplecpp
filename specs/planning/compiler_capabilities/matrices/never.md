# Never matrix

Doc Status: planning

Reviewed at `4473a1b87`. [Nonreturning PHS helpers](../../../compiler_frontends.md#nonreturning-phs-helpers) ·
[Exceptions and finally](../../../exceptions_v0_2.md#finally-and-delayed-exits)

| Area | Capability or boundary | Finding and evidence |
|---|---|---|
| Types | Return-only control identity | PHP flavor admits named synchronous direct callees with the never return type. The source identity carries a nonreturning contract. |
| Operators | Expression and operand admission | A never call is admitted as a statement. Use as an operator operand or coalescing fallback remains outside the slice. An explicit throwing fallback follows its own contract. |
| Casts and conversions | Value conversion and returns | A never call yields no value for conversion. Returning it from a void function rejects under the statement-only rule. |
| Calls | Direct free and method invocation | Callees may be named free functions or directly dispatched methods. Virtual dispatch, references, async results and callback signature components remain outside the return-only contract. |
| Storage, access, and lifetime | No value storage; failure can unwind | Never has no variable slot. An exception through the call may reach a catch and run finally. Existing cleanup of acquired values still applies. |
| Control structures | No normal completion | Explicit returns and reachable fallthrough reject. A call terminates the current normal branch, so surviving branches retain their ordinary narrowing facts. Completion accounts for handlers which can continue. It remains conservative for loop conditions, including literal true. |
| Declarations and binding | Return type from the published signature | PHP direct-call admission is a contextual rule. Cross-file callers consume the resolved signature. Changing the declaration to void invalidates the caller's completion result. |

| Capability | Metadata and generation | Parsing | Symbol collection and publication | Semantic preparation | Lowering | Emission and permanent evidence |
|---|---|---|---|---|---|
| Return-only admission | The [compiler-only type](../../../../compiler/types/void.php) has its own identity and native void representation. | The written return reference arrives through ordinary callable header syntax. | The callable and its references publish through the ordinary source signature path. | The [signature resolver](../../../../compiler/types/resolution.php#L91) checks PHP flavor, direct dispatch and synchronous by-value return; statement-only admission prevents value use. | Signature lowering sets a separate `noreturn` fact on a void ABI shape. | The grouped test asserts C++ `[[noreturn]]` and LLVM `noreturn` on both the cross-file import and definition. It also checks normal void emission. |
| Branch completion and unwinding | Statement completion is a compiler control rule. | Statement call, explicit return, catch and finally retain separate AST intent. | Callers use the stable published signature. Handler declarations belong to their scopes. | Never bodies cannot return or fall through. Never calls close the normal branch while ordinary catch/finally rules still apply. | Calls carry an unreachable continuation while thrown failures follow the ordinary unwind path. | [Grouped fixture](../../../../compiler/tests/compiler_capabilities/void_never.phs) verifies narrowing, catch, finally and LLVM unreachable after a cross-file call; [existing native regression](../../../../compiler/tests/never_native.py) covers direct methods, invalid forms, signature edits and fresh recovery. |

The [shared control-flow entry](../cross_family_ledger.md#void-and-nonreturning-control-flow)
records the common ABI and distinct completion behavior.
