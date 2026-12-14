# Compiler capabilities and traits

Doc Status: planning

This folder tracks the Simple C++ v0.2 compiler audit on `v0.2/develop-php`. The
goal is to make the compiler use shared capabilities and implementation traits
where types or operators follow the same rules. Metadata describes the supported
built-in catalog and policies. Preparation settles each source occurrence.
Lowering uses those facts and the backend representation to emit code.

| Start here | Use it for |
|---|---|
| [Program progress](progress.md) | Coverage and next work across the seven groups |
| [Conformance baseline](baseline.md) | What counts as metadata-driven, how to judge a deviation, and the evidence expected |
| [Integer scalar audit](integer_scalar_audit.md) | Findings and verification from the completed integer audit |
| [Integer scalar progress](integer_scalar_progress.md) | The status, decisions and acceptance checks for each integer correction |
| [Integer finish scope](integer_finish_scope.md) | Remaining PHP compiler closeout work and the separate uint64 arithmetic decision |
| [Numeric operator audit and plan](numeric_operators_audit.md) | Remaining numeric operator routes, confirmed gaps, dispatch counts, and verification plan |

Audit a type family through its consumers, then follow a capability across every
family that shares it. For each correction, record the owning contract, the
change and the verification in its work tracker. Update program progress when
that work changes coverage for one of the seven groups.
