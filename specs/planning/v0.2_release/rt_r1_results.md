# RT-R1 — Independent scalar bootstrap

Doc Status: planning

Branch `codex/runtime-migration` from planning commit `c9fd43e45`. [RT-R0 reference](rt_r0_audit.md) at `87fa5d372`. The [bootstrap contract](../../authored_libraries.md#bootstrap-publication-during-runtime-migration) permits temporary native services. The standard provider remains the default.

## Reproduction

Run the grouped verification target on dev002 with PHP 8.5 and Clang 18 with libc++.

```sh
cmake --preset default -B build/bootstrap -DSCPP_BOOTSTRAP_ONLY=ON
cmake --build build/bootstrap --target scpp_bootstrap_verify
```

The [CMake staging step](../../../cmake/BootstrapCompiler.cmake) regenerates a separate catalog for the ordinary PHP compiler. It uses the base publication metadata without boxed layouts, dependent carriers or environment and argument-vector helpers. The native target probe omits the boxed header. The reduced checkout retained runtime metadata and only the compiler tag list `runtime/src/boxed/value_kinds.def` under runtime/src. No existing SDK, generated compiler catalog, runtime implementation, generated runtime or optional provider headers were supplied.

[Publication](../../../runtime_next/bootstrap/publish.php) builds three single-member archives, verifies the pinned SDK and publishes [decimal_digits](../../../runtime_next/bootstrap/src/decimal.phs) as an ordinary library via each backend. Its interface declares no string ABI. The SDK pin and ordinary library publication digests are separate. The build reuses the ordinary module loader, compiler passes, library packaging, qualification and incremental builds. The staged SDK is selected explicitly. The standard release driver still expects the complete SDK.

## Checkpoints

1. **Independent publication.** Clean bootstrap build and repeat on dev002, PHP 8.5 NTS, Clang and libc++ 18, native Linux x86-64. Both produced SDK pin `15cca16f13a46811951e346e364be21bfe9b374e7185f235920a71ca6d9b00b3`. The compiler generator reported 21 artifacts. The three archives totaled 13,768 bytes. Startup imports the application entry by design. No native archive imports an authored library export.
2. **Installed consumption.** The [grouped test](../../../runtime_next/bootstrap/tests/verify.py) relocated the compiler, tools, selected payload and ordinary libraries without the build workspace. All four producer/consumer combinations printed `5119` for the digit counts of -12345, zero and the int64 minimum. Both LLVM applications and LLVM library publication used independent compilation. No application C++ translation units were emitted for LLVM.

The ordinary and descriptor paths now use the same checked integer quotient IR for normalized words. Both operands are captured once. C++ checks the divisor before widened arithmetic. LLVM uses its existing cold error edge. No separate bootstrap arithmetic lowering was introduced. Three compiler tests now check the direct guards in place of native helper names. The standard SDK built separately on dev002. Arithmetic, compounds, hash operations, direct lowering, floating arithmetic and mixed compound compiler fixtures passed. Both standard backends also executed integer division, a zero-divisor failure and a vector append using division.

## Installed execution and dependencies

GNU linker map replays reproduced each measured executable byte for byte. Counts are extracted static archive members. Sizes are executable file bytes, with the same -O1 client configuration as RT-R0. These measurements do not establish execution performance.

| Client | C++ members | C++ bytes | LLVM members | LLVM bytes |
|---|---:|---:|---:|---:|
| Empty | 1 | 17,520 | 2 | 17,576 |
| Integer output | 1 | 17,520 | 3 | 17,968 |
| C++ library | 2 | 17,696 | 4 | 18,144 |
| LLVM library | 2 | 17,696 | 4 | 18,144 |

RT-R0 empty LLVM was 20 members and 689,288 bytes. The two remaining members are main.o and core.o. No linked string, boxed, buffer or collection implementation appeared. The empty client still receives integer output code through core.o. This is a dependency reduction on a smaller service set, not a comparison of equivalent full SDKs.

Both emitters passed ordered operand effects, division and remainder failure, checked exit range, unchanged reuse and rejection of an altered archive. Each of PHP, C++, JavaScript and Python syntax passed edit/error recovery with byte-identical fresh and incremental executables on both backends. Negative checks include literal output, vector storage, nested string use and an unused string parameter. Availability is checked against common lowered signatures and instructions before link publication. Standalone semantic checking alone cannot certify linkability. The test is on demand and covers multiple clean native builds.

## Temporary support and retirement gates

| Dependency | Current callers | Removal test |
|---|---|---|
| main.o, 1,422-byte support archive | Platform entry into LLVM application | Replace startup glue when both emitters can enter the authored invocation boundary without CLI or optional modules. |
| core.o, 7,486-byte provider archive | Entry boundary, checked exit, integer output | Move formatting and output policy to authored text and I/O. Preserve minimum signed integer and exit failure cases. Keep terminal failure reporting usable without managed storage. |
| operations.o, 4,860-byte independent archive | LLVM output, exit and checked integer failures | Replace bridges with declared ABI services or direct compiler operations. Preserve checked failures and unwind behavior. |
| Host target and evaluation probes | SDK publication and C++ toolchain qualification | Keep host qualification distinct from target services. Revisit the boxed tag file location when reorganizing metadata. |

No new allocator or ownership representation was introduced. There are no managed allocations in the admitted storage subset. C++ exceptions, standard library formatting and platform output remain native dependencies. The compiler has a conservative bootstrap operation inventory. Extend service descriptions as new providers become available instead of adding emitter-specific feature checks.

## Recovery ledger

Keep existing standard-provider tests and release requirements. No default-suite waiver follows from this target. Rerun each family against the migration SDK as its services return.

| Review | Deferred scope |
|---|---|
| RT-R2 | Shared, weak and unique lifecycle, control access, allocation pairing, rollback, final release and descriptor calls |
| RT-R3 | Managed strings, builders, formatting, borrowing and byte access |
| RT-R4 | Dense and sparse storage, vector, ordered hash, nested descriptors and traversal |
| RT-R5 | General errors, carriers, CLI, ordinary I/O, remaining scalar operations and platform execution |
| RT-R6 | Boxed services, JSON, regex, database, network and optional providers |
| RT-R7 | Reconcile the complete native inventory, performance, defaults and full release suites |

The full release suites and performance benchmarks were outside RT-R1. Review the minimum service boundary and RT-R2 primitive requirements before widening this SDK.
