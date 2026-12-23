# G4 audit — Element, HashKey and shared collection algorithms

Doc Status: planning

Baseline `802d05934`. The audit describes G3. See [G4A results](#g4a-results) for the implemented rules and measurements. The [generic contract](../../metaprogramming_contract.md), [vector](../../vector_slice.md), [hash](../../hash_slice.md) and [traversal](../../collection_traversal.md) contracts remain authoritative.

## Findings

**Use Element for both vector elements and hash values.** Use a separate HashKey constraint for keys. Separate forming the source type, proving an operation, and having an executable layout. The [G3 shared convention](generic_integer_arithmetic.md) is a starting point for generic calls. It does not yet describe collection storage.

### Focused probes

Local PHP-flavor scratch modules with general API and numeric enabled. S has an int field and C is a class with an int field. Each test compiled a standalone function, either reading from a const reference and returning by value, or writing through a writable reference. Vector writes append. Hash writes use a named key. Each cell below shows read/write. E means both emitters completed, P means preparation rejected the source, L means shared scalar lowering failed. No native execution, performance or general completeness claim.

| X | vector<X> | hash<X,int> | hash<int,X> |
|---|---|---|---|
| int, uint32, string, C, shared<S> | E/E | E/E | E/E |
| int32, S, vector<int> | E/E | E/E | P/P |
| byte | P/P | E/E | P/P |
| int8, unique<S> | P/P | P/P | P/P |
| uint64 | P/P | L/L | E/E |
| bool, ?int, vector<C> | L/L | E/E | P/P |
| float | L/L | P/P | P/P |
| weak<S> | L/E | E/E | P/P |
| vector<vector<int>> | E/E | L/L | P/P |
| vector<S>, hash<int,int>, hash<S,string> | L/L | L/L | P/P |

21 choices × three roles × two operations = 126. With and without sharing, 57 E, 44 P and 25 L. P combines different causes. For example int8 satisfies Element but lacks these recipes. Unique fails the copy obligation. In separate binding probes all 20 other choices passed Element preparation, including hash<S,string> whose borrowed generic call then failed lowering. A separate nullable class key read also emitted. Do not generalize borrowed signature or emission success to ownership, construction or native correctness.

Representative source shapes, with each X substituted before parsing:

```php
function read_at(const vector<X> &$a, int $i): X { return $a[$i]; }
function append_to(vector<X> &$a, X $v): void { $a[] = $v; }
function lookup(const hash<X,int> &$a, int $k): X { return $a[$k]; }
function store(hash<X,int> &$a, int $k, X $v): void { $a[$k] = $v; }
```

For the key column substitute int for the value and X for the key. The enabled shared switch made no difference to these concrete signatures. Additional generic probes admitted vector<T> count, read and append with int callers. The [binding selector](../../../compiler/04_analyze/prepare/generics.php#L158) requires bare binder parameters and excludes writable references, so these still specialize. A borrowed vector<T> declaration admitted DefaultConstructible alone. Returning a copied element then correctly required Copyable. Both hash<T,int> and hash<int,T> failed formation. HashKey is unknown.

## What to keep

- [Resolution](../../../compiler/types/resolution.php#L477) first consults published specializations and then application factories. [Element-owned caches and weak keyed indexes](../../../compiler/types/definition.php#L318) already preserve canonical identities by child identity and generation. Retain the identity of each used composition. Avoid generating an implementation class and algorithm set for each tuple.
- [Element](../../../compiler/04_analyze/prepare/generics.php#L438) already requires positive copy, safe move construction, destruction and replacement evidence. Copy may throw. Storage, source copy and replacement must be executable. Zero initialization, default construction, equality, ordering, hashing and worker transfer are separate.
- [Vector storage](../../../runtime/src/sequence/shared_vector_storage.hpp#L13) already owns common growth, alignment, checked access, rollback and a trivial fast path. Its descriptor is stored in the vector. The [prototype](../benchmarks/descriptor_vector/README.md) passes it externally. Equal footprint on a target does not establish ABI interchangeability.
- [Hash storage](../../../runtime/src/hash/hash_storage.hpp#L19) already owns insertion order, holes, live bytes, reserve, rebuild and removal. Retain the bucket index. The typed [entry and policy layer](../../../runtime/src/hash/hash_storage.hpp#L63) still templates K, V and Policy, including probing equality, replacement and iteration. Move those dependencies to the descriptor boundary before considering another hash algorithm.
- [Key metadata](../../../runtime/metadata/runtime.json#L828) publishes int64, uint32, uint64 and string. [Shared records](../../../compiler/types/struct.php#L1379) use allocation identity. Preserve full string bytes including NUL, numeric strings, compatibility uint64 without arithmetic, and stable owner identity across mutation. Explicitly test optional owners, null and adjusted views before migrating them. Weak-key structures have different retention semantics.
- Reuse prepared indexing, mutation, membership, places and iteration capabilities. [Nested writes](../../vector_slice.md#L10) capture receivers and keys once, then follow the current path after RHS evaluation. Do not retain interior addresses across a potentially reallocating operation. Preserve live writable iteration and by-value snapshot semantics.

## Where sharing stopped at G3

1. **Preparation.** Symbolic vector formation is bespoke. No general two-child symbolic hash, recursively substituted collection signature or independent HashKey witness exists. Forwarding currently understands bare positions. Separate a borrowed shape from permission to construct, read by copy, replace or erase. G4A tightened borrowed-vector declarations to Element. Distinguish invalid key, missing publication and unavailable executable operation before lowering.
2. **Physical operations.** The [private descriptor](../../../compiler/05_backend/native/generic_storage.hpp) supplies stride, alignment, copy, drop and a child pointer. Its current emitters materialize word/string and integer bounds. No general relocation, replacement, live-range operation or populated collection child graph exists. A normalized eight-byte argument word does not establish an element's native stride. Provide checked packing and unpacking where layouts differ.
3. **Lifetime mismatch.** [Vector move](../../../runtime/src/sequence/shared_vector_storage_impl.hpp#L101) leaves sources live for a subsequent destroy. Hash relocation ends their lifetimes itself. Adopt exactly one relocation contract that ends source lifetime and adapt each engine once. The existing [vector layout](../../../runtime/src/sequence/vector_element_layout.hpp#L11) requires nonthrowing move assignment for shifting. Hash set also move-assigns V. Element can allow staged replacement. Prove a safe shift or use an equivalent relocation into vacated storage where legal. Do not call a throwing assignment from a noexcept engine. Current native provider guarantees remain in force.
4. **Composition.** Existing native callbacks generally lack descriptor context. A universal vector-of-vector copy needs access to its child layout. Use immutable, interned descriptors with shared context-aware operations. Hash entry layout computes aligned K and V offsets, checked stride and alignment, with rollback if V acquisition fails after K. Keep source argument order V,K even if the entry stores K first. Canonicalize across units because [vector assignment](../../../runtime/src/sequence/shared_vector_storage_impl.hpp#L18) compares layout addresses. Equal descriptors in different translation units may have different addresses.
5. **Lowering and publication.** This local profile has 15 concrete vector and 14 concrete hash compiler classes, plus application paths. The two generated files total 7,222 lines, including shared support. [Hash storage dispatch](../../../compiler/05_backend/lowering/hashes.php#L103) alone names 25 variants. [Vector and hash place selection](../../../compiler/05_backend/lowering/declarations.php#L944) also depends on representation. These are inventory counts, not a deletion estimate. Keep existing public types, headers and entry points as explicit boundaries. A mutable reference requires a compatible live view or a retained native route. A detached conversion copy changes aliasing.

## Decisions

1. Keep Element as the omitted constraint for T and V. Require it for symbolic collections including borrows. Validate optional lookup carriers, default-filled resize, nonthrowing erase shift, element membership and worker transfer separately.
2. Add explicit HashKey implying Element for this version. Keys require storage and stable copying. They are never replaced during value updates, so the Element replacement guarantee is stronger than strictly necessary. Accept this for simplicity while the existing key set satisfies it. Require coherent, stable, nonthrowing hash and equality, with equal keys hashing equally. Keep these separate from public Equatable. Integer implies HashKey. Preserve native publication separately. Integer append stays a separate policy. HashKey uses the last available promise bit in the current mask.
3. Keep one canonical internal vector representation and one hash representation per engine, with a descriptor per used composition and one shared body per algorithm. Preserve the native ABI. Start by adapting current engines. Pass descriptors first only when required. Reuse receiver-owned layout information when available. Resolve trivial operations statically and keep small bodies visible on both targets.
4. Prove shared generic consumers of existing collections before expanding publication. Then introduce open internal formation for proven compositions. Do not require a published nullable<V> just for strict lookup. Keep current provider publication requirements for APIs that expose optional lookup. Discuss any source expansion separately.
5. Separate the question of writing collection methods in Simple C++ from sharing the existing engines. Authored implementations would additionally need checked uninitialized storage, construction and relocation primitives, mutable receivers, and key-policy calls. Avoid exposing raw pointers to source code. Start with ordinary authored callers and descriptor-backed runtime operations.

## G4 roadmap

| Goal | Scope and exit test |
|---|---|
| G4A | Establish the eligibility, key-policy and operation matrix. Resolve borrowed compatibility, staged replacement and publication boundaries. Add HashKey binding and forwarding with negative tests. |
| G4B | Introduce composable physical operations and recursive call binding. Test over-alignment, throwing copy, partial rollback, self-aliasing, cross-unit identity and incremental changes to child layouts. |
| G4C | Share vector count, checked read, append, replacement, growth, erase and traversal. Start with existing shapes. Prove integer, managed, record and nested cases including vector<vector<S>> and vector<vector<C>>. |
| G4D | Share hash lookup, presence, insertion, replacement, erase, reinsertion, growth and ordered traversal. Verify collisions, embedded NUL in string keys, owner identity, holes and failure rollback. Preserve existing int64 append rules. |
| G4E | Cross-compose both engines and retire proven redundant paths. Verify fields, calls, references, nested writes, worker restrictions, ABI adapters, incremental equivalence, implementation counts, compile time, runtime, IR and binary size on both backends. |

Scaling criterion: increasing used V,K combinations should increase descriptor data and necessary ABI adapters. Count canonical algorithm definitions separately from optimizer-created copies, type identities and descriptors. Benchmark opaque and optimizer-visible paths against current native collections before changing defaults.

## Authored collections after G4

Finish G4C, G4D and G4E against the existing engines. Retire the proposed G5 imported-generics engine. A native library can use C++ templates behind a concrete or descriptor-based entry point without the Simple C++ compiler resolving them. Keep future distribution of Simple C++ generics separate.

The next independent goal is to implement vector<T> and hash<V,K> in Simple C++ with a minimal set of memory-safe compiler primitives. Start by inventorying the prior authored vector and hash experiments and the gaps left after G4. Prove complete collection semantics, including nested and managed values, ordered hash traversal, checked access, rollback and final release. Compare actual C++ and LLVM output against the existing engines on matching workloads, including compilation cost, runtime, memory, implementation counts and binary size. Review before changing defaults or retiring native implementations. This work is outside G4 acceptance.

## G4A results

The [contract](../../metaprogramming_contract.md#generic-collections) governs symbolic collection types. The [source examples](../../type_use_modifiers.md#authored-generic-free-functions) cover explicit binding and vector inference. The G3 table above remains the concrete compatibility baseline.

| Slice | Result |
|---|---|
| G4A.1 | Documented independent formation, operation and physical requirements. The borrowed-vector tightening requires existing explicit Copyable constraints to use Element where they form vectors. |
| G4A.2 | Extended the [eligibility matrix](../../../compiler/tests/compiler_capabilities/generic_capabilities/matrix.php) and retained the [126-case replay](../../../compiler/tests/compiler_capabilities/generic_collections/sweep.php). |
| G4A.3 | The generated implication table closes Integer → HashKey → Element → Copyable. The omitted-constraint marker remains independent. All seven promise bits are in use. |
| G4A.4 | Reused published key policies, shared allocation identity and the integer word policy. Five further integer definitions use one trait. No native pair was added. |
| G4A.5 | Recursively check both children, including borrowed declarations and methodless generic records. Reuse the canonical weak pair cache and application factory. |
| G4A.6 | Reused ordinary operation checks for reads, membership, replacement, insertion, removal and iteration. A fixed int key permits append. A HashKey binder alone does not. |
| G4A.7 | Tested forwarding, explicit argument order, nested arguments, invalidation and recovery. Substitution reports the resolved unpublished pair. An unavailable physical parameter reports its storage type at lowering. |
| G4A.8 | Verified both backends and measured preparation on dev002. No collection algorithm, layout or ABI change. |

The [binder](../../../compiler/04_analyze/prepare/generics.php) answers key eligibility from its promises. A concrete provider independently controls publication.

```php
public function has_hash_policy(): bool
{
    return $this->promises(Generic_Capabilities::HASH_KEY);
}
```

The [application factory guard](../../../compiler/04_analyze/prepare/generics.php) uses the same canonical children for both cases.

```php
if (self::symbolic($key) || self::symbolic($value)) {
    return $key->has_hash_policy() && self::supports_element($key) && self::supports_element($value);
}
return $key->hash_key_supported() && $value->supports_collection_copy();
```

### Eligibility and operations

| Sample group | Count | Element | HashKey | Integer |
|---|---:|---|---|---|
| int, int8, int16, int32, byte, uint16, uint32 | 7 | yes | yes | yes |
| uint64, string, class C, shared of S | 4 | yes | yes | no |
| Remaining qualifying rows including float, bool, integer enum, S, value of C, weak of S, nullable values, collections and providers | 25 | yes | no | no |
| unique of S, authored destructor, containing record, nullable destructor, mixed, dynamic, nullable integer enum | 7 | no | no | no |
| Total of 43 | 43 | 36 | 11 | 7 |

An optional class key passed separately, including null as a real key. Public strict equality and key equality are independent. Weak ownership alone cannot stabilize key identity. No promise about a general weak-key map follows. A binder constrained to Integer can forward to HashKey even though a particular hash with an int8 key remains unpublished.

| Operation | Evidence or additional obligation |
|---|---|
| Count, strict read, presence | Preserve the key type, bounds and missing-key behavior. Presence uses the key policy. Strict lookup does not need optional result storage. |
| Optional lookup and default fill | Require the corresponding provider and result or construction contract. Element alone grants neither. |
| Insert, replace and erase | Require writable storage and executable transfer or shift. Keep the existing provider restrictions on native operations. |
| Iteration and forwarding | Read and writable iteration use ordinary borrow rules. Explicit argument positions preserve V,K order, even across forwarding. |
| Comparisons and workers | Require the independent comparison and transfer contracts. A key policy grants neither. |

### dev002 verification

- Root default build and `ctest --preset default -j24` completed in 91.73 seconds for the test phase. 962 of 990 passed. All 28 failing test names matched G3. The revised storage check also passed alone in 1.98 seconds. Generator validation and canonical key cache retirement passed. The local mechanical style report matches the existing 376 lines.
- [Grouped runner](../../../compiler/tests/compiler_capabilities/generic_capabilities/run.sh) passed with `OPT=-O2` and `SCPP_SHARED_GENERICS` set to 0 and 1. 231 source checks plus 16 storage checks per mode. Clang C++ and LLVM executables passed with the runner's ASan and UBSan flags and reused runtime archives. The [collection module](../../../compiler/tests/compiler_capabilities/generic_collections/main.phs) covers embedded NUL, replacement, independent returned strings, owner identity across mutation, optional owners, nested vectors, record methods, writable traversal and removal.
- [Incremental checks](../../../compiler/tests/compiler_capabilities/shared_generics/revisions.php) compared clean and resident publication across 34 states per backend in shared, visible and inline modes. Seven new states cover constraint edits, rejected builds, changed bindings, retirement and recovery. The existing shared generic and composed lifetime runner passed.
- The 126 concrete signatures matched the G3 table in both modes. 57 emitted on both targets, 44 stopped at unavailable specialization, 24 at unavailable parameter storage and one at a weak vector element read. These are stage observations. The grouped module supplies native execution evidence separately.
- Two extra probes reproduced on G3 and G4A using concrete types. Calling `has` on a class-keyed hash fails at call lowering. Initializing a data record's hash field from a named hash in a keyed initializer fails at expression lowering. Indexed writes and reads work in the grouped module. Keep these gaps visible for the physical collection work.

### Measurements

[Preparation workload](../../../compiler/tests/compiler_capabilities/generic_collections/measure.php) with 100 generic vector readers, 100 callers and 100 concrete hash readers. Fresh PHP processes pinned to CPU 6 on dev002, Xdebug off, alternating order, two warmup pairs and 16 measured pairs. The timer wraps Program_Frontend preparation after module loading. Memory is process-wide PHP usage. No native compilation or execution speed inference follows.

| Median | G3 | G4A |
|---|---:|---:|
| Preparation ms | 44.795 | 45.268 |
| Interquartile range ms | 44.570–45.241 | 45.004–45.507 |
| Retained bytes | 18,765,792 | 18,785,248 |
| Peak bytes | 18,803,456 | 18,822,912 |

The ratio of medians increased 1.06%. Median paired increase was 0.61%. Memory rose by 19,456 bytes. The grouped collection fixture emitted 83,093 C++ bytes and 54,654 LLVM-backend bytes in either mode. The shared switch still leaves collection signatures on ordinary specialization. G4B should address recursive physical binding before expanding concrete publication.

Changes against G3 in added / changed / removed lines, pairing replacements inside each diff block. Compiler 96 / 6 / 5, PHS mirror 0 / 1 / 0, generator 5 / 2 / 0, tests and measurement scripts 207 / 33 / 0, documentation including this audit 194 / 6 / 0. Generated output on dev002 changed by 7 / 2 / 0 across five scalar files and the registry. No per-pair classes or algorithms were added.
