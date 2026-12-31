# Handwritten compiler type knowledge and metadata ownership

Doc Status: planning
Date: 2026-11-14
Status: active review in [physical operations](physical_operations.md)
Last reminded (Europe/Bucharest): 2026-12-31

The user requested a daily reminder to return to this audit. At the first active
compiler-work interaction each calendar day, briefly remind them once and update the
last-reminded date here. Do not block unrelated work or implement this refactor without
agreement. This repository notice is an active-conversation reminder, not a scheduled
notification service. No automation tool was available when this notice was recorded.

## Scope and findings

Review active v0.2 handwritten compiler knowledge separately from generated code.
Generated concrete identities, aliases, scalar operators, conversions and specializations
are intentional; a type check is not automatically redundant policy.

| Area | Current handwritten knowledge | Review direction |
|---|---|---|
| Collection method publication | Provider recipes grant source methods and declare parameter roles, results and mutation. | Implemented for vector and hash. Verify new grants against the native method plan. |
| Mixed/dynamic | boxed_type_definition restricts keys to int/string, forms runtime helper names and selects boxed addition versus bool results. | Consider generating these policies/bindings from existing scalar-family rules. |
| Enum storage | Generated candidates provide signed and unsigned widths. | Declaration preparation retains extrema and backing checks. |
| Vector/hash models | Canonical element/key/value links and similar index-result/copy capability methods. | Consolidate only actual duplicated mechanics; do not erase truthful family ownership. |
| Carrier families | Handwritten common extraction/wrapping transport and null/sentinel treatment; permissions/bindings generated. | Keep shared transport; review remaining policy versus mechanism boundaries. |
| Scalars | bool results, entry integer contract, interpolation string identity and enum string/integer handling. | Distinguish language concepts from duplicated representation policies. |
| Structs/enums/shared/weak | Application AST identities, declaration preparation, ownership and lifetime behavior. | These are compiler semantic responsibilities, not automatically runtime-metadata candidates. |

Owners: compiler/types/{definition,vector,hash,boxed,carrier,struct,enum,resolution,void}.php;
compiler/04_analyze/prepare/enums.php; tools/api_generator/php/render_compiler.php.
Paths above are relative to the repository root. Review boxed policies and bindings,
then enum candidates and demonstrated duplication in the remaining semantic models.

## Current division of responsibility

The [physical operation plan](physical_operations.md) records the verified changes.
The generator validates role signatures, associated types, transport grants and
arithmetic permissions. Preparation checks provider provenance and the source
operation. Lowering binds concrete or descriptor-based primitives. The compiler
retains lifetime ordering, optional and result state, buffer geometry, weak
observation, call conventions and native ABI checks. A named ABI recipe
cannot substitute for a source permission.

## Open collection items

* **Python membership (deferred).** Revisit provider bindings for sequence element
  comparisons and mapping key lookup when Python work resumes. Preserve their
  different equality and lookup rules.
* **Regex callback tables (deferred).** Use the traversal value type and the callback's
  first parameter to discover the row overload. Preserve contextual literal typing
  and exact conversion to the published ordered string-keyed hash signature.
  Other storage providers would need an ordered-entry adapter for that native ABI.
* **[User-defined types and collections (v0.3)](v03_compiler_capabilities.md).** Define public registration and validation
  of provider capabilities. Source-family aliases currently reuse existing storage.

MT segment borrowing and the join result now use metadata. The collection inventory
and its historical measurements are in [the planning archive](collection-selector-portability-history.tar.gz).
