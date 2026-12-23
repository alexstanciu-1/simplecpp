# Composition 1.8 — Core managed fields

Doc Status: planning

Baseline audit of `67000bd55`. See [implementation and measurements](#cf1cf7-verification) below. See [field storage](imported_field_storage.md), [reference safety](../../native_reference_safety.md), [builder semantics](../../string_slice.md#text-builders) and [exception identity](../../exceptions_v0_2.md#construction-and-transport).

## Baseline evidence

On dev002, a temporary PHS module with general API and numeric, JSON, IO and filesystem modules defined one public field in a struct, an ordinary class or a class used as `value<H>`. Each cell used a fresh frontend preparation, common lowering and both unit emitters. Clang 18.1.3 with C++23 and libc++ compiled every emitted C++ and LLVM unit separately. No link, execution or timing claim. This is a new matrix, distinct from F1–F11's 63 controls.

For each field and holder, try a writable holder signature, default holder local, field read, field assignment from a value parameter, holder copy, whole replacement, writable field forwarding to a source function, nullable holder parameter, result holder failure return and a family operation. The last uses append_int for builders, get_message for exception and a repeated read for the JSON control. A class copy retains the holder. A nullable class spelling tests handle admission, not inline optional backing.

| Field | Struct | Shared class | Value class | Total emitted / frontend rejection / lowering failure |
|---|---|---|---|---|
| text_builder | 0 / 4 / 6 | 0 / 1 / 9 | 0 / 4 / 6 | 0 / 9 / 21 |
| string_parts_builder | 0 / 4 / 6 | 0 / 1 / 9 | 0 / 4 / 6 | 0 / 9 / 21 |
| Exception | 0 / 3 / 7 | 10 / 0 / 0 | 0 / 10 / 0 | 10 / 13 / 7 |
| ?Exception | 0 / 3 / 7 | 10 / 0 / 0 | 0 / 10 / 0 | 10 / 13 / 7 |
| json_document | 9 / 1 / 0 | 10 / 0 / 0 | 9 / 1 / 0 | 28 / 2 / 0 |
| Total | 9 / 15 / 26 | 30 / 2 / 18 | 9 / 29 / 12 | 48 / 46 / 56 |

96 target objects compiled. Frontend rejections include deliberate permissions as well as missing evidence. The 56 lowering failures are already admitted shapes. A failure at field layout can mask later gaps in projection, mutation and cleanup.

Focused local controls confirmed ordinary builder return by move emits and an uninitialized builder local rejects. Both exception spellings default to absence and reject explicit move. A named shared holder's builder field passes the source helper borrow check but fails layout. Calling the runtime append helper directly fails stable argument admission even before layout. Direct byte length queries reach layout. Named inline fields remain outside the current scoped borrow rule.

## Baseline findings and design

Clang compile-time checks on dev002 confirmed these profiles including copy construction and assignment, nonthrowing default, transfer construction, transfer assignment and destruction. Sizes are target facts. The default's meaning comes from the implementation.

| Physical kind | Size / alignment | Empty state | Copy |
|---|---|---|---|
| Both builders | 8 / 8 | Null backing, lazy allocation | Independent mutable contents, potentially throwing |
| Both exception spellings | 16 / 8 | Absent control and payload view | Nonthrowing retain of the same object and view |

- [Builder value template](../../../tools/api_generator/templates/strings/builder_value.cpp.tpl) acquires a copy before replacement. Never bit-copy the backing pointer. [Exception](../../../tools/api_generator/templates/core/exception_declaration.cpp.tpl) keeps a control and adjusted payload view. Preserve descendant identity, message and origin through assignment and throw.
- [Generator validation](../../../tools/api_generator/php/families.php#L1196) filters profiles through resource, regex and JSON publication. Adding metadata rows alone silently loses core profiles. Extend the publication input to include selected core bindings. Generate storage facts and headers independently of module membership. [Generated traits](../../../tools/api_generator/php/render_compiler.php#L409) and the [canonical exception definition](../../../compiler/types/exception.php) currently supply storage and source copying without the managed field proof.
- [Record preparation](../../../compiler/types/struct.php#L177) rejects an exception in a value class by identity. [Layout](../../../compiler/05_backend/lowering/declarations.php#L621) restricts it to class records and omits builders. Replace these restrictions with positive evidence for the selected slot. Keep existing special representations for other field families.
- [Assignment](../../../compiler/05_backend/lowering/owners.php#L142) has dedicated exception acquisition and a separate native snapshot path. Share physical commit after the correct conversion. Preserve selected receiver lifetime and staged acquisition before any destination change. [Member initialization](../../../compiler/05_backend/lowering/record_values.php#L89) already consults storage profiles. Inert defaults need no extra liveness byte.
- [LLVM layout and helper generation](../../../compiler/05_backend/emit_llvm/unit.php#L694) uses native profiles before the two-pointer exception case. Preserve the existing pointer layout and [exception helper definitions](../../../compiler/05_backend/emit_llvm/native/errors.cpp#L45). Prevent duplicate definitions or a second lifetime owner. C++ and LLVM should check the same published facts.
- [Move permission](../../../compiler/types/definition.php#L1143) can follow native proof. Publishing a full managed trait blindly could grant explicit exception move or broaden carrier or collection admission. Keep source policy independent and test controls including direct result of Exception, which remains reserved. Distinguish a result containing a holder from a result containing its exception directly.

## CF1–CF7 verification

1. Updated the contracts first. Both builders default to empty in local and instance storage. Both exception spellings retain identity. Explicit exception moves, direct builder carriers and direct result of Exception remain unavailable.
2. Published the core native profiles alongside provider values. Missing evidence rejects in generation. Native compilation checks size, alignment, construction, assignment and destruction. The generated registry grew by 28 lines and two builder definitions changed one trait each.
3. Shared managed storage evidence permits inline holders and composition through the existing nullable and result rules. A native snapshot capability describes independent argument acquisition, including constructor parameters. Exception keeps its diagnostic conversion and retained two-pointer ABI.
4. Used the common record layout and cleanup path. Neither physical profile needs a per-field live byte. Both emitters preserve the inert default. LLVM reuses the established exception helpers.
5. The first fault injection exposed partial replacement when the second builder threw. Recursively detect fallible native members, acquire a private record first and transfer only after successful acquisition. Direct copy construction of named native snapshots avoids an empty default followed by assignment.
6. Preparation authorizes nonretaining builder receiver calls on the current receiver and named shared owners using the existing scoped field proof. Lowering holds the selected receiver through later arguments and unwind. Named inline and unique fields still reject mutable forwarding. No automatic borrowing.
7. Replayed the PHS matrix and controls on dev002. Temporary cases and generated output stay outside version control.

| Field | Struct | Shared class | Value class | Total emitted / frontend rejection / lowering failure |
|---|---|---|---|---|
| text_builder | 8 / 2 / 0 | 10 / 0 / 0 | 8 / 2 / 0 | 26 / 4 / 0 |
| string_parts_builder | 8 / 2 / 0 | 10 / 0 / 0 | 8 / 2 / 0 | 26 / 4 / 0 |
| Exception | 9 / 1 / 0 | 10 / 0 / 0 | 9 / 1 / 0 | 28 / 2 / 0 |
| ?Exception | 9 / 1 / 0 | 10 / 0 / 0 | 9 / 1 / 0 | 28 / 2 / 0 |
| json_document | 9 / 1 / 0 | 10 / 0 / 0 | 9 / 1 / 0 | 28 / 2 / 0 |
| Total | 43 / 7 / 0 | 50 / 0 / 0 | 43 / 7 / 0 | 136 / 14 / 0 |

All 272 emitted objects compiled. The ten rejected source borrows and four rejected runtime appends use named inline holders. The matrix stops at object compilation. Execution uses the [grouped driver](../../../compiler/tests/compiler_capabilities/core_fields/run.sh).

| Expanded publication controls | Dual emission | Preparation rejection | Lowering failure | Preparation only |
|---|---:|---:|---:|---:|
| Fields | 753 | 3 | 0 | 0 |
| Replacement and generic controls | 490 | 102 | 0 | 8 |
| Control | 427 | 93 | 0 | 0 |
| Classes | 706 | 170 | 0 | 0 |
| Reset | 326 | 122 | 2 | 0 |
| Carrier boundaries | 180 | 45 | 0 | 0 |
| Total | 2,882 | 535 | 2 | 8 |

Compared with prior captured controls, 90 lowering failures and 29 preparation rejections became dual emissions. The 584 nongeneric replacement cases have 490 emissions and 94 rejections. The three field rejections are explicit Exception moves. The two unchanged reset failures concern vector of float and vector of nullable int.

The grouped C++ and LLVM runs passed at -O0 and -O2 with ASan and UBSan on the Clang-compiled components and ASan instrumentation on emitted LLVM functions. Reused runtime archives were not rebuilt with sanitizers. Cases include independent copies, self-replacement, empty parts, take, exception subclass catch after source reset, three result protocols, nullable refill, nested failed replacement, rebinding and throwing later arguments. The 33-provider driver passed 99 holder and 33 carrier checks per target. The inactive storage driver passed. PHS revisions compared both emitters with fresh output through deletion and recovery. The expanded publication also checked C++ output across PHP, C++, JS and Python syntax. The default suite passed 962 of 990 with the same 28 failing names as the prior B1–B7 run. All seven freshness tests passed after regenerating proof publications.

## Performance

Dev002, Clang 18.1.3, C++23, libc++, -O2 -g0, one job, mold, no PCH or compilation cache, reused runtime archives. Twelve alternating builds per variant, medians in ms. Both revisions compiled the same six pre-existing workloads. Overall includes PHP startup, emission, native compilation and linking. Native includes object processing. Clang trace optimizer time is nested in backend time. Independently computed medians need not sum.

| Target | Lower and emit | PHP wall | Clang frontend | Backend | Optimizer | Link | Native wall | Overall wall | PHP peak bytes | Output bytes | Executable bytes |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| C++ before | 1.35 | 105.92 | 301.05 | 28.91 | 14.29 | 32.45 | 399.40 | 506.94 | 22163384 | 17354 | 1243792 |
| C++ after | 1.33 | 108.95 | 304.29 | 28.97 | 14.27 | 32.83 | 400.54 | 510.21 | 22176168 | 17739 | 1243808 |
| LLVM before | 1.47 | 107.82 | 13.84 | 23.47 | 9.68 | 33.08 | 121.37 | 229.10 | 22314360 | 19467 | 1278232 |
| LLVM after | 1.48 | 106.60 | 13.53 | 25.34 | 11.56 | 34.26 | 123.91 | 229.91 | 22321296 | 19871 | 1278384 |

Nineteen alternating executable runs pinned to CPU 6. Each run checked the sum of six groups of 500,000 calls. Median ns per call including the driver call.

| Workload | C++ before | C++ after | LLVM before | LLVM after |
|---|---:|---:|---:|---:|
| Empty builder query | 5.95 | 6.39 | 8.81 | 8.59 |
| Text append | 26.43 | 26.49 | 29.58 | 29.92 |
| Parts append | 38.12 | 37.90 | 42.52 | 42.01 |
| Text copy | 37.65 | 37.78 | 43.16 | 40.65 |
| By-value text argument | 37.42 | 37.62 | 41.09 | 40.63 |
| Shared exception field | 72.86 | 74.01 | 86.40 | 84.13 |

The first implementation measured 45.59 ns for LLVM text copy and 45.31 ns for argument delivery. Direct acquisition removed the extra default and assignment. The C++ empty query moved by 0.44 ns in the final run and was level in the first run. These microbenchmarks do not estimate the cost of newly supported field combinations.
