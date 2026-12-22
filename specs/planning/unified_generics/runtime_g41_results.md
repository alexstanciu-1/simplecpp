# G4.1 runtime observations and byte processing

Doc Status: planning

Baseline `4bcbfc32b`. [Audit](runtime_g41_audit.md) · [Runner](../../../experiments/runtime_feasibility/README.md#g41-qualification) · [Checkpoint](runtime_g41_checkpoint.csv) · [Final timings and allocations](runtime_g41_results.csv) · [Object measurements](runtime_g41_units.csv).

## Decisions and checkpoint

1. Six synchronous string readers opt in through runtime metadata. Preparation records earlier stable inputs in written order. The capture fixture retains an independent input across a later replacement and removes it across inert literal, integer and subtraction operands. The callback reader retains its independent input. For the 4,096-byte range split, G4.0 made 521 allocations requesting 552,849 bytes. Both backends now make 392 requesting 24,336 bytes. The difference is exactly 129 requests of 4,097 bytes.
2. The collections SDK can supply implementation-derived LLVM size and read definitions for Clang 18. The ordinary callable ABI remains. The per-unit inventory selects definitions, including their constant data and error dependencies. No per-unit compiler process extracts bodies. A missing optional artifact uses linked calls. A damaged pinned artifact fails validation.

Before enabling explicit views, the 4,096-byte LLVM count loop took 18.172 µs through the ABI, 10.004 with size visible, 10.907 with read visible and 3.337 with both. Each individual arm left the other call. Both removed both hot calls. Input LLVM grew from 45,431 to 49,406 bytes. Three coarse object build samples per arm gave medians of roughly 50, 60, 70 and 70 ms. This justified proceeding to explicit views.

3. A runtime host grants one PHS source unit private operations. No application manifest permission exists. Stable const string parameters support checked indexed observation, length and strict subranges. The first implementation conservatively restricts parameters, scope, calls and aliases. Independent owned locals can receive checked push and range append. Existing byte view instructions handle the read loop. This is indexed traversal, with no new public foreach protocol, automatic borrowing, search primitive or general source inline control.
4. Production defaults, hash algorithms and collection ABI remain unchanged. The SDK publishes the public owned slice contract. Negative bounds return empty and overruns truncate. Private subranges fail on invalid bounds. Both private backends use the existing static boot failure. An initial std::out_of_range version triggered the dev002 libc++ allocator mismatch during exception destruction. The final runs passed with that check enabled.

## Execution

dev002 CPU 6, Clang 18, libc++, -O2 without LTO. Six binaries rotated sequentially through one warmup and 12 measured rounds, 3,552 timings. Median ns per invocation include construction of results, checksum and cleanup. Production and manual use the G4.0 native implementations. The manual hash does not preserve insertion order. C++ and LLVM use the corresponding published SDK. The last two columns replace only the selected runtime fixture bodies. Join, frequency and plain length remain controls.

| Workload | Production | Manual | C++ | LLVM | View C++ | View LLVM |
|---|---:|---:|---:|---:|---:|---:|
| Count, 4096 | 758 | 1124 | 10866 | 3308 | 1125 | 1124 |
| Split by byte, 4096 | 6919 | 6584 | 54848 | 50460 | 54700 | 29852 |
| Split by range, 4096 | 6919 | 6584 | 20457 | 14989 | 19288 | 19103 |
| Join, 4096 | 108568 | 77953 | 82722 | 82414 | 82477 | 82522 |
| CSV, 2303 | 23651 | 20340 | 56016 | 49768 | 51971 | 41762 |
| Decimal, 19 | 21.75 | 15.75 | 34.22 | 18.76 | 14.35 | 13.46 |
| Frequencies, 4096 | 47553 | 17338 | 162452 | 179942 | 163874 | 179650 |

The range row compares owned slice delivery with appending into a local and then copying it into the list. LLVM shows a string copy after the range append. That variant costs 520 allocations and 30,224 bytes, 128 requests more than owned slice delivery. Keep the owned slice as the preferred split implementation. Byte build still uses 520 allocations. CSV uses 10 in either authored variant. Read-only scans and decimal parsing allocate nothing. Counts cover ordinary operator new requests. Corpus checksums sample results and do not establish complete library semantics.

Both view loops lower to a vector reduction with pcmpeqb and paddq. C++ acquires data and size before the loop. LLVM calls for data and inlines size. Neither calls a helper per byte. The original C++ loop still calls both helpers and the original LLVM loop retains checked failure control flow even with both definitions visible.

| Arm | Input bytes | Optimized IR bytes | Object bytes | Executable bytes | Object compile ms |
|---|---:|---:|---:|---:|---:|
| C++ | 51095 | 93531 | 25280 | 68296 | 368.53 |
| C++ views | 50699 | 102398 | 26832 | 68272 | 376.75 |
| LLVM | 49406 | 101943 | 16368 | 98160 | 71.87 |
| LLVM views | 52443 | 88200 | 16384 | 98160 | 72.81 |

Object time is the median of five warm Clang compilations of the algorithm unit. Executable sizes include the driver. For the separate four-source incremental LLVM client with LLVM SDK, clean ABI and both-body builds took 794 and 818 ms, with 132–138 ms no-op builds. These include the native build and exclude SDK publication. Small differences are descriptive only.

## Verification and follow-ups

* Installed SDK visibility tests passed with both provider builds, selective bodies, no-op output, clean equivalence, rollback and damaged pins. Public slice consumption passed all four provider and emitter pairs, including rejected private application access and subsequent recovery. The private preparation fixture rejects 14 invalid cases and accepts a checked subview. Native text helpers passed, including callback mutation and throwing callbacks.
* Address and undefined behavior sanitizer runs passed the original injected unwind and private view programs on both backends. Checked SDK tests cover empty, embedded zero, 255, 22 and 23 bytes, heap storage and invalid ranges. LLVM input explicitly enables address instrumentation. UBSan covers native code compiled with frontend instrumentation.
* The isolated standard collections gate passed all four provider and application combinations including sanitizers, six shapes, aliasing, incremental edits, depth and scaling. Each provider has 22 methods and three private helpers. The forwarding control still has four concrete local bodies. No collection algorithm changed.
* Keep managed output delivery, the ordered hash provider comparison in G4.H and general managed module export separate. The experiment grants private access through its host. No standard library function has switched providers. C++ still uses ordinary ABI visibility. Publishing the optional LLVM bodies requires the LLVM 18 tools. These were focused checks, not a full default suite replay.
