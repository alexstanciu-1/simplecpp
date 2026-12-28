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

The unchanged frozen row now reaches `extended-signature (relay_slot)`.
That function uses `callback<unique<PresenceProbe>&, unique<PresenceProbe>&>`.
Qualification of a returned writable alias through a borrowed callback is a
separate slice with its own lifetime and reference-origin checks. The whole
frozen fixture remains denied at that boundary.
