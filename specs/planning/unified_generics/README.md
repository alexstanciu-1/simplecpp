# Unified generic compilation

Doc Status: planning

**Goal 6 is committed in `00c60df34` with ordinary shared lowering and budgeted caller visibility by default.** See the [rollout audit](rollout_audit.md), [implementation counts and concrete exceptions](coverage.md#goal-6-observations) and [dev002 comparison with both Goal 5 controls](measurements.md#goal-6-results).

Compile generic functions through ordinary semantic preparation, lowering and emission. Explicit capabilities establish what the body may do. Stable descriptors let one executable body operate on different concrete types. Specialization remains available as an optimization and as a migration reference.

| Document | What to look up |
|---|---|
| [Managed record adapters](managed_record_adapters_results.md) | P5 eligibility, lifetime tests, sharing counts and performance after [P4](buffer_record_adapters_results.md) |
| [Record projection and method forwarding](record_forwarding_audit.md) | Goal 7 audit, verification and measurements |
| [Architecture](architecture.md) | What is stable, what the caller supplies and what can be optimized |
| [Roadmap](roadmap.md) | Scope, verification and the [Goal 6 stages](rollout_audit.md#proposed-goal-6) |
| [Runtime composition](runtime_roadmap.md) | Buffer, strings, collections and [Goal A inventory](goal_a_audit.md) |
| [Coverage](coverage.md) | Which combinations must work and how to classify a fallback |
| [Measurements](measurements.md) | Reference builds, verification and performance comparisons |

## Working agreement

- The frozen reference is `codex/compiler-capabilities-performance` at `c64269757f8775ce4d5d54494eae4db383241ed6`. Work continues on `codex/unified-generics` from that commit. Integration targets [v0.2/develop-php](../../git_workflow_release_procedure.md).
- This roadmap replaces the pending G4X X6–X9, G4X.D and G4X.U proposals. [Earlier capability work](../compiler_capabilities/README.md) remains evidence. Maintain progress here without creating another sequence of nested plans.
- [Generic contracts](../../metaprogramming_contract.md) and [evaluation rules](../../expression_evaluation.md) own source meaning. Preserve the public native ABI, source permissions and diagnostics. Review any necessary contract change before implementation.
- Complete each agreed goal as a unit. Pause for a new architectural decision, a source-contract change, a significant regression or evidence against the design. Retire superseded code as equivalence is established.
- Keep automatic constraint inference, automatic borrowing, automatic monomorphization, importing C++ templates and the planned optimization scanner outside this project. A complete authored vector and hash library is a separate later project.
