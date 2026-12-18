# Composition 1.7 — Borrowing, aliasing and reference lifetime

Doc Status: planning

Baseline audit at `61dceaff4`. See [B1–B7 results](#b1b7-results) for the implementation. [Native reference safety](../../native_reference_safety.md) · [Ownership](../../ownership_slice.md) · [Type modifiers](../../type_use_modifiers.md) · [Traversal](../../collection_traversal.md) · [Destruction and final release](destruction_final_release.md)

## Central distinction

Borrowing a named variable designates a slot. Replacing the value stored there is observable through every alias. Selecting a field of an owner designates a slot in the object selected at argument evaluation. Rebinding the owner afterwards must leave that field selected and alive. A reference return preserves the caller's slot through the parameter identified by the signature. A private snapshot has separate semantics even when the compiler can avoid a physical copy.

Keep four decisions independent.

- **Origin and identity.** Which declaration owns the storage, what projection was selected, and which bindings name it? Distinct parameter declarations can denote the same caller slot.
- **Access.** Can this operation observe, replace or transfer? A readonly handle protects the handle slot. The payload follows its own permissions.
- **Lifetime.** What keeps the selection valid, when does it expire, and what can invalidate it? A call, loop iteration, cursor frame and worker join impose different boundaries.
- **Physical transport.** Lower the already selected storage to a reference, pointer, held owner, scoped element or adapter. Keep physical distinctions out of source admission.

## Compiler walk

| Stage | What exists | Remaining concern |
|---|---|---|
| Parsing and symbols | [Call and function nodes](../../../compiler/03_parse/structures/functions.php) preserve modes, named argument order and the reference result's parameter index. [Local alias nodes](../../../compiler/03_parse/structures/common.php) resolve to the original binding. | Keep signature identity and incremental dependencies when a parameter mode, returned origin or callable contract changes. |
| Signature preparation | [Function preparation](../../../compiler/04_analyze/prepare/functions.php) distinguishes parameter families, synchronous restrictions and a unique writable return origin. [Type resolution](../../../compiler/types/resolution.php) excludes whole results and limits callback components. | Admission of a valid origin is wider than lowering support. Generic functions currently exclude reference returns. |
| Body preparation | [bind_reference, local_alias and reference_return](../../../compiler/04_analyze/prepare/prepare.php) require exact storage, preserve lexical identity, record writable inputs and check the returned binding. [Readonly_Access](../../../compiler/04_analyze/prepare/readonly.php) follows captures and protects inline fields. | Scoped field retention, unique receiver exclusion, flow invalidation, writable iteration and capture checks use distinct mechanisms. Do not equate different storage IDs with proven non-aliasing. |
| Lowering | [Signature lowering](../../../compiler/05_backend/lowering/scalars.php) mixes result representation checks with reference transport. [Calls](../../../compiler/05_backend/lowering/calls.php) stage arguments in written order and scope shared receiver retention. [Places](../../../compiler/05_backend/lowering/expressions.php) and [returns](../../../compiler/05_backend/lowering/returns.php) already support stable slot identity. | A whole-slot return can fail in a value-result check before reaching reference lowering. Hash and Exception probes instead fail at the call expression. Cursor alias forwarding fails at a name expression. |
| Emission | [C++](../../../compiler/05_backend/emit_cpp/function.php) has reference result types and [LLVM](../../../compiler/05_backend/emit_llvm/function.php) uses pointers. Both consume cleanup edges. | Prove that the caller gets the same address, without a temporary, extra retain, destruction or lost mutation. Check indirect-result precedence and native wrappers. |

## Direct-call matrix on dev002

For each of 36 PHP-flavor spellings, try readonly and writable forwarding, each directly and through a local alias, then a same-origin reference return bound to a local alias. The forwarding target has an empty body. The last shape combines producer and consumer, so failures can occur at either end. All emitted pairs were compiled to objects using Clang and libc++ on dev002. The probes did not link or execute every combination.

| Probe | Emitted and compiled on both | Rejected during preparation | Failed during common lowering |
|---|---:|---:|---:|
| Readonly forwarding | 27 | 9 | 0 |
| Readonly alias forwarding | 27 | 9 | 0 |
| Writable forwarding | 26 | 10 | 0 |
| Writable alias forwarding | 25 | 10 | 1 |
| Same-origin return and alias | 12 | 14 | 10 |
| Total | 117 | 52 | 11 |

All 234 emitted target objects compiled. Preparation rejections include wrong use contexts and non-value forms. They are separate from implementation gaps. The five source shapes are reproducible by substituting the type T and using const or writable parameters in the forwarding pair.

```php
function useIt(const T &$v):void {}
function direct(const T &$v):void { useIt($v); }
function viaAlias(const T &$v):void { $a =& $v; useIt($a); }
function &pick(T &$v):T { return $v; }
function returned(T &$v):void { $a =& pick($v); }
```

| Sampled forms | Current behavior |
|---|---|
| int, int8, uint16, string, null, integer enum, class handle, shared, weak, unique, ?int, vector<int> | All five shapes compiled. This includes the null-only slot control. |
| float, bool, ?string, mixed, dynamic, json_document, json_pull_reader, text_builder | All four argument shapes compiled. Reference return failed at the declaration in common lowering. |
| hash<int,string>, Exception | All four argument shapes compiled. Returning and binding the reference failed at the call expression in common lowering. |
| Struct, value class, payload enum | Four argument shapes compiled. Return rejected by the scoped writable record requirement. |
| Fixed byte array, owned function | Readonly direct and alias forwarding compiled. Writable and reference-return forms rejected. |
| cursor<items> | Direct writable forwarding compiled. Writable lexical alias forwarding passed preparation and failed lowering. Readonly and reference-return forms rejected. |
| void, never, nullable record, three result families, segment<int>, callback<int,int> | None of the five reference shapes were admitted. A segment is itself a bounded view and a callback can itself have reference inputs. These probes ask to borrow the wrapper. |

A second publication with 33 imported field providers produced 132 successful forwarding cases and 33 reference-return lowering failures. All 264 forwarding objects compiled. This publication overlaps the first sample. Do not add these as independent type counts. Provider-specific copy, close and thread rules remain in force.

A grouped executable at `-O2` passed on both backends. Writing 9.5 through a lexical alias of a float writer changed the readonly view while its 2.5 by-value snapshot stayed unchanged. A bool observer saw a write through another parameter. An alias of a forwarded int reference updated the original caller variable. All 11 selected existing CTest cases passed, including references, field lifetime, callable origins, cursors and collection callbacks.

Focused controls rejected returning a local, two writable origins, a readonly alias write, borrowing a literal, direct vector indexing, aliasing a whole result, and borrowing a field through a named inline or unique holder. A named shared holder's field and a return forwarded through an alias emitted. The reference-default control was rejected at declaration, before testing escape. [Parameter defaults](../../../compiler/04_analyze/prepare/functions.php) explicitly defer reference defaults despite the normative description of admitted defaults. Confirm the intended surface separately.

## Lifetime inventory beyond whole-slot forwarding

| Boundary | Current mechanism and audit priority |
|---|---|
| Shared, implicit class, unique and weak | A handle borrow is independent of its payload. The shared field path holds the chosen receiver through normal and exceptional return. A unique operation requires an unaliased owner or a protected receiver. Weak payload use requires locking. Preserve these proofs. |
| Records and enums | A writable inline record parameter may replace the whole value when ordinary assignment permits. Lending an individual field of a named inline record has narrower admission. Returning an embedded slot needs its own lifetime proof. |
| Nullable and results | Presence and result success are observations. Extracting a payload does not produce a stable reference. Mutable calls invalidate affected guard facts. Take bindings and unique consumption have separate state. |
| Strings, boxes and provider values | A string slot, a pinned byte view and a provider alias have different lifetimes. [Byte view analysis](../../../compiler/04_analyze/prepare/byte_view.php) tracks invalidating writes. [Runtime calls](../../../compiler/05_backend/lowering/runtime_calls.php) use reference masks, retained slots and borrowed locals. Check that adapters preserve these distinctions. |
| Vectors, hashes, fixed arrays and segments | Borrowing a container slot survives replacement. Element slots may relocate. Writable foreach lends the selected element only to eligible calls. [Private reader optimization](../../../compiler/05_backend/lowering/private_readers.php) must preserve snapshots and observable destruction. |
| Callables, methods, constructors and generics | Capture escape, invocation modes, retained receivers and reference origins are separate contracts. Constructors admit specific readonly borrowing. [Generic preparation](../../../compiler/04_analyze/prepare/generics.php) supports restricted inference and rejects reference returns. No widening proposed. |
| Globals, statics and temporaries | Storage duration alone does not grant argument or return eligibility. The ordinary binder asks for a local binding or an admitted whole field. Retain the same-origin rule. |
| Generators, async and joined workers | Cursor ownership and scoped advancement, frame storage through suspension, and joined segment borrows use different end points. [Worker admission](../../../compiler/04_analyze/prepare/mt_safety.php) and [segment provisioning](../../../compiler/04_analyze/prepare/mt_provisioning.php) remain separate from ordinary references. |

## Agreed sequence

1. B1. Establish permanent grouped positive and negative probes. Add mutation, release counts, same-slot argument permutations, source edits and named forwarding. Keep generated combinations temporary.
2. B2. Reuse prepared origin, mode, exact storage and lifetime evidence. Distinguish whole-slot, held field and iteration cases without allocating new facts for ordinary value expressions.
3. B3. Resolve direct same-origin returns before ordinary value transport. Derive representation from the existing parameter slot. Exercise declaration and caller paths together.
4. B4. Verify provider, collection and boxed slot returns independently of copying or extraction. Confirm which existing admitted forms have a stable address. Discuss any proposed restriction before implementation.
5. B5. Decide whether cursor aliases are supported for synchronous forwarding. Preserve single ownership, close and move invalidation. Do not create another frame.
6. B6. Audit write invalidation across possible aliases, receiver selection, callback captures, exceptions, suspension and worker joins. Preserve conservative snapshot fallback.
7. B7. Replay both matrices, measure target equivalence, incremental edits, compiler cost, emitted volume and removed dispatch.

Keep reference defaults, new field receiver forms, escaping interior references and broader generic signatures out of the first implementation. No public Borrowable trait is proposed. Stability depends on the selected place, operation and required lifetime.

## B1–B7 results

The source [reference contract](../../native_reference_safety.md#same-origin-returns) and [cursor rules](../../generators_v0_2.md) were updated before implementation. The signature still publishes one parameter index. The call maps it through named arguments and aliases to the original binding. No extra per-expression object or runtime type descriptor was needed.

| Slice | Implemented and checked |
|---|---|
| B1 | [Matrix](../../../compiler/tests/compiler_capabilities/borrowing/matrix.php), cross-unit record fixtures, cursor controls and grouped native checks. Generated sources and objects live in temporary directories. |
| B2 | Direct whole-slot and shorter scoped borrows share the synchronous call restriction. Field binding still requires the shorter scope. Existing storage IDs, argument modes and selected receiver facts remain authoritative. |
| B3 | A direct reference signature takes its output storage and owner information from the prepared parameter. Inline structs and value classes may forward that slot. Payload enums retain their previous restriction. |
| B4 | A reference call returns its address before value-result allocation. The first native replay caught two definitions of the same nullable string slot on both targets. The corrected path allocates no private nullable result. |
| B5 | Lexical aliases bind before owning local initialization. A borrowed cursor alias advances the same frame and cannot be moved into an owning parameter. |
| B6 | Presence and record narrowing share a stable-slot test. Reference parameters cannot rely on distinct IDs to rule out aliasing. A fieldless owner with an instance method needs receiver storage even when the optimized destructor only emits a literal. The final method test initially triggered a C++ UBSan null reference. The fix preserves the existing record and owner ABI. |
| B7 | Compared preparation, both emissions, native compilation, grouped execution, incremental recovery, compiler cost and dispatch. |

### Replay on dev002

| Standard PHS matrix | Compiled on both, before → after | Preparation rejections after | Lowering failures after |
|---|---:|---:|---:|
| Readonly forwarding | 27 → 27 | 9 | 0 |
| Readonly alias | 27 → 27 | 9 | 0 |
| Writable forwarding | 26 → 26 | 10 | 0 |
| Writable alias | 25 → 26 | 10 | 0 |
| Same-origin return | 12 → 24 | 12 | 0 |
| Total | 117 → 130 | 50 | 0 |

Only the struct and value-class returns changed admission. The other 11 improvements repair previously admitted programs. The expanded publication went from 132 to 165 compiled cases, recovering all 33 reference returns. Standard and expanded runs compiled 260 and 330 Clang objects respectively. The publications overlap. These counts establish signature, forwarding and alias emission for the sampled shapes. They do not establish every provider operation at runtime.

Run `php compiler/tests/compiler_capabilities/borrowing/matrix.php "$(mktemp -d)"` from the repository root. Add `providers` on the expanded publication. Compile each output separately with Clang, C++23, libc++ and the publication's generated public include directory. Inspect rejected diagnostics separately. The runner asserts admission by shape and only catches frontend diagnostics, with any lowering or emitter failure fatal.

The [grouped executable](../../../compiler/tests/compiler_capabilities/borrowing/main.phs) covers mutation through returned float, bool, nullable text, boxed and hash slots, replacement of a JSON reader followed by use through its original binding, same-slot nullable observation, final method forwarding and exactly one tracked destructor on unwinding. Run `bash compiler/tests/compiler_capabilities/borrowing/run.sh` with `OPT=-O0` and `OPT=-O2`. Both passed on both backends. C++ uses ASan and UBSan, emitted LLVM functions receive ASan attributes, and native support archives are reused. The [record cases](../../../compiler/tests/compiler_capabilities/record_references.phs) also check whole-slot mutation through a named relay and a string snapshot passed alongside its writer. Cursor tests exercise advancement, closure, move rejection and exception cleanup.

[Incremental tests](../../../compiler/tests/compiler_capabilities/record_references_incremental.php) compare a named PHS caller with fresh C++ and LLVM output through a returned index change, provider deletion and recovery. The last successful bundle survives the error. The existing PHS, C++ and JS parameter mode edits also pass. No new syntax was added.

### Cost and remaining optimization work

In signature selection, 12 tests involving `returns_reference` become one origin check. In direct call result selection three exclusions become one early reference path. These are source predicates, including subconditions, not machine branches. The separate closure and final instruction result handling remain. Generated dispatch did not change.

An optional optimization pass over stable prepared bodies can later prove more by-value snapshots safe to borrow. Keep the existing private reader proof as the bounded fast path. Cache any additional parameter effects with dependencies on callees and invalidate after edits. Account for later arguments, writes through aliases, transfer, retention, capture, suspension, observable acquisition failure and destruction. A proof may change physical delivery only. The semantic mode, copy admission, caller-visible value and ABI remain fixed. No general scanner or broader copy elision was added.

The dev002 default suite with 24 jobs passed 962 of 990. The 28 failing test names matched the D1–D7 baseline. The 11 focused tests passed. Isolated record and cursor tests took 1.69 and 1.75 seconds. The existing borrowed collection callback and native reference tests took 4.93 and 3.27 seconds in isolation and remain in the default suite. Local style checking reproduced the 376 baseline findings after line-number normalization. PHP lint and whitespace checks passed.

### Performance on existing programs

Measured against a copy of the pre-goal compiler on dev002. The single-unit PHS control covers direct and forwarded int reference returns, readonly lexical alias forwarding, a string snapshot with a same-slot writer, inline record update and string alias length. Each backend emitted byte-identical source before and after (2,403 C++ bytes or 3,607 LLVM bytes). The linked binaries retained their sizes of 1,239,800 and 1,248,776 bytes respectively. New admissions have no executable baseline. This control does not measure the added storage needed for a formerly invalid fieldless receiver.

Clang with libc++, `-O2 -g0`, one job, mold, no PCH or compilation cache, reused support and runtime archives and a precompiled timing harness. Builds alternate old and new compilers. Native wall includes object handling and linking. Overall wall includes the PHP invocation and output publication. Optimizer trace time is nested within backend time. All timings below are medians, so columns need not sum. The harness pins execution to CPU 6, calls each operation 500,000 times per sample and checks a total of 3,000,000 over all six operations.

Two initial six-build runs showed variable wall times. The longer replay used 20 builds per cell and 19 execution samples per workload.

| ms except peak | C++ before | C++ after | LLVM before | LLVM after |
|---|---:|---:|---:|---:|
| Lower and emit | 1.31 | 1.27 | 1.23 | 1.22 |
| PHP wall | 109.35 | 112.86 | 109.89 | 110.04 |
| PHP peak bytes | 22,137,080 | 22,136,168 | 22,239,136 | 22,238,152 |
| Clang frontend | 8.12 | 8.08 | — | — |
| Backend including optimizer | 8.92 | 8.99 | 10.74 | 9.77 |
| Optimizer | 3.50 | 3.51 | 4.61 | 4.23 |
| Link | 32.09 | 33.84 | 34.15 | 33.92 |
| Native wall | 77.63 | 78.70 | 70.36 | 68.82 |
| Overall wall | 189.01 | 193.77 | 181.64 | 179.71 |

Direct, forwarded, readonly and inline-update controls measured 1.10–1.11 ns per call. String snapshot with writer went from 19.42 to 19.25 ns in C++ and 21.67 to 21.60 ns in LLVM. Alias length went from 7.53 to 7.50 ns and stayed at 8.85 ns respectively. Identical emitted programs and variation across runs give no evidence of an execution speedup.
