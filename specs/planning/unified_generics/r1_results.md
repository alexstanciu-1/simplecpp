# R1 — Private C ABI declarations

Doc Status: planning

Baseline `caa366769`. See the [contract](../../native_abi.md) and [initial audit](r1_r3_audit.md). The existing application runtime remains active.

## Implementation

The SDK qualifies [core](../../../runtime_next/metadata/core.json) and optional [mysql](../../../runtime_next/metadata/mysql.json) offline with Clang. A header probe checks function and release signatures, links the symbols and measures selected record fields. CMake tracks included headers. The published plan includes the metadata and qualifier digests. Both emitters consume the same prepared call through ordinary runtime call lowering. No application switch or new parser syntax is involved.

Only the canonical SDK entry manifest and listed source units may use the private namespace. The installed SDK, its source tree and build artifacts are trusted. A copy of the manifest and sources outside the SDK has no privilege. The test programs are SDK entries, not yet libraries imported into an application.

## Reproduction

From the repository root with the default Clang toolchain and MariaDB development files installed, run

```sh
cmake --preset default -DSCPP_ENABLE_MYSQLI=ON
cmake --build --preset default --target scpp_abi_core scpp_abi_mysql scpp_runtime scpp_llvm_support
bash compiler/tests/compiler_capabilities/native_abi/run.sh mysql
bash compiler/tests/compiler_capabilities/native_abi/replay.sh
```

For core alone omit the MySQL option, target and script argument. Rebuild the qualification targets after changing native dependencies. The publications are local to the build and target.

## dev002 observations

| SDK example | Units | C++ executable bytes | LLVM executable bytes |
|---|---:|---:|---:|
| core | 3 | 986208 | 993888 |
| mysql | 2 | 986200 | 993824 |

- All four executables matched expected output. Warm builds reused the executable without relinking. Clean and reused builds agreed byte for byte on generated C++ units and LLVM modules. LLVM emitted no generated C++ adapter objects. The explicitly supplied bind fixture is a separate native archive.
- A minimal main linked the emitted leaf using ffsll and write without SCPP archives on both backends. Full applications still use existing startup and managed string support.
- Core covers scalar width, binary output, bounded prefix length, one evaluation per argument, a paired 64-byte allocation and release, and clock output. The target measured timespec at 16 bytes with alignment 8 and tv_nsec at offset 8.
- MariaDB Connector/C 3.4.10 measured MYSQL_BIND at 112 bytes with alignment 8. The provider initializes and closes an opaque MYSQL handle without a server. A custom function checks a projected length and borrowed bytes while a later source operand changes the earlier variable. No persistent binding or database query was tested.
- Sanitizer executions passed with ASan and leak detection. UBSan applies to the C++ compilation stages. Raw LLVM functions receive ASan attributes for the test. This does not instrument every prebuilt dependency.
- Seven access cases, a copied SDK project and six malformed declarations were denied. Changing 64 to 96 with the same timestamp invalidated both outputs. A mismatched signature failed qualification and preserved the last good publication. Restoration reproduced the original plan.
- The default suite ran 986 tests in 103.25 seconds with 978 passing. All eight failures reproduced in targeted checks on the baseline. The two compiler initialization ownership checks and native_qualification_cache passed when rerun without the extra CPLUS_INCLUDE_PATH for the transferred libc++ toolchain. Remaining baseline failures were compiler_style, compiler_mysqli_native, generator_parity, runtime_family_contract and scalar_contract. Final normalized style diagnostics matched the baseline (413 each). Focused SDK tests were rerun after final edits.

## Boundaries for review

This is a fixed LP64 host proof with int and string inputs and integer-facing results. Only bounded borrowed bytes, call-local qualified records and scoped acquisition/release are exercised. The allocator role probe does not replace buffer allocation or specify general alignment, zero-size and failure policies. A package version is recorded during qualification. There is no load-time version negotiation or cross-target publication. C signatures alone cannot certify borrowing, non-retention or provider behavior.

R2 needs library output without an application entry, public declarations generated from prepared source, explicit link dependencies and a consumer test using either source or a compiled artifact. Keep raw bindings private across that boundary. Generic export and fallback policy remain separate.
