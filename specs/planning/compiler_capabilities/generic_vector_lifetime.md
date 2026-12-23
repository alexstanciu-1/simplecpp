# G4C.0 — Descriptor-owned vector layout and lifetime

Doc Status: planning

Audit at `f70e88107`. No implementation or contract changes. See [G4C operations](generic_vector_operations.md), [generic binding](../../metaprogramming_contract.md#shared-generic-implementations), [current vector ABI](../../vector_slice.md#concrete-exports-and-provider-ownership) and [ownership](../../ownership_slice.md).

## Decision to make

A dense vector can contain only data, size and capacity if every operation that needs element knowledge can recover it through the last live element's destruction. The descriptor belongs to the closed type. A variable owns its buffer. A generic function borrows the required descriptor. A longer-lived owner must recover or retain enough information to destroy its contents after the caller has disappeared.

Recommend a compact internal representation as the design target. First prove it alongside the current runtime in an isolated experiment. Preserve the current production ABI until an explicit migration decision. Avoid two permanent internal representations selected by the generic sharing switch.

## Layout evidence

Temporary Clang 18.1.3, libc++, C++23 sizeof and alignof probe on dev002, using the current generated public and compiler native headers. All rows aligned to eight bytes. The candidate was a plain pointer and two 32-bit unsigned counts. No candidate operations were executed.

| Type | Bytes |
|---|---:|
| Proposed compact header | 16 |
| Native vector_storage, application sequence, each of the four published bool, float64, int64 and string vectors | 24 |
| Application optional_sequence | 32 |
| Public nullable_vector_int64 and nullable_vector_string | 8 |
| Public result_or_bool_vector_string and result_or_false_vector_string | 8 |
| Generator vector snapshot with cursor state | 48 |
| Native element_layout | 48 |
| Private generic descriptor / relocatable projection | 40 / 48 |

Savings are eight bytes per inline vector header with unchanged counts. A million dense inner vector slots would save 8,000,000 bytes of slot storage. A flat vector of a million integers saves eight header bytes. Existing boxed carriers have their own storage and pinning. Their outer handles need not shrink. LLVM sometimes reserves extra slot capacity, so physical object size and frame savings are different measurements. The earlier descriptor-vector prototype used two size_t counts and a 24-byte header. Its timings do not establish the performance of this candidate.

## What must replace the stored pointer

[Current storage](../../../runtime/src/sequence/shared_vector_storage.hpp#L13) uses the pointer for both operations and a same-layout guard. [Native implementation](../../../runtime/src/sequence/shared_vector_storage_impl.hpp#L18) checks pointer identity on assignment, allocates with width and alignment, copies ranges, moves on growth, destroys moved-from elements, shifts on erase, clears and frees on destruction. A moved-from vector remains usable.

| Operation | Minimum information |
|---|---|
| Size, empty, capacity, has | Header and any supplied index |
| Read by copy | Checked index, native stride, copy construction and result transport |
| Append, reserve, resize, compact | Alignment, checked count and byte growth, rollback, alias-safe acquisition and relocation |
| Set, remove | Acquisition and commit strategy or safe ordered shift, destruction of vacated values |
| Clear, destroy | Live range, drop policy and allocation alignment even at size zero with retained capacity |
| Move and assignment | Same closed type, transfer, release of old contents and valid empty source |

The [G4B descriptor](../../../compiler/05_backend/native/generic_storage.hpp) supports context-aware single-value copy/drop and children. Its separate relocation projection consumes its source. Native move leaves a live source that the runtime subsequently destroys. Adapters must choose one convention and never do both. Existing bulk hooks, trivial byte operations, prefix rollback, over-alignment and [authored record destructors](../../../compiler/05_backend/native/stored_value.hpp#L20) need equivalent behavior. Generic word transport does not establish element stride. Keep one canonical physical definition with projections as required. No vector method table on T.

Assignment within prepared code can rely on canonical closed-type equality. Private descriptor addresses are unit-local and cannot replace native identity. At erased or separately compiled boundaries require a qualified provider identity or explicit checked adapter. Equal size and alignment do not establish compatibility.

## Escaping ownership and cleanup

| Path | Current evidence and proposed descriptor source |
|---|---|
| Concrete locals, parameters, returns, globals | A closed type supplies static data. A generic borrower can forward a descriptor. A result becomes live only on success. Its destination knows the closed type or has an enclosing binding. A global finalizer must still have its binding at shutdown. |
| Temporary cleanup and exceptions | [Cleanup actions](../../../compiler/05_backend/lowering/cleanup.php#L250) and [LLVM landing pads](../../../compiler/05_backend/emit_llvm/cleanup.php#L47) currently call one-address vector destructors. Capture a stable descriptor operand or a closed drop operation in the cleanup action. Include the binding in cleanup sharing and incremental identity. C++ needs a scoped guard where no typed destructor supplies it. Do not retain a call-frame address. |
| Generated concrete C++ wrappers | [Each wrapper](../../../tools/api_generator/templates/collections/vector_storage_member.cpp.tpl) already has a static element_descriptor(). [Defaulted special members](../../../tools/api_generator/templates/collections/vector_lifecycle.cpp.tpl) currently rely on self-describing storage. A compact wrapper needs explicit descriptor-aware copy, move, assignment and destruction, delegating to common operations. |
| Inline records, value classes and stored fields | [Record destruction](../../../compiler/05_backend/emit_llvm/unit.php#L354) can use field information from the containing record. Preserve partial initialization, reverse rollback and authored destructor ordering. An erased generic record needs an enclosing descriptor at every owning boundary. |
| Shared class, shared, unique and weak | [Control lifecycle](../../../runtime/generated/public/scpp/owner_access.hpp#L8) separates payload destruction from control disposal. [Application allocation](../../../compiler/05_backend/native/owner_support.hpp#L14) calls a one-address field destructor. A closed callback can supply constants. For genuinely erased owners, recover the whole record descriptor from immutable lifecycle context or retain one binding per allocation when necessary. Last strong or unique release destroys fields. Later weak disposal must not destroy them again. |
| Nested vectors and hashes | Derive the child from the outer descriptor. A nested vector drop recursively supplies its own child. [Application hashes](../../../compiler/05_backend/native/application_hash.hpp#L315) currently store typed vectors and erased sequences whose C++ destructors run automatically. An erased owner must provide V during replacement, erase, rollback and final release. Preserve the old representation at unconverted boundaries. |
| Nullable, result and pinned borrows | [Optional sequences](../../../compiler/05_backend/native/sequence.hpp#L21) rely on a C++ destructor. [Published nullable wrappers](../../../runtime/generated/public/scpp/carriers.hpp#L631) own separate pinned storage. Only drop the active payload. Preserve pin lifetime, delayed release, extraction and reset. |
| Generators, suspended work, callbacks and jobs | [Generator snapshots](../../../compiler/05_backend/native/generator_vector.hpp) own a vector and [generator cleanup](../../../compiler/05_backend/emit_llvm/generators.php#L170) can occur after return. Closed frame cleanup can use static data. Erased captures need a binding through cancellation, abandonment and unwind. [Worker joins](../../../compiler/05_backend/native/parallel.hpp#L20) use typed vectors. No additional cross-thread permission follows. |

These are lifetime requirements wherever the corresponding source forms are admitted. They do not assert that every generic combination is published. A decisive test returns an owner containing nested managed vectors from one unit, releases the last strong reference in another after the creating frame has gone, and later releases a weak observer. Include an exception during partial construction and a retained empty allocation.

## ABI and migration

- [LLVM native checks](../../../compiler/05_backend/emit_llvm/native/packs.cpp#L64) enforce data, size and capacity offsets 8/16/20. [Direct append](../../../compiler/05_backend/emit_llvm/sequences.php#L101) uses a four-field header. The candidate uses 0/8/12. Requalify all field accesses, enclosing offsets, nested strides, optional storage and [record sizes](../../../compiler/05_backend/emit_llvm/unit.php#L788). Keep the C++ and LLVM layout source common.
- [Generated exports](../../vector_slice.md#concrete-exports-and-provider-ownership), native helpers, containing records, aggregate returns and prebuilt clients depend on the layout even when signatures are unchanged. Examples include [borrowed CSV fields](../../../runtime/src/io/io.cpp#L79), [batch input](../../../runtime/src/mysqli/batch.cpp#L22) and [owned filesystem results](../../../runtime/src/filesystem/filesystem.cpp#L282).
- A read-only native function taking a concrete wrapper cannot receive a compact header by reinterpretation. A provider-aware view can avoid copies only with a compatible interface and proven lifetime. Ownership transfer requires identical allocation, element representation, alignment and destruction policy. A nested vector with a different child stride needs conversion or a coordinated rebuild. A writable reference with observable aliasing cannot generally use copy-in/copy-out.
- An in-place ABI migration requires regenerating providers, versioning incompatible interfaces, invalidating affected emitted units, native objects, archives and bundles, rebuilding dependent models and rejecting stale prebuilt inputs. Check fresh versus incremental builds across a layout change. Keep the current ABI when an external consumer cannot migrate or be safely adapted.

## Proposed decisions and order

1. Keep the two 32-bit counts and target a 16-byte header. Preserve checked limits and existing permissions.
2. Keep storage ownership and descriptor availability separate. Require a proven descriptor source on all cleanup edges. No global pointer lookup or implicit per-buffer prefix.
3. Reuse shared storage algorithms with explicit layout arguments. Keep trivial fast paths and distinguish relocation from move. Avoid callback-per-method dispatch.
4. Isolate the G4B fresh-output regression on the current ABI first. The extra move and drop are independent of header width.
5. Prototype 24-byte versus 16-byte layouts under identical counts, workloads and compiler flags. Include direct and forwarded copies, checked reads, aliasing growth, nested managed elements, cross-unit final release, exceptions, abandoned frames, native boundaries and memory. Compare compiler time, IR, binary size and implementation counts too.
6. Review results before choosing coordinated ABI migration versus retaining the current native representation. If retaining both across an explicit boundary, measure conversion costs and reject unsafe adaptation. Do not start a permanent second vector engine.

## G4C.0.1 experimental contract

This experiment changes no published layout or source permission. Compare a stored descriptor and an explicit descriptor with the same two 32-bit counts, allocator, growth rules, acquisition, failure and destruction policies. Use the existing private relocatable projection. Keep type-specific operations in immutable descriptors, with vector children in declaration order. Null lifetime hooks are reserved for proven trivial operations in this experiment.

The closed type or a surviving owner supplies the exact binding until cleanup completes. A callee must never leave a reference to a temporary descriptor or stack guard in an escaped value. The final strong release destroys the payload. Disposal of a surviving weak observer releases only the control. Closed lifetimes can use constants. Erased pending work must retain its binding through completion or abandonment. Neither case grants thread transfer.

Use inactive storage for new results. Publish an element only after successful acquisition. Copy aliased inputs before invalidating their source. Roll back completed lifetimes in reverse order. A nonthrowing relocation ends its source once. Replacement stages potentially throwing work before committing. A cleared allocation still needs matching deallocation. Ordinary reads check the signed index before addressing storage. Preserve ordered removal and the empty moved-from state.

Keep the published runtime behind typed boundaries. No reinterpretation of layouts or implicit copy-in/copy-out for writable references. Measure the cost of a borrowed native read and an explicit conversion separately. Reject a production migration until both backends, external consumers, affected caches and the rollback strategy have been reviewed.

## G4C.0.2–G4C.0.6 results

[Prototype and reproduction](../../../experiments/vector_lifetime/README.md) · [Medians](vector_lifetime_dev002/results.csv) · [Execution samples](vector_lifetime_dev002/samples.csv) · [Build samples](vector_lifetime_dev002/builds.csv) · [IR, assembly size and memory](vector_lifetime_dev002/inspection.csv)

### Implementation and lifetime evidence

G4C.0.2 compares three variants of the same algorithm. Stored24 reads its descriptor from the vector. Explicit24 accepts the same descriptor at the call while retaining the field. Explicit16 removes that field. Both counts remain 32-bit. [Storage](../../../experiments/vector_lifetime/storage.cpp) reuses the runtime allocation, growth and limit helpers, adapting alias-safe append and prefix rollback to consuming relocation. The compiler's private relocatable projection provides context. One nested descriptor implementation copies, relocates and drops rows. This tests algorithm sharing with closed bindings. It does not publish new source types or replace production bulk operations.

G4C.0.3–4 passed 18 checks on dev002, three variants × two implementations × three verification configurations. [Tests](../../../experiments/vector_lifetime/check.cpp) exercised 128-byte alignment, reverse prefix cleanup, aliased append and resize with and without growth, staged replacement and self-assignment, ordered erase, clearing while retaining capacity, bounds, overflow and native copy isolation. The LLVM arm includes a [handwritten unwind edge](../../../experiments/vector_lifetime/unwind.ll) with failures on either acquisition. Each run ended with zero live records, 50 attempted copies, eight moves, 56 destructor calls, two payload destructions and two disposals. Failed construction and successful escape both released their allocations.

A factory returned an owner containing five nested rows. The creator's locals died before the final read. An immutable lifecycle table supplied the child binding at final strong release in another translation unit. The weak observer kept the control alive until disposal. A real C++ coroutine captured an independent copy and passed completion and abandonment checks on both operation implementations. This proves static context recovery for this owner and explicit frame retention. Dynamic descriptor construction, unloaded providers, imported generic records and SCPP-generated suspension remain untested.

The ordinary libc++ runs include all checks. On this host the initial ASan run reported an allocation mismatch in libc++abi destruction of libc++ standard exception text. The libc++ sanitizer configuration retained native archive tests and excluded standard bounds and length exceptions. A separate libstdc++ sanitizer control included those exceptions and excluded the libc++ native archive. Allocator mismatch detection remained enabled. Both sanitizer configurations used leak detection. The handwritten IR memory operations have ASan instrumentation. UBSan applies to compiled C++ code.

### G4C.0.5 measurements

Clang 18.1.3, dev002, -O2, split units with and without ThinLTO. Twelve builds, 36 timed serial builds and 1,584 execution samples across twelve workloads. Three build rounds and eleven execution rounds per variant after warm-up. Medians in ns per element or row below. These are isolated models with a common C++ harness, storage engine and slow path. The LLVM arm implements append, checked slot access and destruction directly in IR. The stored control is a model of the layout, not a production SCPP build.

| Backend | Binding | Reserved append | Growing append | Checked scan | Nested scan | Nested copy |
|---|---|---:|---:|---:|---:|---:|
| C++ ThinLTO | stored24 | 3.323 | 4.892 | 0.385 | 0.348 | 14.14 |
| C++ ThinLTO | explicit24 | 0.698 | 2.452 | 0.219 | 0.293 | 14.13 |
| C++ ThinLTO | explicit16 | 0.696 | 2.500 | 0.219 | 0.201 | 14.12 |
| LLVM ThinLTO | stored24 | 3.102 | 5.075 | 0.386 | 0.345 | 14.06 |
| LLVM ThinLTO | explicit24 | 0.733 | 2.461 | 0.219 | 0.295 | 14.38 |
| LLVM ThinLTO | explicit16 | 0.729 | 2.563 | 0.219 | 0.200 | 13.83 |
| C++ split | stored24 | 4.196 | 5.915 | 1.093 | 1.104 | 14.57 |
| C++ split | explicit24 | 3.976 | 5.972 | 1.308 | 1.100 | 14.28 |
| C++ split | explicit16 | 4.214 | 5.970 | 1.312 | 1.102 | 13.57 |
| LLVM split | stored24 | 4.460 | 5.942 | 1.094 | 1.323 | 14.79 |
| LLVM split | explicit24 | 4.220 | 5.944 | 1.093 | 1.104 | 14.40 |
| LLVM split | explicit16 | 4.202 | 5.916 | 1.311 | 1.321 | 14.02 |

The explicit24 control isolates the binding effect. With ThinLTO, the stored append loop retained dynamic stride multiplication, an indirect copy path and a memcpy path. Both explicit forms folded the integer spare-slot copy to a store. Cold growth and separate cleanup paths remain. Compact headers further improved nested scan by 31% in C++ and 32% in LLVM relative to explicit24. The 65,536 inner slots cost 1 MiB versus 1.5 MiB. An additional copy doubles this difference. The split checked scan regressed about 20% on both compact arms relative to stored24. The split controls differ between backends. Isolate call overhead and code layout before attributing this to header width.

| ThinLTO | Direct copy ns | Forwarded ns | Staged ns | Text copy ns | Escaping owner ns |
|---|---:|---:|---:|---:|---:|
| C++ stored24 | 18.59 | 18.66 | 23.26 | 130.31 | 639.85 |
| C++ explicit16 | 19.10 | 19.56 | 23.51 | 127.49 | 605.88 |
| LLVM stored24 | 19.03 | 19.03 | 25.80 | 128.11 | 643.66 |
| LLVM explicit16 | 19.13 | 19.07 | 23.29 | 128.48 | 625.13 |

Fresh delivery avoids measurable work in both layouts. The experimental copies use the same C++ storage routines in both arms. These numbers do not resolve the G4B production LLVM regression. Text uses eight long std::string values, and the escaped payload contains four such rows. These measure managed lifetimes, excluding SCPP string pins.

| ThinLTO | Total build ms | Optimized IR bytes | Stripped bytes | Peak process KiB |
|---|---:|---:|---:|---:|
| C++ stored24 | 1966.6 | 204467 | 648200 | 7652 |
| C++ explicit24 | 1955.4 | 199428 | 648056 | 7400 |
| C++ explicit16 | 1928.5 | 195182 | 647736 | 6632 |
| LLVM stored24 | 1641.8 | 201761 | 648872 | 7656 |
| LLVM explicit24 | 1639.8 | 196647 | 648584 | 7404 |
| LLVM explicit16 | 1637.7 | 192544 | 648248 | 6380 |

Small build differences are inconclusive. Peak RSS covers the entire process and allocator behavior. Exact header savings are independent of RSS. Compilation includes harness and native link, excluding SCPP preparation. The prebuilt production runtime stays unchanged.

### G4C.0.6 decision for review

Proceed with explicit descriptor passing on the existing ABI first. Keep 16 bytes as the target for a coordinated migration. The flat benefit is available before the ABI change. The compact layout earns its place primarily through dense storage and nested access. The native boundary control read a single final element in an existing typed vector in 2.19–2.63 ns. Materializing a 4,096-integer native input for that same read cost 2.18–2.79 microseconds including destruction. This measures the cost of doing a full conversion, not the overhead of a direct compact access. Do not silently convert on every call.

Before switching production, require the following evidence.

1. Use the existing G4B split module to measure inactive result delivery separately from layout. Preserve live replacement and failure rollback.
2. Expose explicit operations to ordinary split builds and repeat the scan comparison without requiring ThinLTO. Verify representative generated C++ and LLVM, including real pinned strings and authored record destructors.
3. Prove one canonical layout identity across units, with destruction bindings at all escaping edges. Verify ABI compatibility or reject incompatible prebuilt inputs before linking. Never copy a writable alias merely to adapt layout.
4. Version the coordinated change, regenerate native providers and containing models, invalidate dependent caches, rebuild external consumers and verify fresh versus incremental results. Roll back by restoring the entire previous ABI set and rebuilding, never by mixing versions.

No production ABI decision was applied. G4C.0 is ready for review before C1–C5.
