# R3 — Generic library exports through descriptors

Doc Status: planning

Baseline `705ffddb2`. See [audit](r3_audit.md), [library contract](../../authored_libraries.md) and [tests](../../../compiler/tests/compiler_capabilities/libraries/).

## Delivery and checkpoint

1. R3.1 makes exported generic declarations roots of ordinary shared preparation even without a local caller. Private and public symbols include the owning module. Both providers define a private `Values\local` and forward through it independently.
2. R3.2 publishes a generated declaration header in interface.json. Each generic row carries ordered binders and constraints, parameter names, modes and binder references, the result binder and worker requirement. Its ABI section records version, link identity, whole-value and storage conventions, demanded binders and ordered projections. A bodyless declaration terminates the same call graph used for source calls. The checkpoint established source-free identity, selection, Integer arithmetic and forwarding before broadening physical supply. The native LP64 descriptor prefix is 40 bytes, the integer extension 56 bytes. No new scratch parameter was introduced.
3. R3.3 uses consumer storage and consumer-owned copy and release for composed records. Provider snapshots use the existing descriptor-sized aligned storage path. Ordinary active-alternative handling, table snapshots and native field operations supply additional representations. Checked integer failures remain available when a C++ client links an LLVM provider.
4. R3.4 checks installed archives with source directories moved away, mixed backends, diagnostics, injection of copy failures, incremental changes and performance. A consumer needs its normal runtime SDK and the selected package generation. No generic implementation source, sample type or C++ template import is required.

## dev002 evidence

Run from the root with the default Clang build, JSON enabled, the generated native layout facts and the native libraries built. Run `php compiler/tests/compiler_capabilities/libraries/visibility.php`, then `bash compiler/tests/compiler_capabilities/libraries/run.sh` and `bash compiler/tests/compiler_capabilities/libraries/generics.sh`. The latter two are on demand because they build, relocate, instrument and time multiple packages.

- 15 declaration checks locally. The R2 suite passed all six combinations, stale publication checks and recovery.
- R3 passed 2 source builds and 4 installed provider/client combinations. Both backend archive closures define the same 7 generic symbols, 5 public and 2 private. The direct installed clients define zero generic bodies. The four-function base header was 4,451 bytes on both targets. No typed generic wrapper per concrete argument list was required. Consumers still emit physical callbacks as needed.
- The initial 38 clients plus 24 more eligible clients passed on each backend. Each independent function emits a shared call and Clang checks its generated units. This is compilation evidence for 124 clients. Runtime assertions cover a subset including a copied mixed record, a wide record, a readonly borrow, absent and present nullable storage, Exception, independent builder mutation, float vector, nullable vector, boolean hash and managed record hash. The extra exploration also encountered unpublished vector<byte>, vector<int8>, hash<int,byte>, hash<string,byte> and nullable<json_document>. These fail before the generic call. A malformed array spelling was discarded.
- The instrumented application and provider checks passed on both backends. ASan instruments LLVM functions, with ASan and UBSan on compiled C++ code. The isolated native injection driver uses libstdc++ because the dev002 libc++abi exception path reported an allocator mismatch under ASan. Generated applications use libc++. The driver checks alignment 64, cleanup at every injected copy failure, retry, and 245/246 plus 10 with checked byte delivery and unchanged destination on failure.
- The reader rejected a republished incompatible projection. Preparation rejected string as Integer. A body edit from +10 to +11 relinked with zero consumer object recompiles. Changing demand from A,B to A,C without changing arity rebuilt the forwarding caller. Clean emitted units matched and both executables returned 43.
- The broad run of `ctest --preset default -j24` took 107.71 s. 986/995 passed directly. List and keyed initialization ownership and native qualification cache passed without the CPLUS_INCLUDE_PATH override. The keyed check took 2.89 s alone. The six remaining failures also failed with the R2 compiler in the same environment — compiler_style, compiler_mysqli_native, compiler_json_native, generator_parity, runtime_family_contract and scalar_contract. No additional normalized style diagnostics locally. The final parameter validation and optional delivery refinements were checked in the focused R3 rerun.

## Measurements

One representative build per configuration, warm native qualification cache. Times include process startup. Execution measures 10 million increments of 10, median of 11 measured processes after one warm-up, rotating order. Do not interpret small differences as stable wins.

| Consumer | Body | Build ms | Executable bytes | ns/iteration |
|---|---|---:|---:|---:|
| C++ | installed C++ | 264.0 | 1,003,704 | 2.393 |
| C++ | local shared | 269.5 | 1,003,256 | 2.673 |
| C++ | local default visibility | 269.0 | 1,002,840 | 0.101 |
| LLVM | installed LLVM | 230.7 | 1,004,096 | 1.807 |
| LLVM | local shared | 231.5 | 1,014,768 | 2.632 |
| LLVM | local default visibility | 235.8 | 1,014,696 | 0.099 |

The local visible loop can be folded away, leaving mostly startup. Compare archive calls with local shared calls for the opaque boundary. An earlier C++ run measured 2.561 vs 2.293 ns, reversing their order. The installed base unit contains multiple functions. Executable size also reflects helper linkage.

| Provider → client | Grouped build ms | Unchanged ms |
|---|---:|---:|
| Source → C++ | 1009.2 | 142.6 |
| Source → LLVM | 735.9 | 147.1 |
| C++ → C++ | 704.2 | 106.5 |
| C++ → LLVM | 636.0 | 173.9 |
| LLVM → C++ | 728.6 | 107.6 |
| LLVM → LLVM | 634.6 | 154.0 |

## Remaining boundary

The current profile covers synchronous free functions with required binder operands and a binder result. No public generic records, methods, HashKey algorithms, escaping callbacks, inline body distribution or general exception ABI. The 62 probes are finite evidence, not proof for every future Element. Continue qualifying newly published physical providers, especially nested managed fields and native collection layouts. Some physical storage names and LP64 sizes remain explicit. Descriptor-sized stack temporaries still need a separate policy before admitting arbitrary deep or recursive provider algorithms. Add header fields only when an actual buffer, string, vector or hash client needs them.
