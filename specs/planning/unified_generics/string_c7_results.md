# C7 — Installed compact string provider

Doc Status: planning

[Audit](string_c7_audit.md) · [Contract](../../authored_libraries.md#installed-canonical-string-qualification) · [Reproduction](../../../runtime_next/string/README.md) · [Installed driver test](../../../runtime_next/string/tests/installed.py)

## Result

One authored implementation of canonical string can supply an installed application using either emitter. Each program links one provider. No application source changes, provider sources, production runtime archive, C++ header parsing in the PHP compiler or per-operation provider branches are needed. This qualifies a limited application surface. Production still uses its existing implementation.

1. **C7.1** Removed the unused numeric module dependency. On dev002 the declaration and compiler publication targets produced the seed registry, headers and facts before either production archive existed. Standalone buffer tests linked and ran both backends, including allocation failure and bounds checks. Their link maps and symbol checks excluded language string implementations. The SDK build selects compact storage for the provider process and checks the physical slot. The application keeps its ordinary buffer policy.
2. **C7.2** The [library publisher](../../../compiler/host/library.php) prepares and lowers the private unit and compiles the mixed native graph with Ninja. Only the SDK tool supplies the private binder. Its [projection](../../../runtime_next/string/publish.php) checks prepared signatures and emits an internal C17 header for ten authored operations and ten native bridges. The C++ facade uses those declarations. LLVM uses the same facade through 19 shared string entries extracted from production support. Output and formatting live in a separate archive member so unused operations do not pull them into LLVM clients. No additional compiler-generated LLVM adapter translation unit was needed for this body.
3. **C7.3** [SDK selection](../../../compiler/host/sdk.php) verifies the external SHA-256 pin, target, required and supplied ABI, physical and failure conventions, and 16 artifacts including the qualification probe header. The normal publisher still rejects libraries without exports. SDK generations have zero public functions. C7 uses ordinary Clang, one application and its installed runtime, no additional link flags or module dependencies. Production R1–R3 behavior remains available separately. No signatures or general package manager.
4. **C7.4** Copied only compiler files, required PHP generator helpers, toolchain probes and application inputs to the consumer tree. Relocated the pinned SDK separately. The application assigns and appends literals to an inline field, echoes the field, its length, a checked byte and a formatted integer. All four combinations printed `Alex Stanciu126542`. A failing index exited 1 with the expected bounded diagnostic. ASan and UBSan replays compiled emitted C++ or address-instrumented LLVM with sanitized native support for successful and exceptional execution. Explicit allocation-failure injection covered rollback separately. Replayed link maps used the selected archives and no production runtime. The install has no authored source.

## Compatibility and reuse

The toolchain pin wins over a changed or interrupted local publication pointer. Dirty headers, archives, module manifest, target facts and interface were rejected. Re-pinned incompatible contracts, reservations, target, requirements and supplies were rejected. Conflicting additional archive selection was rejected. Failed role binding and removal of a required declaration preserved the last valid generation. Restoring source reproduced fresh interface bytes.

A body-only edit changed the diagnostic to `changed index`. All four applications relinked without recompiling any caller object. The project still republishes its bundle when the generation path changes. Unchanged builds reused the bundle, objects and executable. Recovered emitted units matched clean builds byte for byte. Header content is keyed separately from archive bytes. A newly pinned header revision invalidated both clients. The LLVM object store can retire a previous object during relink, so the test observes the active objects and compiler receipts.

Two relevant implementation excerpts from the [library host](../../../compiler/host/library.php) and [toolchain](../../../compiler/host/build_records.php) follow.

```php
$session->bind_value_abi(Installed_Sdk::fingerprint());
$this->flags = ['-I', Installed_Sdk::headers($this->sdk, $directory), ...$this->flags];
```

## Measurements

dev002 Linux x86-64, Clang 18, libc++, O2, no LTO, PCH or debug symbols. Four Ninja jobs, ordinary Clang executor, default system linker. The first backend produces the SDK. Single wall observations in ms including PHP process startup and cold qualification for a fresh native directory. The warm and relink columns reuse qualification and the installed SDK. Provider cold, unchanged and body edit were 1191 / 142 / 411 ms for C++ and 1209 / 163 / 219 ms for LLVM. Each provider archive has 20 distinct private definitions, 19 string client entries and no duplicate strong text symbols across the two archives. Provider archive sizes were 60,164 and 70,248 bytes excluding the separate LLVM entry archive.

| Provider / client | Cold wall | Cold native | Warm wall | Warm native | Body relink wall | Relink native | App bytes |
|---|---:|---:|---:|---:|---:|---:|---:|
| C++ / C++ | 1079 | 949 | 99 | 3.5 | 183 | 53 | 35,920 |
| C++ / LLVM | 824 | 693 | 125 | 6.6 | 177 | 58 | 36,992 |
| LLVM / C++ | 1085 | 949 | 92 | 3.5 | 181 | 47 | 35,824 |
| LLVM / LLVM | 785 | 658 | 127 | 6.5 | 173 | 49 | 36,896 |

Separate sequential Clang time-trace replay of generated units with the provider archive reused and executable output checked. Median of three after one warmup, ms. For C++ clients the frontend took 272–274, backend 11–12 including optimizer 6–7, link driver 38–43 and native wall 367–376. IR clients had no C++ frontend, backend 4.8–5.7 including optimizer 1.6–1.7, link driver 42–43 and native wall 68–73. Trace subtotals are cumulative and nested. These replays exclude driver qualification.

C6 control from the pre-C7 checkout and final C7 [literal workload](../../../runtime_next/string/tests/literals/compare.py) on CPU 6. One warmup and nine interleaved runs, median ns per complete call. Separate allocation-count binaries measured 2 / 2 / 2 / 2 / 1 allocations in every C6 and C7 row. Spare append itself added zero. Native short strings allocated zero. The timing differences between C6 and C7 are small, with no evidence of an execution speedup.

| Provider / client | Spare | Growth | Right literal | Left literal | Two literals | Binary bytes |
|---|---:|---:|---:|---:|---:|---:|
| C++ / C++ | 44.36 → 44.33 | 37.12 → 36.98 | 37.06 → 37.34 | 37.13 → 37.29 | 20.25 → 20.40 | 25,976 → 25,976 |
| C++ / LLVM | 46.73 → 46.37 | 39.11 → 38.74 | 41.30 → 40.88 | 40.83 → 40.48 | 22.80 → 22.64 | 31,352 → 31,216 |
| LLVM / C++ | 44.62 → 45.08 | 36.96 → 36.98 | 36.92 → 36.91 | 36.93 → 36.92 | 20.23 → 20.20 | 25,880 → 25,880 |
| LLVM / LLVM | 48.66 → 48.62 | 40.27 → 40.50 | 42.42 → 42.43 | 41.97 → 41.55 | 23.50 → 23.48 | 35,336 → 35,216 |
| Native short string | 18.62 | 11.18 | 17.20 | 15.60 | 16.23 | 17,504 |

## Remaining scope

- C8 needs repeat, byte and boolean formatting, complete comparisons, pins, callback views, carriers, collections, module dependencies and ordinary language exception translation. Static bootstrap failures currently terminate at the isolated application entry. The current driver does not admit production packages inside this compact closure.
- Confirm inline storage, maximum length and the final public reservation before changing the ABI. A 16-byte private owner still reserves 24 bytes at each application slot. Native short strings are substantially faster.
- The private binder is a single-unit profile. The SDK operation list, projection vocabulary and facade templates remain specific to this contract. The installed compiler still needs its generated registry and PHP recipe helpers. General source distribution, unsupported generic exports and monomorphization remain plans or experiments for v0.2. Existing shared generics remain supported.
- C9 owns the coordinated switch and removal of previous storage. No production switch was made here.

## Regression evidence and change counts

The final clean provider build and relocated application replay passed all four pairs, including the header invalidation and sanitizer checks. Production literal tests passed on C++ and LLVM. R1 core, R2 source and archive builds, and R3 shared generics passed, including 62 Element clients per backend. The default CTest run passed 988/997 in 98.55 seconds. Three additional tests passed in isolation with CPLUS_INCLUDE_PATH unset. Six known failures remain in compiler_style, compiler_mysqli_native, compiler_json_native, generator_parity, runtime_family_contract and scalar_contract. The local normalized style comparison added no findings.

Lines added / changed / removed relative to 5af4f9af2, pairing replacement lines within each diff block and excluding the earlier audit and unrelated work. Compiler and qualification tooling 245 / 20 / 78, SDK 174 / 41 / 130, tests 204 / 1 / 0, documentation 107 / 11 / 0. Relocated native wrappers count on both sides.
