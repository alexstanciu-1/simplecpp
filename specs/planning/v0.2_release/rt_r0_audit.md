# RT-R0 — Runtime dependency audit

Doc Status: planning

Reference commit `87fa5d372` after [RT7A](rt7a_results.md). See the [migration roadmap](../unified_generics/runtime_roadmap.md#direction). This audit changes no production code or permissions.

**Start with the entry point and SDK publisher together.** Even an empty application acquires boxed values, a hash index and string storage through its entry support. Removing individual library algorithms first would leave this dependency intact.

## Boundary

B is the destination. Simple C++ owns runtime algorithms and lifecycle policy. The compiler selects effects, proves safe optimizations and supplies physical intrinsics. External allocation, platform and library services have declared ABI contracts. A permits temporary project-owned native support during migration. Record its callers, failure and lifetime rules, replacement owner and removal test. Include generated C++ in this accounting. Generating a native implementation from metadata still leaves a native implementation.

Separate target code from compiler-host tools, layout probes, link drivers and external libraries. Keep the C++ backend for comparison. [Authored libraries](../../authored_libraries.md) and [native ABI](../../native_abi.md) already separate authored declarations from imported contracts. Preserve provider pairing and prevent static imports from the native core back into authored libraries. Descriptor callbacks require explicit lifetime contracts.

## What the reference builds

The tracked source census below uses non-test files under the listed directories at the reference commit. It counts files, including support headers and implementation fragments. It excludes generated build outputs, vendored C, experiments and unrelated host tooling. It is an inventory to classify, not a deletion count.

| Directory | cpp | hpp | inc | phs |
|---|---:|---:|---:|---:|
| compiler/05_backend | 15 | 38 | 20 | 0 |
| runtime/src | 34 | 59 | 16 | 0 |
| runtime_next/native | 2 | 2 | 0 | 0 |
| runtime_next/string | 15 | 8 | 10 | 1 |
| runtime_next/src | 0 | 0 | 0 | 28 |
| Total | 66 | 107 | 46 | 29 |

Also track 190 `*.cpp.tpl` inputs under tools/api_generator/templates separately. Some produce declarations and headers. The [LLVM support list](../../../compiler/05_backend/emit_llvm/native/sources.txt) has 14 entries and covers only one part of publication. The authored fields library already contains 186 source lines beginning with `export function`.

On dev002 a clean source archive built the standard SDK with the default CMake preset and target `scpp_standard_sdk` at 16 jobs. PHP 8.5.12 NTS, Clang and libc++ 18. SDK pin `a4766bf481432eefa64ef7742a0e917a43e8bbdbe06eb1739503ae15b6009357`. The published tree contained 10 archive paths, six distinct archive contents with 72 members total after deduplication. These include provider.a (40), independent.a (6), libscpp_llvm_support.a (2), and the numeric module (2). Counted with archive digests and `ar t`. Other optional SDK profiles were outside this run.

## What the reference links

Nine separate PHP-flavor apps used the installed SDK pin, native layout facts, `general_api`, `--ir-llvm` and -O1 host configuration. All returned zero with expected output. Each build produced three LLVM objects. Replay the recorded build.json plan in object order with its exact group and options, adding a GNU linker map. Count distinct archive/member pairs in the inclusion section, excluding reference lines. All nine replays matched the published executable byte for byte. LLD extraction traces gave the same counts. These are executable file sizes and static dependencies. They do not measure executed instructions, resident memory or speed.

| Client | Expected observation | Archive members | Bytes | Added over empty |
|---|---|---:|---:|---|
| `return 0;` | no output | 20 | 689288 | baseline |
| `echo 42;` | 42 | 21 | 689656 | format |
| buffer of int | grow, construct and read 42 | 21 | 723472 | optional_buffer |
| unique record | write and read 42 | 21 | 701448 | owners |
| shared and weak | lock returns null after owner reset | 21 | 701424 | owners |
| string | append literal and print hello! | 21 | 689664 | format |
| vector of int | append 3 and read index 1 | 22 | 728944 | optional_buffer and one library unit |
| hash of int keyed by string | read 8 at key a | 23 | 734104 | optional_buffer, key_hash and one library unit |
| split and join | a,b becomes a\|b | 29 | 877480 | optional_buffer, segments, format and six library units |

The empty application's objects had no undefined symbols under `nm -u`. Startup supplies the root. Selected GNU map edges follow, with suffixes abbreviated.

```text
Scrt1 → main → entry_exit
             → cli → value_carriers → boxed → boxed_value → standalone_storage
                   │                → exception → owner_access
                   │                → provider → storage → boot
                   → entry
```

[CLI publication](../../../runtime_next/string/cli.php) puts environment lookup and invocation support into cli.o. The linker resolves the three-argument entry wrapper, then a result_or_false_string constructor, then the mixed destructor and eventually concrete_hash_index::next. The carrier object also references sdk_text_empty. The empty binary contains 63 demangled symbol lines matching scpp::mixed::. No application-level call to any of these APIs is necessary. A map gives one extraction reason per member. Removing one edge may expose another. Recheck after each cut.

## Reuse and gaps

| Area | Reuse | Missing boundary |
|---|---|---|
| Build and install | [Publisher](../../../runtime_next/string/package.php), ordinary Library_Build, SDK pins, module metadata, layout checks and [incremental link plan](../../../compiler/host/llvm_build.php) | The publisher includes legacy headers and native compilation even for LLVM. [Default selection](../../../compiler/host/native_build.php) requires collections. Publish a clean minimal dependency set through the same mechanisms and validate required services before emission. |
| Entry and errors | [Entry](../../../runtime_next/string/entry.cpp), checked exit, [boot failures](../../../runtime_next/string/boot.hpp) and [RT1 isolation checks](rt1_results.md) | Separate process invocation, raw diagnostics and failure transport from environment, rich exceptions, boxed values and formatted output. Keep unwinding correct while an ABI shim is necessary. |
| Physical operations | [Storage roles](../../../runtime_next/metadata/storage.json), [RT6](rt6_results.md), checked buffer and sparse storage, layout facts | Preserve aligned and array allocation pairs and allocation failure. Replacing new with malloc alone would change the contract. Track storage and descriptor helpers still compiled from C++. |
| Ownership | [RT7A](rt7a_results.md) effect planning, direct unique paths, [native owner bridge](../../../runtime_next/string/owner.cpp), [RT7B inventory](rt7b_audit.md) | Author count and release policy over restricted control access, matched disposal and descriptor calls. Prove nonthrowing cleanup, reentrancy, rollback, confinement and exact versus erased layouts. Keep the indexed weak pool separate. |
| Text and collections | [StringStorage](../../../runtime_next/string/src/storage.phs), [vector](../../../runtime_next/src/collections/vector.phs), [hash](../../../runtime_next/src/collections/hash.phs), shared generic exports | Storage is authored. Facades, carrier adapters, key support and [precompiled operations](../../../runtime_next/string/independent.php) still pull in native code. Reuse prepared exports and physical descriptors. |
| Optional services | [SDK planning](../../../runtime_next/string/sdk_plan.php), module selection and existing tests | Distinguish unsupported calls from unavailable providers. Isolate boxed dependencies before deferring boxed services. JSON, regex, database and other integrations may remain unavailable during migration. Preserve test IDs, reasons and restoration gates. |

## Proposed RT-R1 review

1. Preserve the reference commit. Use a migration branch and the existing publisher. Require clean publication without a preinstalled SDK, legacy runtime archives or optional modules. Include generated inputs and layout probes in the build audit.
2. Isolate entry, checked exit, minimum error reporting and scalar output. Admit temporary native startup, unwinding, allocation and output only where needed, each with a retirement test. Preserve the reference allocator and exception behavior for supported operations.
3. Validate a minimal installed library and client through ordinary preparation, lowering and linking. Test an empty entry, checked arithmetic, integer output, checked failure and one authored export. An unavailable service must produce a specific diagnostic before linking. No second compiler pipeline, silent fallback or new public unsafe facility.
4. Check clean and incremental equivalence, link maps, native undefined symbols and reverse dependencies. Verify both backends for the admitted subset. Check that removing optional archives and headers cannot affect the LLVM client. Record any temporary C++ emitter requirements separately. Keep full-suite recovery visible before release.

Review the first build boundary and minimum supported calls before implementation. This audit exercised the reference LLVM consumer. It did not build a reduced SDK, measure dynamic call frequency, or qualify C++ parity for a future subset.
