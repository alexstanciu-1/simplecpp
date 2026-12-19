# G4C — Shared vector operations

Doc Status: planning

Audit at `f70e88107`. Discussion only. See [G4C.0 lifetime and ABI audit](generic_vector_lifetime.md) before choosing the storage layout. The [G4B measurements](generic_composed_descriptors.md#g4b-results), [generic contract](../../metaprogramming_contract.md#generic-collections), [vector contract](../../vector_slice.md) and [traversal contract](../../collection_traversal.md) define the starting point.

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

## Proposed order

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
