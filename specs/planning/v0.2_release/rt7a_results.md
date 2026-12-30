# RT7A — Direct storage for exact unique owners

Doc Status: planning

Baseline RT6 `0622dbffd`. See the [audit](rt7_audit.md), [ownership contract](../../ownership_slice.md#exact-unique-storage) and [permanent tests](../../../compiler/tests/compiler_capabilities/rt7a/).

## Checkpoint 1 — Group eligibility

[Exact_Ownership](../../../compiler/05_backend/lowering/exact_ownership.php) certifies the connected slots before cleanup planning. The fixture selected nine direct slots across unique_case, replace_case and empty_case, including three factory guards. Its returned owner kept ordinary transport. The existing unique_calls and unique_upcasts fixtures stayed on the ABI path. Unproved uses, owner parameters or results, references crossing call boundaries, multiple runtime identities, missing layouts and unsupported control flow remain conservative. A borrowed payload can reach a separately compiled method.

## Checkpoint 2 — Storage and release

Both emitters use the same layout and cleanup evidence. A direct slot contains either null or the payload address. The existing pending block supports an empty prefix. C++ supplies alignof and LLVM takes the offset of a record following one byte in a target-layout struct. Both use the same physical provider on acquisition and disposal. Replacement publishes the new pointer before retiring the old one. A constructor failure uses field cleanup while a completed record uses full destruction. The public ABI is unchanged. Rebuild the private support archive and SDK together with the compiler for the new LLVM helper symbols.

The grouped tests passed on dev002 on both backends, including ASan, UBSan and leak checks. Successful managed replacement printed D1D2D4. Constructor failure printed D1D2 and reported rollback. Empty access after move reported ownership_empty_access. The staged libc++abi exception cases disable the allocator mismatch diagnostic. The successful path and separate 64-byte alignment, failure, replacement and repeated release probe run without that suppression. The LLVM test instruments emitted units with ASan. This does not imply full UBSan instrumentation of raw LLVM or prebuilt archives.

## Qualification

- Default preset, Ubuntu Clang 18, staged libc++ 18, PHP 8.5.12 NTS, 24 jobs. **992/992** passed in 94.60 s. The new default test took 1.07 s. Earlier setup runs exposed a benchmark directory shadowing the installed SDK, PHP diagnostics on stdout and ZTS relative symlink handling. The final run used the standard SDK and NTS PHP.
- Both installed SDK publishers × both consumer backends passed a no-op, field layout change, comparison with clean emission and restoration. LLVM applications emitted no companion C++.
- Clang and threaded LLVM passed an exact → escaping → exact edit with no-op checks and byte-identical retained versus clean programs. Helper publication matched the checked-in index. Archive-only, revision, demand and all four import profiles passed. The carrier fixture now imports 20 helpers under owners-native, up from 17. It uses direct require, take and release alongside ordinary result transport.
- RT2B closed and escaping boundary checks passed unchanged. The O8 call and upcast suites each passed all 4 and 8 cases per backend in ordinary and instrumented builds.

## Execution

O8 driver and pointer control at `9d7a2389b`, same eight-byte Cell and out-of-unit observer. Clang 18, Linux x86-64, CPU 18, libc++, -O2 without LTO, separately compiled units. One warmup round plus 21 shuffled rounds of 400,000 calls per arm, seed 44. Every sample checks its sum. Allocation instrumentation ran separately. [Raw ns per call](rt7a_samples.json) uses base for RT6 and candidate2 for the final build.

| Arm | Median ns | Middle half ns | Requests / releases | Requested bytes |
|---|---:|---:|---:|---:|
| RT6 C++ | 22.079 | 21.783–22.130 | 2 / 2 | 64 |
| RT7A C++ | 11.524 | 11.450–11.619 | 1 / 1 | 8 |
| RT6 LLVM | 28.183 | 28.038–28.407 | 2 / 2 | 64 |
| RT7A LLVM | 16.275 | 16.150–16.334 | 1 / 1 | 8 |
| Native pointer control | 11.661 | 11.589–11.779 | 1 / 1 | 8 |

C++ optimized IR and assembly show one scalar allocation, observer and matching delete on the successful path. LLVM retains scpp_owner_direct_value and an empty check, calls the observer and deletes directly. Identification, separate control storage and cleanup calls for emptied slots disappeared from this kernel. The remaining time difference warrants a separate experiment on allocation visibility. Managed records have correctness coverage only.

## Build cost

Five shuffled fresh compile and link samples after warmup, one job, Clang 18 -O2 -g0 and LLD, no PCH, build cache or LTO. Both arms reused the same final runtime archives for this compilation comparison. Each PHP process prepared and emitted two units, checked against the benchmark sources byte for byte. Every linked executable ran. Medians in milliseconds are independent.

| Arm | Lower + emit | PHP wall | Native incl. link | Total wall | Generated bytes | Executable bytes |
|---|---:|---:|---:|---:|---:|---:|
| RT6 C++ | 0.746 | 120.01 | 105.20 | 224.64 | 12,448 | 949,448 |
| RT7A C++ | 0.812 | 120.94 | 101.90 | 222.80 | 17,793 | 948,544 |
| RT6 LLVM | 0.843 | 123.72 | 75.29 | 200.05 | 4,295 | 962,568 |
| RT7A LLVM | 0.869 | 122.79 | 74.86 | 197.57 | 3,918 | 962,264 |

Separate three-sample Clang traces after warmup, cumulative frontend / optimizer / code generation and standalone link wall in ms. C++ went from 19.51 / 11.16 / 4.86 / 35.53 to 21.89 / 8.00 / 2.52 / 36.31. LLVM had no C++ frontend and went from 3.55 / 3.45 / 34.72 to 3.33 / 2.43 / 36.62 for the other three. C++ now includes the exact owner header for this fixture. The small wall differences do not establish a compilation speedup.

## Reproduction

From a built checkout on dev002 run the following. WORK holds the two published SDKs in sdk-cpp and sdk-llvm.

```bash
t=compiler/tests/compiler_capabilities
python3 -B "$t/rt7a/check.py" --sanitize
bash "$t/rt6/owners.sh"
python3 -B "$t/rt2b/boundaries.py"
python3 -B "$t/rt7a/installed.py" "$WORK"
cmake --build --preset default --target scpp_llvm_executor scpp_llvm_helpers scpp_check_owner_visibility
python3 -B "$t/rt7a/incremental.py"
python3 -B compiler/tests/retention/llvm_imports.py
ctest --preset default -j24
```

## Change inventory

Pairing removed and added lines within each zero-context diff hunk, added / changed / removed totals were 69 / 46 / 1 for handwritten compiler and support, 37 / 0 / 0 for the generated helper index, 179 / 1 / 0 for tests and registration, and 95 / 2 / 0 for the contract, this report and the two RT7 roadmap updates. Counts exclude raw samples and preceding audit edits.

The ownership proof selects storage once for the connected group. Disposal reuses the pending block's provider contract.

```php
$direct = $this->slots[$start]->type === 'unique';
```
```cpp
pending_block<void>::dispose(p, align);
```
