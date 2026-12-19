# Coverage and evidence

Doc Status: planning

Every unified result is pending. The rows below define tests, not implemented behavior. Keep permanent grouped fixtures in [compiler capability tests](../../../compiler/tests/compiler_capabilities/). Generate large combinations in scratch storage only.

## Goal 1 acceptance matrix

| Area | Representative inputs | Required observation |
|---|---|---|
| Uncalled declaration | Valid function and illegal arithmetic under Element | Validate both before demand. Demonstrate independent lowering of the valid body in a test. Omission from the final executable is allowed. |
| Identity and delivery | Signed and unsigned narrow integers, int, bool, float, owned string | One body, correct physical extent, independent result, no overwrite of neighboring bytes |
| Integer calculation | Every admitted width, signed negatives, unsigned highs, bounds, division and remainder by zero | Preserve T with T versus T with int calculation rules, typed return checks and failure order. Exclude compatibility uint64 from Integer. |
| Generic calls | Nested add_ten calls, Integer to Element, explicit Copyable, repeated calls | Callee and caller both share. Preserve argument order and forward the appropriate capability. |
| Branch and loop | Fixed bool and integer parameters, both branches, zero and repeated iterations | Ordinary control flow, fresh results and exactly-once cleanup on early exit |
| Ownership | Borrowed and by-value string, aliasing, independent local, live replacement | No borrowed drop. Preserve original destination if acquisition fails. Reverse cleanup after partial success. |
| Cross-unit change | Body edit under unchanged promises, changed constraint, removal, invalid edit, recovery | Stable logical signature for body-only edits. Correct invalidation of visible copies and binding changes. Fresh and incremental results agree. |
| Route preservation | Existing specialized and shared vector, Integer and composed call fixtures | No lost supported binding or newly accepted invalid program. Record any residual legacy dependency. |

For each case record semantic admission or expected diagnostic stage, concrete publication, physical qualification, route per declaration and call site, C++ and LLVM emission, execution and cleanup evidence. Distinguish shared ordinary lowering, legacy sharing, specialized fallback, unavailable publication, intentional rejection and unexpected failure. Check generated definitions before optimization as well as optimized callers.

## Subsequent family matrix

| Family | Goal 2 physical evidence | Goal 3 use |
|---|---|---|
| Inline and managed records, enums | Alignment, member lifetimes, independent copy and replacement | Aliased updates and nested values |
| Shared, weak, unique, nullable, result families | Preserve ownership, state, consumption and explicit constraint restrictions | Exercise only admitted operations and check rejected uses |
| Imported values | Provider evidence, aliasing and thread confinement | Cross-unit ownership and worker rejection |
| Generic records and methods | Ordered substitutions, receiver contracts, composed children | Repeated and reordered calls |
| Vector and hash | Whole-value provider separate from retained slot access, HashKey policy | Nested applications, growth, replacement, erase, iteration and failure |

## Reference observation

At `c64269757` the four uncalled declarations in the [roadmap](roadmap.md) passed a local frontend and emission smoke check with sharing disabled and enabled. Neither run published a shared algorithm for these unused declarations. This establishes source validity only.
