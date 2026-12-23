# Goal 3 — collection algorithms

Doc Status: planning

Baseline `b74608652`. This is a local audit. No source, ABI or implementation change is proposed as an automatic consequence of a failed probe.

## What actually shares

Focused PHS probes used one requested generic function per program, called through a concrete wrapper. The forwarding probe also declared an identity helper. Each ran with sharing disabled and with `SCPP_SHARED_GENERICS=unified`. After preparation, check the requested declaration's shared plan and ordinary flag, lower once and finish both C++ and LLVM emission. Count the requested function only. These observations establish emission, not native execution or performance.

| Bindings | Shapes | Previous shared route in unified mode | Specialized in unified mode | Common lowering failure |
|---|---:|---:|---:|---:|
| vector of int, string or vector of int | 33 | 12 | 19 | 2 |
| hash of (int,string), (int,int), (string,int), (string,string), (vector of int,int) in V,K order | 40 | 2 | 37 | 1 |
| Total | 73 | 14 | 56 | 3 |

Zero of these collection algorithms used an ordinary shared body. Specialization alone emitted 70 cases. Goal 2's whole-value identity over a binder T instantiated with a collection is a different test from indexing a declared vector of T.

* Four vector shapes shared for all three bindings — checked read, append from the same vector, reserve and exchange via a temporary. Indexed while, value foreach, copy between vectors, passing an indexed value to another generic, nested read, writable foreach and append in a while loop used specialization where they emitted.
* Only whole hash copy for the two integer-value bindings shared. Count, read, has, write, remove, value foreach and writable fill all required specialization where they emitted. The presence probe uses the published has method. Indexed isset has separate source rules.
* The same three failures reproduced in concrete functions with no generics. Writable foreach assigning through the element failed for vector of string and vector of vector of int. [String traversal](../../../compiler/05_backend/lowering/collections.php#L997) excludes writable slots. [Sequence traversal](../../../compiler/05_backend/lowering/sequences.php#L384) limits writable elements to records and handles. Calling has on hash of vector of int keyed by int reached unsupported call lowering. All three passed preparation. Preserve these as regression controls.

## What can be reused

1. [Preparation](../../../compiler/04_analyze/prepare/prepare.php#L1199) already tracks the iteration source and writable restrictions. [Generic capabilities](../../../compiler/04_analyze/prepare/generics.php#L599) qualify nested applications and HashKey independently of runtime publication. Keep permissions there. [Element eligibility](../../../compiler/04_analyze/prepare/element_contract.php) currently follows a selected result binder and a narrow expression set. It cannot describe arbitrary fixed or void results, multiple active operands or indexed destinations.
2. [Vector selection](../../../compiler/04_analyze/prepare/shared_generics.php#L294) recognizes twelve operations. Its first-parameter, single-binder and statement-shape restrictions explain why adding ordinary control flow loses sharing. [Publication](../../../compiler/05_backend/lowering/publication.php#L289) still chooses between ordinary bodies and operation streams. Reuse prepared operation facts and physical leaves. Keep loop construction, argument order, calls and rollback in the ordinary function machinery.
3. [Whole-value layouts](../../../compiler/types/definition.php#L447) cover five private representations. Their child lists describe storage. They do not prove a checked read, an insertion, a traversal operation or a key policy. The [vector provider](../../../runtime/src/sequence/shared_vector_storage.hpp#L17) owns range operations. Independent Element relocation consumes its source. Preserve that distinction.
4. [Hash storage](../../../runtime/src/hash/hash_storage.hpp#L20) already owns ordered entries, holes and index maintenance. The typed table applies its key policy during lookup. Reuse the published provider for probing and equality. A generic body should neither reconstruct table internals nor deduce equality from key width. [Existing hash lowering](../../../compiler/05_backend/lowering/hashes.php#L775) has distinct read, presence, store and traversal paths.
5. Reuse [collection fixtures](../../../compiler/tests/compiler_capabilities/generic_collections/bindings.phs), [vector lifetime cases](../../../compiler/tests/compiler_capabilities/shared_vectors/locals.inc), [incremental edits](../../../compiler/tests/compiler_capabilities/shared_generics/revisions.php) and the [Goal 2 controls](coverage.md#goal-2-observations). Assert the actual caller route alongside runtime output.

## Proposed implementation order

1. **Ordinary collection bodies.** Start by fixing the three concrete controls through common operations. Generalize the existing prepared summary and argument binding to ordered receiver and binder requirements, fixed results and void. Prove count, checked read, two receivers and forwarding through a generic call. A header-only operation needs no independent element copy provider.
2. **Vector algorithms.** Reuse the vector primitives for reads, replacement, append, reserve, resize, clear and removal in ordinary control flow. Test exchange, self-append across growth, aliased source and destination, nested reads and early exit. Snapshot before an invalidating operation and commit after successful acquisition.
3. **Hash algorithms and traversal.** Bind V and K separately, including repeated concrete types. Use existing key policy and provider operations for presence, checked lookup, insertion, replacement and removal. Share traversal control where possible. Capture extent once, reload on advance, skip holes, preserve insertion order and write through immediately. Respect [writable storage restrictions](../../collection_traversal.md#php-writable-vector-and-hash-foreach). Exercise embedded NUL, identity keys, nested values, erase and reinsert.
4. **Composition and verification.** Combine calls, loops, mutation and failure in split modules. Test worker rejection through indirect dependencies, recursion limits, edits, deletion and recovery. Replay grouped sanitizer tests and matrices on dev002, compare fresh and incremental outputs, count shared bodies and fallbacks, and measure opaque and visible builds against specialization and Goal 2. Retire a stream only after its consumers migrate.

Keep the native ABI, source contracts and default unchanged. Keep specialization for unsupported physical combinations and diagnose unpublished applications separately. No new public constraints, per-operation descriptor vtable, new collection engine or mandatory code reduction. Discuss any additional publication or source permissions separately.
