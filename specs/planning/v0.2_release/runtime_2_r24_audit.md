# R2-4 canonical string integration

Doc Status: planning

Baseline `7a6629c0a`. [Runtime 2 checklist](../../authored_libraries.md#runtime-2-architecture-checklist) · [Synchronous returns](../../native_abi.md#runtime-2-synchronous-returns-r2-2) · [Dense storage](runtime_2_r23_results.md). This is an audit for discussion. No implementation or permission changes.

## Local findings

Focused WSL probes used an isolated R2-3 installation without either runtime or the reference renderer. A diagnostic hook recorded lowered operations on entry to the new renderer. The tests below describe boundaries, not coverage of the proposed target.

| Probe | First observed boundary |
|---|---|
| Scalar export using a private record containing a wide inline byte buffer | Library build succeeded. A private implementation record needs no public record export. |
| Unmodified [previous source](../../../runtime_next/string/src/storage.phs) | Line 17 requests the unavailable exceptions service for a literal throw. |
| Existing length, capacity, size_of, logical and compare_bytes methods in isolation | Prepared and lowered including compare_range. Emission rejected the readonly record input with missing transport view. |
| Literal echo | Reaches lowered_output without requesting canonical-string. Missing output instruction. |
| Local, concatenation, owned return or field | PHP ValueError in [owned_storage](../../../compiler/05_backend/lowering/cleanup.php#L289). Missing native recipe falls through to builtin_drop::from('string'). |
| Export reading a const string reference and returning string | Reaches the canonical-string service gate, including lowered_exit.string. |
| strlen and indexed byte access | Unknown function and missing readable string permission respectively. Neither follows from the existence of the string type. |

A second diagnostic pass inserted a dummy cleanup registration in a disposable generated registry only to inspect the subsequent lowered operations. It provided no executable service. The real registry was then republished. Local echo reached string init and echo. Literal equality reached literal comparison. Owner ordering used string_compare and sign. Concatenation reached string_bytes. A field used member initialization and a move. A by-value function used string_result, call and a string exit. Truth still goes through [native_truth](../../../compiler/05_backend/lowering/selection.php#L506). All were blocked by service validation. No positive execution is inferred from this trace.

## Ownership and reuse

- [Fundamentals](../../../compiler/metadata/fundamental.json#L85) already produce canonical identity, literal decoding, operators and capability facts. The standalone generation also carries the old native header, symbol and drop name. Its empty native destructor table does not supply a string lifetime. Separate semantic facts from the verified target storage binding. Diagnose a missing provider before looking up cleanup, including unused signatures and fields.
- [Provider role validation](../../../runtime_next/string/publish.php#L20) checks record shape, element, policy, source modes and lowered signatures. Mine these checks. Leave behind the C++ publisher, facade, adapters, legacy fingerprint and unwinding. One trusted role map should bind prepared declarations. Generate physical signatures, symbol identities and service requirements from them. Never infer authority from a record name.
- Use one private authored storage record with an offset-zero buffer. Verify 24 bytes, alignment eight, 23 inline slots and wide counters from physical evidence. Empty has zero initialized slots. Nonempty has logical length plus one live zero. The terminator is never readable as text. Capacity excludes its reserved slot. Preserve embedded zeros and the signed address limit. A value's storage can be copied or moved by [R2-3](../../../compiler/05_backend/emit_llvm_2/buffers.php). No descriptor inside the value.
- Keep growth, logical length, byte checks, mutation, comparison and length tie-breaking in authored source. LLVM owns physical transport, checked operations and system calls. Supply immutable literal bytes and length through a restricted input, with no public pointer or fabricated mutable owner. Qualify output for explicit lengths, short writes and errors. A literal-only output can avoid constructing a string.
- Reuse [prepared string actions](../../../compiler/05_backend/lowering/strings.php#L36), [return selection](../../../compiler/05_backend/lowering/returns.php#L226), cleanup edges and [tagged calls](../../../compiler/05_backend/emit_llvm_2/returns.php#L78). Distinguish borrowed addresses, caller snapshots, writable references, live replacement and fresh indirect results. A fresh string result cannot drop an uninitialized destination. Decide ownership before cleanup, handle canceled returns and release only successfully acquired storage.
- [Publication](../../../compiler/host/library.php#L123) can already emit an LLVM-only private record with scalar exports. [Package identity](../../../compiler/types/library.php#L294) currently advertises only the scalar ABI. Include the validated text ABI for text consumers, the exact dependency in the link graph and consumed implementation in invalidation. Keep scalar-only programs independent. Test source and installed forms without legacy files.

## Proposed stages and decisions

1. **Binding and diagnostics.** Compile the trusted private provider against R2-3 without canonical string imports. Extend ordinary readonly record transport. Replace the provider's bootstrap literal throws with trusted, catalogued error IDs using R2-3 owned failure transport. Reject missing or cyclic dependencies and incompatible physical facts. Checkpoint 1 requires a compiled private provider and clean diagnostics without it.
2. **Lifetimes and calls.** Bind the semantic string to its validated storage. Cover empty, literals, local and field lifetime, assignment, aliases, arguments and indirect results. Qualify basic byte output. Checkpoint 2 requires inline and spilled values, injected allocation faults and protected exits.
3. **Core text surface.** Size, checked byte reads, truth, equality, ordering, concatenation and compound append. Test zero, embedded NUL, high bytes, 22/23 boundaries, self-append, RHS mutation, source order and failed growth. Resolve public names and index permissions through existing flavor contracts. No implicit expansion to builders, formatting or collections.
4. **Packaging and verification.** Source and installed string exports, cold/warm/edit/recovery, mismatched and stale dependencies, sanitizer and leak checks, native imports and isolated timing on dev002. Preserve the scalar-only suite and leave production unchanged.

Decide whether to allow trusted catalogued failures and a restricted literal input before implementation. Reuse an existing checked range contract where it suffices. General typed catches, mixed scalar formatting, parsing, string elements in containers, public record exports and generic descriptor transport stay separate.
