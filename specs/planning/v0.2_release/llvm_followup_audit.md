# Installed LLVM follow-up audit

Doc Status: planning

Source review at `6362bf9f5`. [L1–L4 evidence](llvm_application_results.md) is the baseline. This audit introduces no compiler, release default, ABI or permission changes.

## 1. Toolchain qualification and no-op builds

[IR qualification](../../../compiler/host/llvm_qualification.php) runs a driver plan and resolves compiler libraries on every request. It digests the driver, selected compiler, Clang and LLVM libraries and linker before checking the probe receipt. A hit saves the actual probe. [SDK verification](../../../compiler/host/sdk.php), [object receipts](../../../compiler/host/llvm_store.php) and the ordered [link identity](../../../compiler/host/llvm_toolchain.php) also read files. The 121 ms isolated library digest measurement explains much of the previous no-op delta. It is not a measurement of every cost.

Measure separate CLI processes and repeated requests in one compiler. First compare equivalent accelerated SHA-256 implementations on the same files, including launch costs. Deduplicate identical reads within a build where inputs are held stable. Reuse the locking and request separation of [ordinary qualification](../../../compiler/host/qualification.php) without its header and argument-order probes. Reuse across builds requires a trustworthy unchanged-file guarantee. Paths, size and timestamps alone are insufficient. Preserve wrapper, library resolution, target, linker, SDK and object change detection. Measure cold, no-op, relink and one-body edits independently.

## 2. Published service identity

[Fixed operations](../../../compiler/05_backend/emit_llvm/fixed.php) encode access, result storage, argument kinds, operation spelling, policy, adapter header and lambda hash, and capture transports. Some operation spellings are themselves C++ patterns. [Installed service entries](../../../compiler/host/sdk.php) currently describe a symbol and provider. The SDK pin authenticates the selected bytes against the supplied digest, but does not explain the ABI of an individual call.

Reuse [module signatures](../../../compiler/host/sdk_modules.php), generated declaration keys, prepared conversion and lifetime decisions and existing physical argument descriptions. Define a canonical operation ID with semantic variant and a separate ordered ABI signature including receiver, arguments, modes, captures, return transport, fresh/live output and failure convention. Keep the provider, link symbol and implementation digest separate. Distinguish operations sharing a machine signature. Validate collisions, missing services and incompatible signatures before linking. Presentation-only edits should leave operation IDs stable, while changed binaries still invalidate the SDK pin. Require a republished candidate for a changed interface. Do not remove the reference backend's recipes.

## 3. Module profiles and executor

[Independent publication](../../../runtime_next/string/independent.php) filters to numeric, datetime, filesystem, IO and JSON, then filters declaration keys and representable signatures. The [other](../../../runtime_next/string/modules.php) [publishers](../../../runtime_next/string/generated_modules.php) also describe regex, process, curl, mysqli, FastCGI, UI and Webview. A missing independent wrapper is not necessarily a missing operation. Some already have projected or direct provider entries. Classify each declaration as direct, projected, fixed, requiring application IR, unavailable in the configured SDK or unsupported. Exercise minimal and combined profiles, absent dependencies, alias and overload resolution, callbacks, references, narrow transport and carrier results containing collections. Verify archive extraction does not pull disabled modules into the link. Separate link coverage from live external service testing.

[Configuration](../../../compiler/host/build_records.php) rejects installed threaded builds. [Independent toolchain setup](../../../compiler/host/llvm_toolchain.php) returns before constructing the worker. [The existing executor](../../../compiler/host/llvm_threaded.php) requires its executable, SDK companion, matching LLVM library and version. Package these as verified host toolchain inputs, supply the existing worker with the independent qualification context and retain distinct codegen identities. Keep Clang as reference, custom link flags excluded and imports disabled initially. Verify dirty subsets, failed siblings, recovery, executor changes, libraries and no-op reuse. Reject unavailable worker requests explicitly.

## 4. Physical projections and export boundary

[Structural output](../../../compiler/05_backend/emit_llvm/structural_writer.php) already uses layout indices, compact child storage, key/value projections and native table iteration. Two physical slot exceptions use `hash_byte` and `vector_bool_t`. [Input](../../../compiler/05_backend/emit_llvm/structural_reader.php) requires a projected buffer member and builds append, grow, drop and transfer callbacks. Resolve actual slot representation and required operations from the selected projection in lowering. Keep input construction separate from read traversal. Test native and installed providers with byte and boolean storage, nested values, late failure and cleanup wherever admitted. A writable decoder requires fresh construction and rollback evidence. Document unsupported providers before emission.

[CLI native model exports](../../../compiler/host/program.php) are already excluded from LLVM. Keep header generation and raw native source compilation separate from independent builds. Retain verified prebuilt native dependencies. Treat a future request for exported native record layouts as its own ABI design.

## JSON findings

Preparation owns schema admission and dependencies. [Output](../../../compiler/05_backend/emit_llvm/structural_writer.php) emits synchronous visitors using field indices and base paths. The [bridge](../../../runtime_next/string/structural_json.cpp) calls the existing [record writer](../../../tools/api_generator/templates/json/record_writer_impl.cpp.tpl). Output traversal also serves dump and boxing. [Input](../../../compiler/05_backend/emit_llvm/structural_reader.php) emits private constants containing field name, byte offset, missing-field diagnostic, read, initialize and release callbacks. The [SDK reader](../../../runtime_next/string/structural_reader.cpp) drives construction and rollback. Its live flags are construction state, separate from duplicate detection in the parser. The SDK has no application record declaration.

Two gaps against [the JSON contract](../../json_module.md) merit explicit coverage. The independent bridge always calls the snapshotting read_record. The [reference emitter](../../../compiler/05_backend/emit_cpp/record_decoder.php) selects read_leaf_record for eligible roots without authored drops. Share this decision and retain snapshots whenever callbacks could invalidate input. The bridge also uses ordinary next_field and a linear search rather than the [indexed reader](../../../tools/api_generator/templates/json/record_reader_impl.cpp.tpl). Test decoded duplicate names, malformed colon precedence, offsets and paths, escaped names, 63/64/65 fields, late errors, defaults and aliasing. Reuse indexed lookup if justified without conflating seen and live fields. Update backend-specific encode wording in the JSON specification when implementing. No parser rewrite is needed.

## Proposed checkpoints

1. After qualification and service identity, replay the installed inventory, verify no frontend work, mutation invalidation and stable IDs, and review no-op cost and migration scope.
2. After projections and JSON, compare both SDK publishers with ordinary LLVM and C++ on success, diagnostics, ownership and allocation behavior. Then qualify the wider module matrix and threaded execution. Report unsupported rows individually before any default decision.
