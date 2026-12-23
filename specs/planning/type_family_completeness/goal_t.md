# Goal T — Type-family physical completeness

Doc Status: planning

**Status** — T1–T8 implemented and measured against K-C. See the [integration results and remaining restrictions](results.md). Start from the [type-family audit](README.md). Establish which existing Element promises can be fulfilled across calls, fields, buffers and installed collections. Update owning contracts before changing admissions. Discuss any additional source, ABI or architecture changes first.

## Implementation and verification

- [x] **T1 — Refresh the baseline.** Pin the post-K-C revision, target facts, SDK identity, module profile and backend. Repeat the [eligibility matrix](../../../compiler/tests/compiler_capabilities/element_eligibility/matrix.php) and audit probes. Track semantic admission, value provider, range provider, publication, lowering, emission and execution separately. Distinguish intentional restrictions, missing publication and implementation failures.
- [x] **T2 — Managed child composition.** Reuse the child's proven physical operations in the enclosing record. Start with a text builder and its containing record. Cover both builders, available module values and nested records. Preserve alignment, confinement, provider aliasing, staged replacement, partial rollback, logical destruction and physical release.
- [x] **T3 — Enums.** Derive nullable integer-enum operations while retaining nominal identity. Qualify payload enums from all admitted alternatives and touch only the active one. Verify copying, relocation, replacement across different cases and destruction. Preserve existing payload restrictions.
- [x] **T4 — Exception ranges.** Investigate Exception and nullable Exception through existing handle and managed providers. Verify absence, derived identity, final release and unwind. Record a precise blocker if the lifetime proof cannot be established.
- [x] **T5 — Owned callables.** Reproduce the nested function-type diagnostic and resolve the formation gap where permitted. Exercise free functions, bound receivers and capturing closures. Verify invocation after relocation and exactly-once environment release. Keep borrowed callbacks and reference escape restrictions intact.
- [x] **T6 — Installed collection composition.** Test buffer, vector and hash values with each qualified family. Compare checkout and installed providers separately. Exercise growth, self-aliasing append, indexed replacement, erase, traversal and nested containers. Preserve key policy and insertion order.
- [x] **T7 — Forwarding and lifetime.** Use one, two and three independent binders, permutations, record methods and field projections. Exercise clean, unchanged, edited, failed, removed and recovered builds against fresh outputs. Verify C++ and LLVM on dev002, including grouped execution and sanitizer coverage. Keep generated matrices out of Git.
- [x] **T8 — Review and handoff.** Refresh the type-knowledge inventory by stage. Report shared implementations, concrete fallbacks and adapters separately. Compare compilation time, peak memory, execution, IR and binary size on matched workloads. Link results here and update the [release checklist](../v0.2_release/checklist.md). Review remaining restrictions before phase 5.

## Acceptance cases

Use the existing [capability tests](../../../compiler/tests/compiler_capabilities/README.md) for grouped permanent regressions. Use independent expected answers for each supported provider. Adjust source examples to the relevant syntax flavor.

| Case | Required evidence |
|---|---|
| Status and nullable Status | Nominal identity and absent versus present zero survive copies and growth. |
| Reading with empty and payload cases | Active-case changes preserve values and release completed acquisitions only. |
| Document containing a builder | Direct and enclosing range operations preserve the provider's copy and alias semantics. Repeat with a renamed equivalent record to detect name-driven policy. |
| Exception and owned function | Invocation or inspection after relocation preserves the selected receiver, identity and lifetime. |
| `vector<vector<Document>>`, `vector<hash<Document,string>>`, `hash<vector<Document>,string>` | Descriptor forwarding works through nested installed collections without per-combination algorithm bodies. |
| `vector<unique<Document>>` and escaping borrowed views | Expected preparation diagnostics remain intact. No accidental copy, escape or thread-transfer permissions. |

Target zero unexplained concrete fallbacks in supported shared operations. Document independently required provider symbols and any unqualified profile. Investigate missing physical evidence without weakening Element or adding a new public range constraint.

## Boundary with phase 5

Keep the existing source roles, layouts and native ABI. Use ordinary preparation and lowering. Defer broad call and return transport cleanup, fixed runtime ABI publication, application-specific LLVM codecs, callback bridges, generator adapters and legacy collection retirement to [LLVM independence](../v0.2_release/llvm_application_build.md). Preserve existing fixed-array, segment, ownership and result restrictions. Do not change defaults during T.
