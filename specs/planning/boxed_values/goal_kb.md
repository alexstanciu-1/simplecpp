# Goal K-B — Runtime kinds and semantic consolidation

Doc Status: planning

Begin after [K-A](goal_ka.md) review. Use the [audit](audit.md) to reconcile the [dynamic type contract](../../dynamic_types.md), [boxed rules](../../boxed_slice.md) and [evaluation order](../../expression_evaluation.md) before changing behavior.

- [x] **B1 — Kind discovery.** Describe known kinds, possible kinds and unavailable observation through the existing canonical providers. Prefer a compact kind set derived from the shared tag definition. Preserve evaluation even for statically determined predicates. Keep emission details outside semantic queries.
- [x] **B2 — Conversion.** Derive boxing from canonical scalar factories and approved ordinary conversions. Check narrow integers with the numeric module enabled. Keep uint64 deferred. Distinguish typed destinations, assignment, explicit casts, reference binding and explicit scalar-only family crossing. Check before committing a destination.
- [x] **B3 — Contract reconciliation.** Implement same-family checked scalar equality and inequality, including invalid pairs and null. Preserve container and Python semantics. Return plain string for successful concatenation. Settle boxed/scalar bitwise admission and result discrepancies before changing them. Keep strict identity, implicit truth, whole-box coalescing and Equatable expansion separate.
- [x] **B4 — Operators.** Reuse ordinary scalar admission, promotion, checked failure and result rules. Reject impossible combinations during preparation. For admissible unknown operands, evaluate once in order, preserve the left snapshot and check actual kinds at the required point. Preserve short-circuiting, compound write-back and context-specific limits.
- [x] **B5 — Collection policies.** Use provider guarantees for named access, mutation through aliases, null bootstrap, nested publication and output labels. Preserve tuple restrictions, key normalization, readonly semantics, missing versus null and the distinction between clean and clear.
- [x] **B6 — Verification.** Add grouped cases across applicable source flavors. Compare expected admission, prepared result type, diagnostics, output, effects and failures against independent expectations on C++ and LLVM on dev002. Include optional-module and incremental recovery checks.

Review semantic differences and generated admission counts before K-C. Keep runtime-kind inspection independent of physical storage descriptors. Do not introduce new operator vtables or a second scalar rule system.
