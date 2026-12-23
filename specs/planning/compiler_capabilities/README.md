# Compiler capabilities and traits

Doc Status: planning

This folder tracks the Simple C++ v0.2 compiler audit on `v0.2/develop-php`. The
goal is to make the compiler use shared capabilities and implementation traits
where types or operators follow the same rules. Metadata describes the supported
built-in catalog and policies. Preparation settles each source occurrence.
Lowering uses those facts and the backend representation to emit code.

| Start here | Use it for |
|---|---|
| [G1–G2 generic audit](generic_capabilities_and_descriptors.md) | Explicit constraints, Element defaults, capability implications and shared generic bodies |
| [Physical type descriptors](physical_type_descriptors.md) | Agreed descriptor direction, goal queue, performance checks and vector and carrier evidence |
| [Semantic coverage architecture](coverage_architecture.md) | Independent expectations, evidence gaps and proposed write pilot |
| [Carrier consolidation through preparation](carrier_capability_consolidation.md) | Next work before generics, including metadata, generated dispatch and semantic consumers |
| [Program progress](progress.md) | Coverage and next work across the seven groups |
| [Conformance baseline](baseline.md) | What counts as metadata-driven, how to judge a deviation, and the evidence expected |
| [Family matrices](matrices/README.md) | Coverage and evidence by type family |
| [Owner handle coverage](matrices/owner_handles.md) | Coverage and remaining work for shared, weak, and unique |
| [Carrier composition audit](carrier_composition_audit.md) | Goal 1B implementation, verification and measurements for nullable and owner operations |
| [Lowering representation](lowering_representation.md) | Goal 1C measurements and the boundary between carrier and payload decisions |
| [Payload delegation](payload_delegation.md) | Goal 1D decisions, remaining limits and measurements |
| [Generalized authored results](generalized_results.md) | Goal 2 transfer, active alternatives, tests and measurements |
| [Value capability inventory](value_capability_inventory.md) | Cross-family evidence, owner boundary rules and the seven-slice generalization plan |
| [Carrier preparation plan](carrier_preparation_plan.md) | Prepared access, packed facts, [measurements](carrier_preparation_plan.md#cost-and-dispatch) and [follow-up goals](carrier_preparation_plan.md#follow-up-goals) and [results for goals 1–3](carrier_preparation_plan.md#follow-up-evidence-for-goals-13) |
| [Strings coverage audit](strings_audit.md) | String capabilities across all seven areas, published text providers, evidence, and remaining work |
| [Audit checklist](audit_checklist.md) | Capability breakdown for each area and checks for every compiler stage |
| [Cross-family ledger](cross_family_ledger.md) | Shared interactions, evidence, and which audit will review each open item |
| [Basic Types audit walk](basic_types_walk.md) | Proposed order and stopping rules for the next audit pass |
| [Integer-backed enum audit walk](integer_backed_enums_walk.md) | Proposed family matrix, compiler-stage trace, and regression coverage |
| [Integer scalar audit](integer_scalar_audit.md) | Findings and verification from the completed integer audit |
| [Integer scalar progress](integer_scalar_progress.md) | The status, decisions and acceptance checks for each integer correction |
| [Integer finish scope](integer_finish_scope.md) | Remaining PHP compiler closeout work and the separate uint64 arithmetic decision |
| [Numeric operator audit and plan](numeric_operators_audit.md) | Remaining numeric operator routes, confirmed gaps, dispatch counts, and verification plan |
| [Basic and Special Types dispatch cleanup](scalar_dispatch_cleanup.md) | Six follow-up slices, separate handwritten and generated branch counts, and constant evaluation boundaries |

Audit one type family through all seven areas using its matrix. Review
interactions with previously audited families and record dependencies on later
families in the shared ledger. For each correction, record the contract, change,
and verification in its work tracker. Update program progress when the evidence
changes coverage for an area.
