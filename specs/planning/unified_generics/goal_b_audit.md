# Goal B — safe buffer storage

Doc Status: planning

Baseline [Goal A](goal_a_results.md), `1621e2b06`. [Runtime roadmap](runtime_roadmap.md). This is a source and contract audit. See the [implementation and measurements](goal_b_results.md) for the decisions after review.

## Purpose

Prove that ordinary generic code can own a contiguous live prefix of arbitrary eligible elements without publishing imported generic implementations. The decisive test is a buffer of buffers of managed records that leaves its creating function, grows, copies independently, survives a failing operation and is destroyed in a different unit. A byte-only loop would miss the hardest lifetime errors.

Keep three distinct responsibilities. The language owns by-value semantics. The compiler owns checked storage, lifetime and physical evidence. Authored code chooses when to grow, how much to request and what sequences mean. A buffer never chooses vector doubling, string termination or hash placement.

## What exists

| Layer | Reuse | Gap |
|---|---|---|
| Source identity | [Generic type resolution](../../../compiler/types/resolution.php#L464) and [canonical application keys](../../../compiler/types/definition.php#L317) | No active intrinsic buffer. Published specializations take precedence for existing collections. Give buffer one compiler-owned identity per canonical child, including symbolic children and incremental invalidation. Do not query the publication catalogue. |
| Admission | [Element contract](../../metaprogramming_contract.md#L150) and [preparation](../../../compiler/04_analyze/prepare/generics.php#L697) | Symbolic recursion recognizes vectors and hashes explicitly. Reuse child substitution and capability checks for the buffer, including nested fields and method forwarding. An explicit Copyable bound alone is insufficient. |
| Operation selection | Ordinary method binding, prepared receiver places, [slot acquisition](../../../compiler/05_backend/lowering/elements.php#L245) and [collection operations](../../../compiler/05_backend/lowering/element_collections.php#L81) | Give each intrinsic a normal typed signature and a prepared operation. Avoid treating the buffer as a vector with indexing, iteration, append syntax or membership. Verify that generic and concrete calls use the same operation. |
| Physical type | [Slot layout](../../../compiler/05_backend/lowering/elements.php#L7), [binder positions](../../../compiler/05_backend/lowering/field_places.php#L27), [descriptor fields](../../../compiler/05_backend/native/generic_storage.hpp#L40) | A bound argument can supply its descriptor during a call. A containing value must also recover its child operations after the call. A child pointer field in a descriptor does not prove that the correct child is populated or lives long enough. |
| Memory | [Allocation helpers](../../../runtime/src/sequence/vector_buffer.hpp#L16), [native storage](../../../runtime/src/sequence/shared_vector_storage_impl.hpp#L101) | Reuse overflow checks, aligned allocation/deallocation and rollback. Separate neutral mechanics from vector growth policy, layout identity and diagnostics. Validate stride and alignment before arithmetic. |
| Backends | [C++ append](../../../compiler/05_backend/emit_cpp/generics.php#L54), [LLVM append](../../../compiler/05_backend/emit_llvm/sequences.php#L133) and [ABI assertions](../../../compiler/05_backend/emit_llvm/native/packs.cpp#L68) | Existing offsets describe the vector only. Derive accesses from one buffer layout and verify both targets. Keep small checks and known-width operations visible. Share cold allocation and exception paths. |
| Escape and cleanup | [Local cleanup](../../../compiler/05_backend/lowering/elements.php#L180), [record members](../../../compiler/05_backend/lowering/record_values.php#L88) and [generator fields](../../../compiler/05_backend/lowering/generator_records.php) | Exercise whole-value copy, transfer, replacement, partial initialization, scope exit and exceptional cleanup. Verify escaping owner fields and suspended frames wherever already permitted. A borrowed call descriptor must never outlive its owner. |

The [historical methods](../../../experiments/buffer_reference/README.md) give us checked operations and workloads. The old implementation was an integer vector underneath. Reusing its concrete storage as the new type would bring back the dependency we are removing.

## The critical distinction

| Operation | Destination before | Source after success |
|---|---|---|
| Copy construction | Inactive | Still live |
| Consuming relocation | Inactive | Lifetime ended |
| Replacement | Live | Original independent source remains live. A staged temporary may be consumed. |
| Drop | Live | Lifetime ended |

[Native vector move](../../../runtime/src/sequence/shared_vector_storage.hpp#L14) leaves moved-from elements live. The [growth loop](../../../runtime/src/sequence/shared_vector_storage_impl.hpp#L101) destroys them afterwards. [Generic relocate](../../../compiler/05_backend/native/generic_storage.hpp#L85) already ends the source lifetime. Doing both would destroy it twice. [Generic commit](../../../compiler/05_backend/native/generic_storage.hpp#L129) uses assignment into a live destination. The [emitted owner commit](../../../compiler/05_backend/emit_cpp/generics.php#L150) can release its old occupant. Neither is a general construction operation.

Derive an explicit consuming relocation when a storage operation needs it. Reuse the existing private relocation projection where it fits. Ensure both backends can obtain it from the same physical facts. Avoid enlarging unrelated descriptors. Never infer byte relocation from size, zero initialization, copyability or an available assignment callback.

The [24-byte generic scratch limit](../../../compiler/04_analyze/prepare/shared_generics.php#L25) and [eight-byte alignment limit for some aggregate projections](../../../compiler/04_analyze/prepare/generics.php#L364) are independent of heap allocation. A larger or over-aligned element needs a real destination or suitably aligned temporary. The existing native 64-byte alignment test proves allocation behavior alone. Record unsupported physical providers separately from source constraint failures.

## Proposed decisions

1. Recognize lowercase `buffer<T>` in type position. A tracked PHP, PHS, JS and SCPP declaration scan found no exact lowercase collision, but an existing [probe](../../../compiler-scpp/specs/planning/probes/declarations/byte_view_selection.php#L15) declares `struct Buffer`. Preserve its binding and test each frontend before reserving a name. Use ordinary member syntax. Start as a compiler intrinsic for library work, with no imported specialization list or new generic constraint.
2. Require `T: Element` for the first surface. Empty construction creates no T. Do not require DefaultConstructible. A buffer can itself satisfy Element when its complete physical operations are available. Propagate confinement. Defer move-only elements.
3. Use a dense live prefix. The empty value owns no allocation. Copy creates independent storage for the live prefix. Copy capacity is unspecified. A moved-from buffer is empty. Do not expose raw pointers, arbitrary count setters, unchecked initialization, escaping slot references or sparse holes.
4. Start with zero inline slots, two checked 32-bit counts and externally allocated data. A 16-byte header on the current target is attractive when the owner always supplies a stable child descriptor. Prove that first. Compare a 24-byte header retaining an immutable child descriptor if independent cleanup needs it. Choose one production representation after the test. Avoid two production variants. Preserve the existing vector and string ABI.
5. Keep short text inline in the string. Retain the option of wider counts for long strings. The 32-bit test header cannot silently narrow the [string contract](../../string_slice.md#L103). A trailing zero needs capacity and a live byte. Leave pinning, borrowing and the long-form choice to Goal C.
6. Start with the eight operations below. Keep growth policy in authored code. Require a checked source failure before invalid memory access. Preserve native allocation failure behavior. Use existing receiver mutability, borrow and evaluation rules. Document failure order with executable cases.
7. For by-value input the compiler chooses where the copy lands. Acquire a stable value before an invalidating operation or construct directly while the source remains valid. Retain snapshot fallback for unknown aliasing and observable effects. A direct slot must remain private until successful construction.
8. Keep special hash operations for Goal E. An ordered entry array with holes needs a separate liveness contract or a dense alternative. A live prefix cannot represent uninitialized interior entries. Never require a dummy T to make the first buffer work.

### Candidate surface

| Operation | Behavior |
|---|---|
| `capacity()` | Allocated slots |
| `initialized_count()` | Live prefix length |
| `grow_to(n)` | Reserve at least n slots, never shrink, preserve live values. Check negative, count and byte limits before allocation. |
| `construct_next(value)` | Require spare capacity. Construct one element and publish it only on success. |
| `read_initialized(i)` | Check the live bound and produce a value under T's copy contract. |
| `replace_initialized(i, value)` | Check a live slot, acquire a potentially throwing copy before committing replacement, preserve the old value on acquisition failure. |
| `truncate(n)` | Require 0 ≤ n ≤ live count. Destroy the removed suffix exactly once, retaining capacity. |
| `clear()` | Same operation as truncate(0). |

One important consequence for authored vector code is that a call to grow_to followed by construct_next is two operations. If construction fails after successful growth, capacity can already have changed. The existing [vector append](../../../runtime/src/sequence/shared_vector_storage_impl.hpp#L164) instead constructs the new element in candidate storage while the old allocation is live, then relocates the prefix. Preserve that stronger behavior where required. During B test a private combined operation with a caller-supplied target capacity if ordinary by-value acquisition plus nonthrowing delivery cannot preserve the required effects. Do not fuse two observable source operations arbitrarily.

## Four implementation stages for discussion

| Stage | Work | Evidence to proceed |
|---|---|---|
| B1 | Update the contract first. Establish child identity, descriptor lifetime and consuming relocation. Prototype the escaping owner before committing to header size. | Return, cross-unit destruction, nested storage, unwinding and moved-from cleanup. Compare sizes, alignment, descriptor lifetime and costs. |
| B2 | Bind and lower the minimal surface through ordinary preparation, common storage and both emitters. | Byte, narrow signed and unsigned words, full word, managed text, shared handles, non-default records and symbolic forwarding. Invalid operations fail before unsafe access. |
| B3 | Complete composition through ordinary fields, parameters, returns, replacement and supported suspension. Check by-value delivery and aliasing across growth. | Throwing copy at every prefix position, failed allocation, self-copy, self-replacement, over-alignment, recursive cleanup, rejected unsupported constraints, incremental rebuild and recovery. |
| B4 | Qualify on dev002 against Goal A and a matching native storage control. | Sanitizers, existing matrices, runtime and compile measurements, allocation counts, optimized IR, sizes, provider and algorithm counts. Report remaining fallback and unsupported cases before C. |

Measure one, two and three levels of nesting with the same operation body. Count semantic types and physical evidence separately from algorithm bodies. Changing depth may add descriptors. It should not add a new implementation of each buffer operation for every nesting path.
