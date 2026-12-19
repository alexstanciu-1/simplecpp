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

## Goal 1 observations

The [grouped fixture](../../../compiler/tests/compiler_capabilities/unified_generics/) has three source units. Counts exclude optimizer copies and the unused declaration.

| Policy | Specialized implementations | Previous shared bodies | Ordinary shared bodies |
|---|---:|---:|---:|
| Specialized reference | 24 | 0 | 0 |
| Previous sharing | 10 | 4 | 0 |
| Unified | 0 | 0 | 7 |

Preparation checks the uncalled function and rejects undeclared arithmetic even with no caller. The test independently lowers the valid unused body. For every published owner it requires a normal scalar function and one descriptor projection. The concrete program exercises all seven Integer widths, bool, float, owned string, borrowing, copying, replacement, early exits and nested calls. The native harness fails each of four acquisitions, balances ownership and checks adjacent bytes on success and overflow in the second call.

The opt-in route currently covers synchronous single-binder free functions returning T. It supports fixed bool and int value inputs, initialized T locals, replacement, branches, while loops and positional calls forwarding T. Integer uses ordinary word instructions for addition, subtraction and multiplication with int and checks delivery into T. The wider arithmetic suite preserves same-type calculations, division and remainder failures through existing routes. No claim of full Integer migration. Scratch is bounded to 2 KiB with 24-byte slots, aligned to eight bytes.

Collection callers still need the previous convention. Preparation selects it before publication when direct collection bindings or composed forwards need it. Mixed int and vector callers were checked in both orders. The 132-case local and vector matrix kept 88 shared, 36 specialized and eight unavailable parameter layouts. The specialized control had 124 specializations and the same eight unavailable layouts. No new collection providers, public ABI or source permissions.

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
