# G4C — Shared vector operations

Doc Status: planning

Historical audit at `f70e88107`. See [G4C.1 results](#g4c1-results) for the implemented scope. See [G4C.0 lifetime and ABI audit](generic_vector_lifetime.md) before choosing the storage layout. The [G4B measurements](generic_composed_descriptors.md#g4b-results), [generic contract](../../metaprogramming_contract.md#generic-collections), [vector contract](../../vector_slice.md) and [traversal contract](../../collection_traversal.md) define the starting point.

## What was measured

On dev002 a temporary PHP probe compiled 12 element shapes × 16 PHS operations in three independent modes. In each program an ordinary function either executed the operation directly or called an explicitly bound generic free function with identical parameters and result. For the latter, shared generics were disabled then enabled. General API and numeric were selected. S is a struct with a single int field and C a class with the same field. Each program ran preparation, lowering and both emitters. This measures emission, without native compilation or execution. G4B's split benchmark is separate native evidence.

| Outcome | Concrete | Generic specialized | Sharing enabled |
|---|---:|---:|---:|
| Prepared | 192 | 192 | 192 |
| Missing collection parameter storage | 64 | 64 | 64 |
| Other unsupported lowering | 26 | 26 | 26 |
| Emitted on both targets | 102 | 102 | 102 |
| Of those, shared algorithms selected | — | 0 | 3 |

Every individual cell matched across modes for stage. The only selected algorithms returned a whole vector by copy for int, string and vector<int> elements. No operation on the vector contents shared an authored body. Treat these numbers as coverage of these particular signatures. The G4A sweep also includes unpublished types and hashes.

| T in vector&lt;T&gt; | Emitted / 16 | Remaining failures |
|---|---:|---|
| int | 16 | None |
| string | 15 | Writable fill loop |
| S | 14 | has, remove |
| C | 14 | has, reserve |
| vector&lt;int&gt; | 11 | has, reserve, clear, resize, writable fill |
| vector&lt;string&gt; | 11 | Same five |
| vector&lt;S&gt;, vector&lt;C&gt;, bool, ?int | 0 each | Parameter storage blocks every probe |
| weak&lt;S&gt; | 12 | Constant and variable indexed read, has, reserve |
| uint32 | 9 | has, remove, reserve, clear, resize, both loops |

Read probes used const reference, count, empty, index 0, index i, has(i), capacity, by-value foreach counting elements, and whole copy. Mutators used writable reference, append, set, remove, reserve(9), clear, resize(7,v), compact and writable foreach assigning v. Index parameters were int and value parameters were by value. For example:

```php
function read_at<T>(const vector<T> &$a, int $i):T { return $a[$i]; }
function push<T>(vector<T> &$a, T $v):void { $a[] = $v; }
```

A missing parameter masks later gaps. Do not equate any of these failures with a language prohibition or infer that adding a parameter route solves every operation.

## What to reuse

- [Vector capabilities](../../../compiler/types/vector.php) already separate indexing, append, mutation, traversal and membership. Use the prepared operation, access mode, conversions and storage root. Preserve declaration identity, inference and publication. Element alone grants neither equality nor an erase strategy.
- [Binding](../../../compiler/04_analyze/prepare/generics.php#L202) limits shared arguments, concrete parameters, writable references and results. [Plan selection](../../../compiler/04_analyze/prepare/shared_generics.php#L279) recognizes a small return grammar. Even a size query needs a new plan. A variable index requires a fixed int parameter alongside open shapes. Presence and mutators require bool and void results. Loops require control flow, cleanup and alias facts beyond a single return.
- [Signature selection](../../../compiler/05_backend/lowering/scalars.php#L96) and [nested sequence selection](../../../compiler/05_backend/lowering/sequences.php#L92) use different lists. A record can be a sequence element while its enclosing vector lacks a nested storage binding. [Member lowering](../../../compiler/05_backend/lowering/collections.php#L23), [count](../../../compiler/05_backend/lowering/calls.php#L480) and [LLVM sequences](../../../compiler/05_backend/emit_llvm/sequences.php#L138) also distinguish native wrappers and application sequences. Share the physical query with ordinary calls, including input, return and nested slots.
- [Native storage](../../../runtime/src/sequence/shared_vector_storage.hpp#L13) already owns a layout pointer, data pointer and two 32-bit counts. [Implementation](../../../runtime/src/sequence/shared_vector_storage_impl.hpp#L128) handles growth, rollback, aliased append and suffix shift. Native move leaves a live source. Descriptor relocation consumes it. Keep those guarantees distinct. Continue using the canonical native layout identity.
- [Generated access](../../../tools/api_generator/php/render_sequences.php#L482) provides private typed read views in runtime definitions. [Application sequence](../../../compiler/05_backend/native/sequence.hpp#L10) derives from shared storage. A generated wrapper contains it. Provide a qualified private storage projection for each representation category. A generic caller cannot simply cast between equally sized objects. Preserve public headers and native ABI. Use [existing layout checks](../../../compiler/05_backend/emit_llvm/native/packs.cpp#L64) for proven LLVM access, qualifying each wrapper first.
- Pass a live storage reference for an operation. Read count when the operation executes. A captured data pointer or count can go stale across later arguments. A read by copy needs the child physical width and copy/transfer into the call result, including normalized narrow scalars and ownership. Count needs neither. Keep whole-vector copies on the existing descriptor path. No new per-method function table or per-nesting algorithm.

## Direct LLVM copy

G4B on dev002 measured 24.651 ns specialized versus 28.470 ns visible for the direct int vector copy, a 15.5% increase. Forwarding improved from 46.338 to 28.355 ns. Inspection of optimized b1 and duplicate confirms that specialization initializes the destination then assigns. [Current initial lowering](../../../compiler/05_backend/lowering/collections.php#L899) creates a live empty vector. [Shared LLVM delivery](../../../compiler/05_backend/emit_llvm/function.php#L790) copies to inactive scratch, move-replaces that live vector and destroys the moved-from scratch. Visibility already removed the generic call. The extra lifetime work is a candidate cause. Isolate its contribution by measurement.

Prove freshness in lowering. For an owned, disjoint, inactive local, supply the final address as output and register destruction only on successful return. Keep initialized outputs, aliasing assignments, references, fields, caller-owned return slots and uncertain cases staged. Never construct over an initialized empty vector. Check throwing copies, discarded results, self-assignment, aliasing and nested forwarders. Inspect optimized calls and compare with G4B and specialization on identical workloads.

## Original proposal before G4C.0

| Slice | Work and review condition |
|---|---|
| C1 | Freeze the 192 cases × three routes in a grouped PHP harness. Count concrete bindings, shared bodies, callbacks, layouts and fallback reasons separately. Keep generated programs temporary. |
| C2 | Isolate fresh-result delivery and remeasure the direct LLVM regression before changing vector algorithms. Use the same lifetime decision on C++ where applicable. |
| C3 | Unify vector storage selection for ordinary and shared calls. Qualify private native storage access, child representation, copy, shift and cleanup. Recheck all 64 blocked cells, prioritizing nested records and class handles. |
| C4 | Extend shared plans with fixed parameter slots, bool and void delivery and prepared vector operations. Start with count, empty, capacity and index presence, including forwarding. Prove no unnecessary element callbacks. |
| C5 | Add constant and variable checked reads, child-to-result transfer and nested reads. Test negative and oversized indices, managed values, weak handles, narrow words and inline records. |
| C6 | Share writable argument delivery, append and replacement. Preserve selected receivers, conversions, alias safety, evaluation order and reacquisition after RHS effects. |
| C7 | Reuse native reserve, growth, clear, resize, compact and safe ordered erase. Test failed copies, retained capacity, first/last removal and aliased fill. |
| C8 | Reuse ordinary traversal for snapshots and live writable iteration. Preserve invalidation restrictions, early exit, unwind and worker checks. Avoid adding a separate generic loop interpreter. |
| C9 | Replay matrices, grouped native and sanitizer cases, incremental revisions and benchmarks on dev002. Compare both emitters with specialization and G4B for execution, compilation, memory, IR, binary size and implementation counts. |

Review after C1–C5 before mutations. Keep sharing opt-in. Preserve specialization outside qualified operations and report each fallback. Keep hash algorithms, additional publication, source changes, automatic borrowing, general monomorphization and runtime ABI redesign separate.

## G4C.1 results

The agreed nine slices supersede the original proposal above. Sharing remains opt-in. The vector keeps its 24-byte native layout, including its layout pointer. The existing growth symbol takes the address of the common storage base through the same pointer ABI. No additional public symbols, per-vector descriptors, type publications or source permissions.

| Slice | Implemented boundary |
|---|---|
| 1 | Update the two contracts and freeze the original 192 cases in each of three modes before compiler changes. |
| 2 | Distinguish inactive disjoint local result slots from already live destinations. |
| 3 | Pass fresh addresses directly and register cleanup after normal return. Retain staged delivery for live destinations. |
| 4 | Verify wrapper layout, project the dense header and qualify physical element access separately. Preserve the native provider for growth and final release. |
| 5 | Bind fixed int indices, writable receivers, bool and void results. Propagate physical demands through shared calls. Fall back on missing descriptor bindings. |
| 6 | Share count, empty, capacity and index presence without element callbacks. |
| 7 | Check constant or variable indices before slot arithmetic and copy the element to owned output. |
| 8 | Snapshot by-value inputs before mutation. Construct in spare capacity before publishing size. Use native alias-safe growth when full. |
| 9 | Verify emitted programs, implementation counts, failure paths, incremental equivalence and performance on dev002. |

The [lowering decision](../../../compiler/05_backend/lowering/collections.php) and the [C++ append body](../../../compiler/05_backend/emit_cpp/generics.php) show where the two lifetime transitions happen.

```php
$signature->construct_into($slot);
$this->scoped(fn() => $this->bound_call($source, $signature, $slot));
$this->function->instructions[] = new lowered_cleanup_local($drop, $slot, activate_result: true);
```

```cpp
if (v.size() == v.capacity()) return v.append_copy(p1);
d0->copy(d0, v.fresh_slot(d0->stride), p1);
v.finish_append();
```

### Coverage and verification

[Permanent tests](../../../compiler/tests/compiler_capabilities/shared_vectors) contain the sweep and the grouped program. Run `php compiler/tests/compiler_capabilities/shared_vectors/sweep.php "$(mktemp -d)"` and `OPT=-O2 bash compiler/tests/compiler_capabilities/shared_vectors/run.sh` from the root on dev002. The sweep generates temporary source and checks both emitters. Its 576 probes are separate from native execution.

| Per 192 cases | Both emit | Shared | Ordinary or specialized | Parameter storage missing | Other lowering gaps |
|---|---:|---:|---:|---:|---:|
| Concrete and specialization, each | 102 | 0 | 102 | 64 | 26 |
| G4B sharing | 102 | 3 | 99 | 64 | 26 |
| G4C.1 sharing | 107 | 43 | 64 | 64 | 21 |

The 43 include three whole copies, four observations on seven element shapes, and two reads plus append on four shapes (int, string, vector of int, vector of string). Five extra presence checks on S, C, uint32 and the two nested vectors also passed natively with sharing. Ordinary lowering still misses those five. The other failures in the original table persist. Parameter storage for vectors of S or C used as elements, bool and nullable int accounts for 64. Weak reads, narrow operations, some nested mutations and loops remain open. No narrow element inherits an eight-byte stride merely because its argument travels as a word.

The same grouped program went from 23 concrete signatures and bodies to zero concrete signatures, seven algorithms, four descriptor constants and 31 shared calls. Each algorithm has one external definition across units. Additional presence probes run only on the sharing route after counting. The separate timing fixture exercises four generic declarations over seven concrete bindings. ThinLTO can eliminate all four external bodies at link time.

C++ and LLVM passed specialization, opaque sharing, visible and forced-inline execution with ASan and UBSan. Checks include rebinding the receiver during RHS evaluation, same-vector append, nested copy independence, discarded results, spare and full failed acquisition, aliasing growth and final cleanup. The native harness injects copy failures through the existing operation contract. Bounds throws use the existing dev002 libc++abi allocator mismatch workaround only in the bounds subprocess. The older Integer suite also used that workaround. Other sanitizer checks remained enabled.

Composed, shared, Integer and generic capability groups passed. The 126-case collection replay in each mode retained 57 emissions, 44 unpublished specializations, 24 unavailable parameter layouts and one unsupported weak read. All 55 edits per backend and visibility policy matched clean builds, including changed literal indices, operation changes and updated argument types. Unchanged successful rebuilds prepared no bodies.

The default dev002 build succeeded. Both runs of `ctest --preset default -j24` passed 962 of 990 with the same 28 failing names as G4B. The style checker retained its previous findings with one shifted line number. The final compiler reproduced the benchmark sources byte for byte in the specialized, shared and visible configurations.

### Performance

[Vector data](g4c1_vectors.csv) and [delivery data](g4c1_delivery.csv) report medians from [vectors.py](../../../experiments/generic_visibility/vectors.py) and [collections.py](../../../experiments/generic_visibility/collections.py). Actual split SCPP output, dev002 Clang 18, libc++, -O2 -g0, serial compilation, LLD with one thread and one ThinLTO job, reused runtime archives, no PCH or compiler cache. Three shuffled compilation samples and eleven execution samples on CPU 6 per configuration. Native driver compiled separately without LTO. The scan sums 4,096 checked indexed reads. Append includes input reads and destruction. The two int append rows use 4,096 elements each, string append uses 32. Report ns per element for loops and ns per call otherwise.

| Without LTO | C++ specialized | C++ visible | LLVM specialized | LLVM visible |
|---|---:|---:|---:|---:|
| Direct int vector copy | 27.040 | 16.091 | 23.436 | 16.689 |
| Forwarded int vector copy | 37.635 | 15.994 | 46.095 | 16.424 |
| Checked int read | 2.083 | 1.096 | 1.753 | 1.392 |
| Scan | 1.543 | 0.219 | 1.539 | 0.238 |
| Reserved append | 2.662 | 1.561 | 3.308 | 1.777 |
| Growing append | 3.052 | 1.760 | 3.502 | 1.750 |
| String read | 29.109 | 27.446 | 30.434 | 25.846 |
| String append | 54.221 | 51.193 | 55.157 | 51.714 |

Fresh delivery alone measured 16.77 ns visible versus 23.59 specialized for direct LLVM copy, down from G4B's 28.47 visible. Final optimized LLVM calls copy once and drop once on each mutually exclusive normal or exceptional exit. The delivery fixture goes from 12 specialized bodies to six shared bodies. Optimized LLVM IR falls from 19,634 to 9,145 bytes. Total build time changes from 235.8 to 252.2 ms for LLVM and 399.2 to 327.1 ms for C++.

Visibility matters. Opaque reserved append takes 3.307 ns in C++ and 3.533 in LLVM, slower than specialization. Visible code eliminates all nine direct shared calls in the timed wrappers. With ThinLTO, visible scan reaches 0.074 and 0.073 ns per element. Both optimized loops contain vector loads and reductions. These are warm small-buffer measurements.

| Vector fixture without LTO | C++ specialized | C++ visible | LLVM specialized | LLVM visible |
|---|---:|---:|---:|---:|
| PHP wall ms | 115.9 | 116.2 | 122.0 | 116.0 |
| PHP peak bytes | 22520584 | 22683624 | 22629344 | 22801056 |
| Clang frontend ms | 34.6 | 42.9 | 21.8 | 22.0 |
| Backend ms including optimizer | 19.3 | 27.2 | 19.0 | 31.0 |
| Optimizer ms | 8.4 | 15.7 | 7.6 | 16.2 |
| Link ms | 47.7 | 43.3 | 47.5 | 47.6 |
| Native wall ms | 151.2 | 161.8 | 145.3 | 163.0 |
| Total wall ms | 268.5 | 276.0 | 267.9 | 281.1 |
| Emitted bytes | 8183 | 12350 | 12280 | 12665 |
| Optimized IR bytes | 29681 | 32445 | 17521 | 21086 |
| Stripped bytes | 639448 | 639384 | 657424 | 657328 |

Trace stages are cumulative and nested. Total includes PHP and native subprocesses. Visibility adds optimization work on the vector fixture and slightly reduces stripped size. Keep specialization as the reference and measure larger programs before changing defaults.
