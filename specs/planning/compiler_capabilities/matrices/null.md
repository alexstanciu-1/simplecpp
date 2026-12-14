# Null matrix

Doc Status: planning

Reviewed at `4473a1b87`. [Scalar contract](../../../compiler_scalars_v0_2.md) ·
[Optional value contract](../../../type_use_modifiers.md)

| Area | Capability or boundary | Finding and evidence |
|---|---|---|
| Types | Literal and canonical identity | The default runtime publishes `null` as `null_t`. The generated definition settles the literal independently of the payload state of a carrier. |
| Operators | Equality, strict identity, output and presence | Ordinary null/null equality and admitted strict scalar identity preserve operand evaluation. PHP null output evaluates its operand and writes no bytes. Optional presence compares the carrier state. Coalescing treats present false as present. |
| Casts and conversions | Identity, optional construction and checked extraction | Explicit null identity is admitted. Plain scalar casts to and from other types require a specific contract. Nullable construction and extraction are directed carrier rules. [Ledger](../cross_family_ledger.md#null-and-carrier-presence) |
| Calls | Exact null arguments and results | Published source signatures can pass and return null values. A void return follows a separate ABI route. |
| Storage, access, and lifetime | Explicit locals, literal globals and optional storage | The null descriptor admits explicit locals and global storage. The scalar null descriptor excludes instance fields and inferred locals. A nullable place's lifecycle belongs to the payload carrier. |
| Control structures | Equality guards and lazy fallback | Plain null has no ordinary numeric or boolean condition capability. Presence and coalescing use the prepared test and execute the fallback only on absence. |
| Declarations and binding | Core registration, explicit typing and dependency updates | The generated registry binds the builtin spelling. Local declarations and published globals retain their resolved type. Existing inferred global edits cover replacement with null. |

| Capability | Metadata and generation | Parsing | Symbol collection and publication | Semantic preparation | Lowering | Emission and permanent evidence |
|---|---|---|---|---|---|---|
| Null literal, storage and signature | The [generated definition](../../../../compiler/generated/types/null.php) owns literal, storage and declaration traits. | Keyword value and explicit type reference have separate AST forms. | Authored globals, locals and parameters have ordinary declaration ownership. The keyword contributes no declaration. | Literal facts settle a present null value. The local inference path rejects a bare null initializer. Boundaries resolve the exact signature type. | Explicit scalar storage and calls carry the null value through their scalar transport. | `compiler_capabilities_null_presence` checks an explicit local, global, argument and return on both backends. [Scalar fixture](../../../../compiler/tests/scalars.php) checks C++, PHP and JS preparation and global type invalidation. |
| Equality and identity cast | Generated same-type equality, strict scalar membership and identity conversion grant these operations. | AST retains comparison kind and written cast target. | Operand references link to the enclosing scope and signatures. | Exact null identity succeeds. Ordinary comparison with false and int-to-null cast reject. | The selector consumes the prepared comparison and evaluates even an operand whose type fixes the result. | The [grouped fixture](../../../../compiler/tests/compiler_capabilities/null_presence.phs) checks both accepted behavior and diagnostics, including an effectful null-returning call. |
| Optional presence | Optional recipes own payload admission. Presence and fallback are separate from primitive null equality. | Nullable annotation and coalescing retain their own syntax facts. | Named values and fallback call targets use ordinary publication. | Preparation settles presence, payload type and fallback conversion. | Branching skips the fallback for a present payload and extracts it only on the present route. | The grouped fixture checks present false versus absence and counts fallback calls. [Coalescing fixtures](../../../../compiler/tests/coalesce.php) cover other published scalar routes. |
