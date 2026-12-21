# C1 — A separately compiled byte string library after R3

Doc Status: planning

Baseline `ced489978`. Discussion only. This revisits the [original Goal C investigation](goal_c_audit.md) after [R3](r3_results.md). The working name ByteText distinguishes the candidate from the published string until a coordinated switch. No compiler, ABI, metadata or runtime change is part of this audit.

## What works today

Focused local probes used PHP 8.5, Clang, libc++ and SCPP_COMPACT_BUFFER=1. Sources and artifacts were disposable. The [existing prototype](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/byte_text/ops.phs) was copied up to, but excluding, from_text. Use a library manifest with general_api enabled and the numeric runtime dependency.

```php
export function probe(int $x):int {
    $s ByteText;
    $s->push((byte)$x);
    $s->append($s,0,1);
    return $s->length()+(int)$s->at(1);
}
```

| Probe | Observation |
|---|---|
| Private ByteText, exported probe | Both C++ and LLVM produced archives. An installed C++ provider called by a C++ application returned 42 for probe(40). |
| LLVM archive consumed by C++ | Automatic link missed scpp_buffer_bytes, drop, failure, grow, grow_and_copy_from and scpp_cleanup_throw. Supplying the existing packs.cpp, compact_buffer.cpp and cleanup.cpp support units at link time returned 42. The local build lacks a prebuilt LLVM support archive. This proves the dependency, not packaged distribution. |
| Public factory returning ByteText | Preparation rejected make_text with Unsupported export. The archive header publishes functions only. |
| Client-defined ByteText through an installed C++ borrowed<T>(const T &$x): T | The client copied a value containing 42 and changed the original byte to 10. C++ and manually linked LLVM clients returned 42 from the copy. LLVM used the existing buffer assign and drop operations with rollback. This checks an independently known T. It does not import a nominal record. |

These probes exercise compilation and value semantics. No new performance measurement or dev002 qualification was attempted during the audit.

## Reuse and gaps

- [B3](goal_b3_results.md) and [B5](goal_b5_results.md) already supply a private buffer field, checked byte access, geometric reservation, clear, truncate, self-append and atomic growth with range transfer. A nonempty payload includes a live trailing zero outside its logical length. An empty value has zero live slots. An empty C string needs a stable separate zero byte. Embedded zeros remain payload. Clear retains capacity. The 16-byte [compact header](../../../compiler/05_backend/native/compact_buffer.hpp) is selected by an [environment option](../../../compiler/01_prepare_inputs/changes.php), not guaranteed by the source spelling. Freeze the selected physical layout in the package contract and invalidate incompatible consumers. No inline payload in the first experiment. Revisit inline storage separately.
- [R2/R3 publication](../../../compiler/host/library.php) already provides manifests, immutable generations, target checks, qualified symbols, static dependencies and separate preparation. [Export admission](../../../compiler/04_analyze/prepare/program.php) and the [interface reader](../../../compiler/types/library.php) cannot publish a concrete owned record. An unconstrained identity function cannot give a caller an unknown type. Extend the existing interface with one nominal value declaration, physical facts and callable contracts. Avoid exposing private fields, synthesizing a second string family or applying generic descriptors to every concrete call.
- Use caller-owned aligned storage with provider lifetime operations for a private representation. A record passed by address still needs size, alignment, construction, independent copy, transfer, release, failure and confinement facts. Use ordinary prepared storage and cleanup, including rollback. R3 descriptor copies alone cannot express every one of these operations. Start with individually exported free functions, readonly borrows, writable references and fresh returns. Private methods can remain private. Expose byte scalars as necessary. Defer public method syntax and arbitrary public field layouts. No unsafely guessed C++ by-value aggregate convention.
- Carry support dependencies transitively with the provider. [LLVM tools](../../../compiler/host/llvm_toolchain.php) currently select support on the consumer side. The [publisher](../../../compiler/host/library.php) rejects LLVM runtime adapters and has a dedicated integer failure helper. Test whether a requested operation actually needs an adapter before extending this boundary. Use the existing [adapter renderer](../../../compiler/05_backend/emit_llvm/unit.php) where required. Check mixed providers and duplicate symbols.
- [R1](../../../runtime_next/metadata/core.json) maps current string data and length for trusted calls. It does not expose a borrowed span over a live buffer or construct an owner from foreign bytes. The prototype conversion from_text copies one byte at a time through the old string. Use byte construction to test the library first. Discuss a trusted bounded bulk bridge for literals and native producers, and a synchronous borrowed span for output, before adding any intrinsic. Check empty input, embedded zeros, aliasing and pointer invalidation. Retaining an owner cannot preserve an address after reallocation.
- [Buffer errors](../../../compiler/05_backend/native/sequence.hpp) construct the current string. The prototype also throws exceptions built from literals. Linking against the existing runtime is practical for the experiment. Removing the old implementation requires independent low-level errors, including the allocation-failure path, plus translation at a safe boundary. This is a link and execution dependency. Preparation can use declarations.
- The [published ABI](../../runtime_public_headers.md#string-storage-abi) is 24 bytes with 22 inline payload bytes. The prototype has a 32-bit live slot count and maximum payload 4,294,967,294. Keep the existing source contract in force until width, maximum size, inline observations, error behavior, pinning and rebuild policy are agreed. Existing Stringable preparation, byte comparison strategy, write-back order and borrow proofs should survive the switch. Canonical string literals, conversions, concatenation, echo, native consumers and generated layouts remain integration work.

## Proposed order

1. Close the support dependency gap and run the unchanged private implementation behind a scalar export across both source builds and four archive combinations. Test recovery, no-op rebuilds and missing support.
2. Publish the smallest concrete owned value contract needed by a separately compiled client. Test two distinct provider types with the same physical layout, caller copy, move, independent mutation, failure rollback, teardown and ABI invalidation. Check that callers cannot inspect private storage.
3. Build the candidate in runtime_next with public construction, length, byte read/write, append, reserve, truncate, clear and byte comparison. Test binary values, both empty states, self-aliasing with and without growth, copy and exceptional cleanup. Resolve the borrowed and bulk bridge design before adding compiler operations.
4. Benchmark construction, scan, append, growth, copying, comparison, output and destruction against matched native Clang C++ and separately against std::string. Count allocations, full payload copies, archive calls, compile time and binary size. Separate tiny inputs from long ones. Review before changing canonical string, removing legacy dependencies or adopting inline storage.

Decision for discussion: a private representation with an exported value identity and explicit operations gives independent clients real value semantics without committing to arbitrary exported record layouts. A scalar-only library proves packaging but cannot serve as the public string. A heap handle adds indirection and changes copy and allocation costs.
