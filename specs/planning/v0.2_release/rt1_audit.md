# RT1 — Runtime publication and remaining C++

Doc Status: planning

Static audit at `2bbde7811`. [Authority contract](../../authored_libraries.md#runtime-implementation-and-authority) · [Roadmap](../unified_generics/runtime_roadmap.md#direction) · [Checklist](checklist.md). No signature expansion, ABI change or provider switch has been implemented.

## What remains in C++

Count tracked files under the roots below with suffixes .cpp, .hpp and .inc, excluding tests. Reproduce with the tree queries below. Counts describe source locations, including headers and distribution snapshots. They cannot establish which archive members reach an executable.

```sh
git ls-tree -r --name-only 2bbde7811 -- runtime/src runtime_next compiler/05_backend |
  grep -E '\.(cpp|hpp|inc)$' | grep -v '/tests/' |
  sed -E 's#^([^/]+/[^/]+)/.*\.#\1 .#' | sort | uniq -c
git ls-tree -r --name-only 2bbde7811 -- tools/api_generator/templates | grep -c '\.cpp\.tpl$'
```

| Root | cpp | hpp | inc | What to account for |
|---|---:|---:|---:|---|
| runtime/src | 34 | 59 | 16 | Runtime implementations, native provider, external integrations. Includes generated authored_string.inc. |
| runtime_next/native | 1 | 1 | 0 | Native bind qualification and foreign record adapter. |
| runtime_next/string | 16 | 7 | 11 | SDK boot, facades, bridges, physical support and algorithms. |
| compiler/05_backend | 14 | 35 | 20 | 35 files in emit_llvm/native, 31 in native and three C++ support headers. Includes backend-specific code. |
| Total | 65 | 102 | 47 | 214 files in scope. |

Separately, 189 C++ templates include 67 collection and 62 string templates. Count rendered services once by provider and symbol. Exclude generated build directories, experiments, vendored C and host tools from the above totals. Include generated units in the build inventory even when no tracked .cpp file exists.

| Responsibility | Current sites | Disposition |
|---|---|---|
| Boot, entry, errors, unwind | runtime/src/entry, SDK boot, entry and exception, LLVM native cleanup and errors | Keep process and unwind support. Exercise allocation failure without needing a new string. |
| Physical memory and lifetime | backend native compact_buffer, inline_buffer, generic_storage, runtime/src/sequence and ownership, LLVM native owners | Share checked operations. Audit direct aligned new/delete against allocation roles. Distinguish single-value, range, published destruction and rollback semantics. |
| Dense and sparse containers | runtime/src/hash and sequence, compiler native tables, weak tables, SDK optional_buffer | Keep authored ordered policy. Qualify sparse storage separately. Review packed, weak-identity and position indexes by semantics before reuse. |
| String and field algorithms | SDK client, bridge, format, fields_bridge, collection_io, csv_writer and string templates | RT1 removes pilot crossings. RT3 owns builders, query encoding, CSV writing, text and conversion policy. Preserve checked byte operations. |
| Carriers, boxed values and diagnostics | runtime/src/boxed, output, SDK boxed_operations, carriers and LLVM packs | Keep active state, physical lifetime and native writes. Migrate traversal, formatting and boxed algorithms under existing ownership rules. |
| Numeric and time | runtime/src/numeric, datetime, SDK format and scalar_text | Reuse checked arithmetic. Qualify integer text operations, retain proven rounding and time services initially. Account separately for vendored timelib. |
| JSON and structure | runtime/src/json, structure, SDK structural reader, writer and JSON, selector support | RT4 reuses encode/decode and prepared field access. Move grammar, traversal and writing into authored code. |
| Async and workers | runtime/src/async, mt, SDK segments, LLVM tasks and parallel | Keep scheduler, thread and synchronization support initially. Preserve confinement and exceptional joins. |
| Platform and foreign modules | filesystem, io, process, curl, mysqli, regex, fcgi, ui and webview, SDK module publishers | RT5 separates authored policy from OS calls, foreign engines, callback and record adapters. |
| Generated and precompiled services | [package](../../../runtime_next/string/package.php#L70), [independent operations](../../../runtime_next/string/independent.php), [module plan](../../../runtime_next/string/generated_modules.php), [LLVM support](../../../compiler/05_backend/emit_llvm/native/sources.txt) | Inventory fixed, independent, optional and consumer-specific artifacts separately. Classify generated declarations, forwarding glue and algorithm bodies independently. |

For core and wide SDKs, record producer, source or generator, target, archive member, symbol, role, consumer and retention reason. Use compile commands, archive listings, defined and undefined symbols and client link maps. Include inlined header logic through source provenance. Separate provider build costs, application compilation and final linkage. Compare identical installed clients before and after. No build-specific figures are claimed here.

## Publication trace

1. [Preparation](../../../compiler/04_analyze/prepare/program.php#L319) already resolves explicit exports. Ordinary functions require fixed by-value integers and integer results. Generic parameter exports and [record publication](../../../compiler/types/library_record.php) have distinct qualified surfaces.
2. [Library_Build](../../../compiler/host/library.php#L64) already stages archives, interfaces, dependency identities and target checks. Its [ordinary serializer](../../../compiler/host/library.php#L230) writes int64/value unconditionally. The [loader and imported function](../../../compiler/types/library.php#L23) validate and reconstruct the same restriction. Reuse package verification, symbol identity and the ordinary import index.
3. [Call lowering](../../../compiler/05_backend/lowering/calls.php#L442) already uses direct delivery, but rebuilds an all-value scalar signature. Carry validated modes, result storage, cleanup and unwind facts through the ordinary call contract. Reject unsupported signatures at admission. Avoid inference from symbol names.
4. [SDK publication](../../../runtime_next/string/package.php#L141) publishes collection records through the library path. [SDK validation](../../../compiler/host/sdk.php#L275) checks provider pins and operation mappings. Keep target, role and representation checks independent of what a provider claims. Derive callable facts once. Preserve the existing bootstrap order and private authorizations.
5. [Nine source mappings](../../../runtime_next/string/collections.json) select seven native symbols. Seven mappings for join, split and CSV select five symbols. Leave arguments and query separate. [Preparation](../../../compiler/04_analyze/prepare/collection_io.php#L191) adapts generated declarations. [Lowering](../../../compiler/05_backend/lowering/runtime_calls.php#L719) reorders join arguments, pads omitted CSV controls and supplies split limits including JS unsigned conversion. Preserve source evaluation before physical reordering.
6. [Join](../../../runtime_next/string/collection_io.cpp#L27) reads the compact header directly. [Field publication](../../../runtime_next/string/fields.php#L6) concatenates sources, checks exact slots, rewrites emitted names and localizes symbols. [The bridge](../../../runtime_next/string/fields_bridge.cpp) supplies defaults, validates controls and stages results. Reuse the authored algorithms and lifetime guarantees. Retire only plumbing with verified replacements.

## Agreed scope and dependency checks

Use the same qualified export profile for ordinary libraries and the SDK. Keep native permissions exclusive to authorized units. The following checks apply to migrated components during RT1.

1. Classify dependencies as core, authored library, consumer glue or external service. Trace header, build and symbol dependencies, including the native string facade, field bridges and process entry. Separate supplied callbacks from direct imports.
2. Build the isolated core subset without authored headers or archives. Verify the trusted ABI input independently of compiler-produced library metadata.
3. Remove native-to-authored imports for the pilot. Keep policy and typed result construction in the authored library.
4. Check include closure and link dependencies, reject new static imports of authored symbols in the core and list each remaining exception outside the qualified subset. Exercise supplied descriptor callbacks, unwind and boot failures.

## Implementation stages

1. **Measure and isolate.** Capture the native inventory above. Trace one ordinary integer export, one collection method and the five pilot entries. Freeze source expectations and existing package compatibility tests. Identify each private authorization and its build dependency.
2. **Publish a bounded managed signature.** Derive source identity, ordered parameter names and modes, canonical type references and result from preparation. Derive physical arguments, owned result destination, failure and provider requirements from validated lowering. Start with fixed synchronous integer values, call-borrowed strings and vectors of strings and fresh string or vector-of-string results. Require matching canonical providers. Test simple round trips first. Exercise the same signatures in an ordinary library without SDK privileges.
3. **Use ordinary calls.** Port join first, then export split and CSV. Preserve PHP labels, receiver placement, omission versus empty controls, PHP zero and negative limits, C++ negative rejection, JS limits, byte semantics and exception identity. Prefer fixed-arity authored wrappers for policy. Keep only necessary flavor mappings. Ensure SDK-private byte permissions never reach callers. Remove obsolete special cases after parity.
4. **Prove reuse.** Add a new function inside an existing runtime source unit using only supported types and explicit export. Require zero compiler edits, handwritten declarations, symbol mappings or custom adapters for that addition. Use normal module-qualified lookup. New global aliases remain a separate language decision. Compare source and relocated installed clients, both backends, core and wide, clean and incremental builds, sanitizer cleanup, failure before publication, stale pins, signature changes, body-only relinking and failed publication recovery. Count removed bridges and remaining native dependencies. Verify installed LLVM clients invoke no C++ compiler.

The pilot does not require public raw views, arbitrary records, general default-argument export, mutable foreign references, new generic specialization, a new exception ABI or a second SDK compiler. Keep native checkout compatibility separately observable. Review blockers before expanding scope.
