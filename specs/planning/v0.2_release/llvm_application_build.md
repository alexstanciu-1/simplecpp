# R02 preparation — LLVM builds without a C++ frontend

Doc Status: planning

[Installed L1–L4 results and outstanding qualification work](llvm_application_results.md)

[Roadmap](README.md) · [Release checklist](checklist.md) · [Typed codecs](../../data_initialization.md) · [Evaluation contract](../../expression_evaluation.md)

## Proposed boundary

Qualify an installed application and separately compiled Simple C++ library from a cold directory with no C++ source compilation, preprocessing, header probing or full C++ application emitter. Use a prebuilt SDK including its target facts, support objects and declared native dependencies. The release host can still use Clang to compile LLVM IR and drive the linker. Linking libc++, exception support and other qualified libraries remains valid. Removing the Clang driver and all C++ runtime dependencies would be separate projects.

Keep C++ compilation at runtime publication. Prebuild compiler-private dependencies there or during toolchain packaging. Do not shift compilation to the first application build, a cache miss or a background service. An explicit reference C++ build remains separate. Preserve production defaults during qualification.

## Installed audit after RT-C

At `9e2e44135` on dev002, rebuilt the LLVM collection SDK with numeric, datetime, IO, filesystem and JSON enabled. The SHA-256 pin was `c4087ee3c3f84d66e7d4a753930472f0dc472d2cfaea026c3214ecfc773b0d2d`, matching [RT-C](rt_c_results.md). Used the ordinary PHP build CLI with the installed facts, Clang 18, libc++, C++23, -O1, one job, isolated output directories and a shared qualification cache. This is a build census, not a workload-weighted success rate. No default or compiler changes.

All 31 PHS applications built. **15** emitted only IR and **16** also emitted runtime_bindings.cpp. None supplied external native sources. Four loaded PHP files from emit_cpp. The exported Integer library built separately. This audit sampled execution for the small controls and traced commands for zero, queue, roundtrip and library. It did not rerun every runtime oracle, toolchain or module profile.

[Per-application inventory](llvm_application_inventory.tsv) counts distinct requested symbols per application, lines containing `extern "C"`, binding bytes, loaded emit_cpp PHP files at first build and declared native inputs. Operation names collapse encoded signatures for readability, so repetitions matter. The extern count is a text measure, not a link symbol census. The 95 requests represented 88 distinct full keys, 125 extern lines and 171,431 bytes across the applications. Aggregating requests alone misses lifetime definitions emitted by the finalizer and static layout assertions.

| Installed probe | Requests | Binding bytes | Finding |
|---|---:|---:|---|
| Scalar, string append, plain Hotel, documents, exceptions | 0 each | 0 | Existing runtime or IR already sufficient for these shapes |
| Queue report | 5 | 1,564 | Compound arithmetic, result presence, starts_with, fs_get, trim |
| Explode followed by trim | 1 | 304 | Only trim remained |
| Source file and directory | 1 | 517 | Generated displacement helper |
| Hotel encode / decode / both | 1 / 1 / 2 | 21,585 / 25,077 / 25,882 | Shared headers make byte counts non-additive |
| Hotel dump / mixed conversion and echo | 1 / 2 | 979 / 22,376 | Dump loads emit_cpp, boxing writes C++ independently |
| JSON records / documents | 11 / 30 | 43,896 / 12,051 | Typed codec and fixed native handle services need different solutions |
| Boxed policies / CSV write | 16 / 8 | 7,380 / 3,513 | K and T coverage does not guarantee frontend independence |
| Callback rows / presence / table cursor | 0 / 0 / 1 | 0 / 0 / 449 | The remaining request was scalar compound arithmetic |
| Generator snapshots | 2 | 1,081 | Enum lookup and name map carry application case data |

The checkout queue control requested seven operations. Installed publication removed CLI arguments and explode. The earlier checkout count of eight included result construction. Keep separate baselines. Do not spend the first stage rewriting working collection or callback implementations.

### Probe definitions

Use [standard collection](../../../compiler/tests/compiler_capabilities/standard_collections) and [eligibility](../../../compiler/tests/compiler_capabilities/element_eligibility) files of the listed names as individual main.phs inputs, without runner-added continuations. Enable JSON for json_* and codecs, IO for write_csv and filesystem for [queue](../../../examples/queue-report/main.phs). Use general_api and a named app module. The other fixtures were return zero, string append and echo, local integer += and echo, echo of __FILE__ and __DIR__, explode comma then trim the first entry, and `data struct Hotel {public int $id;public string $name;}` with a default local. Test reading id, encode and echo, decode id 17 and name ok, round trip and echo id, var_dump, or convert to mixed and echo, separately. Library exports `add_ten<T>(T $x):T where T:Integer` returning x + 10. For the census read llvm-manifest.json after each fresh build, count bindings, and capture get_included_files at PHP shutdown. Use execve tracing from the parent through Ninja and driver children. Test no-op with unchanged input timestamps.

## Three independent failures

1. **Native frontend work.** [Toolchain qualification](../../../compiler/host/llvm_toolchain.php#L93) ran on a cold zero application. Of nine Clang driver invocations, three mentioned argument_order.cpp. One preprocessed it, one printed a dry-run plan, one compiled and linked the probe. Two queried driver identity, three compiled IR and one linked the application. Queue and roundtrip added a binding compile. The Integer library invoked the driver only for three IR inputs and used the archive tool. The library path bypasses the application qualifier.
2. **Application code generation.** Removing emit_cpp from a disposable compiler still allowed zero, Integer and Hotel encode. Encode still generated and compiled C++. Decode and dump failed loading the emitter. [Owner spelling](../../../compiler/05_backend/emit_llvm/native_record_layout.php#L81) is a third static dependency when reconstructing a buffered field. A no-op reported zero Clang invocations on all four traced builds but queue and roundtrip retained one C++ object apiece. A warm command count alone would pass incorrectly.
3. **Distribution files.** [Bundle validation](../../../compiler/05_backend/emit_llvm/bundle.php#L136) requires all 13 support sources. With just entry.cpp withheld, zero failed before linking despite the prebuilt archive. The library still built. [SDK binding](../../../compiler/host/build_records.php#L52) stages headers before backend selection. Zero and the library each copied 174 hpp files. [Project invalidation](../../../compiler/compiler/project.php#L219) also hashes native hpp files. Distinguish reading package data from running a frontend. Remove unnecessary file dependencies only after accounting for pinned interface validation, header users and cache invalidation.

## Existing contracts to reuse

| Fact | Available today | Narrow gap |
|---|---|---|
| Size, alignment and offsets | [LLVM layout queries](../../../compiler/05_backend/emit_llvm/function.php#L641) and [composed range constants](../../../compiler/05_backend/emit_llvm/sequences.php#L428) use target layout and field indices. | Share the same expressions for structural access, including embedded base paths. Avoid a second PHP packing algorithm. |
| Field names and order | [Output fields and base paths](../../../compiler/05_backend/lowering/dump.php#L59) and [input names and policies](../../../compiler/05_backend/lowering/record_decoder.php#L28) already exist. | Use the prepared visible fields per operation. Hidden state and padding must not become serialized fields. |
| Physical child descriptors | [Composed records](../../../compiler/05_backend/native/buffer_record.hpp#L9) have offset, child layout, counter width and extent. [Lowering](../../../compiler/05_backend/lowering/declarations.php#L172) requires a qualified composed range. | This is not universal field metadata. A codec must not require Element eligibility or expose raw storage for every record. |
| Construction and cleanup | Record ranges support copy, move, retirement and private release. The decoder carries defaults, factories, drops and result destinations. | Preserve staged input ownership, partial failure, defaults, validation before root publication and final strong release. A copy operation cannot substitute for a factory. |
| Serialization | [Encoder](../../../runtime/generated/public/scpp/encoder.hpp) and [Decoder](../../../runtime/generated/public/scpp/decoder.hpp) provide the synchronous protocols. Preparation selects output shapes and typed input plans independently. | They are C++ interfaces. Expose bounded operations through the runtime ABI and emit the prepared visit or construction in LLVM. |

Prefer direct typed LLVM field visits for known records. Use the existing native encoder and decoder behind an opaque synchronous ABI. A callback for a record can be compiled once in LLVM and passed to a precompiled runtime entry. Keep exception translation, borrowed cursor lifetime and cleanup actions explicit. Emit private read-only field tables only where a consumer benefits, such as a decoder lookup. No public reflection, universal runtime type registry, duplicate layout engine or per-record C++ source is needed. A readable field does not imply a legal decode target.

## Enforcement proposal for discussion

The current [bundle seal](../../../compiler/05_backend/emit_llvm/bundle.php#L42) checks file identity and ownership. [Native build](../../../compiler/host/llvm_build.php#L44) explicitly accepts native inputs and a binding unit. [Library publication](../../../compiler/host/library.php#L109) rejects remaining adapters, while its archive rules also serve runtime producers. The [five-group assertion](../../../compiler/tests/compiler_capabilities/element_eligibility/run.py) checks generated files and manifest fields. [Retention tests](../../../compiler/tests/retention/llvm_emission.py) already exercise withdrawal and fresh equivalence. None of these alone enforces the full boundary.

Use the existing inventory and build plans. Start with a test-only reporting mode across the full corpus and hard assertions on migrated cases. Keep the reference route intact. For the final candidate check all of the following.

| Boundary | Required evidence |
|---|---|
| Application emission | No residual adapter requests, binding text, generated C++ units or unapproved native inputs. Report source, operation, provider, reason and module. Detect stale active objects separately from unreferenced cache entries. |
| Standalone and source dependency libraries | Inspect actual Ninja edges, produced objects and transitive link closure. Permit pinned prebuilt native archives. Do not equate unused compile rules with executed commands. Test both a scalar generic and managed records. |
| Native execution | On cold, retained, no-op, edited, failed and recovered builds capture the full command tree including qualification, preprocessing, header probes, archive and link steps. Classify input language and action, including stdin, response files and driver child jobs. Allow Clang IR compilation and linking. Do not reject every clang++ or cc1 process by name. |
| Distribution | Run a stripped client with no emit_cpp implementation, checkout source dependencies or compiler-private C++ support sources. Check correct diagnostics for missing pins, incompatible layouts, missing symbols and unqualified tools. Never fall back to private compilation or a cached executable. |
| Regression | Use negative controls for an injected frontend job, an existing C++ object on a no-op, missing support, stale profile and a transitive source build. Compare output, failure, cleanup, sanitized lifetime, incremental equivalence and producer/consumer combinations against the reference. |

## Proposed sequence

1. **Inventory gate and IR-only build.** Make the audit repeatable in the existing installed client runner. Reuse SDK digests, facts, object receipts, executor identities and link keys. Validate Linux x86-64 target, data layout, actual driver and tool components, approved flags, linker and runtime ABI through an IR-only probe and independent cache identity. Retain C++ argument-order qualification wherever C++ is compiled. Remove checkout source-list dependencies and separate header staging for IR-only consumers. Keep publication assertions and package integrity. Qualify zero, string, plain Hotel, migrated RT-C groups and Integer library first.
2. **Eliminate ordinary operations.** Of the 88 keys, 67 are runtime-call requests, 13 are typed exports, decodes or dumps, seven are native field requests and one is source relocation. Runtime-call keys include application-specific lambdas. Classify by behavior before publishing. Use [fixed operations](../../../compiler/05_backend/emit_llvm/fixed.php) and [module signatures](../../../compiler/host/sdk_modules.php#L49) for stable services, including fresh versus live output, checked failure and ownership. Lower [arithmetic](../../../compiler/05_backend/lowering/numeric.php#L221) from prepared facts, use qualified presence operations, and carry enum cases and relocation as data. Include JSON handles, IO, box operations and typed argument packs. Keep variable capture logic in application IR. Do not publish a wrapper per application type.

**Checkpoint 1.** Require the complete boundary on the controls, queue report and fixed module fixtures. Report outstanding operations by module, including unsupported ones. Distinguish ABI gaps from source permissions.

3. **Application-dependent operations.** Share prepared output walks across encoding, boxing and dumping. Decode separately through the existing input plan. Use LLVM for factories, offsets, active states, rollback, defaults and authored behavior. Test inheritance, nulls, collection projections, cycles, duplicate or missing keys, late failure and final release. Inspect callbacks, generators, typed storage, private dependencies and legacy collection providers beyond this sample. Retire only proved unreachable paths.

**Checkpoint 2.** Require Hotel round trip, typed nested JSON, managed failure and stripped client tests. Review the residual inventory and any proposed ABI, source or module exclusions before proceeding.

4. **Release qualification.** Replay all supported module profiles and G4G differential oracles, both runtime publishers, ordinary and threaded IR compilation where available, retained compiler, source and binary libraries, dependency edits, field reorder, removal of adapters and clean recovery. Require zero frontend work and zero application-generated C++ for the supported LLVM route. Keep default changes separate.

The initial scope assumes a prebuilt installed SDK, one Linux x86-64 toolchain and ordinary applications and libraries. Raw native source modules, legacy direct C++ output, native model exports and the compiler's own private adapters need explicit release decisions. No source restriction is introduced by this audit.
