# Composition 1.5B — Imported field storage and lifetime

Doc Status: planning

Baseline audit at `3e4cd051c`. See [implementation and verification](#implementation-and-verification) for the subsequent changes. The R10 sweep's 36 unresolved layouts comprise 33 nonnumeric module values plus two builders and Exception in an inline struct. This audit varies the enclosing representation and exercises emitted code.

## Priority finding

An admitted `value<Class>` with a json_document or json_node field can read uninitialized storage in LLVM. In a combined driver the process aborted with a heap corruption diagnostic. Isolating the two generated functions by calling each through a separate driver reproduced SIGSEGV on 10/10 launches for each type. Both ordinary shared class controls passed 10/10. The C++ combined driver passed. A separate parse, return and whole-assignment example using a real JSON document and node passed both backends in both representations. That passing example still used raw aggregate load/store for inline copies in LLVM. Output agreement alone cannot verify lifetime.

The diagnostic sequence was a class with a single native field, default construction of an inline local, then `$input = $origin->item;` before using that input in constructor, read, replacement and rollback calls. The generated JSON document case included the following instructions, with unrelated branches omitted.

```llvm
%s0 = alloca %r_Holder77
%v2 = getelementptr %r_Holder77, ptr %s0, i32 0, i32 0
invoke void @scpp_json_document_assign(ptr %s1, ptr %v2) ...
```

The destination s1 was constructed. No operation constructed the source member at s0 before this read. Whole inline assignment also lowered to a raw record load/store. C++ declared a native scpp::json_document member, giving it ordinary C++ construction and destruction. The observed IR establishes a missing lifetime operation, without attributing every crash to a single instruction.

## Where the decisions diverge

1. [Generated definitions](../../../tools/api_generator/php/render_compiler.php#L382) group regex records, JSON types and resource types. All 33 reported storage facts 16384 (STORABLE alone), field eligibility, source copy and move, and both assignment permissions. There is no positive managed-member evidence in those bits. [Storage composition](../../../compiler/types/definition.php#L134) cannot propagate missing facts to an enclosing record.
2. [Inline class admission](../../../compiler/types/struct.php#L172) explicitly excludes runtime_handle_type and Exception. It misses both JSON values and also admits ten types missing field layouts. Ordinary struct formation accepts all 33 despite the later class-only layout restriction.
3. [Layout selection](../../../compiler/05_backend/lowering/declarations.php#L598) uses the narrower [stored native handle predicate](../../../compiler/05_backend/lowering/native_values.php#L63) and requires a class. [Generated resource headers](../../../tools/api_generator/php/render_compiler.php#L934) exclude field-bearing resources. json_document and json_node are added separately. Layout coverage is determined partly by provider categorization.
4. [Managed inline selection](../../../compiler/05_backend/lowering/declarations.php#L941) depends on MANAGED. [Inline member initialization](../../../compiler/05_backend/lowering/record_values.php#L49) also has its own set of supported member kinds. Adding a flag alone does not establish construction, unwind and cleanup.
5. [LLVM heap field construction](../../../compiler/05_backend/emit_llvm/unit.php#L241) declares its native default initializer nounwind. [Layout spelling](../../../compiler/05_backend/emit_llvm/unit.php#L665) has a special two-pointer JSON node case. [C++ field destruction](../../../compiler/05_backend/emit_cpp/unit.php#L411) coordinates native destructors with ordered cleanup. Reusing the pointer table for arbitrary imported types would be unsafe.

## dev002 probes

Expanded provider build, PHP flavor, Clang 18 and libc++. Seven shapes per enclosing representation and type covered default construction, constructor assignment, field return, copy assignment, move assignment, whole enclosing assignment and a constructor throwing after the write. A class assignment copies its handle. An inline assignment exercises memberwise replacement.

| Enclosing representation | Both emit | Frontend rejects | Lowering fails |
|---|---:|---:|---:|
| struct | 0 | 0 | 231 |
| ordinary class | 161 | 0 | 70 |
| value class | 14 | 147 | 70 |
| Total for 33 types | 175 | 147 | 371 |

The same per-type split held for all seven shapes. Both backends compiled and linked the 175 admitted functions. The C++ driver ran all 25 groups using default provider states, including throwing constructors. The LLVM driver failed as described above. All 23 ordinary class groups passed when isolated. This checks execution and control flow, without proving exact destruction counts, resource release or thread affinity. The additional 63 probes for text_builder, string_parts_builder and Exception are separate. Both builders stopped at field lowering in all three shapes. Exception emitted in ordinary classes, failed in structs and rejected in value classes.

The ten missing ordinary class layouts are regex_nullable_offset_capture, regex_offset_capture, json_pull_reader, json_parse_error, curl_response, fcgi_request, mysqli_transaction_state, function_fragment, process_output and file_stamp.

### Native evidence

Compiled a C++ probe against the published headers using sizeof, alignof and standard type traits for default construction, copy construction, copy assignment, move construction, move assignment and destruction. All 33 have those operations. All have nonthrowing move construction, move assignment and destruction on this target.

| Group | Count | Consequence |
|---|---:|---|
| All tested operations nonthrowing | 25 | Includes the 23 supported ordinary class fields, file_stamp and mysqli_transaction_state. The latter two have different sizes and alignment. |
| Potentially throwing copy construction and copy assignment | 7 | Both regex captures, json_parse_error, curl_response, fcgi_request, function_fragment and process_output. Stage potentially throwing acquisition before committing when required. |
| Potentially throwing default construction | 1 | [json_pull_reader allocates state](../../../runtime/src/json/pull_reader_impl.hpp#L11). It needs a fallible initialization path or construction directly from a supplied value. |

Measured layouts range from 3 bytes aligned to 1 for mysqli_transaction_state to 144 bytes aligned to 8 for fcgi_request. json_node and file_stamp are both 16 bytes aligned to 8. The 8-byte reader illustrates why size alone cannot select lifetime behavior. Native traits do not establish valid source defaults, deep copying, resource usability or permission to cross threads.

## Decisions proposed at audit time

1. Fix existing inline JSON lifetime handling first. Preserve existing source admission where safe. Add grouped tests for default read, meaningful payload retention after source release, nested members, replacement, unwinding and exact cleanup on both backends. Check for raw aggregate copies in emitted LLVM.
2. Publish one compiler-owned field contract derived from validated provider facts. Keep source field eligibility, valid initialization modes, native size/alignment, copy/transfer/drop operations, failure behavior and confinement distinct. Reuse existing native adapters. Keep target facts out of source syntax and avoid per-field runtime descriptors.
3. Use that contract for admission, record composition and both physical layouts. Ensure all live members are initialized and dropped once in reverse order, including partial construction. Preserve memberwise assignment and provider-defined aliases. Keep desktop final release on its owner thread and current worker restrictions.
4. Discuss allowing the 21 currently rejected runtime handles in value classes. Recommend admitting audited handles consistently in struct and value class once the underlying operations are proven. Keep implicit default construction conditional on an approved source default. Retain the current restriction until there is agreement and verified support.
5. Expand by operation profile across the 25 nonthrowing values, seven potentially throwing copies and the allocating reader. Validate missing evidence in preparation. Do not blanket-convert current lowering gaps into language prohibitions. Review the two builders and Exception separately under their own contracts.
6. Replay the 693 provider cases, 63 controls and original 584 cases. Separate emission, native compilation, execution with actual provider resources, sanitizer findings, rollback and thread-affinity evidence. Measure startup, preparation and generated volume.

## Implementation and verification

F1 established [field storage](../../metaprogramming_contract.md#composed-field-storage) and [lifetime](../../destructors_v0_2.md#managed-fields-in-composed-storage) first. F2–F5 connect provider publication to ordinary record composition. The generated definitions use one managed storage trait. The generator rejects missing profiles, conflicting entries and malformed sizes, alignments or operation facts. The native compiler checks the active profile against the actual header. The existing Copyable permission and worker rules stay independent. The STAGE bit remains separate because carrier reset is outside this change.

F6–F8 use one layout for member and local storage. C++ owns native fields directly. LLVM constructs inline fields individually, registers cleanup after success and unwinds the completed heap prefix in reverse order. A prepared private snapshot can commit by nonthrowing move. A potentially throwing member copy stages its acquisition before replacing that member. Whole assignment keeps memberwise semantics. No new runtime descriptor, runtime archive API or per-provider field branch was introduced.

F9–F10 retain transitive thread checks and route native cleanup through the existing destructor contract. Removed 33 handwritten drop enum entries and the corresponding 33 alternatives in each emitter. These were 99 named entries across three lists. The two emitter lists each constituted one dispatch branch and still handle other storage. Do not count those entries as 99 eliminated branches. Specialized handle checks remain in unrelated callable, collection and carrier transports.

### F11 matrices on dev002

| Provider field cases | Baseline both emit | Baseline preparation rejects | Baseline lowering failures | Final both emit |
|---|---:|---:|---:|---:|
| Struct | 0 | 0 | 231 | 231 |
| Ordinary class | 161 | 0 | 70 | 231 |
| Inline class | 14 | 147 | 70 | 231 |
| Total | 175 | 147 | 371 | 693 |

- The 63 separate controls retain six emissions, nine preparation rejections and 48 lowering failures. Each builder accounts for 21 lowering failures. Exception accounts for the rest.
- The previous 584 replacement cases went from 454 to 487 dual emissions. The same 94 reject during preparation. Three deferred layouts remain. All 487 accepted functions compiled and linked together on both backends. Their driver verifies linkage, without calling every function.
- All 396 provider receiver checks (33 × four receiver forms × layout, copy or move) and 231 provider local controls emitted on both backends. These overlap the main probes and are separate evidence.
- The 693-function driver called all seven shapes per type and form with default values. Both native programs printed `done` and exited 0 with AddressSanitizer and leak detection. LLVM functions were marked for address instrumentation before compiling. Runtime archives were reused without instrumentation. The [grouped generator](../../../compiler/tests/compiler_capabilities/imported_fields.php) additionally exercises two distinct holders in a single program, with real provider operations covered by the [JSON](../../../compiler/tests/fixtures/lowered_ir/json_module/document.phs) and [resource](../../../compiler/tests/compiler_capabilities/imported_copy.py) fixtures.
- A separate native harness wrapped the default constructor and destructor of json_pull_reader at link time. A holder contained a reader, an inline pair of readers and a final reader. For both inline and heap construction, fail the first, second, third or fourth default, then run normally. A stack of live addresses verified exact reverse destruction with no residual members. All ten paths passed per backend. This probe uses the dev002 C++ ABI and is separate from the portable suite.
- Checked revisions from integer to file_stamp, deletion, recovery with file_pin_handle and back to integer in PHP, C++, JS and Python syntax. Fresh and resident C++ units agreed, invalid edits retained prior output and no-op edits prepared zero bodies. Python exercised an ordinary class.

### Performance and scope

dev002, Clang 18.1.3, libc++, GNU ld 2.42, x86-64, -O2 without debug info or LTO. The small test parses a document, repeatedly assigns it to a shared class member one million times and checks that the final document still has a root. Both versions use the same prebuilt archives. A single pinned CPU compiled fresh objects in sequence without PCH or a compiler cache. CPU 8 for builds, CPU 9 for executions. Each build was run and checked. Timings below are medians after one warm-up, five paired builds with alternating order. Clang frontend, backend and optimizer are cumulative trace times summed over objects. Optimizer is included in backend. Link uses the Clang driver. Native and total are wall times, excluding execution.

| Milliseconds | C++ baseline | C++ F11 | LLVM baseline | LLVM F11 |
|---|---:|---:|---:|---:|
| PHP driver through emission | 111.75 | 111.82 | 112.26 | 112.37 |
| Clang frontend | 298.44 | 299.43 | 48.91 | 49.15 |
| LLVM backend | 18.08 | 18.31 | 27.35 | 27.68 |
| Optimizer within backend | 11.27 | 11.39 | 12.17 | 12.31 |
| Link | 55.15 | 55.00 | 56.42 | 56.46 |
| Native wall | 397.11 | 397.43 | 172.90 | 173.48 |
| Total wall | 508.86 | 509.25 | 284.80 | 285.86 |

The first implementation included type_traits in the generated bindings. The initial LLVM build went from 285.56 to 306.17 ms. Using C++ requires expressions to check the actual operations removed that additional include. Final build changes are below 0.4% on this fixture.

Execution medians in ns/write include process startup and the result check. Each cell has 18 samples in alternating pairs after warm-up. C++ moved from 12.51 to 9.70 and LLVM from 12.47 to 12.23. This is a single retained-handle workload. It gives no timing for allocating defaults or the seven potentially throwing copies.

Unrelated storage and generic record fixtures emitted identical units in the two backends. PHP-only preparation on CPU 7 used 18 processes per fixture and revision, each with a warm-up and ten prepared runs. Median storage time changed from 6.688 to 6.691 ms and generic time from 13.596 to 13.630 ms. Retained and peak PHP bytes both increased by 9,552 per fixture. Generated expanded compiler output changed in 34 files (+267/-33 lines), with 33 trait substitutions and a registry increase of 4,779 bytes. No generated output is tracked.

### Remaining boundaries

The layout profiles are reviewed for this target and checked at native compilation. A different target with incompatible native sizes must publish matching facts. No evidence here extends generic collection recipes, carrier reset, worker admission or provider-specific deep-copy guarantees. The default tests cover storage and incremental edits. The expanded publication and the full driver remain on demand. The existing JSON module test took about four seconds in isolation, including native compilation and execution. Keep the smaller default field checks and do not add the exhaustive driver to that test.

The root default configure and build followed by `ctest --preset default -j24` passed 963 of 989 tests. The 26 failing names matched the baseline. This includes existing collection lowering, style and publication failures. No normalized compiler style findings were added. The expanded build passed focused storage, move, JSON lowering, imported copy and generation tests in isolation (2.08, 2.04, 4.05, 2.33 and 0.78 seconds). The separate expanded compiler_json_native fixture still declares result parameters that the frontend rejects. That failure predates F1.
