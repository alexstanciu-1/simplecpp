# G4B — Composable physical descriptors and recursive call binding

Doc Status: planning

Audit at `b1106e769`. Pre-implementation observations. See [results](#g4b-results) below. [G4A](generic_collection_composition.md#g4a-results) established eligibility. The [shared implementation contract](../../metaprogramming_contract.md#shared-generic-implementations) owns source behavior and the private calling convention.

## Baseline

Focused local PHS probe using general API and numeric, in a fresh program per row and mode. Counted published generic implementations with bodies and lowering-unit algorithms before optimization using the [G2 counts technique](../../../compiler/tests/compiler_capabilities/shared_generics/counts.php). Both C++ and LLVM emitters completed. No native timing or execution claim. Each vector row uses int and string. Hash rows use their four ordered pairs. Counts omit nongeneric callers.

| Body and input | Specialized bodies, sharing off | Specialized bodies, sharing on | Shared algorithms on |
|---|---:|---:|---:|
| Return borrowed T by copy, scalar control | 2 | 0 | 1 |
| Ignore borrowed T bound to vector of vector | 2 | 2 | 0 |
| Ignore borrowed vector of T | 2 | 2 | 0 |
| Count borrowed vector of T | 2 | 2 | 0 |
| Return borrowed vector of T by copy | 2 | 2 | 0 |
| Return first element | 2 | 2 | 0 |
| Forward nested vector to a vector count helper, two functions | 4 | 4 | 0 |
| Ignore borrowed hash of V,K | 4 | 4 | 0 |
| Return hash value by key | 4 | 4 | 0 |

The control used two physical descriptor constants. The collection rows used zero shared generic descriptors. Native collection layouts still exist. An ignored input isolates binding and address delivery from count, indexing and key policy.

## Trace and reuse

1. [Preparation](../../../compiler/04_analyze/prepare/prepare.php#L4339) checks explicit positions and the existing narrow inference rules. [Resolution](../../../compiler/types/resolution.php#L463) checks symbolic children and selects canonical published or application types. Keep semantic identity, constraint diagnostics and provider dependencies here.
2. [Direct binding](../../../compiler/04_analyze/prepare/generics.php#L147) substitutes an exact binder. Its gate admits abstract parameters, numeric scalars and strings, bare inputs and binder or int results. A miss can intern a specialized signature immediately. [Demand resolution](../../../compiler/04_analyze/prepare/generics.php#L235) can also fall back after body analysis. Preserve both validation and retirement. Count signatures separately from executable bodies.
3. [Plan selection](../../../compiler/04_analyze/prepare/shared_generics.php#L246) recognizes small returns, integer calculations and a direct forwarding edge. [Propagation](../../../compiler/04_analyze/prepare/shared_generics.php#L114) maps binder positions and numeric ranges. It cannot express a child, constructed argument or constant inside a forwarded shape. Name-only cycle detection with positional remapping needs a bounded shape-aware counterpart. Keep rejection of growing recursion.
4. [Call lowering](../../../compiler/05_backend/lowering/calls.php#L110) selects value or view and mostly word or string output. [Descriptor selection](../../../compiler/05_backend/lowering/scalar_ir.php#L344) falls back to word outside text and range cases. This is safe only behind today's gate. A normalized eight-byte word does not establish a native element stride. Reuse the [publication-local carrier cache pattern](physical_descriptor_a1_a3.md) and existing provider layout facts.
5. The [private descriptor](../../../compiler/05_backend/native/generic_storage.hpp) already carries stride, alignment, context-aware copy and drop, and an arguments pointer. [C++](../../../compiler/05_backend/emit_cpp/generics.php#L42) and [LLVM](../../../compiler/05_backend/emit_llvm/generics.php#L10) emit local constants with null children. LLVM spells string size and alignment directly. Both paths use dynamic stack storage for forwarded copies. Keep successful-construction guards and exceptional cleanup. Bound size, alignment padding and total temporary demand before admitting larger values.
6. [Vector](../../../runtime/src/sequence/shared_vector_storage.hpp#L16) owns a layout pointer and compares [layout addresses](../../../runtime/src/sequence/shared_vector_storage_impl.hpp#L19). Its move leaves a source to destroy. [Hash](../../../runtime/src/hash/hash_storage.hpp#L65) relocates only live entries and ends their source lifetimes. Native entry order K,V differs from semantic V,K. Neither native callback table takes the generic descriptor context. Retain the native layout owner and adapt each convention once. No reinterpretation of equal-sized wrappers.
7. [Worker checks](../../../compiler/04_analyze/prepare/mt_safety.php#L97) currently rely on by-value forwarding and actual transferable inputs and output. A shared implementation must preserve all existing restrictions. [Publication](../../../compiler/04_analyze/prepare/shared_generics.php#L229) and [binding updates](../../../compiler/04_analyze/prepare/generics.php#L156) must track ordered shapes, modes, physical dependencies, route, callee demands and visible bodies even if descriptor counts stay constant.

## Proposed order

| Slice | Work and exit condition |
|---|---|
| B1 | Freeze the probes and negative cases. Count canonical types, concrete signature instances, bodies, shared algorithms, descriptor data, callbacks and native adapters independently. |
| B2 | Represent closed types, binder positions, vector children and ordered hash children in prepared signatures. Rebuild changed children through ordinary resolution. Reuse existing inference and reject unpublished applications. Check identical, swapped, repeated and fixed arguments. |
| B3 | Resolve physical needs lazily per publication. Distinguish borrowed address, normalized call transport, native slot layout and required operations. No default word for unknown layouts. Cross-check both emitters against target facts. |
| B4 | Substitute demands along forwarding edges. Lift a needed composed descriptor to the outer concrete caller, or project a child of an already available descriptor. Preserve declaration order with deterministic ordering for extra composed needs. Reject expanding cycles without constructing an unbounded graph. |
| B5 | Prove descriptor-free borrow and forwarding for already executable vector and hash references. Two or four bindings should each share one body per declaration, with no typed bridge. Include nested forwarding and a bare binder bound to a collection. Hold count for G4C unless a common view is already proven. |
| B6 | Exercise nonempty child data through whole-value copy and forwarding on representative existing providers. Test inactive output, over-alignment, throwing acquisition, reverse rollback, relocation and staged replacement independently. Use existing native operations where needed and count any per-shape glue. Never retain a call-local descriptor in an escaping value. |
| B7 | Verify stable cross-unit identity, aliasing, worker confinement, bounded temporaries, incremental edits, failed builds, recovery and last-use retirement. Compare changes to child layout and policy with unchanged function arity. |
| B8 | On dev002 compare specialization, shared and optimizer-visible routes on C++ and LLVM. Measure preparation, native build, execution, memory, output volume and size. Replay the G4A matrices. Keep sharing opt-in pending review. |

A caller using `outer<T>(const vector<vector<T>> &$rows)` can forward to `inner<vector<T>>($rows)` without creating a runtime descriptor if inner only borrows and ignores its argument. If inner needs to copy a vector of T, the caller must supply that complete operation. A descriptor for T alone cannot answer it. A known shape can be emitted as immutable data at the outer concrete site. Runtime composition and global registration are unnecessary for this proof.

G4B should prove transport, composition and lifetime on existing providers. G4C owns general vector operations and G4D owns general hash operations. Leave new publication, user-authored key policies, imported descriptor ABI, new inference, general mutation and generic method sharing outside this goal. Keep G4A's 25 lowering gaps and two additional probes visible.

## G4B results

G4B.1–G4B.8 completed behind the shared-generics switch. Specialization remains the default. No runtime ABI or source admission changes. The example below comes from [binding](../../../compiler/04_analyze/prepare/generics.php). Substitution recurses through ordered children and uses ordinary publication.

```php
$value = $this->substitute($binders, $type->value_type);
$key = $this->substitute($binders, $type->key_type);
return $value && $key ? Type_Resolution::collection('hash', $value, $key) : null;
```

[Plan propagation](../../../compiler/04_analyze/prepare/shared_generics.php) maps a request for a whole collection back through the forwarded parameter. A borrow alone has no descriptor. An outer concrete caller supplies the complete immutable operation when needed. [Signature lowering](../../../compiler/05_backend/lowering/scalar_ir.php) selects the private layout.

```php
generic_call_binding::collection($type) => generic_collection_layout::of($type)->value,
```

Five qualified copy/drop/commit layouts cover int and string vectors, nested int vectors and int-valued hashes with int or string keys. Native layout identity stays with the existing provider. Each unit emits its own child-first constants in source order. No descriptor escapes into a collection. The existing native providers perform the actual collection copy. The separate relocation projection is exercised by the native lifetime test. Production native move-commit still destroys its moved-from source. The compiler limits forwarded copies to 64 per frame, at most 24 bytes plus seven padding bytes apiece for current layouts. Revisit this bound before adding larger providers.

### Implementation counts

The [grouped probes](../../../compiler/tests/compiler_capabilities/composed_generics/counts.php) compile 13 independent programs per mode. Canonical first-parameter identities remain distinct within each program. Each concrete signature in these tests has one prepared body. Counts sum across programs, with repeated types across programs counted again.

| Probe | Canonical inputs | Reference signatures | Remaining signatures | Shared algorithms | Constants |
|---|---:|---:|---:|---:|---:|
| Scalar copy | 2 | 2 | 0 | 1 | 2 |
| Ignore T bound to nested vector, vector borrow | 4 | 4 | 0 | 2 | 0 |
| Vector copy | 2 | 2 | 0 | 1 | 4 |
| Nested borrow through two declarations | 2 | 4 | 0 | 2 | 0 |
| Hash borrow, swapped binders, repeated binder | 10 | 10 | 0 | 3 | 0 |
| Hash copy | 4 | 4 | 2 | 1 | 4 |
| Count, first element, nested count, hash lookup | 10 | 12 | 12 | 0 | 0 |
| Total | 34 | 38 | 14 | 10 | 10 |

String-valued hash copies retain specialization. Direct by-value collection inputs also retain specialization. A shared forwarder can stage copies for a by-value callee. The split runtime fixture checks ten canonical definitions. The separate performance fixture has four collection layouts plus two child constants, twelve copy/drop callbacks before optimization, six shared algorithms replacing twelve specialized symbols, and zero typed call bridges. The eight collection callback symbols disappear in both visible binaries. Native collection infrastructure remains linked.

### Verification on dev002

- [Grouped runner](../../../compiler/tests/compiler_capabilities/composed_generics/run.sh) passed C++ and LLVM at -O2 under ASan and UBSan in specialized, shared, visible and inline modes. Includes independent cross-unit nested copies, discard, self-assignment, fixed keys and alias isolation. The shared modes invoke the emitted staged function with a 128-byte-aligned child, inject failure on each of three acquisitions and verify reverse cleanup. Replacement, self-replacement and relocation are checked separately. Both preparation routes rejected expanding recursion and the worker-local violation.
- [Revisions](../../../compiler/tests/compiler_capabilities/shared_generics/revisions.php) passed 47 states × two backends × three shared visibility modes. Fresh and resident outputs matched. Failed edits retained prior outputs. Recovery, unchanged builds, last use, changes in child types and key policy and transitions to specialization passed.
- G2, G3 and generic capability runners passed. Only the G3 integer runner used its documented ASan allocation/deallocation mismatch override for the existing toolchain exception path. The new composed tests used ordinary sanitizer settings.
- Both G4A sweeps matched. Of 126 signatures, 57 emitted on both targets, 44 lacked publication, 24 lacked parameter storage and one stopped at a weak vector read. The separate class-keyed has and named hash field initializer observations remain open. No new collection engines were introduced.
- Default build succeeded. CTest at -j24 passed 962/990 in 91.16 seconds. The 28 failed test names matched G4A exactly. Mechanical style output matched the baseline. This is a comparison against an already failing suite.

### Measurements

[Raw medians](generic_composed_descriptors_dev002.csv) from [the split benchmark](../../../experiments/generic_visibility/collections.py). Clang 18, libc++, -O2, no LTO, serial native builds with existing archives and precompiled harness. Three shuffled timed builds per route after warm-up. Total includes the PHP process, native compilation and link. Optimizer time is a subset of backend time. Separate preparation-only medians over 15 fresh PHP processes per mode on CPU 6, timing Program_Frontend after module loading, were 5.407 ms specialized, 4.370 shared, 4.407 visible and 4.372 inline. These small samples describe this fixture only.

| Backend and mode | Total ms | Native ms | PHP peak bytes | Emitted bytes | Optimized IR bytes | Stripped bytes |
|---|---:|---:|---:|---:|---:|---:|
| C++ specialized | 403.01 | 285.12 | 22496392 | 9659 | 43981 | 640472 |
| C++ visible | 330.09 | 215.19 | 22539352 | 14696 | 25507 | 639720 |
| LLVM specialized | 255.09 | 128.94 | 22617840 | 14874 | 19634 | 842224 |
| LLVM visible | 245.91 | 125.30 | 22664440 | 11315 | 10880 | 841312 |

[Execution harness](../../../experiments/generic_visibility/collections.cpp) used 11 shuffled runs on CPU 6 with 50,000 calls per sample and checked sums. Each vector and the int-key hash held eight entries. The string-key hash held one. Times in ns per call include the consumer. Borrow probes return a constant and isolate transport. Hash workloads include a full copy and a read.

| Workload | C++ specialized | C++ visible | LLVM specialized | LLVM visible |
|---|---:|---:|---:|---:|
| Int vector direct | 27.19 | 26.62 | 24.65 | 28.47 |
| Int vector forwarded | 37.84 | 26.38 | 46.34 | 28.36 |
| String vector forwarded | 228.99 | 212.51 | 447.83 | 218.00 |
| Int-key hash forwarded | 119.91 | 118.36 | 344.04 | 119.48 |
| String-key hash forwarded | 107.09 | 103.06 | 273.87 | 106.63 |

Opaque sharing retained nine hot shared calls and raised borrow cost from about 1.32 to 1.97 ns. Both visibility policies removed all nine and measured about 1.10 ns. Direct LLVM vector copy regressed by 15.5%. Optimized specialized code calls scpp_vector_assign. Visible code retains scpp_vec_copy, scpp_vector_move_replace and scpp_vec_drop for scratch. Investigate direct construction into a proven fresh destination separately, preserving rollback for live destinations. C++ source volume grew 52% even though optimized IR shrank. The shared body counts measure transport and copying only. G4C and G4D still own vector and hash algorithms.
