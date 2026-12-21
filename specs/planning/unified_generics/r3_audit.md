# R3 — Exporting descriptor-based generic functions

Doc Status: planning

Baseline `705ffddb2`. Audit only. See [R2 results](r2_results.md), [authored libraries](../../authored_libraries.md), [generic contract](../../metaprogramming_contract.md#shared-generic-implementations) and the [earlier frozen-object study](r1_r3_audit.md#local-object-experiment).

## Evidence

Focused WSL probes used the ordinary build command, Clang, nm and lowered_ir.php. No production edits. These tests cover the existing boundary, not a working generic archive import.

| Probe | C++ | LLVM |
|---|---|---|
| Individual export of pick below | Unsupported export | Unsupported export |
| Internal pick plus unrelated scalar export | No pick definition | No pick definition |
| Scalar export invoking pick<bool,int> | One strong scpp_g_pick | One strong scpp_g_pick |
| Scalar export invoking add_ten<int> where T is Integer | One scpp_g_add_ten | One scpp_g_add_ten |
| C++ application linking two archives with different public functions and private pick | Multiple definition | Multiple definition |
| Internal identity<Hotel> with a string field | Shared | Shared |
| Same with string and int fields | Concrete | Concrete |
| Same with four int fields | Concrete | Concrete |

To reproduce the collision, build two one-file libraries named alpha and beta with this body, changing only the public name from alpha to beta. Link a client calling both. Both generic owners have the same external identity even when their scalar callers have distinct package-qualified identities. The duplicated symbol reproduced with shared visibility and was still present under defaults. For the shape probes, inspect emissions for a scalar root constructing a local Hotel and assigning a copy through identity. Those observations concern emitted code, not executions.

```php
function pick<A,B>(A $a, B $b): B { $q B = $b; return $q; }
export function alpha(int $x): int { return pick<bool,int>(true, $x); }
```

The LLVM body called the copy callback on B into the result. Physical order was descriptor(B), address(a), address(b), destination. Both binders still require Element. The copy involved no provider-side temporary in this emitted example. This distinction matters for wide values.

## Reuse and gaps

1. **Identity.** [Scalar names](../../../compiler/05_backend/lowering/scalars.php#L202) already distinguish owner modules. [C++](../../../compiler/05_backend/emit_cpp/generics.php#L195) and [LLVM](../../../compiler/05_backend/emit_llvm/unit.php#L257) derive shared symbols from plan names. Assign one qualified link identity to each shared owner, including private helpers. Use it consistently for declarations, definitions, calls and forwarded edges. Keep lexical names separate. Fix this current library defect first.
2. **Publication.** [Export validation](../../../compiler/04_analyze/prepare/program.php#L290) currently rejects all generics. [Summary creation](../../../compiler/04_analyze/prepare/element_contract.php#L562) already describes symbolic bodies. [Demand](../../../compiler/04_analyze/prepare/shared_generics.php#L209) solves transitive requirements but couples them to a concrete supply check. Factor the same graph closure for exported roots. Root all reachable private owners, retain one out-of-line definition and diagnose a missing summary or unsupported edge at publication. Do not invent a sample type, dummy caller or second compiler.
3. **Interface.** Reuse [R2 publication](../../../compiler/host/library.php) and [validation](../../../compiler/types/library.php). Separate a stable semantic signature (ordered binders, constraints and implications, parameter modes, type expressions, result, effects) from a versioned physical call contract (qualified symbol, ordered projections and binder or child paths, operand locations, result activation, scratch and unwind requirements). Derive that contract after propagation. [convention()](../../../compiler/04_analyze/prepare/shared_generics.php#L124) is an internal invalidation key with compiler objects. Serialize only portable facts. Do not publish private bodies or internal dependency names as callable exports.
4. **Consumer.** [Generic preparation](../../../compiler/04_analyze/prepare/prepare.php#L4343), [binding](../../../compiler/04_analyze/prepare/generics.php#L117) and [direct delivery](../../../compiler/05_backend/lowering/calls.php#L114) still consult authored declarations for parameter modes and generic origin. Introduce a common declaration query for local and imported generic signatures. Preserve inference and explicit arguments where ordinary calls support them. Supply a frozen external call contract as a terminal graph node, including when another generic forwards to it. Never schedule an imported body. Keep existing local fallback policy. An archive cannot instantiate missing specializations.
5. **Physical supply.** [Native descriptors](../../../compiler/05_backend/native/generic_storage.hpp#L40) already carry size, alignment, copy, drop and child descriptors, with additional projections for integer bounds and transfer. Qualify those layouts and callback signatures against LLVM before freezing them. [Eligibility](../../../compiler/04_analyze/prepare/generics.php#L366) is narrower than semantic Element. [C++ temporaries](../../../compiler/05_backend/emit_cpp/function.php#L64) and [LLVM temporaries](../../../compiler/05_backend/emit_llvm/function.php#L174) assume 24 bytes aligned to 8, with a 2048-byte planning budget. Preserve width, checked conversion, evaluation order, snapshots and exactly-once cleanup. A typed consumer can supply real aligned storage for direct copy, without requiring the provider to know T. Verify that path and generate consumer operations for composed values before proposing dynamic scratch. Functions needing live local T values require a separate storage proof.
6. **Incremental.** Persist semantic and physical fingerprints separately. An edit that swaps descriptor demand from A to B can preserve source arity and machine pointer count. Invalidate those calls and transitive forwarders. Body-only changes with identical conventions should relink without rebuilding consumer objects. Verify stale interfaces and incompatible provider generations before link. Count executable owners, descriptors, adapters and fallbacks independently.

## Proposed work for discussion

- **R3.1** Fix private collisions. Separate declaration-driven graph closure from concrete supply. Test uncalled exported roots, internal forwarding and duplicate names across archives.
- **R3.2** Publish and read versioned generic signatures and call contracts. Use existing preparation and lowering for identity, pick and add_ten. Qualify descriptor prefixes and callback conventions. Keep this experimental until the advertised domain is covered.
- **R3.3** Prove consumer-owned storage and operations for scalar, narrow signed and unsigned, managed and consumer-defined mixed and wide records. Include checked failure, aliasing and cleanup. If a valid Element lacks supply, record a compiler gap. Do not redefine Element or silently specialize. Hold back any export whose advertised promises cannot be met. Review provider-owned scratch separately.
- **R3.4** Test all six R2 source/archive combinations plus one-, two- and three-binder permutations, transitive calls and consumer-only types. Build without local callers, move the package and remove provider sources before preparation. Run sanitizers, stale-contract and incremental recovery checks. Compare hot calls to the same ordinary shared function with visibility held constant, then measure default visibility separately.

Recommended first boundary is synchronous free functions using Element and Integer with no escaping descriptors. Include direct copy, integer arithmetic and forwarding. Defer public generic records, methods, HashKey algorithms, escaping callbacks, arbitrary provider-local managed temporaries and optional cross-library inlining. A generic operation on a private consumer record does not require public record layout export. No new public constraints or specialization cache are proposed.
