# Runtime 2 typed callbacks in carrier argument replay

Doc Status: planning

Replay of the frozen `release.carrier_value_arguments` row on `86eec95ea`
first reported `extended-signature (fail_callback_argument)`. The original
corpus SHA-256 is
`03c0e158bd120cf4b24614f39d175d2f9e5ee33a897a27696089af0546569ca2`.
The reducer retains the [frozen callback with a consuming argument
and a later throw](../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs)
and adds a successful call to the same target from another source unit.

| Reduced case | Exit | Stdout | Stderr |
| --- | --- | --- | --- |
| Named target with successful unique transfer | 0 | `CD7` | Empty |
| Later argument throws after moving unique owner | 1 | `FDS` | `later argument failed` followed by newline |

The native preview and staged LLVM 2 agree on both traces. The callback
parameter carries one borrowed function pointer. Forwarding passes that
pointer, and invocation uses the target's ordinary tagged return convention
and the existing argument staging. On a later argument failure, the target
is never called. Cleanup first retires the staged unique owner and then the
enclosing call scope. The emitted launcher application contains only LLVM
sources and links solely against libc.

The `synchronous-named-callbacks` service qualifies the prepared word and
record-owner value signatures. Additional staged [tests](../../../runtime_2/scalar_checks.py)
exercise pointer forwarding, failure inside the target, weak and unique result
delivery, and the void form. Removing the service restores the original
extended-signature denial. An archive export with a typed callback parameter
reports `Unsupported export parameter`. Focused warm and fresh builds
agreed on a target-body edit, the missing-target diagnostic and restored
output for PHS, C++, JS and Python entry units. The Python entry calls a PHS
wrapper that forms the named callback.

The unchanged frozen row on the by-value candidate next reports
`extended-signature (relay_slot)`. That function uses
`callback<unique<PresenceProbe>&, unique<PresenceProbe>&>`.

## Same-origin unique reference

On `bcf75685b`, a two-source reducer isolates `relay_slot`. Qualifying only
the fixed, single writable unique parameter and its same-origin result
admits the reducer. The callback pointer and the original slot address are
passed unchanged. LLVM uses the current `{ ptr, i64 }` return and selects
the address only after checking the failure word. The relay neither retains
nor disposes the owner. Cleanup stays with the original caller slot.

| Reduced case | Exit | Stdout |
| --- | --- | --- |
| Write through the reference, replace the owner and move from the same slot | 0 | `RP31D317XD7` |
| The callback throws before a reference is delivered | 0 | `RFcallback failure7ZD7` |

Both programs match the native preview, with empty stderr. The successful
path destroys the replaced allocation and then the moved owner once. The
failed call leaves the original owner available to its handler and finally
runs before ordinary caller cleanup. Preparation rejects a returned alias
to a local owner. The capability continues to deny the separately scoped
integer reference callback and closure arguments.

The unchanged frozen replay advances to `Unavailable in runtime_2: closures`.
