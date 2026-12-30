# RT-R2 — Physical primitives library and ownership

Doc Status: planning

Audit at `25e8c667d` on `codex/runtime-migration`. This alternative to [authored counting over physical fields](rt_r2_audit.md) awaits review. No change to contracts, implementation or defaults. [Runtime authority](../../authored_libraries.md#runtime-implementation-and-authority) permits native ownership during migration. Keeping it as the intended implementation would require an explicit revision there and in the roadmap. Preserve [ownership semantics](../../ownership_slice.md) and [native dependency direction](../../native_abi.md#native-core-dependency-direction).

## Proposed boundary

Use one small private C ABI library built from restricted C++ during SDK production. A symbol has one authoritative implementation and one qualified physical signature. Publish a linkable archive for both emitters and optional, matching optimization bodies for LLVM. Source visibility, implementation language and optimizer visibility are independent. Ownership roles need no source spelling, physical record syntax or unsafe pointer feature. Other declared services may have a trusted source mapping.

| Responsibility | Owner |
|---|---|
| Determine copy, move, observation, failure edges and live cleanup obligations | Existing preparation and lowering |
| Retain, lock, last strong and weak transitions, invoke selected destruction, release storage with original provider | Prebuilt library |
| Choose exact, direct or erased evidence, fields-only rollback or completed destruction | Compiler at the point where type and state are known |
| Implement the source destructor and clean up application fields in order | Application compiler emits a typed callback for C++ or LLVM |
| Pair allocator, deallocator and failure ABI | Qualified SDK services |

A nonthrowing exact release can take a slot, aligned payload offset and drop callback. Erased owners already carry lifecycle evidence. Direct unique needs no counter. Do not grow an exact allocation to make all signatures identical. Publish new ownership before retiring the previous value. Expire locking before invoking the callback, then reload weak state and release the implicit hold. Keep separately allocated payload disposal distinct from co-allocation. Do not assume that a live header implies a live payload. Preserve thread confinement. A callback argument creates no native link dependency on an application type.

## Existing pieces and gaps

| Path | Reuse | Change to consider |
|---|---|---|
| [ABI qualifier](../../../runtime_next/qualify.php), [native bindings](../../../compiler/types/native_abi.php) and [allocator metadata](../../../runtime_next/metadata/storage.json) | Trusted unit grants, compiler service roles, probes, dependency fingerprints | Current source bindings map a small input set and return int. Separate the physical signature from optional source mapping. Validate pointer versus slot, callback signature, alignment, effects, failure and lifecycle. Do not publish compiler-only roles as source calls. |
| [Control header generation](../../../tools/api_generator/php/render.php), [general](../../../compiler/05_backend/native/owner_support.hpp) and [exact](../../../compiler/05_backend/native/exact_owner.hpp) support | Existing tested algorithms, construction guards and layout assertions | Separate the small implementation from the full generated runtime, callable support and managed errors. Generate declarations and checks from the physical contract. Keep algorithm bodies in one source. Preserve existing layout and ABI. |
| [Native entry points](../../../compiler/05_backend/emit_llvm/native/owners.cpp), [C++ cleanup](../../../compiler/05_backend/emit_cpp/function.php) and [LLVM cleanup](../../../compiler/05_backend/emit_llvm/cleanup.php) | Existing adapters and exceptional edges | C++ currently calls header implementations directly. Keep typed guards and callbacks while routing shared algorithms through the same provider. Inventory construction, member reset, cursor and address-only callbacks outside the main owner index. |
| [Build](../../../CMakeLists.txt), [visibility tool](../../../compiler/06_native/llvm/visibility.cpp) and [indexer](../../../compiler/06_native/llvm/index.py) | Same C++ input already builds native and bitcode artifacts. Verified ABI-only and visible fragments are indexed offline. | Publisher currently assumes LLVM 18 Linux x86-64, a replacement group, owner names and a narrow pointer/word ABI. Preserve strict checks and explicit targets. Unsupported optimization shapes can use qualified external calls. Keep the constrained printer index initially. |
| [LLVM selection](../../../compiler/05_backend/emit_llvm/owners.php) and [optional threaded imports](../../../compiler/docs/native_build.md#optional-native-helper-imports) | Select direct calls per unit, declare address references, include dependencies and retain archive fallback. Worker checks bitcode and ABI. | Derive both selections from one manifest. Use regular indexed visibility first. No additional import of the same body, mandatory worker, ThinLTO or per-application C++ compilation. Keep old profiles isolated until equivalence is measured. |
| [SDK publication](../../../compiler/06_native/llvm/publish.cmake), [project caching](../../../compiler/compiler/project.php) and [bootstrap gate](../../../compiler/host/bootstrap_sdk.php) | Hash driver, facts, support and bitcode. Track selected IR and pin SDK artifacts. | Bind index, archive, target, layouts, toolchain and contract to the same installed publication. The distributed index is currently compiler-side. Grant services independently of string ABI. Reject mismatched artifacts before reuse. |

## Inventory and experiment

The [distributed index](../../../compiler/05_backend/emit_llvm/owner_fast_paths.json) has 59 entries. Only 47 are owner functions, including 24 with bodies and 23 with declarations only. Six other entries are LLVM type definitions and six are dependency declarations. Dependencies include ordinary and aligned C++ delete, error functions, allocation disposal and llvm.trap. Inspect final archive extraction and undefined symbols separately. An extern C entry point does not remove its implementation dependencies.

Local Clang IR experiment using the existing C++-derived exact shared drop body and its indexed dependencies. A wrapper passed a slot, constant offset 8 and an external nounwind callback named hotel_fields. At -O0 the wrapper retained the helper call. At -O2 the helper disappeared, the nonempty path decremented and tested the strong count, and the final path called hotel_fields directly, reloaded and decremented weak count, then conditionally called ordinary delete. This is optimized IR evidence only. No application destructor ran and no timing was measured.

Keep C++ authoritative by default. A hand-tuned LLVM replacement should be a separately reviewed source alternative with the same ABI and tests. Generate both archive and visible body from the chosen implementation. Never patch only the optimization index. An available_externally definition may disappear at any optimization level. Preserve an addressable implementation for residual calls, function pointers and debug builds.

## Suggested RT-R2 stages

1. **Qualify and isolate.** Inventory every ownership entry and dependency. Prove a minimal C++-authored retain, lock and release subset can produce the three installed artifacts (manifest, archive, visibility index) without the legacy runtime. Checkpoint 1 checks ABI, unresolved symbols, fallback behavior and a scalar client extracting no ownership members.
2. **Bind through existing lowering.** Use compiler-only roles after exact qualification. Cover closed local shared, weak and direct unique groups through both backends. Preserve ordinary C++ lifetime guards and LLVM unwind actions. No general physical source view required.
3. **Exercise destruction.** Cover field rollback, completed authored destruction, replacement, reentrancy, weak survival, matched allocation, empty errors and overflow. Checkpoint 2 checks real callbacks, sanitizers and confinement. Qualify erased transport separately and report unsupported bootstrap cases.
4. **Verify installed delivery.** Compare archive-only and visible builds at low and normal optimization, incremental versus clean edits, ABI mismatch rejection, both backends, assembly, code size, compilation cost and execution. Inspect native imports, unused extraction and body counts. Keep production unchanged pending review.

**Decision for review.** Accept ownership as a private low-level service authored in C++ for RT-R2, with no commitment to a permanent language exception until integration evidence exists. Leave direct physical views available as a future independent feature. Defer general LLVM injection, broad profile retirement, pool changes and a general-purpose IR generator.
