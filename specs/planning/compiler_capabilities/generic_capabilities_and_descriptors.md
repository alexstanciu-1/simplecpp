# G1–G2 — Explicit generic capabilities and shared implementations

Doc Status: planning

2026-12-19 · Baseline `889508dbe`. G1 implemented following this audit. See [G1 measurements](#g1-results). G2 is an opt-in experiment. See [G2 measurements](#g2-results). This plan supersedes the proposed Addable pilot in [2.2](operator_composition.md). The [generic](../../type_use_modifiers.md#authored-generic-free-functions), [lifetime](../../metaprogramming_contract.md) and [evaluation](../../expression_evaluation.md) contracts still describe production. See also the [physical plan](physical_type_descriptors.md#proposed-descriptor-contract) and [native ownership model](../two_traversal_preparation.md).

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
4. **Stages.** Review G1 independently before G2. G3 adds the integer cast and arithmetic pilot. G4 proves container requirements, HashKey and shared collection algorithms. The former G5 proposal for imported generics is retired. [Authored collections](generic_collection_composition.md#authored-collections-after-g4) are a separate goal after G4. Keep the ORM field example parked.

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

## G2 results

2026-12-19 · Reference at `9bd0123d4`. The [private convention](../../metaprogramming_contract.md#shared-generic-implementations) was recorded first. The default continues to specialize. Use `SCPP_SHARED_GENERICS=1` for the experiment in a fresh compiler process with its own output directory. Keep the setting fixed for the session.

### What shares

| Slice | Implemented scope |
|---|---|
| G2.1 | Synchronous authored free functions with bare binders, word-transport arithmetic scalars and owned strings. One return of an input, an integer literal or a direct forwarding call with positional input references. Const borrows, independent by-value inputs and owned results. Explicit and inferred calls use the same path. |
| G2.2 | [Preparation](../../../compiler/04_analyze/prepare/generics.php) keeps typed signature slots and their watches. The source owner summarizes the symbolic body once. A typed external binding needs an adapter. Forwarding within the graph goes directly to the shared callee. |
| G2.3 | [Graph closure](../../../compiler/04_analyze/prepare/shared_generics.php) maps repeated and reordered arguments, propagates descriptor needs to stability through cycles and preserves the existing recursive binding restrictions. It reads settled summaries across sources. A const address passed to an unused borrow requires no descriptor. |
| G2.4 | [Publication](../../../compiler/05_backend/lowering/publication.php) interns the needed projections per unit. The [private descriptor](../../../compiler/05_backend/native/generic_storage.hpp) carries stride, alignment, context-aware copy and drop, and an ordered child descriptor pointer. No relocation slot is used by these operations. The two built-in projections are transported words and strings. The native test supplies composed context. Production collection descriptors remain G4 work. |
| G2.5 | Caller-owned input snapshots and borrowed addresses use the existing typed boundary. The shared body constructs forwarded copies in aligned temporary storage and passes inactive output down the call chain. Only successful acquisitions enter the cleanup list. |
| G2.6 | [C++](../../../compiler/05_backend/emit_cpp/generics.php) emits scoped guards. [LLVM](../../../compiler/05_backend/emit_llvm/generics.php) emits direct word loads and stores in the copy operation, native string operations and unwind edges per live prefix. Both use the same positional plan. Shared C++ units remain intact during partitioning. |
| G2.7 | Compare resident with fresh emitted files on each edit. Preserve previous good output on failure. Retire the shared implementation when its final demand disappears. |
| G2.8 | Compare specialized and shared paths in the same compiler, including separate source units, optimizer controls and native execution. |

More complex bodies, casts, equality, generic records and methods, other physical families, explicit moves and unsupported edges keep their prior path. Shared operations do not change collection publication or impose a descriptor on each value. The private word projection represents the existing 64-bit argument transport, including float bits. It does not describe the inline field layout of a narrow integer.

### Counts and correctness on dev002

Run [the grouped test](../../../compiler/tests/compiler_capabilities/shared_generics/run.sh) at both optimization levels. The [two-declaration control](../../../compiler/tests/compiler_capabilities/shared_generics/counts.php) requires exactly the following counts on each backend. Both modes also perform the original two symbolic body checks. Typed adapters contain only boundary conversions and a call. Counts precede native optimization.

| Callers | Concrete bodies prepared, reference → shared | Algorithm definitions | Additional typed adapters | C++ source bytes | LLVM bytes |
|---|---:|---:|---:|---:|---:|
| int, float, string, int again | 6 → 0 | 6 → 2 | 0 → 3 | 4,255 → 4,644 | 4,317 → 4,954 |
| Seven integers | 14 → 0 | 14 → 2 | 0 → 7 | 7,244 → 6,487 | 4,803 → 5,302 |
| Seven integers with all four original promises | 14 → 0 | 14 → 2 | 0 → 7 | 7,244 → 6,487 | 4,803 → 5,302 |

Each needed physical representation also has one copy and drop operation per emitting unit. The first row needs word and string, the other two only word. The seven-integer case reduces algorithm count by 86% and algorithm-plus-boundary count by 36%. Total emitted bytes can still increase.

Both targets passed at `-O0` and `-O2` on dev002. The specialized and shared three-file programs check widths, float bits, strings, repeated and reordered bindings and borrowed input. The [native harness](../../../compiler/tests/compiler_capabilities/shared_generics/lifetime.cpp) passes one input twice, delegates through a child descriptor with alignment 128, and throws at the first copy, second copy and result acquisition in the callee. It checks cleanup order, output liveness, source preservation and final release. C++ and the harness use ASan and UBSan. Emitted LLVM definitions use ASan. Support archives are reused. The recursive control verifies descriptor propagation without executing its unbounded cycle.

[Incremental equivalence](../../../compiler/tests/compiler_capabilities/shared_generics/revisions.php) passed 15 revisions per target including a transitive descriptor change with the same public signature, switching to a specialized body and back, adding a caller, removing the last demand, signature edits, deletion, recovery and no-op reuse. The G1 grouped checks also passed with sharing enabled, including 156 binding and declaration checks, 16 physical cases and 12 incremental edits per target.

The default dev002 suite (`ctest --preset default -j24`) passed 962/990 with the same 28 failing test names as G1. The local mechanical style comparison showed the same 376 normalized findings. PHP lint and whitespace checks passed.

### Compilation and memory

Same six workloads and checksum as G1. The single unit contains the two Copyable functions, strict equality and six drivers. The split build puts relay and outer in separate translation units from each other and the drivers. Strict equality stays specialized in both modes. All pairs below show specialized → shared. Clang 18, libc++, C++23, -g0, one job, mold, no LTO, PCH or compile cache. Reused runtime, JSON, LLVM support archives and separately compiled timing caller. Ten alternating builds at -O2 and four at -O0 per configuration. Cumulative Clang trace times in ms include the generated native bridge on LLVM. Optimization is nested in backend. Link, native and overall walls are independently timed medians, including object processing in native and startup in overall.

| Target and units | Clang frontend | Backend | Optimizer | Link | Native wall | Overall wall |
|---|---:|---:|---:|---:|---:|---:|
| C++ one -O2 | 24.86 → 32.72 | 13.01 → 16.58 | 5.30 → 7.59 | 31.01 → 36.01 | 98.40 → 114.75 | 208.48 → 219.30 |
| C++ split -O2 | 34.00 → 48.03 | 17.96 → 20.77 | 7.34 → 9.07 | 30.97 → 29.93 | 154.24 → 178.51 | 261.76 → 290.96 |
| LLVM one -O2 | 25.89 → 25.97 | 13.95 → 17.39 | 5.47 → 7.70 | 33.52 → 30.48 | 124.34 → 122.62 | 236.58 → 236.78 |
| LLVM split -O2 | 26.84 → 26.81 | 20.00 → 20.95 | 7.71 → 8.02 | 30.63 → 32.75 | 165.82 → 172.23 | 275.52 → 280.42 |
| C++ one -O0 | 24.62 → 31.78 | 3.93 → 4.52 | 0.05 → 0.06 | 31.55 → 34.02 | 87.97 → 98.05 | 194.61 → 206.84 |
| C++ split -O0 | 32.97 → 47.19 | 6.82 → 6.76 | 0.11 → 0.10 | 28.74 → 30.68 | 134.96 → 159.69 | 244.67 → 271.71 |
| LLVM one -O0 | 25.57 → 26.11 | 4.60 → 5.41 | 0.09 → 0.09 | 28.80 → 31.26 | 106.99 → 112.77 | 216.03 → 218.22 |
| LLVM split -O0 | 26.33 → 26.03 | 7.85 → 7.09 | 0.15 → 0.14 | 34.54 → 35.69 | 157.35 → 148.61 | 269.04 → 259.83 |

Preparation alone with Xdebug off on CPU 6 used 12 alternating processes per mode, five warmups then 21 fresh preparations each, median of process medians. Live heap delta is PHP usage immediately after preparation less usage after module load and cycle collection, with the prepared program retained. It includes any uncollected allocations. Absolute peak includes loaded code.

| Units | Preparation ms | Live heap delta bytes | Peak preparation bytes |
|---|---:|---:|---:|
| One | 2.171 → 1.622 | 196,312 → 146,856 | 14,292,312 → 14,335,160 |
| Split | 2.239 → 1.686 | 201,656 → 151,824 | 14,298,408 → 14,341,160 |

| Target | PHP peak through emission | Emitted bytes | Optimized textual IR bytes | Stripped .text bytes | Stripped executable bytes |
|---|---:|---:|---:|---:|---:|
| C++ one | 22,009,320 → 22,034,776 | 7,398 → 7,470 | 19,121 → 24,633 | 422,638 → 422,958 | 639,048 → 639,664 |
| C++ split | 22,010,952 → 22,049,632 | 7,628 → 8,418 | 26,130 → 27,183 | 422,654 → 422,830 | 639,080 → 639,520 |
| LLVM one | 22,132,464 → 22,183,096 | 8,733 → 9,158 | 11,940 → 13,405 | 425,550 → 425,726 | 644,440 → 645,016 |
| LLVM split | 22,138,600 → 22,181,000 | 11,235 → 10,603 | 13,717 → 13,975 | 425,502 → 425,646 | 644,536 → 644,936 |

The size comparison uses -O2. IR counts include all emitted application and bridge units compiled with Clang -S -emit-llvm. File names and metadata contribute. Each executable includes the same timing harness and runtime for its target.

### Execution and optimizer visibility

Median ns per driver call over 15 alternating runs pinned to CPU 6. Each run checked 3,000,000 across six groups of 500,000 calls. Drivers forward constant values. Constant folding makes this a sensitive test of optimizer visibility and limits extrapolation to arbitrary workloads.

| Target | int | float and cast | byte | int equality | string equality | string forward and compare |
|---|---:|---:|---:|---:|---:|---:|
| C++ one -O2 | 1.10 → 5.05 | 7.90 → 12.74 | 1.09 → 5.26 | 1.09 → 1.10 | 21.48 → 20.66 | 33.29 → 32.23 |
| C++ split -O2 | 1.54 → 5.57 | 8.77 → 13.15 | 1.53 → 5.47 | 1.09 → 1.10 | 20.82 → 21.70 | 32.85 → 35.66 |
| LLVM one -O2 | 1.09 → 5.29 | 9.20 → 13.58 | 1.09 → 5.24 | 1.09 → 1.09 | 23.00 → 22.99 | 31.48 → 30.39 |
| LLVM split -O2 | 1.54 → 5.25 | 10.50 → 14.23 | 1.52 → 5.46 | 1.09 → 1.09 | 22.99 → 23.83 | 32.15 → 32.35 |
| C++ one -O0 | 2.85 → 15.01 | 11.62 → 20.69 | 3.07 → 15.02 | 2.84 → 2.85 | 23.67 → 23.44 | 43.96 → 51.03 |
| C++ split -O0 | 2.85 → 15.31 | 11.38 → 20.88 | 3.06 → 15.04 | 2.62 → 2.85 | 23.66 → 23.22 | 43.52 → 51.04 |
| LLVM one -O0 | 2.96 → 6.97 | 12.24 → 16.42 | 2.84 → 7.01 | 2.40 → 2.41 | 24.92 → 24.93 | 34.25 → 35.62 |
| LLVM split -O0 | 2.86 → 7.20 | 12.42 → 16.64 | 2.84 → 7.23 | 2.18 → 2.18 | 24.94 → 25.15 | 33.37 → 35.87 |

In the single-unit integer reference the optimized driver returns 1. With sharing the typed adapter disappears from that driver, but the call to `scpp_g_outer` survives. Both backends inline relay into outer. Each successful outer call retains dynamically aligned temporary storage, two indirect copies and one indirect drop. A separate cleanup edge handles a failed result copy. The split build keeps opaque calls across units, including the typed boundary and the shared relay call.

A separate single-unit experiment changed only the two emitted shared algorithm annotations. Median integer ns for noinline / ordinary / always-inline were 3.50 / 5.05 / 1.10 in C++ and 3.05 / 5.29 / 1.09 in LLVM. The noinline control still exposes definitions within a unit. The split build supplies the actual opaque boundary. Forced inlining recovered the constant integer timing, with some alignment IR still visible in LLVM. These annotations are absent from compiler output. They give no evidence of the same benefit across separate units.

**Review recommendation.** Keep specialization as default. Investigate fixed-size caller scratch and selective optimizer visibility for small nonrecursive forwarding bodies, including nonconstant arguments and split builds, before changing policy. The experiment demonstrates shared algorithms and lower preparation cost. Typed adapters still grow with externally demanded tuples, and these small binaries did not shrink.
