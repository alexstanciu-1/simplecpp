# RT-C — choosing the owner of runtime operations

Doc Status: planning

Reviewed `432ee7209` after [T-C1 and T-C2](../type_family_completeness/consolidation_results.md). Extends the [language and publication audit](runtime_language_audit.md) before the [LLVM application build inventory](llvm_application_build.md). No change to contracts, runtime defaults or supported source programs.

## What varies with the application?

The deciding question is whether changing application declarations changes executable behavior, only data, or neither. Implementation language is independent. A stable symbol can be supplied by a Simple C++ export, a precompiled C++ bridge or native support. The same source operation may need both a fixed service and a typed caller.

| Responsibility | Existing owner and reusable mechanism | Gap |
|---|---|---|
| Boot and low-level services | [Private native ABI](../../native_abi.md), [metadata](../../../runtime_next/metadata/core.json) and [LLVM projection](../../../compiler/05_backend/emit_llvm/native_abi.php#L50) qualify native calls from trusted runtime code. | A private import does not automatically publish a client-callable operation. Keep application access through safe declarations. |
| Authored policy | [Production storage](../../../runtime_next/string/production.php), [shared collections](../../../runtime_next/string/package.php#L117) and [split/CSV](../../../runtime_next/string/fields.php#L15) use ordinary preparation and lowering. | Split/CSV checks concrete input modes, output representation and emitted names in its own publisher. Reuse those checks as qualification evidence. Keep implementation names private. |
| Fixed native implementation | [Publisher](../../../runtime_next/string/package.php#L66) builds support, owners, exceptions, boxes, indexes and modules. [Collection IO](../../../runtime_next/string/collection_io.cpp) includes native policy. | Moving join/query into authored code is independent of eliminating application C++ builds. Leave existing native algorithms and checkout providers in place for this goal. |
| Package and link | [Installed SDK](../../../compiler/host/sdk.php#L76) validates pins and files. [Collection validation](../../../compiler/host/sdk.php#L205) binds the generic interface. [Module profiles](../../../compiler/host/sdk_modules.php#L55) already check typed bindings. | Supplied files and valid layouts alone cannot establish that an operation is present in the selected link closure with the required transfer and failure behavior. |
| Fixed lifetime and range operations | [Field adapters](../../../compiler/05_backend/emit_llvm/fields.php#L7) implement live assignment, fresh construction and range publication. [Record ranges](../../../compiler/05_backend/emit_llvm/sequences.php#L454) already derive offsets and active states in LLVM. | Fixed child descriptors and lifetime helpers can still be emitted in every consumer. Retain the application's own field guards, rollback, tag selection and authored destruction in its lowering. |
| Typed application operations | [Call emission](../../../compiler/05_backend/emit_llvm/function.php#L668) can issue direct calls, request output slots or build adapters. [Adapter assembly](../../../compiler/05_backend/emit_llvm/program.php#L78) merges per-source contributions. | Typed codecs, callbacks, captures, defaults and user cleanup may require executable application logic. Keep prepared policy local. Export only stable synchronous services where needed. |

## Fresh probes and limits

Focused PHP-flavor checkout probes used the ordinary project frontend, compact buffers, JSON enabled, LLVM unit emission and final adapter assembly. Counts refer to these shapes. This was an emission audit, without native execution. The installed T measurements remain separate.

| Probe | Requests | Final C++ definitions | Finding |
|---|---:|---|---|
| Return zero | 0 | 0 | Control for hidden qualification work |
| Function storing an Exception parameter in a buffer | 1 | 1 layout | The layout instantiates the provider's element operations. No application declaration is needed. |
| Document with two builders, append inside a method, buffer construct and read | 6 | 10 functions, 2 layouts | Two default constructors, two append bridges and six synthesized lifetime functions. Renaming the record and both fields yielded byte-identical C++. |
| Data struct Hotel with int id and string name, encode into string then decode | 4 | 4 functions | Renaming to Room changed two typed codec bindings. The other two construct an exception and a string result in fresh storage. |

The full installed [documents group](../../../compiler/tests/compiler_capabilities/element_eligibility/documents.phs) previously produced 13 functions and two layouts. The reduced checkout probe exercises fewer operations. The checkout provider cannot stand in for all installed fixtures, including vector of Exception. [Finalization](../../../compiler/05_backend/emit_llvm/unit.php#L965) adds operations after the per-source request list. Count both requests and emitted definitions, including data, and track their actual references.

A disposable ELF relocatable link with direct references to three helpers gave the following results. This checks archive member extraction only. It cannot prove a runnable link, matching failure behavior or correct destruction.

| Helper | Checkout libscpp_llvm_support.a | Sample installed provider.a | Sample installed libscpp_llvm_support.a alone |
|---|---|---|---|
| scpp_exception_init | errors.cpp.o | exception.o | unresolved |
| scpp_result_string_init | errors.cpp.o | value_carriers.o | unresolved |
| scpp_generic_integer_error | cleanup.cpp.o, weak | client.o, weak | unresolved |

The available local LLVM package had pin prefix `14bd94bf425f`. Its IO profile failed current checkout validation. It was inspected as an archive only. Repeat against freshly published matched packages for both backends before relying on placement. The [publisher](../../../runtime_next/string/package.php#L112) selects main.o as support and [the LLVM client](../../../runtime_next/string/llvm_client.cpp#L27) includes the integer helper. The checkout [source inventory](../../../compiler/05_backend/emit_llvm/native/sources.txt) describes a different archive.

The [library publisher](../../../compiler/host/library.php#L109) rejects adapter requests and can compile integer_error.cpp. Its additional LLVM support dependency is conditional on records. Check a scalar-only generic library consumed from C++ and LLVM before removing that object. The [application build](../../../compiler/host/llvm_build.php#L44) separately compiles manifest native inputs and the binding unit. [Cold qualification](../../../compiler/host/llvm_toolchain.php#L95) can run a C++ order probe even for zero adapters.

## Proposed scope for discussion

1. **Inventory first.** For matched C++ and LLVM publications record each requested operation, emitted definition, actual reference, provider and owning archive member. Distinguish functions, data, validation-only assertions and link dependencies. Cover ordinary libraries, checkout controls and installed clients. Trace clean, retained, edited and no-op builds.
2. **Qualify existing operations.** Extend the existing private SDK contract only where current declarations lack evidence. Derive symbol, target signature, destination state, lifetime, failure behavior and link owner from existing publishers. Compare the two constructor wrappers to the native initializers first. Preserve layout assertions at publication. Test missing and mismatched providers, stale pins and incomplete transitive dependencies.
3. **Publish missing fixed support once.** Start with Exception range data and the two builders. Reuse the current field operations and generate from published physical profiles. Share one definition per provider and operation across records. Preserve fresh versus live storage, staging, throwing copy, release and rollback. Emit direct calls through existing lowering. Avoid new public names or a parallel ABI registry.
4. **Prove the boundary.** Repeat renamed and nested fixtures, multiple units and ordinary libraries with both publishers and clients on dev002. Verify sanitized lifetime, incremental equivalence, archive ownership and actual frontend commands. Require zero application C++ definitions for migrated fixed operations. Report remaining typed adapters separately. Keep the existing default until review.

The broader LLVM independence goal owns elimination of remaining frontend invocations, including qualification and application-specific code generation. Share its inventory and enforcement work. Do not duplicate the harness. A runtime rewrite, performance work or public reflection would be separate decisions.
