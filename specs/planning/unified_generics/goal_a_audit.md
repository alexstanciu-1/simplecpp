# Goal A audit — withdrawing imported generic implementations

Doc Status: planning

This is the pre-implementation inventory. See [Goal A results](goal_a_results.md) for the implementation, profile-dependent nesting outcomes and measurements.

[Roadmap](runtime_roadmap.md) · Baseline `d7ac64133` · [Concrete type inventory](goal_a_types.csv) · [Direct free-function dependencies](goal_a_bindings.csv)

**Recommendation.** Recover the old algorithms and correctness fixtures in isolation. Keep safe append on the existing vector ABI as the first production change. Then make a buffer independent of vector storage. Before migrating strings, demonstrate that a buffer of managed values survives a return, a copy, a failed operation and destruction in another unit.

## 1. What blocks nesting

There are three questions for any proposed type. Can the language form it? Can the compiler supply its physical storage and lifetime? Can ordinary and generic functions operate on it? The answers already differ.

I used a local PHP-flavor module with numeric enabled, one file, `struct S { public int $n; }`, an ordinary class C with the same field and the default Element constraint. Each type had an empty construction and count probe, then the same probe with a by-value round trip. Both backends agreed on these 24 programs (48 emission attempts). The round trip used this shape with an actual type substituted for TYPE.

```php
function echo_value<T>(T $x): T { return $x; }
function test(): int {
    $x TYPE = [];
    $y = echo_value<TYPE>($x);
    return count($y);
}
return test();
```

| TYPE | Empty and count | Through echo_value |
|---|---|---|
| `vector<int>`, `vector<vector<int>>`, `vector<vector<vector<int>>>` | Emits | Shared |
| `vector<vector<S>>`, `vector<vector<C>>` | Emits | Shared |
| `hash<hash<int,string>,int>` | Emits | Concrete implementation |
| `vector<vector<string>>` | Emits | Unsupported function lowering |
| `hash<vector<S>,string>` | Unsupported local lowering | Collection parameter storage unavailable |
| `vector<hash<int,int>>`, `vector<hash<vector<int>,string>>`, `vector<hash<vector<S>,string>>` | Unsupported vector element | Same failure |
| `hash<int8,int>` | Unpublished specialization | Same failure |

The two integer nested vectors also emitted with populated literals and indexed reads, as did the nested hash. Clang 18.1.3 accepted those three C++ outputs with `-fsyntax-only` and compiled their LLVM IR to objects. A populated nested string vector still failed the round trip, and the vector of hashes still failed. The nested record literal `[[{n:17}]]` hit the keyed initializer diagnostic. With a data struct the nested inline literal reached lowering and failed there. Initializing a named data struct first and using it in `[[$s]]` emitted on both backends. This separates literal construction from the ability to carry a nested record. These were focused compiler probes, with no executable or timing claim. Empty values alone do not prove recursive cleanup.

### Where to reuse the compiler

- [Type resolution](../../../compiler/types/resolution.php#L489) tries published bindings, then application-owned types. [Canonical identities](../../../compiler/types/definition.php#L317) already follow element generations and weak pair indexes. Keep that identity and incremental ownership.
- [Capabilities](../../../compiler/04_analyze/prepare/generics.php#L697) recurse through vectors and hashes. Concrete hash admission still checks the current provider's supported key and value copy. Symbolic admission and actual physical availability can diverge.
- [Physical selection](../../../compiler/05_backend/lowering/sequences.php#L159) recognizes particular slot layouts, a hash case, nested sequences and records. [Parameter storage](../../../compiler/05_backend/lowering/scalars.php#L18) has a separate boundary. Deleting the publication check would still leave these failures.
- [Generic descriptors](../../../compiler/05_backend/native/generic_storage.hpp#L40) carry stride, alignment, copy, drop and child arguments. Relocation is a stronger contract. [Native element layouts](../../../runtime/src/sequence/shared_vector_storage.hpp#L13) provide bulk lifetime operations and suffix shift. Derive these views from one closed type. Their function signatures and ownership differ. Never reinterpret one structure as the other.
- The [current vector contract](../../vector_slice.md#L70) stores an immutable layout pointer even when an operation receives its descriptor separately. Retain it through A. A new buffer can omit this pointer only if every escape, unwind, suspended frame and final release can recover the right child operations without a dangling descriptor. Keep semantic type identity separate from physical layout sharing.

**Acceptance test for the direction.** Add a user record in another module, use it through a nested vector and a hash of those vectors, then add an intervening record and repeat. No runtime catalogue entry, generated native wrapper per nesting path or handwritten type-pair dispatch should be needed. Count semantic bindings, descriptors, algorithms, adapters and optimizer copies independently. Retain negative cases such as a noncopyable element or a key without a hash policy.

## 2. Experiment recovery

The original work is already in this repository on `codex/parked-generics-container-experiments` at `8b8affd7b`, parent `f1c8da648`. The commit spans 136 files, including unrelated changes to compiler, runtime, generator and planning files. No whole-commit merge is needed. Inspect a file with `git show 8b8affd7b:<path>`. Paths below refer to that tree.

| Evidence | Reuse | Boundary |
|---|---|---|
| `specs/buffer_storage.md`, `compiler/types/buffer.php` | Reserved name, method contracts, ordinary call binding, failure ordering | Abstract T was accepted symbolically. The concrete owner resolved only to `scpp::vector_int64`. |
| `compiler/05_backend/native/buffer.hpp`, both backends' `sequences.php` | Checked count, capacity, initialized prefix, construct, replace, clear, masks and byte windows | Integer width, native vector header and cursor access were assumed. C++ inline access and LLVM direct loads still used native allocation. |
| `specs/planning/benchmarks/shared_vector_int/authored/` | Authored reserve, geometric growth, append, reads, split caller and implementation, copy and failure controls | Copyable alone did not establish safe relocation. Rebind the algorithm under Element. |
| `specs/planning/benchmarks/authored_integer_hash/` | Scalar probe, 16-lane grouped probe, bit scan, order, erase and reinsert, matched lookup and traversal | Earlier arms differ. `bitmap_slots.phs` stores a vacant T and a vector of values. A bitmap alone does not provide genuinely inactive storage for an arbitrary T. |

The old vector checked capacity before construction. The general design must also handle an argument borrowed from the vector before growth. The hash needs either dense live entries with a separate index and ordering, or a separately justified checked sparse primitive. Do not require a default or dummy T. Keep SIMD masks and bit operations separate from storage ownership.

Historical dev002 evidence only. With 4,096 integers, split ThinLTO reserved fill took 2.12 µs for C++, 1.83 µs for LLVM and 1.81 µs for the standard vector. Without ThinLTO the split emitted builds took 7.21 and 5.46 µs. At 65,536 entries matched lookup hits took 6.92 and 6.94 ns versus 5.76 ns for insertion-ordered Abseil. The old work establishes feasibility and a visibility risk. Rebenchmark under the current compiler with the same work, ownership and optimization policy.

For recovery, first extract the benchmark directories and supporting contract as historical reference in a disposable tree. Preserve the commit and provenance. Bring across selected authored fixtures and controls after checking their dependencies. Do not activate the old parser, generated bindings, native hash patches or normative spec on this branch.

## 3. Runtime-wide inventory

I generated the core profile, each of the 12 selectable modules individually and the combined profile into fresh directories. I also reviewed the boxed companion manifest, native source families, compiler-owned types, generator recipes and generated public headers. These are publication and source observations. No optional library was linked or run for this audit.

The compiler does not need to parse arbitrary C++ templates today. The dependency we need to remove is the requirement for a supplied implementation or a provider-specific spelling for a valid application. There are three separate populations.

1. **Published concrete bindings.** The generator emits named classes, a registry, headers and implementation fragments from [publication demand](../../../cmake/RuntimePublication.cmake). Even a template-free header can still bake a combination into an ABI.
2. **Compiler applications and factories.** Generic-looking operations can be checked and expanded by the compiler without consuming a native template declaration. Some still select specific argument layouts or synthesize C++ template names.
3. **Private implementation templates.** C++ may use these behind a fixed edge. The test is whether a new source binding requires a new native export, native instantiation selected by the compiler or publication rule. A count of C++ template declarations cannot answer that question.

### Publication measurements

| Generated concrete family | Core | All modules |
|---|---:|---:|
| Vector | 4 | 15 |
| Hash | 7 | 15 |
| Nullable | 16 | 22 |
| All three result families | 15 | 41 |
| Total | 42 | 93 |

The combined result count comprises 20 result, 16 result_or_false and 5 result_or_bool. The two boolean sentinel definitions are excluded. The [93-row inventory](goal_a_types.csv) names every concrete type and the single-module requests that add it above core. A plus joins alternative requests. Webview enables UI. Both curl and JSON request result_mixed. Every combined type appeared in at least one baseline or individual profile.

The [150-row binding inventory](goal_a_bindings.csv) records a narrower fact. Of 394 distinct generated free-function lookup keys, 150 reference at least one of the 93 classes directly on the generated dispatch line. It includes dispatcher configuration, overloads and aliases. Each source key is counted once, even when several types occur. There are 252 general, 141 PHP and one C++ key in the 394. Many flavors also share general keys. These are neither native symbol counts nor a removal list. Twenty-three classes have no direct mention there. Methods, compiler factories, nested payloads, callbacks, fields and native internals require independent review.

| Surface | Added keys | With direct references | Migration responsibility |
|---|---:|---:|---|
| Core, including boxed companion | 129 | 23 | CLI argument vectors, joins, explode, CSV, query building, byte search, nullable arguments and sentinel results. Boxed arrays have their own dynamic key, mutation and JSON semantics. Keep those internal. |
| Numeric | 0 | 0 | Adds numeric operations and conversions. Recheck narrow widths and signedness through actual slots. |
| Datetime | 15 | 4 | Optional inputs and fallible integer outputs. Preserve native parsing and time semantics. |
| JSON | 21 | 20 | Documents, nodes, pull readers, boxed results and structural record decoding. Migrate the sequence callbacks, preserve schema validation and owner lifetimes. |
| Regex | 30 | 24 | Named and ordered captures, offsets, absent cells, replacement callbacks. Adds 11 vectors, 7 hashes and 5 result shapes. First integration stress test for nested values. |
| Filesystem | 49 | 21 | Directory listings, nullable values, file stamps, lock and pin handles. Preserve acquisition and final release. |
| I/O | 36 | 15 | Byte and line operations, stream handles, optionals and vector strings. Keep partial reads and EOF distinct. |
| Process | 17 | 8 | Argument vectors, process handles, channel presence, outputs and failure. Check retained ownership. |
| FastCGI | 7 | 1 | Optional accepted exchange and request lifetime. |
| curl | 18 | 9 | Handles, responses, string lists, mixed and sentinel results. Verify retained option bytes and aliases. |
| MySQLi | 48 | 11 | Batch vector inputs, statement hash, cursor and result handles, binding packs and output slots. Keep reference modes. |
| UI | 12 | 6 | Optional windows and events, application ownership, thread confinement. |
| Webview excluding UI keys | 12 | 8 | Optional views, result values and event-loop lifetime. |
| Total | 394 | 150 | Compare the same public bindings after migration. |

### Dependencies that a registry count misses

| Area | Finding and disposition |
|---|---|
| Vector and hash application classes | [Vector generator](../../../tools/api_generator/php/render_compiler_vectors.php), [hash generator](../../../tools/api_generator/php/render_compiler_hashes.php), [application hash](../../../compiler/05_backend/native/application_hash.hpp) and C++ element layouts still supply provider-specific behavior. Replace normal operations in D/E. Keep concrete consumers behind adapters until migrated. |
| Transform and search | Nine runtime factories cover array filter/map, collection filter/map, keyed filter/map, sequence filter/map and in_array. Preserve result shape, ordering, callback modes and early exit. Audit [position indexes](../../../compiler/types/position_index.php) separately. The compiler constructs `scpp::position_index<Key>` and the index borrows the key storage. |
| Ownership, weak collections and carriers | Shared, unique, weak and value are compiler semantic forms. Weak hash and weak-key maps have expiry and identity rules. [Weak tables](../../../compiler/05_backend/native/weak_hash.hpp) instantiate native helpers. Keep these rules independent of ordinary HashKey and review whole-result success, sentinel, failure and consuming delivery before replacing carrier wrappers. |
| Serialization and record binding | [Typed JSON decoding](../../../compiler/types/runtime.php#L230) already selects a record target and its result. The generated decoder contract explicitly references vector_int64 and vector_string. Preserve the schema and selectors, substitute ordinary element writers for the closed sequence list. Encoder, ORM and callback adapters need the same boundary review. |
| Fixed arrays, views and concurrency | [Fixed arrays](../../../compiler/types/fixed_array.php) use extents and native declarators. [Segments](../../../compiler/types/segment.php) borrow vectors by stride or hash entries by traversal callbacks. MT join constructs vector_int64 explicitly. Async eligibility is a generated concrete class list. Check tasks, suspended generators, callbacks, joined workers and early cleanup when storage changes. |
| Text and dynamic data | String access, checked byte views, builders, interpolation, conversions, CLI and output consume physical string operations. Carrier pins and borrowed bytes must survive their promised scopes. The native boxed implementation uses private templates and shared tables. Its runtime kinds and copy semantics are separate from typed vector/hash. |
| Native implementation headers | Sixteen combined public-tree headers contained literal C++ template declarations, including detail headers for record fields, application storage, cursors and weak tables, plus map/filter/scan, encoding, position indexes, MT, MySQLi and formatting. Audit the calling edge. A private implementation may remain when the compiler only consumes a concrete contract. |

For a native API returning many strings, prefer a bounded reader or a typed output sink whose owner, error and cleanup semantics are clear. A compiler-visible list of prebuilt nested output types would recreate the limitation. Measure indirect calls in hot loops before choosing a sink. Do not force one adapter pattern on consuming APIs.

### How to reproduce the inventory

Use [RuntimePublication.cmake](../../../cmake/RuntimePublication.cmake) with the repository as the CMake script source directory and a distinct scratch binary directory for each profile. Set CMP0077 to NEW. Repeat with no options, one `SCPP_ENABLE_<MODULE>` flag at a time and all twelve flags. Use [the PHP generator](../../../tools/api_generator/README.md) with the same qualified native layout facts and context. Run emit-compiler for each profile and emit-runtime for core and all. Use fresh scratch output directories, since the in-tree generated directories reflect the most recently built profile.

Count final classes named `type_*` in generated types/vectors.php, hashes.php and carriers.php, excluding true_sentinel and false_sentinel. For each `:func:` dispatch line in types/registry.php collect the literal keys before the first match arrow and the direct `type_NAME::instance` or `type_NAME::class` references intersecting that class set. Attribute original keys to core, then added keys to their individual module, placing UI before Webview. The combined profile introduced no extra keys and no selected type sets changed for existing keys. Recheck this assumption after generator changes.

## 4. Safe fresh-slot append comes first

Goal 13 measured one compact signed enum. [The isolated experiment](goal13.md#isolating-compact-tag-append) wrote a widened private word directly to a new slot. For 32 appends and checks the current C++ build took 202.22 ns, the experiment 91.16 ns and the earlier compiler 114.50 ns. Current LLVM took 245.07 ns. There is no equivalent measured LLVM candidate yet. The [experiment script](../../../compiler/tests/compiler_capabilities/unified_composition/append_experiment.py) rewrites a generated line. Replace that textual assumption with an explicit lowered operation and preserve the original comparison separately when the emitted text changes.

| Stage | Current behavior | Proposed change |
|---|---|---|
| Preparation | Element operations, destination and conversion are known. | Keep admission and source evaluation unchanged. |
| Shared lowering | [slot_input](../../../compiler/05_backend/lowering/element_collections.php#L80) can select a borrowed address or private widened word. [element_acquire](../../../compiler/05_backend/lowering/elements.php#L245) also handles retained vector snapshots. The leaf gets only an address. | Forward the existing selection, distinguishing a staged trivial word from a potentially aliased or managed source. If the choice is dynamic, carry it through the branch. Keep uncertainty on append_copy. |
| C++ | [Generic append](../../../compiler/05_backend/emit_cpp/generics.php#L62) always calls append_copy. | For the proved word use fresh_slot, a nonthrowing store from private scratch and finish_append. No user operation or second read between reservation and publication. |
| LLVM | [Collection lowering](../../../compiler/05_backend/emit_llvm/function.php#L26) calls scpp_seq_append_snapshot. | Reuse the [existing direct spare-capacity pattern](../../../compiler/05_backend/emit_llvm/sequences.php#L135). On growth compare the current snapshot helper against [scpp_seq_fresh_slot](../../../compiler/05_backend/emit_llvm/native/packs.cpp#L88) with correct unwind edges. Reload the address after growth and publish count exactly once. |
| Native fallback | [append_copy](../../../runtime/src/sequence/shared_vector_storage_impl.hpp#L164) copies the incoming element before relocating the old buffer. A throwing copy releases the new allocation. | Keep it for potential aliases and fallible or managed copies. Keep the existing ABI. |

**Safety invariant.** All source reads and checked conversions needed for a direct store finish before any operation that can invalidate the source. A valid address, equal width, different width, trivial type or a parameter passed by value is insufficient evidence in isolation. For `v[] = v[0]` on a full vector, reserving first could invalidate the source. For a managed copy, publishing a slot before success could make destruction visit an inactive object. The initial optimization should require independent scratch, a complete destination representation and a nonthrowing final store. Do not expose a source-level reservation pointer.

**Qualification.** Test empty, spare, exactly full and repeated growth. Include compact signed and unsigned tags with sign changes, full-word values, direct and forwarded aliases, self-append, two aliases through a helper, arguments with effects, a managed string, an over-aligned record, a throwing copy, allocation failure and count overflow. Assert contents, size, prior live values, release counts and single evaluation. Use [existing lifetime controls](../../../compiler/tests/compiler_capabilities/shared_vectors/transfer_lifetime.cpp), [destination append checks](../../../compiler/tests/lowered_destination_append.py) and the [Goal 13 matrix](goal13_matrix.csv). Repeat both emitters, forced and shared controls, sanitizer and incremental edit/error/recovery runs. Inspect optimized IR for the direct store and retained fallback. Compare the one- and 32-tag cases, aliases and ordinary vector workloads. Require an improvement in the targeted path and review any regression before C.

## 5. Inline capacity, limits and ownership

Separate three decisions. Inline capacity is the number of elements that can be held inside the object. The maximum is a semantic limit. Counter width is a representation choice. Reducing the maximum only saves space when it enables a narrower field or a different allocation policy. It does not by itself shrink the allocation for the same requested capacity.

| 64-bit target model | Bytes | Consequence |
|---|---:|---|
| Current vector, layout pointer + data pointer + two 32-bit counts | 24 | Already compact. Widening both counters would make this header 32 bytes. |
| Hypothetical external buffer, data pointer + two 32-bit counts | 16 | Requires externally recoverable lifetime operations. No room for a second pointer at this size. |
| Same external buffer with two 64-bit counts | 24 | Fits a wide payload count. A separate tag in front would normally make this 32 bytes. |
| Current string, tagged union of two forms | 24 | Short form is one tag, 22 payload bytes and a NUL. Long form holds a pointer to private storage containing a native string. |

These are field-size calculations for the hypothetical layouts. They are not ABI measurements. The [string contract](../../string_slice.md#L103) and [generated declaration](../../../tools/api_generator/templates/strings/string_methods_declaration.cpp.tpl) fix the current behavior. A short representation plus an external header placed side by side would lose the compact layout. A union can overlay them. A matching sizeof does not prove that old object code understands a new long form.

**Recommendation for B and C.** Start with zero inline slots for ordinary buffers. Let the string choose its short or long form. While preserving the native ABI, keep the existing tag and pointer boundary and assess an owned byte buffer behind the long form. Compare allocation counts, especially the extra control allocation, against a separately reviewed packed long form. Keep the trailing zero live and reserve room for it on growth. A string of length 22 stays inline. Length 23 must move to long storage. A stored terminator does not count towards the source length.

Use 32-bit element counts where the vector's existing limit applies. Check nonnegative source counts, configured maximum, byte arithmetic, alignment and addressability before allocation. Include any extra terminator in the calculation. The current string uses a checked signed 64-bit count and native storage limits. Capping it at 32 bits would need explicit approval. Keep a wide internal storage option for that path if necessary. A public buffer64 spelling is unnecessary for this decision.

**Future configurable inline storage.** A compile-time inline policy could be useful for small vectors. It changes size, alignment, relocation and the validity of interior addresses. A vector stored inside another container pays the inline cost for every outer slot, even empty ones. Preserve the option in physical layout selection. Before adding a source parameter, compare distributions of lengths, heap allocations, bytes per enclosing record, copy/move time and nested growth. Require an adequate relocation guarantee for inline managed T. Avoid a stored pointer to the object's own inline bytes that goes stale on relocation.

## 6. Proposed Goal A implementation sequence

1. Recover selected authored fixtures and controls with provenance. Establish the nested probes and inventory as repeatable qualification. Keep the parked tree isolated.
2. Carry the staged-input proof through ordinary shared lowering. Implement both emitter paths and retain alias-safe fallback. No new public primitive or vector ABI.
3. Exercise failure, growth, binding order and lifetime on dev002. Repeat the existing matrix and compare native execution, compilation, optimized IR, sizes, allocation counts and sharing.
4. Review the results, the native adapter inventory and the width decision before starting B. Keep new inline policies, carrier migration, new collection publications and string implementation outside A.

**Decisions requested.** Confirm the distinction between private C++ templates and compiler-selected generic implementations. Confirm zero-inline buffers first, string-owned inline storage and no silent reduction in string length. Confirm that safe append starts with the proved staged word and that the full fallback remains available.
