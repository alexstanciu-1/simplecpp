# G1 standard collections in a pinned SDK

Doc Status: planning

[Contract](../../authored_libraries.md#standard-collection-binding-in-a-collections-sdk) · [G audit](collections_g_audit.md) · [E/F baseline](collections_ef_results.md)

## Result

At baseline `a99dd6c79` applications imported the collection library explicitly. The contract checkpoint `eb1d8c2f4` preceded implementation. With the new collections SDK, application and library builds resolve standard names without an import or environment switch. Publication builds the boot and string closure first, builds the E/F archive against that closure, then pins its metadata and binaries. The distributed profile remains unchanged.

The coordinator owned canonical identity, inference, cache selection, owner linkage, integration and final validation. Three independent branches covered SDK publication and loading, native I/O and independent semantic tests. All merged after review. The SDK review moved provider names and required signatures into metadata. Independent coverage exposed private-name collisions, missing owner linkage and generic inference gaps. Parallel work let the coverage and native lanes test the same binding checkpoint. No serial control run establishes a speedup.

[Binding](../../../compiler/types/availability.php) distinguishes implicit declarations from the names exposed by an explicit import. Both spellings then use the same symbol.

```php
return $this->explicit_collections ? 'class:' . $this->standard_collections[$family] : 'sdk:' . $family;
```

[Native preparation](../../../compiler/04_analyze/prepare/collection_io.php) checks the selected generated signatures. The first bridge still knows the physical vector of strings.

```php
$output = $fn->parameters === [] && $fn->return_type_def() === $vector;
```

## Verification on dev002

Run from the checkout with a fresh absolute scratch path under the user's home. Use the same compiler and toolchain for both SDKs.

```bash
tests=compiler/tests/compiler_capabilities
python3 "$tests/standard_collections/run.py" "$work" --sanitize
for mode in cpp llvm; do
    root="$work/$mode-release"
    php runtime_next/string/tests/collections.php "$root/$(cat "$root/current")" "$work/check-$mode"
    bash "$tests/runtime_collections/native_io/run.sh" "$root"
done
bash "$tests/standard_collections/library.sh" "$work/cpp-release" "$work/llvm-release"
python3 "$tests/runtime_collections/coordinator/measure.py" "$work/cpp-release"
```

- All four C++/LLVM producer and consumer pairings passed in isolated source-free clients, including the final repeat with reused SDKs. The main workload passed ASan with leak checks and UBSan on compiled C++ code. LLVM IR received address instrumentation. Coverage includes six nested and record shapes, depth eight, visibility, checked failures, no-op object reuse, field order edits against clean builds and restoration.
- Both SDK generations rejected seven re-pinned invalid packages each and three invalid native mappings. Native CLI output, PHP implode and C++/JS join passed. A separate library exercised nested map delivery through a generic export, as source and in all four archived pairings. No-op builds skipped relinking. A conflicting transitive generation failed and restoring the original SDK recovered.
- The previous string SDK and sanitized E/F matrix passed. The clean default preset suite with 24 jobs passed 984/994 in 105.67 s. List and keyed initialization ownership and native qualification cache passed in isolation with CPLUS_INCLUDE_PATH unset. Seven known baseline failures remain in compiler_style, compiler_stable_hash_native, compiler_json_native, compiler_app_namespace_native, generator_parity, runtime_family_contract and scalar_contract. The same 427 local style findings remain after normalizing line numbers.
- Each provider archive defines 19 public methods and three helpers. The main client calls shared algorithms at 44 sites. One, four and eight nominal records require one, four and eight layouts, with four, 16 and 32 call sites, zero typed lifetime hooks and zero specialized collection algorithms. Two ordinary value helpers share code. The separate forwarding probe emits four concrete application functions and four calls to shared provider methods. Track those application wrappers independently.

## Isolated build and execution check

The same C++ SDK supplied both spellings. Each application inserts and reads 100,000 integers in each collection and prints 9999900000. Clang 18.1.3, libc++, C++23, O2, no debug symbols or PCH, two jobs, GNU ld 2.42, shared qualification cache and reused SDK archives. Times are milliseconds. Fresh application build medians use three output directories. No-op and peak process RSS are single observations. Execution medians use nine alternating runs. Trace frontend and backend totals are cumulative across units in a separate checked Clang replay. Link time is replay wall time. These columns cannot be added to the parallel build times.

| Client | Overall | Native | No-op | Frontend | Backend | Link | Run median (range) | Bytes | RSS KiB |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| C++ standard | 1076 | 939 | 97 | 293 | 15.6 | 44 | 21.92 (17.7–29.5) | 57112 | 8088 |
| C++ explicit | 1072 | 935 | 96 | 309 | 15.9 | 39 | 21.82 (18.6–29.1) | 57112 | 7828 |
| LLVM standard | 836 | 696 | 133 | 0 | 11.9 | 37 | 21.55 (18.5–27.4) | 72968 | 8088 |
| LLVM explicit | 809 | 674 | 131 | 0 | 11.9 | 41 | 25.83 (21.1–27.2) | 72968 | 8084 |

Binary sizes match within each backend. Overlapping ranges preclude a runtime speedup claim. The comparison isolates binding choice. It does not measure parity with the legacy runtime.

## Remaining work

G2 covers ordinary constructors, populated literals, conversions, methods, lookup, integer append, diagnostics and previously published types. G3 owns writable places and traversal. G4 owns remaining native boundaries, optional module profiles and the distribution switch. The first two I/O shapes leave other ABI mappings open. General Element eligibility remains separate debt.

Against the baseline through `d76c60e3f`, pairing removed and inserted lines within each diff hunk gives added / changed / removed totals of 336 / 20 / 8 compiler, 122 / 6 / 0 runtime and package, 648 / 9 / 0 tests and 84 / 0 / 0 contracts and audit. This excludes the results page and roadmap link.
