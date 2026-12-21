# C1 — Canonical string provider

Doc Status: planning

Reference `ced489978` (R3). See the [provider audit](string_provider_audit.md), [library probes](string_library_audit.md) and [binding contract](../../authored_libraries.md#canonical-type-providers).

## What changed

| Stage | Outcome |
|---|---|
| C1.1 Inventory | Separate the source identity and prepared text operations from slot dimensions, native calls, private storage and library compatibility. |
| C1.2 Contracts | One SDK provider for the target and link closure. No per-object dispatch, user override, public second text type or source permission change. |
| C1.3 Validation | Resolve the declaration group, export, owner, header, native profile, dimensions, lifetime and drop binding in the existing submodule plan. A scalar-only catalog can retain an inactive provider. |
| C1.4 Binding | The native provider owns the physical contract. The generated registry exposes it once. Preserve size 24, alignment 8, inline capacity 22, live trailing zero and existing C++ and native call signatures. |
| C1.5 Consumers | Derive slot words, record reservations, capture sizes, element layout, generic descriptors, LLVM globals, locals and temporary storage from the binding. Keep vector padding and boxed storage independent. Assert the native size and alignment at declaration. |
| C1.6 Compatibility | Include the physical fingerprint in session and package compatibility. Every entry snapshot and published package currently depends on it conservatively, including programs without text. Header relocation alone does not change it. Legacy schema-1 packages without this key require the frozen R2/R3 contract. |

## Evidence

- [Publication test](../../../tools/api_generator/tests/string_provider.php) covers eleven invalid combinations, a dormant provider, header relocation and changed dimensions. A separate disposable compiler publication with 32 bytes and capacity 30 produced a C++ size check of 32 and LLVM four-word globals and locals plus a 32-byte generic descriptor. This only tests propagation through emission. No alternative runtime was linked.
- [Library checks](../../../compiler/tests/compiler_capabilities/libraries/run.sh) cover source and archive consumption, rehashed mismatched interfaces, legacy interface recovery and no-op incremental reuse. [Generic checks](../../../compiler/tests/compiler_capabilities/libraries/generics.sh) cover all six source/archive cases, instrumented providers and rollback, relinking and clean equivalence on both backends.
- Generated tree comparison against R3 changed the compiler registry, prepared runtime metadata and one public header. Its only code change strengthens the existing size assertion with alignment. The benchmark generated identical C++ and LLVM sources apart from build manifests.

## Measurements

On dev002, CPU 6, use the [benchmark workload](../../../compiler/tests/compiler_capabilities/string_provider_bench.sh) with Clang, libc++ and -O2. Each iteration copies a short or long string, appends three bytes containing a zero, observes length and the first byte, compares and drops. Each invocation checks output for 500,000 short and 500,000 long iterations. Timings include process startup.

The standalone driver first measured each checkout separately. For the comparison below, alternate the order of the R3 and C1 compiler CLIs each round against the same application, target facts and native configuration, with separate fresh output directories. Discard two warmups and take the median of twelve builds and runs per cell. These are application builds with the SDK already built.

| Backend | R3 build ms | C1 build ms | R3 ns/iteration | C1 ns/iteration | Bytes each |
|---|---:|---:|---:|---:|---:|
| C++ | 233.172 | 231.356 | 46.272 | 46.023 | 1,003,456 |
| LLVM | 214.760 | 214.043 | 50.125 | 50.488 | 1,014,648 |

The separate SDK runs and paired checks produced identical executables per backend. SHA-256 for C++ was `884ed8419ee46ddc5ca7a7f2e66c0be3cce86660cad991006c2dfad37f70273c` and LLVM was `b3359c509574dfbced9f6668819b699f07bacbe03188a388a0c5160b59e34b33`. The timing ranges overlap. Do not infer a speedup or generalize to other workloads.

## Suite

The default preset with JSON and MySQLi enabled ran 996 tests at -j24 in 103.96 seconds. 987 passed immediately. Both initialization ownership tests and native qualification cache passed in isolation with the injected CPLUS_INCLUDE_PATH unset. Six failures also reproduced in a separate clean R3 checkout.

- compiler_style has existing diagnostics. No additional normalized diagnostics in the local differential.
- compiler_mysqli_native and compiler_json_native hit existing result extraction and parameter restrictions.
- generator_parity, runtime_family_contract and scalar_contract have stale frozen expectations (default G1 drift, string artifact mismatch and missing scalar key). The scalar key changes with the input metadata. The first C1 run also exposed an earlier rejection of a dormant string provider. Fixed and covered separately. No frozen snapshots were refreshed.

The suite is not green. The three frozen comparisons cannot certify full parity. Generated file comparison and the direct backend checks above are independent evidence.

## Remaining fixed assumptions before C2

- The generator recognizes one canonical identity and one native owned-byte profile. It validates an inline tag, one terminator, LP64 alignment and an inline empty state. The private long form and its allocation policy remain native. No inline capacity is encoded in compiler dispatch.
- The backend still knows the string operation family and named native helpers for construction, observation, copy, append, comparison, pinning and error paths. A lexical inventory of scpp::string and scpp_string_ in backend PHP finds 118 occurrences on 97 lines across 28 files. These include repeated ABI spellings and are not 118 independent decisions. Destruction uses the resolved binding. Its symbol is checked syntactically at generation and exercised by native linking.
- LLVM addresses storage in 64-bit words. Boxed values, vectors, promises and nullable wrappers retain their own representations. R2/R3 legacy compatibility retains one fixed physical fingerprint. A new layout must not reinterpret old archives.
- C2 should qualify private authored operations and their library boundary in isolation, including allocation failure without recursive string construction. Borrowing, pinning and rollback still need proof before any SDK switch. There is no authored replacement, new intrinsic or ABI switch in C1.
