# R02 preparation — LLVM builds without a C++ frontend

Doc Status: planning

[Roadmap](README.md) · [Release checklist](checklist.md) · [Typed codecs](../../data_initialization.md) · [Evaluation contract](../../expression_evaluation.md)

## Proposed boundary

Qualify an installed application and separately compiled Simple C++ library from a cold directory with no C++ source compilation, preprocessing, header probing or full C++ application emitter. Use a prebuilt SDK including its target facts, support objects and declared native dependencies. The release host can still use Clang to compile LLVM IR and drive the linker. Linking libc++, exception support and other qualified libraries remains valid. Removing the Clang driver and all C++ runtime dependencies would be separate projects.

Keep C++ compilation at runtime publication. Prebuild compiler-private dependencies there or during toolchain packaging. Do not shift compilation to the first application build, a cache miss or a background service. An explicit reference C++ build remains separate. Preserve production defaults during qualification.

## Local observations

At `be4611ff3`, ran the checkout provider through PHP 8.5.7 using `php compiler/main.php project MODULE build/clang/native-layout/facts.json OUT --ir-llvm`. Enabled JSON and filesystem in the local build. Counted the symbols in each single-source LLVM manifest and inspected the generated bodies. These are emission probes, not installed SDK counts or execution results.

| PHP-flavor probe | Binding symbols | Generated C++ bytes |
|---|---:|---:|
| Return zero | 0 | 0 |
| Construct a data struct Hotel with int id and string name, return id | 0 | 0 |
| Same Hotel plus json_encode and json_decode_as, return decoded id | 4 | 13,921 |
| [Queue report](../../../examples/queue-report/main.phs) | 8 | 2,258 |

Hotel needed a structural writer, a typed reader, result-string construction and exception initialization. Queue report requested CLI arguments, split, trim, prefix testing, filesystem read, result construction, presence and scalar compound addition. The last two illustrate why counting only library names misses compiler-generated operations. One [binding file](../../../compiler/05_backend/emit_llvm/program.php#L78) combines requested symbols. Bytes exclude headers.

## Existing contracts to reuse

| Fact | Available today | Narrow gap |
|---|---|---|
| Size, alignment and offsets | [LLVM layout queries](../../../compiler/05_backend/emit_llvm/function.php#L641) and [composed range constants](../../../compiler/05_backend/emit_llvm/sequences.php#L428) use target layout and field indices. | Share the same expressions for structural access, including embedded base paths. Avoid a second PHP packing algorithm. |
| Field names and order | [Output fields and base paths](../../../compiler/05_backend/lowering/dump.php#L59) and [input names and policies](../../../compiler/05_backend/lowering/record_decoder.php#L28) already exist. | Use the prepared visible fields per operation. Hidden state and padding must not become serialized fields. |
| Physical child descriptors | [Composed records](../../../compiler/05_backend/native/buffer_record.hpp#L9) have offset, child layout, counter width and extent. [Lowering](../../../compiler/05_backend/lowering/declarations.php#L172) requires a qualified composed range. | This is not universal field metadata. A codec must not require Element eligibility or expose raw storage for every record. |
| Construction and cleanup | Record ranges support copy, move, retirement and private release. The decoder carries defaults, factories, drops and result destinations. | Preserve staged input ownership, partial failure, defaults, validation before root publication and final strong release. A copy operation cannot substitute for a factory. |
| Serialization | [Encoder](../../../runtime/generated/public/scpp/encoder.hpp) and [Decoder](../../../runtime/generated/public/scpp/decoder.hpp) provide the synchronous protocols. Preparation selects output shapes and typed input plans independently. | They are C++ interfaces. Expose bounded operations through the runtime ABI and emit the prepared visit or construction in LLVM. |

Prefer direct typed LLVM field visits for known records. Use the existing native encoder and decoder behind an opaque synchronous ABI. A callback for a record can be compiled once in LLVM and passed to a precompiled runtime entry. Keep exception translation, borrowed cursor lifetime and cleanup actions explicit. Emit private read-only field tables only where a consumer benefits, such as a decoder lookup. No public reflection, universal runtime type registry, duplicate layout engine or per-record C++ source is needed. A readable field does not imply a legal decode target.

## One proposed goal with two checkpoints

1. **Inventory and enforcement.** Enumerate unique symbols by operation, source and provider across the installed portfolio and the checkout controls. Trace cold and incremental commands including library publication, retained builds, probes, native inputs and link steps. Capture producer and consumer pins. Add an assertion for the candidate tests that reports any C++ frontend invocation and any missing ABI operation. Preserve the existing reference route for comparison.
2. **Remove fixed dependencies.** Keep the [C++ order probe](../../../compiler/host/llvm_toolchain.php#L95) with builds that compile C++. For IR-only clients validate target, data layout, driver, runtime ABI, linker, flags and archive pins independently. Check the [integer error helper](../../../compiler/host/library.php#L111) already included by [native cleanup](../../../compiler/05_backend/emit_llvm/native/cleanup.cpp#L7) for archive extraction, symbol visibility and standalone library linkage before removing the duplicate source. Use [direct ABI calls](../../../compiler/05_backend/emit_llvm/function.php#L669) for fixed provider operations. Publish missing wrappers once from metadata. Route compiler operations through existing checked lowering when semantics agree.

**Checkpoint 1.** Build scalar, string, plain Hotel, a separately compiled integer generic and queue-report against the installed SDK without a C++ frontend. Report every residual binding and unsupported profile. Review any proposed source restriction before applying it.

3. **Application-dependent operations.** Reuse the prepared record walk for encoding, dumping and boxing. Implement decoding separately over the same runtime cursor, reusing construction and failure cleanup. Cover inherited fields, nested values, nulls, collection projections, defaults, repeated and missing keys, cycles, late parse errors and rollback. Replace typed storage and callback bridges with existing range operations or LLVM callbacks and explicit context. Audit path relocation, guarded fields, generators and module-specific calls. Retire only proved unreachable native collection paths. Remove direct Scalar_Cpp dependencies for [decode](../../../compiler/05_backend/emit_llvm/unit.php#L778), [dump](../../../compiler/05_backend/emit_llvm/result_dump.php#L30) and [owner spelling](../../../compiler/05_backend/emit_llvm/native_record_layout.php#L81).

**Checkpoint 2.** Demonstrate Hotel round-trip and managed failure cases, show the remaining symbol inventory by module, and decide any bounded deferrals. Do not silently drop previously supported operations. LLVM [library builds](../../../compiler/host/library.php#L110) currently reject outstanding runtime adapters and must be tested separately.

4. **Qualification.** On dev002 compare the installed candidate against the G4G oracles and supported module profiles. Include clean and warm builds, changed field order and defaults, ABI edits, removed adapters, stale pins, failed edits and recovery. Verify application, library, retained frontend and reference builds. Run sanitized lifetime tests. Record frontend invocations, generated sources, loaded emitter dependencies and unresolved symbols separately. Require zero C++ frontend work and zero application-generated C++ units on supported LLVM routes, with explicit diagnostics for any agreed exclusions. Verify no fallback with the C++ application emitter absent. Keep default switches separate.

## Decisions for review

Use the installed SDK as the target and the checkout provider as a comparison. Start with one qualified Linux x86-64 toolchain. Require prebuilt native dependencies for this workflow. Review raw C++ source modules, legacy program output and native model exports individually. Prioritize ordinary application and library builds. Escalate a required ABI or source change before implementing it. A pass using the Clang driver establishes independence from C++ frontend work only. A distribution without Clang installed requires its own executor and linker qualification.
