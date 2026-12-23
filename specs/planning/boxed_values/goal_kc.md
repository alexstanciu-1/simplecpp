# Goal K-C — Lowering and generated implementation consolidation

Doc Status: planning

Begin after [K-B](goal_kb.md) review. Refresh the [K7 baseline](audit.md#k7--lowering-and-generated-dispatch) using the current publication. Separate changes caused by new semantics from reductions caused by consolidation.

- [ ] **C1 — Physical selection.** Preserve the prepared provider through operand transport. Remove repeat family discovery and reverse mapping from cleanup identifiers to source types. Keep exact native symbols at provider boundaries.
- [ ] **C2 — Lifetime.** Share storage, copy, transfer and cleanup across locals, fields, calls, exceptional edges and generator captures. Validate target layout and ensure early returns and abandonment release exactly once.
- [ ] **C3 — Direct result delivery.** Start with homogeneous bitwise and shift expressions. Inspect optimized calls and assembly for boxing followed by integer extraction. Eliminate redundant work where checked failure, operand order and ABI permit it. Include the [K-A shared return regression](ka_results.md#matched-performance) and preserve safe discarded results.
- [ ] **C4 — Generated bindings.** Compare current specialized paths with normalized scalar peers and shared family logic. Preserve directional operations, flavor masks, widths, overflow behavior and exceptional paths. Retain specialized native bindings where measurements justify them. Review any ABI change separately.
- [ ] **C5 — Qualification.** Replay K-A and K-B matrices on dev002. Compare clean and incremental compilation, peak memory, runtime, optimized calls, emitted IR and binary size on matched toolchains. Check both backends while the C++ reference is available.

Report handwritten decisions, generator policies, generated definitions, linked symbols, concrete generic fallbacks and adapters separately. Document remaining family-specific bindings and why each is required. Review results before extending the approach to other application types.
