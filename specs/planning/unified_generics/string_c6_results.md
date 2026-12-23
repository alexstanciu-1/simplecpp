# C6 — Direct literal append and fresh concatenation

Doc Status: planning

[Audit](string_c6_audit.md) · [Contract](../../string_slice.md) · [SDK reproduction](../../../runtime_next/string/README.md) · [Grouped workload](../../../runtime_next/string/tests/literals/use.phs)

## Implementation

- C6.1 extends static-byte permission to append and fresh construction. Preparation selects sequential or joined construction using the existing binary fact slot. A join needs identity conversions and at least one eligible literal. The other input must be a literal or direct local binding. All other cases retain ordered evaluation.
- C6.2 consolidates the nine append sites behind one operand selection in [lowering](../../../compiler/05_backend/lowering/strings.php). The destination still owns checks, snapshots and write-back. Direct field append with a static suffix no longer snapshots the field. Empty suffixes skip the physical append only. Interpolation tails, carriers and indexed destinations reuse the same selection. Self-append keeps the existing alias-aware operation.
- C6.3 uses C5 byte projections and the existing unwind mechanism. The [compact bridge](../../../runtime_next/string/bridge.inc) calls the authored reserve operation for growth. It copies disjoint bytes over the old terminator, writes zero and publishes live count after all throwing work. A fresh join shares the literal construction bridge and acquires the exact size once. The production generator reuses the inline and large append implementation. Both providers retain existing object layouts and previous symbols. New clients need rebuilt support libraries. The compact package now tracks both include paths to avoid resolving a storage-only client against production headers.
- C6.4 covers four isolated provider/client pairs, the production runtime, failure injection, incremental equivalence and performance. Production remains the default. No general span, new buffer intrinsic or inline storage for the compact provider.

## Execution

dev002 x86-64, Clang 18, libc++, O2 without LTO, CPU 6. C5 at `8d4381b48` used its own compiler and SDK with a forwarding header for the previously missing storage-only include. C6 used the published header. Each row is a separately linked executable. One warmup, nine interleaved samples of 300,000 complete calls per case, median ns/call. Allocation counts came from separate binaries. The first backend produces the SDK, the second the client.

| Provider / client | Spare capacity | Growth | s . literal | literal . s | Two literals |
|---|---:|---:|---:|---:|---:|
| C++ / C++ | 60.24 → 44.53 | 53.19 → 36.96 | 69.43 → 37.16 | 52.76 → 37.12 | 52.85 → 20.34 |
| C++ / LLVM | 65.65 → 46.83 | 57.26 → 39.15 | 73.94 → 41.35 | 56.74 → 40.85 | 56.86 → 22.86 |
| LLVM / C++ | 60.15 → 44.56 | 55.38 → 36.76 | 71.44 → 36.75 | 55.22 → 36.73 | 54.81 → 20.22 |
| LLVM / LLVM | 65.42 → 48.55 | 59.61 → 40.49 | 75.09 → 42.08 | 59.03 → 41.55 | 58.80 → 23.30 |
| Native std::string | 17.28 | 9.90 | 19.15 | 20.30 | 16.15 |
| SDK allocations per complete call | 3 → 2 | 3 → 2 | 4 → 2 | 3 → 2 | 3 → 1 |
| SDK allocations for the operation alone | 1 → 0 | 2 → 1 | 3 → 1 | 2 → 1 | 3 → 1 |

The operation row deducts setup from the instrumented totals. Spare capacity uses construction and self-append before the measured suffix. Growth and the two owner cases first construct one four-byte string. The pair has no setup. Operations include embedded zeros. All native cases fit inline and allocate zero times. No throughput extrapolation to long strings. The production provider may allocate both a storage object and its backing bytes for large results.

The C5 self-append control stayed at three allocations in all combinations. In table order its medians went 63.40 → 61.34, 66.23 → 66.50, 63.82 → 63.53 and 68.78 → 68.36 ns. Native measured 14.03 ns.

## Code generation and cost

Five-case emitted unit, with corresponding provider for each client. Clang compile time covers consumer source or IR to object. Seven alternating measured rounds after warmup. The small differences do not establish a compile-speed improvement.

| Metric | C++ C5 → C6 | LLVM C5 → C6 |
|---|---:|---:|
| Compile ms | 267.07 → 270.97 | 23.68 → 22.84 |
| Emitted bytes | 2397 → 2298 | 6779 → 5465 |
| Optimized IR bytes | 15234 → 14973 | 9096 → 6773 |
| Static SDK calls including unwind | 40 → 29 | 39 → 27 |
| Literal constructor sites | 7 → 1 | 7 → 1 |
| Stack subtraction excluding saved registers | 72 → 56 | 200 → 104 |
| Object bytes | 3800 → 4712 | 3752 → 3416 |
| Provider archive bytes | 33366 → 36308 | 43634 → 46392 |

Unstripped binary sizes in table order were 25640 → 25976, 31032 → 31352, 25568 → 25880 and 30960 → 35336 bytes. In the last case .text grew 480 bytes and .rodata moved from file offset 0x3000 to 0x4000 due to segment alignment. The growth in archive and C++ object size remains a cost.

## Boundaries

Keep effectful operands and checked conversions on the ordered path. Chains can optimize an inner pair and subsequent literal suffixes independently. Flattening arbitrary chains could change when acquisition failures or side effects occur. Other candidates include switch/match labels, additional proven-stable sources and inline storage. The new SDK entry points are compiler-private. Passing an arbitrary owner pointer through literal append would violate the disjointness requirement.

## Verification

- Both independent bootstraps and both SDK stale-package, bad-binding and clean recovery checks passed. The final compiler emitted byte-identical timed units and the SDK generation hashes matched.
- All four pairs passed the grouped release and ASan/UBSan runs, including reserved and growing writes, empty inputs, NUL and high bytes, lengths through 4096, live terminators, combined size rejection, moved owners and mutating RHS snapshots. Each real acquisition in all five workloads was failed in turn. No outstanding allocations remained and the exact success budgets passed.
- Both production clients passed the [production probe](../../../runtime_next/string/tests/literals/production.sh), including the inline boundary and spill, field mutation, nullable presence and absence, vector and hash write-back. Empty suffix on an absent payload still raises native carrier_no_value.
- Twelve --literal-views incremental edits per backend matched clean results, including errors and recovery. Local opt-18 verification, focused library builds, PHP and shell syntax and diff checks passed.
- Final dev002 default suite with 24 jobs passed 988/997 initially. Three environmental checks passed on isolated rerun without CPLUS_INCLUDE_PATH. Six failures also recorded at C5 remain (compiler_style, compiler_mysqli_native, compiler_json_native, generator_parity, runtime_family_contract, scalar_contract). No new normalized local style findings. Frozen artifact comparisons still fail and C6 deliberately changes generated string artifacts. No snapshots were refreshed.
