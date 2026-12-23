# Mixed and dynamic values in the common capability model

Doc Status: planning

The [K1–K8 audit](audit.md) records the baseline at `be4611ff3`. Review each goal before starting the next. Update the owning contracts before changing admissions. Record the tested revision, results and remaining exceptions here after each goal.

| Order | Goal | Exit criterion | Status |
|---|---|---|---|
| 1 | [K-A — Physical descriptors and generic composition](goal_ka.md) | Both boxes work as Elements through shared algorithms, including field and range lifetimes. | [Reviewed](ka_results.md) |
| 2 | [K-B — Runtime kinds and semantics](goal_kb.md) | Preparation selects the operation and runtime checks from shared rules. | [Reviewed](kb_results.md) |
| 3 | [K-C — Lowering and generated bindings](goal_kc.md) | Lowering consumes prepared facts and measured consolidation preserves behavior. | [Measured, pending review](kc_results.md) |

## Design decisions

The canonical type supplies physical storage operations. Preparation uses semantic capabilities to admit an operation. A runtime observation selects behavior when the payload kind matters. Copying an Element needs the first of these alone once its use has been admitted.

- Keep distinct family identities, the existing ABI and one shared physical descriptor per required canonical type and projection. Pass descriptors where required. Keep descriptor pointers out of individual values.
- Qualify both families for `Element`, including vector elements and hash values. Keep `Integer` and `HashKey` unavailable. A current integer payload grants neither promise. Revisit `Equatable` separately because equality can fail.
- Reuse ordinary preparation, lowering and generic forwarding. Keep family-specific implementation bindings at provider boundaries. Avoid handwritten branches for each type combination.
- Preserve evaluation order, snapshots, failure behavior, aliasing and cleanup. Defer whole-box truth and coalescing expansion, cycle collection and additional public generic constraints.
- Follow the active [release roadmap](../v0.2_release/README.md) for backend qualification. Keep LLVM as the production target and use C++ for differential checks while available. No change of backend defaults is part of these goals.

The broader [compiler type-knowledge review](../compiler_type_knowledge_debt.md) can use these results to distinguish necessary provider bindings from repeated operational decisions.
