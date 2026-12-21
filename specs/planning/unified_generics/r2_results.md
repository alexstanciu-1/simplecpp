# R2 — Authored library results

Doc Status: planning

Baseline `ac689e7bb`. See [the plan](r2_audit.md), [contract](../../authored_libraries.md), [build instructions](../../../compiler/docs/modules.md) and [permanent tests](../../../compiler/tests/compiler_capabilities/libraries/).

## Delivered boundary

- R2.1 implements individual source exports in the common parser. Declaration checks cover PHP, C++, JS and Python spellings. A library has no executable entry. Preparation uses the first sorted source as an administrative anchor. Each source dependency builds in its own session through the ordinary frontend, lowering and emitter. This isolates internal declarations and SDK permissions.
- R2.2 emits one archive per provider and a generated interface. Each immutable generation carries its static link closure. The selected generation is published last via a manifest rename. The module name and qualified declaration name determine the symbol. A physical signature fact requests C linkage for exports and their imported declarations. No C wrapper is emitted for a compatible scalar call.
- R2.3 resolves public declarations through existing parameter binding and ordinary direct call delivery. Source and installed packages use the same interface reader. The test moves both packages and also builds consumers in a separate compiler tree without runtime_next or private qualification metadata. The existing native application runtime remains available.
- R2.4 checks archive and interface integrity, host target, transitive provider identity, link order independence in the fixture, private imports and recovery after failed publication. A change to a helper body from +1 to +2 with restored mtime changed the application result from 42 to 43 with zero consumer object recompiles on both backends. Clean units matched. Changing arity and removing the export invalidated the consumer. The previous executable survived failure. Restoring the original provider recovered 42.

## dev002 measurements

The following three repetitions ran without the project's default suite in parallel. Times are median wall milliseconds for separate CLI processes with empty output directories or immediate warm repeats. The SDK qualification cache was populated. Source builds include both math and the R1 console provider. Installed builds include ordinary application link and startup support. Single-machine measurements are workload observations. The separate hot workload runs ten million dependent plusone calls in an authored while loop. Each row reports the median of three run medians with one warmup and eleven measured processes per run. It includes the loop, helper and process startup.

| Provider | Consumer | Fresh ms | Warm ms | Executable bytes | Hot ns/iteration |
|---|---|---:|---:|---:|---:|
| Source | C++ | 339.0 | 138.9 | 982592 | — |
| Source | LLVM | 314.1 | 141.8 | 987176 | — |
| C++ | C++ | 227.7 | 96.1 | 982592 | 1.837 |
| C++ | LLVM | 218.4 | 135.8 | 987224 | 1.827 |
| LLVM | C++ | 221.8 | 98.3 | 982544 | 1.471 |
| LLVM | LLVM | 224.6 | 134.9 | 987176 | 1.798 |

| Math provider | Fresh ms | Warm ms | Emitted source or IR bytes | Archive bytes | Edit through application relink ms |
|---|---:|---:|---:|---:|---:|
| C++ | 164.8 | 120.3 | 794 | 3338 | 245.9 |
| LLVM | 166.9 | 122.9 | 675 | 2558 | 243.6 |

Each math backend emitted two units, three public functions including one without a local caller, one private helper and zero boundary adapters. The separate SDK library has one exported wrapper over the R1 leaf. Native symbol inventories agree for math exports. Both private helpers named Math\\helper in the transitive example coexist. One ordinary application startup is used. Sanitizer runs recompiled both math providers against a minimal native driver with ASan and leak checking. UBSan applies to the C++ frontend stages. Raw IR was explicitly marked for ASan. No database or managed string crosses the R2 ABI.

The final full CTest run before the last transitive version guard passed 979 of 987 in 127.08 seconds. The eight failing tests matched R1. The two initialization ownership tests and native_qualification_cache passed separately without the extra libc++ include path. Remaining baseline failures are compiler_style, compiler_mysqli_native, generator_parity, runtime_family_contract and scalar_contract. Normalized style reports matched the baseline. An earlier run overlapped a file sync and was discarded. The final package tests and focused checks were repeated after the guard. Timings above precede the extra guard and isolated compiler copy.

## Boundaries for R3 review

- Only fixed required int parameters by value and int results are published. The R1 leaf calls write with a literal inside the provider. Passing a value string across a module as a borrow needs explicit lifetime and non-retention evidence. No general cross-module exception ABI or managed storage compatibility is claimed.
- The CLI build path orchestrates source dependencies. The emission-only project command expects prebuilt dependencies. Library preparation and emission still revisit all provider bodies on warm builds. Ninja reuses unchanged objects. A digest change can refresh the consumer bundle even when no object requires recompilation. No old-generation garbage collection policy is implemented.
- Host LP64 only, existing compiler and application SDK required. Provider compilation uses the configured C++ driver and Ninja for C++ and textual LLVM. Threaded provider compilation, backend-specific adapters and a relocatable compiler distribution remain outside this proof. The emitted static closure deliberately rejects incompatible generations of the same provider.
- Before publishing a generic, freeze its descriptor requirements, result delivery and physical shape limits. Require an out-of-line shared implementation with no local instantiation and a source-free consumer introducing its own type. Keep descriptor providers, algorithm bodies and adapters as separate counts.
