# K1–K8 audit of mixed and dynamic

Doc Status: planning

Baseline `be4611ff3`. This was a read-only audit of contracts, compiler sources, locally generated artifacts and focused PHP 8.5 in-memory probes. Probes used the standalone frontend and, for selected positive cases, shared lowering and C++ and LLVM text emission. No new native execution, SDK installation, sanitizer or performance results are claimed. Recheck generated counts with the same publication before comparing revisions.

## K1 — Physical representation

The [layout probe](../../../tools/layout_probe/probe.cpp#L73) measures each private family separately. The [public declarations](../../../tools/api_generator/templates/boxed/boxed_declaration.cpp.tpl) promise nonthrowing default construction, copy, move, assignment and destruction. The [definitions](../../../tools/api_generator/templates/boxed/boxed_definition.cpp.tpl) verify layout and kind discriminants against private storage. The [LLVM bridge](../../../compiler/05_backend/emit_llvm/native/boxed.cpp#L10) asserts 24 bytes and alignment 8 on its current target. These numbers belong to target qualification.

Both [canonical boxes](../../../compiler/types/boxed.php#L22) publish only STORABLE and MANAGED, observed as 17408. Ordinary storage, source copy, move and both assignments all answered yes. Physical copy construction, nonthrowing move construction, move assignment and destruction returned unknown through [storage evidence](../../../compiler/types/definition.php#L138). Verify the private implementation and public wrapper together. The existing managed storage trait also promises inactive backing and staged replacement. Verify those separately before adopting all its flags.

## K2 — Element and physical providers

Three gates need independent checks. [Element admission](../../../compiler/04_analyze/prepare/generics.php#L812) needs positive lifetime evidence. [Physical supply](../../../compiler/04_analyze/prepare/element_provider.php) needs supported value and range operations. Concrete collections also need a published construction and copy route. Both boxes returned no storage provider, false for fixed slot, addressable value and range, and false for collection copy and concrete hash application with a string key.

Reuse the [descriptor prefix and operation projections](../../../compiler/05_backend/native/generic_storage.hpp#L42). A descriptor copies the complete managed box. A changing payload never changes that descriptor. No raw byte-copy assumption follows from fitting a 24-byte slot.

## K3 — Kinds

The [shared definition](../../../runtime/src/boxed/value_kinds.def) covers null, boolean, integer, floating, string, container and tuple. The [metadata](../../../runtime/metadata/runtime.json#L1485) publishes runtime kind observation. [Predicate preparation](../../../compiler/04_analyze/prepare/prepare.php#L3740) already settles known answers while retaining operand effects. The [interface](../../../compiler/types/definition.php#L613) currently exposes a C++ test expression. A semantic query should distinguish a guaranteed kind, a set of possible kinds and an unavailable observation. Preserve immutable tuple behavior separately from mutable containers.

## K4 — Conversions

[Generator planning](../../../tools/api_generator/php/boxed_dispatch.php#L9) consumes ordinary conversion, promotion, comparison and update plans. Direct factories admit null, bool, int64, float64, string and a [special byte path](../../../tools/api_generator/php/boxed_dispatch.php#L175). Typed destination, assignment and explicit cast admit different targets. The generated definitions also select factories by source name. Standalone probes lacked the numeric module for int8, int16, int32, uint16 and uint32. Their full source behavior remains to be verified with the module enabled.

Use ordinary permitted widening to the canonical integer payload. Keep explicit family crossing limited to scalars and null. Reject statically known invalid crossings and check unknown kinds before replacing storage. Structural export of a typed vector into a fresh box is independent of storing boxes inside a typed vector.

## K5 — Operators

The [source contract](../../dynamic_types.md) admits a runtime-resolved operation when a permitted kind combination exists. Actual unsupported kinds then fail after required evaluation. [Boxed preparation](../../../compiler/types/boxed.php#L316) handles some results specially. The generator enumerates 16 binary operators and projects the scalar plans onto them.

| Probe with same-family boxes x and y | Observed result | Assessment |
|---|---|---|
| `x + y`, `x < y` | Family, bool | Matches the scalar-results amendment |
| `x & y`, `x << y` | int64 | Matches the homogeneous integer rule |
| `x == y`, `x != y` | Preparation rejection | Conflicts with [checked scalar equality](../../dynamic_types.md#L136) |
| `x === y`, `x !== y` | Preparation rejection | Strict identity has separate admission |
| `$x === null`, `(bool)$x` | Accepted | Distinct from implicit truth |
| `$x . $y`, `$x . "b"` | Boxed result | Contract specifies string |
| `$x & 1` | Boxed result | Reconcile scalar-peer admission and result with homogeneous rules |
| `if ($x)`, `$x ?? 2` | Preparation rejection | No expansion approved |
| `$x["k"] ?? 2`, `$x["k"] ??= 2` | Accepted | Preserve entry-specific semantics |

The first four rows were checked in PHP, C++ and JavaScript syntax. Remaining rows used PHP syntax. Python has a separate equality path. Generated homogeneous bitwise helpers return a box and [the caller extracts the integer](../../../compiler/types/boxed.php#L368). Measure before changing that binding.

## K6 — Collections and ownership

Both providers already supply iteration, counting, membership, indexing, append, map, filter and reset. [Mixed](../../mixed_storage.md) detaches shared tables on mutation. [Dynamic](../../dynamic_storage.md) preserves shared identity, including through copied bindings. Strong cycles remain uncollected. Replacing a binding or resetting it to null differs from clearing a shared container. A null mixed receiver can create a table on write. A null dynamic receiver requires explicit construction.

Preserve [named keys and nested writes](../../boxed_slice.md#named-dynamic-keys), readonly permissions, immutable tuples, snapshots, saved keys and receiver selection across RHS effects. Missing entries, present null and invalid receivers require distinct tests. Existing policies cover mutation through references. Output labels, null bootstrap and computed member admission still include concrete decisions.

## K7 — Lowering and generated dispatch

[Shared lowering](../../../compiler/05_backend/lowering/boxed.php#L9) maps concrete families to cleanup identifiers and later reconstructs the family. [Binary transport](../../../compiler/05_backend/lowering/boxed.php#L754) chooses physical inputs again. [LLVM emission](../../../compiler/05_backend/emit_llvm/boxed.php) uses native helper names. Stack slots, cleanup, record layouts and generator captures also recognize representation strings.

| Handwritten PHP directory under compiler | Concrete type_mixed or type_dynamic references | boxed_type_definition references |
|---|---:|---:|
| types | 2 | 16 |
| 04_analyze | 7 | 17 |
| 05_backend/lowering | 18 | 15 |
| 05_backend/emit_cpp | 2 | 0 |
| 05_backend/emit_llvm | 0 | 0 |
| Total | 29 | 48 |

These are whole-word textual occurrences, excluding representation strings. They are not counts of removable decisions. The local generated `compiler/generated/types/boxed.php` contained 48 match expressions on a variable's name property. In `runtime/generated/src/boxed.cpp` there were 460 binary function definitions for the 16 operator prefixes in [boxedScalarPlan](../../../tools/api_generator/php/boxed_dispatch.php#L9), 230 per family. Link-time retention and optimized cost were not measured.

## K8 — Composition and test coverage

With the standalone frontend, default generic arguments and buffer elements failed Element admission. A record with a boxed field also failed implicit Element. Concrete vector and hash value requests reported unavailable specialization. For default generic calls, buffer, vector and hash, the result was the same with compact storage selected or disabled. This does not qualify installed SDK builds.

Explicit Copyable identity calls prepared and emitted. With both families in one source, the unified-visible LLVM output contained two concrete definitions for one generic declaration. [Goal K-A](goal_ka.md) includes the reproducer. The [existing eligibility matrix](../../../compiler/tests/compiler_capabilities/generic_capabilities/matrix.php#L54) explicitly expects both Element denials.

Reuse the [prior SDK census and execution evidence](../unified_generics/runtime_g4_boxed.md), [grouped box tests](../../../compiler/tests/compiler_capabilities/standard_collections/boxes.py) and [scalar fixtures](../../../compiler/tests/boxed_scalars.php). Their coverage includes boxed operations and typed exports. New evidence is needed for generic boxed storage, installed publication, forwarding, rollback and independent single-family configurations.
