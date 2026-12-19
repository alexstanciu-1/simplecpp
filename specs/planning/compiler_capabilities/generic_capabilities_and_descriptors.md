# G1–G2 — Explicit generic capabilities and shared implementations

Doc Status: planning

2026-12-19 · Baseline `889508dbe`. G1 implemented following this audit. See [G1 measurements](#g1-results). G2 remains proposed. This plan supersedes the proposed Addable pilot in [2.2](operator_composition.md). The [generic](../../type_use_modifiers.md#authored-generic-free-functions), [lifetime](../../metaprogramming_contract.md) and [evaluation](../../expression_evaluation.md) contracts still describe production. See also the [physical plan](physical_type_descriptors.md#proposed-descriptor-contract) and [native ownership model](../two_traversal_preparation.md).

## Decisions already agreed

- Defaults apply independently in declaration order. An omitted binder constraint means Element for a free function, data struct or method. A written list replaces that default. Retain the origin for diagnostics. Keep type argument inference separate from constraint defaults.
- Explicit capabilities determine what the body may do even with no callers. A call may supply stronger promises. Forward only what the callee needs. No body-based requirement inference, automatic borrowing, Any, user-defined capabilities, structural fields, Numeric union or new generic syntax in other flavors here.
- Element requires storage, source copy construction, safe relocation, destruction and replacement. It supplies Copyable. It grants no equality, public move, default construction, key semantics, container publication or thread permissions by itself.
- Integer uses the published arithmetic integer family. It implies Element, Movable, DefaultConstructible and Equatable, hence Copyable. Width and signedness describe execution. A backing representation alone admits neither nominal enums nor compatibility-only uint64. Validate the implications during generation for every published member.
- HashKey adds a coherent, stable key hash and equality policy to Element, subject to G4 verification. Key equality need not coincide with public strict identity. No promise that every Integer is a HashKey.
- Aim for one generic algorithm body per declaration, with concrete semantic identities preserved. Later specialization is optional. No universal operator callback table. Keep the existing specialized backend as a measured reference during migration.

## Audit by stage

| Stage | Reuse | Gap and consequence |
|---|---|---|
| Parsing | [Named headers](../../../compiler/03_parse/parser.php#L1104) and [shared constraint parser](../../../compiler/03_parse/structs.php#L192) preserve declaration order. | Mandatory where, one entry per binder, equality-only special rejection. Accept zero or a subset of binders. Preserve duplicate, unknown, dangling and malformed diagnostics. Keep current arities and receiver shadowing rules. |
| Binding | [Generic_Capabilities](../../../compiler/04_analyze/prepare/generics.php#L267) has four public bits. [Calls](../../../compiler/04_analyze/prepare/prepare.php#L4360), [records](../../../compiler/types/resolution.php#L431) and [methods](../../../compiler/types/struct.php#L845) share the concrete check. | No implication closure or default provenance. Normalize once. Seven public bits fit the current byte. Keep private lifecycle evidence in Value_Storage. Store default provenance separately from the semantic mask. |
| Symbolic bodies | [generic_parameter_type](../../../compiler/04_analyze/prepare/generics.php#L7) checks promised lifetime operations and same-binder strict equality. | It accepts vector formation even for DefaultConstructible alone. It models move assignment via move construction. Concrete substitution currently rechecks replacement. A shared implementation must explicitly prove the selected delivery and replacement plan. Strict inequality is missing. |
| Type formation | [Resolution](../../../compiler/types/resolution.php#L468) tries published specializations and then key or element factories. [Generic records](../../../compiler/03_parse/structures/structs.php#L242) cache canonical layouts and compare binder flags on reuse. | Symbolic vector support is bespoke. No general symbolic hash, nullable or result formation. Keep nominal layout instantiation separate from sharing method code. A capability check cannot publish a missing collection ABI. |
| Specialization | [Free function cache](../../../compiler/04_analyze/prepare/generics.php#L105) interns by family and argument identities. [Methods](../../../compiler/04_analyze/prepare/generics.php#L334) use the receiver record and method argument. Existing demands, recursion guards, watches and retirement are valuable. | Each demanded free tuple gets a private signature, reparsed body and fresh preparation. Symbolic caller edges are excluded from concrete demand. Retain typed call contracts and record descriptor forwarding edges independently. Sharing only at emission leaves most frontend cost intact. |
| Lowering | [Publication](../../../compiler/05_backend/lowering/publication.php#L168) enumerates implementations. [Signatures](../../../compiler/05_backend/lowering/scalars.php#L18) describe concrete inputs, output and lifetime. [Lowered_Declarations](../../../compiler/05_backend/lowering/declarations.php#L446) already scopes carrier plans per publication. | Symbolic T has no C++ spelling. A concrete carrier plan cannot represent a runtime binder. Publish a shared target with binder positions, input modes and a result convention. Keep canonical type arguments at each call for validation and physical adaptation. |
| Emission | [C++](../../../compiler/05_backend/emit_cpp/function.php#L902) and [LLVM](../../../compiler/05_backend/emit_llvm/function.php#L18) consume common lowered signatures. | Both require shared signature, call, temporary and cleanup support. Introduce these in common lowering with a single calling convention. Keep public symbols, existing runtime layouts and imports stable. |

## Baseline probes

Local PHP 8.5 with Xdebug off. Temporary PHS modules, no generated cases tracked. Counts below cover preparation and unoptimized emission only. No link, execution, speedup or native thread-safety claim.

- 34 declaration/body probes, 10 admitted and 24 rejected. Missing constraints failed on functions, records and methods. A partial two-binder clause failed. Reordered full clauses worked. Equatable alone failed even for const references. Copyable plus Equatable admitted strict equality and rejected strict inequality. Each of Copyable, Movable and DefaultConstructible alone admitted a borrowed vector<T> signature. All three encountered unavailable specialization for hash<T,int>, hash<int,T>, ?T and result<T>. This does not decide the legality of those shapes after publication.
- [Cast lookahead](../../../compiler/03_parse/parser.php#L1654) recognizes registered types. The proposed `$x += (T)10;` failed parsing, while `$ten T = 10;` reached conversion checking and failed for Copyable plus Equatable. G3 needs binder-aware cast parsing, disambiguation from parentheses and a proven Integer conversion. Ordinary compound assignment remains a statement.
- Inspected storage, source copy, copy replacement, public move, default construction, identity, key and collection-copy queries plus four native evidence bits on 30 concrete shapes. All seven active integers had all four native proofs and passed all four existing generic promises together in both emissions. The existing [collection copy hook](../../../compiler/types/definition.php#L299) was false for int8, int16 and float. It describes selected collection recipes. Exception had native move evidence without public move. Mixed and dynamic had unknown native evidence. Unique failed source copy. These are inputs to an eligibility test, not a final whitelist.
- 45 borrowed collection signatures with numeric published, 26 admitted and 19 unavailable. The following table records concrete publication only.

| T | vector<T> | hash<T,int> | hash<int,T> |
|---|---|---|---|
| int, uint32, string, shared<S> | yes | yes | yes |
| int32, uint16, bool, weak<S>, ?int | yes | yes | no |
| byte | no | yes | no |
| uint64 | no | yes | yes |
| float | yes | no | no |
| int8, int16, unique<S> | no | no | no |

The current hash key set contains uint64 despite its arithmetic exclusion. Keep its existing key support. Do not equate HashKey with Integer or Equatable. G4 must check admitted key policies, including allocation identity and compatibility keys. No new collection combinations follow automatically from G1.

### Body sharing control

Use `relay<T>(T $x): T` returning its input and `outer<T>(T $x): T` calling relay<T>. Both declare Copyable. Count generic definitions excluding declarations, call sites and entry points before optimization.

| Callers | C++ bodies | LLVM bodies | Shared target |
|---|---:|---:|---:|
| int, float, string and repeat int | 6 | 6 | 2 |
| int, int8, int16, int32, byte, uint16, uint32 | 14 | 14 | 2 |
| Same seven, both binders declare all four current constraints | 14 | 14 | 2 |

The repeated int reused its instance. Count semantic bindings, body preparations, emitted algorithm definitions and adapter definitions separately. A wrapper per tuple containing the original algorithm fails the sharing test. An optimized native compiler may inline or clone functions independently.

## Implementation proposal

### G1 — Capability foundation

| Slice | Work and exit test |
|---|---|
| G1.1 | Update the owning contracts first. Record independent expectations for missing, partial, reordered and explicit constraints, diagnostic provenance, replacement and strict inequality. Preserve existing explicit declarations. |
| G1.2 | Parse optional and partial where clauses on all three declaration forms. Fill omitted positions independently after parsing and retain source provenance. Verify an explicit Movable or Equatable can be used without Element. |
| G1.3 | Generate a small validated implication graph from one compiler capability declaration. Reject cycles, unknown edges and inconsistent concrete providers. Precompute masks. Share closure between symbolic forwarding and concrete validation. Keep concrete capability tests with their existing owners. |
| G1.4 | Define Element through independent source and physical evidence. Require source copy, executable replacement and safe lifetime operations. Test absent, prohibited and unknown evidence separately. Audit scalars, handles, carriers, records, nested destruction, providers, builders, boxes and published collections. Do not infer bitwise relocation from size. |
| G1.5 | Bind Integer to the active [integer generator](../../../tools/api_generator/php/compiler_families.php#L76). Verify all implied promises and metadata removal. Admit both strict spellings from the same observation. Keep loose equality, truth and hash permissions separate. Stage arithmetic syntax for G3. |
| G1.6 | Check symbolic requirements before concrete calls. Test forwarding to weaker promises, two unrelated binders, receiver versus method binders, explicit versus inferred arguments, dropped requirements and existing vector signature compatibility. Preserve all existing destination checks. |
| G1.7 | Verify both backends using the current specialized path. Compare incremental and fresh output after changing one constraint, changing an implication, deleting a provider and recovering. Measure generator size, declarations, preparation work, PHP memory and compile wall. Review the Element eligibility matrix before G2. |

Keep new constraints internal or experimental until their public guarantees are implemented. In particular, avoid publishing a partial Integer arithmetic surface or HashKey backed only by a compiler flag.

### G2 — Descriptor foundation

| Slice | Work and exit test |
|---|---|
| G2.1 | Freeze the current specialized reference. Start with synchronous authored free functions, bare binders, by-value parameters, const borrows and owned returns. Identify unsupported lowering forms explicitly. Preserve existing records, methods, callbacks and exported ABI on their current path. |
| G2.2 | Separate the validated call binding from the algorithm's identity. Retain concrete signature and lifetime checks at call sites. Publish one prepared symbolic body per eligible declaration. Record binder-to-binder forwarding through the call graph, including repeated, reordered and recursive uses. |
| G2.3 | Derive the physical requirements of already validated operations. Compute transitive needs at the preparation/lowering boundary for mutually recursive calls. Use a fixed private signature per declaration across all callers. No permission inference from use. |
| G2.4 | Reuse the publication-owned layout cache pattern. Resolve concrete layouts and lifetime recipes lazily, then select an immutable runtime projection only where needed. Pass descriptors first in declaration order. Forward the same descriptor or a stable subset without allocation. No descriptor on each value. |
| G2.5 | Define one backend-neutral call plan. Start with addresses of caller-owned independent argument slots, borrowed addresses and aligned inactive result storage. Make cleanup ownership and successful result activation explicit. Test failure during argument acquisition, callee execution and result construction. |
| G2.6 | Implement the shared route together in C++ and LLVM. First prove an unused const borrow, then identity and nested forwarding with distinct scalar and managed layouts. Use direct operations for proven trivial cases. Test a throwing copy, over-alignment, nontrivial cleanup and alias order. |
| G2.7 | Preserve per-source publication, dependencies, generation retirement and diagnostics. Reuse typed binding checks without re-preparing each tuple. Compare resident and fresh builds after caller addition/removal, last demand removal, body edits that change physical needs, signature edits and recovery. No specialization fallback inside the measured shared subset. |
| G2.8 | Run the two-body controls on dev002, C++ and LLVM, optimized and unoptimized. Compare compilation stages, retained and peak memory, runtime, emitted bytes, optimized IR, adapter calls and stripped text size. Include cross-unit visibility and opaque controls. Review before widening or switching defaults. |

A private descriptor may be unnecessary when the call merely transports an address. Prefer a stable storage descriptor over many caller-specific subsets. The [vector study](../benchmarks/descriptor_vector/README.md) found that opaque helper boundaries were costly. Compare visible and opaque paths, including ordinary Clang without LTO. Do not infer production timings from prototypes.

### Decisions agreed before G1

1. **Element lifetime guarantee.** Start with a proven nonthrowing relocation into aligned inactive storage, ending the source exactly once, plus nonthrowing destruction. A staged copy may throw before replacement commits. Distinguish this from source move syntax and vector shift assignment. Leave unproven cases ineligible until an adapter is justified. Preserve older Copyable-only APIs.
2. **Collection availability.** Keep formation and publication separate. Retain the existing symbolic borrowed vector path. Report a missing concrete specialization as a publication restriction. Revisit open vector/hash formation in G4. Do not promise arbitrary collections from Element alone during the transition.
3. **Shared calling convention.** Start with one address-based private convention for generic storage, with optional descriptor facts. Reserve the width/signedness integer word convention for G3. Avoid requiring address-based calls for concrete nongeneric code. Maintain the specialized route as the reference until equivalence and performance are understood.
4. **Stages.** Review G1 independently before G2. G3 adds the integer cast and arithmetic pilot. G4 proves container requirements and HashKey, G5 covers imported generics. Keep the ORM field example parked.

## G1 results

2026-12-19, compared with `889508dbe`. The [normative rules](../../metaprogramming_contract.md#generic-capability-composition) were updated first. The specialized implementation remains the only production route. There is no new runtime ABI, generic arithmetic, cast syntax or container publication.

| Slice | Result |
|---|---|
| G1.1–2 | Default each omitted parameter to Element. Partial where clauses work in either order. Explicit constraints replace the default. Keep the high bit for implicit diagnostics. |
| G1.3 | [Generator](../../../tools/api_generator/php/compiler_families.php) validates dependency names, cycles and bit capacity and emits two transitive implication masks. Six names occupy six bits. HashKey is deferred to G4. |
| G1.4 | [Element](../../../compiler/04_analyze/prepare/generics.php#L306) requires source copy and replacement and positive physical evidence. Test direct and staged replacement independently. Exclude address-fixed values and authored cleanup without a safe transfer proof. |
| G1.5 | Bind Integer to the active generated numeric scalar set and integer kind. Validate strict identity and the admitted numeric range during generation and check the implied capabilities at binding. Permit same-binder strict inequality and standalone Equatable. |
| G1.6 | Forward through functions, records and methods. Check later-declared inline record arguments in the existing layout walk before publication, preserving cycle detection. Discard pending checks on success and failure. |
| G1.7 | Compare both specialized backends, incremental output, lifetime evidence, imported providers and costs. |

### Element eligibility

[Permanent matrix](../../../compiler/tests/compiler_capabilities/generic_capabilities/matrix.php) with numeric and JSON published. Every row checks omitted, explicit Element and explicit Integer binding. A successful binding says nothing about independent parameter mode, escape or collection recipe restrictions.

| Shapes | Count | Element | Integer |
|---|---:|---|---|
| int, int8, int16, int32, byte, uint16, uint32 | 7 | yes | yes |
| uint64, float, bool, string, integer enum | 5 | yes | no |
| Plain struct, implicit shared class, value class, shared and weak struct handles | 5 | yes | no |
| Nullable int, float, bool, string, int8, int16, uint32 and plain struct | 8 | yes | no |
| vector of int or string, hash of int or string keyed by string | 4 | yes | no |
| Two builders, Exception and nullable Exception, JSON document and reader, owning callable | 7 | yes | no |
| Unique struct handle | 1 | no, cannot copy | no |
| Struct with authored destructor, enclosing record and nullable form | 3 | no, unproven relocation | no |
| mixed, dynamic, nullable integer enum | 3 | no, insufficient native evidence | no |

The 43 shapes give 36 Element and seven Integer admissions. The 129 binding checks plus 27 declaration and body checks passed. Another 16 synthetic cases varied storage, staged replacement and negative or missing evidence. The [expanded provider check](../../../compiler/tests/compiler_capabilities/generic_capabilities/providers.php) emitted by-value generic forwarding for all 33 providers on both targets, including the two JSON types above. No native execution claim for those 33 probes.

[Grouped execution](../../../compiler/tests/compiler_capabilities/generic_capabilities/run.sh) passed on dev002 at -O0 and -O2 for C++ and LLVM. ASan and UBSan apply to compiled C++ code. The LLVM test adds address instrumentation to generated definitions. Archives were reused. [Incremental tests](../../../compiler/tests/compiler_capabilities/generic_capabilities/revisions.php) compare 12 edits per backend with fresh output, including constraint changes, weakening a forwarded promise, payload destructor edits, deletion, recovery and no-op reuse. Compiler policy changes regenerate the registry and load in a fresh compiler process. They are separate from source edits inside an incremental session.

The current [vector remove](../../../runtime/src/sequence/shared_vector_storage_impl.hpp#L183) shifts live slots and destroys the tail. Destructive relocation would leave a hole at the end and must avoid a second destruction. The [hash table](../../../runtime/src/hash/hash_storage.hpp#L62) relocates a key/value entry and assigns a live value on replacement. These recipes still require their own proofs. Element supplies no key hash or equality. Retain the publication matrix from the baseline above.

The default dev002 CTest run with 24 jobs passed 962 of 990 tests. The same 28 test names failed on the OD baseline. Generator validation passed locally and on dev002. The local mechanical style comparison retained the same 376 normalized findings.

### Performance on dev002

Generic relay and forwarding functions instantiated with int, float, byte and string, plus strict equality on int and string. Baseline uses explicit Copyable. G1 explicit uses the same source. G1 default omits Copyable on the two forwarding declarations. Equality retains explicit Copyable and Equatable for all builds. Twelve interleaved builds per variant, Clang 18 C++23 libc++, -O2 -g0, one job, mold, no PCH or compile cache. Runtime, JSON, LLVM support archives and separately compiled caller reused. Medians in milliseconds. Optimizer is nested in backend. Clang trace totals are cumulative. Native wall includes object processing and link. PHP wall includes startup. Independent medians need not sum.

| Target | PHP wall | Clang frontend | Backend | Optimizer | Link | Native wall | Overall wall |
|---|---:|---:|---:|---:|---:|---:|---:|
| C++ baseline | 109.17 | 24.57 | 12.96 | 5.28 | 29.64 | 96.58 | 209.73 |
| C++ explicit | 105.13 | 25.14 | 13.05 | 5.30 | 29.75 | 96.77 | 202.03 |
| C++ default | 106.73 | 25.38 | 13.01 | 5.30 | 31.99 | 97.78 | 207.02 |
| LLVM baseline | 107.43 | 23.88 | 16.86 | 7.86 | 33.84 | 121.72 | 229.90 |
| LLVM explicit | 109.59 | 24.53 | 16.73 | 7.94 | 29.78 | 119.28 | 234.81 |
| LLVM default | 110.13 | 23.77 | 16.61 | 7.91 | 30.41 | 118.70 | 232.20 |

Preparation alone, excluding module loading, used 12 rotating processes per variant pinned to CPU 6 with five warmups and 21 fresh preparations each. Median of medians for baseline / explicit / default was 2.142 / 2.141 / 2.136 ms. With 100 repeated calls it was 8.735 / 8.705 / 8.872 ms. The latter is a 1.6% increase for the stronger default over baseline. Peak PHP memory increased by 15,240 bytes for C++ and 15,224 for LLVM with the default. No general speedup claim.

The emitted text was byte-identical across variants within each target. Output stayed at 7,398 bytes for C++ and 8,733 for LLVM. Executables stayed at 1,025,864 and 1,034,864 bytes respectively. Each of 19 interleaved executions on CPU 6 checked a sum of 3,000,000 over six functions, 500,000 calls each. Constant arguments and the call boundary limit interpretation.

| Median ns per call | C++ baseline / explicit / default | LLVM baseline / explicit / default |
|---|---|---|
| int forwarding | 1.10 / 1.10 / 1.10 | 1.11 / 1.09 / 1.10 |
| float forwarding and conversion | 7.90 / 7.90 / 7.89 | 9.22 / 9.23 / 9.22 |
| byte forwarding | 1.09 / 1.09 / 1.10 | 1.09 / 1.10 / 1.09 |
| int equality | 1.09 / 1.09 / 1.09 | 1.10 / 1.09 / 1.09 |
| string equality | 21.47 / 21.47 / 21.47 | 23.02 / 23.03 / 23.02 |
| string forwarding and equality | 33.31 / 33.34 / 33.32 | 31.32 / 31.27 / 31.32 |
