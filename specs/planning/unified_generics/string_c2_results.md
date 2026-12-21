# C2 — Isolated compact string qualification

Doc Status: planning

Baseline `a0f4b2556`. See [the audit](string_c2_audit.md), [SDK build instructions](../../../runtime_next/string/README.md), [authored library boundary](../../authored_libraries.md#isolated-sdk-string-provider-qualification) and [candidate semantics](../../string_slice.md#isolated-implementation-qualification).

## Checkpoint and implementation

1. **Boot.** Compiled the [PHS buffer probe](../../../runtime_next/string/tests/ops.phs) to C++ and LLVM on dev002, linked both without the legacy string runtime and checked symbols. Each copied its own bytes across growth, rejected negative and past-end reads, propagated forced first and second allocation failures without trying to allocate a message, and balanced all observed allocations. Passed before the provider work began. The first checkpoint still used SDK declarations. The final provider build also checks compiler dependency files for legacy string, exception, carrier and vector headers.
2. **Storage.** One authored [private record](../../../runtime_next/string/src/storage.phs) with one compact byte buffer. PHS owns size, index bounds, comparison, growth policy, push, write, append, reserve, truncate and clear. The existing buffer owns allocation and transfer. A small [native bridge](../../../runtime_next/string/bridge.inc) handles bounded native input, synchronous borrowed data, placement and lifetime through the generated or equivalent checked record. No new language intrinsic. No public second text type.
3. **Publication.** [Nine private roles](../../../runtime_next/string/provider.json) resolve through ordinary preparation, lowered signatures and the two existing emitters. One private source unit per backend. The publisher checks the byte field, access modes, integer and byte arguments, return representation and alignment. The LLVM archive includes the required compact support and generated numeric comparison adapter. A private content-addressed package includes native glue, archive, contract and headers. Both backends use an isolated 24-byte consumer facade around 16 bytes of live storage. It never interprets a legacy native object.
4. **Qualification.** The same [PHS application function](../../../runtime_next/string/tests/consumer/use.phs) uses canonical string literals, embedded zero, copy, self-append, assignment to a byte, comparison, length and checked access. Both provider backends passed both consumer backends in optimized and instrumented builds. Native C++ code used ASan and UBSan, emitted LLVM functions used ASan instrumentation. The grouped client also covers empty values, 21/22/23 boundaries, high bytes, overlap, reuse, self-assignment, transfer and snapshots across callback mutation. Failure injection covers copy, assignment, append and push. The SDK publication test verifies body edits, invalid roles, missing declarations, unchanged previous selection, restored generation, clean equivalence and corrupt archive rejection.

Default CTest on dev002 with JSON and MySQLi enabled ran 997 tests in 107.16 s at -j24. 988 passed directly and both initialization ownership checks and native qualification cache passed in isolation with CPLUS_INCLUDE_PATH unset. The same six failures as C1 remain (compiler_style, compiler_mysqli_native, compiler_json_native, generator_parity, runtime_family_contract, scalar_contract). No additional normalized style findings in the local comparison. The new isolated_string_publication test took 0.52 s.

## Measurements

dev002, Clang 18.1.3, libc++, -O2, CPU 6, no LTO. [Driver](../../../runtime_next/string/tests/bench.py). Timings and allocation counts use distinct executables. Count ordinary operator new calls after seed construction. One warmup followed by nine timed rounds with rotating order. All timed programs validate sums.

### Private SDK operations

Identical C++ driver, either std::string or an installed PHS implementation. Each of the 100,000 iterations includes copy, observation of the object across a compiler barrier, length, checked byte read and destruction. The append case self-appends the entire value. The push case reserves space for 32 extra bytes then pushes them individually. Times are median ns/iteration.

| Operation | Input bytes | std::string | PHS via C++ | PHS via LLVM |
|---|---:|---:|---:|---:|
| Copy | 8 | 1.52 | 18.45 | 18.64 |
| Copy | 22 | 1.58 | 18.44 | 18.42 |
| Copy | 23 | 13.95 | 18.36 | 18.47 |
| Copy | 128 | 13.92 | 18.26 | 18.63 |
| Copy | 4000 | 67.15 | 71.48 | 71.83 |
| Copy | 4096 | 1027.35 | 74.77 | 74.21 |
| Copy | 4200 | 60.28 | 64.26 | 64.69 |
| Append | 8 | 11.14 | 41.25 | 42.48 |
| Append | 22 | 20.23 | 40.66 | 42.06 |
| Append | 23 | 30.94 | 40.70 | 42.10 |
| Append | 128 | 30.92 | 40.71 | 42.22 |
| Append | 4000 | 190.52 | 202.19 | 206.25 |
| Append | 4096 | 3281.06 | 214.42 | 214.73 |
| Append | 4200 | 177.06 | 189.49 | 191.89 |
| Push | 8 | 134.69 | 100.83 | 103.42 |
| Push | 22 | 133.53 | 101.11 | 100.76 |
| Push | 23 | 144.32 | 100.53 | 101.00 |
| Push | 128 | 144.44 | 112.17 | 109.82 |
| Push | 4000 | 252.49 | 223.82 | 218.92 |
| Push | 4096 | 2168.54 | 232.18 | 221.99 |
| Push | 4200 | 230.37 | 201.15 | 199.80 |

The 4096-byte discontinuity repeated on this host. Neither adjacent probe shows that benefit. Cause unproven. Do not extrapolate it. Both providers allocate once for copy and twice for append or push. Native allocation counts match at 23 bytes and above. Native copy uses zero at 8 and 22, append uses zero at 8 and one at 22, push uses one at both small sizes.

Clean SDK builds (three measured after warmup) took 616.53 ms and 691.92 ms with archives of 31,824 and 44,698 bytes for C++ and LLVM. The C++ driver compile and link medians (four measured) were 1028.66 ms native, 1013.20 ms against the C++ provider and 965.90 ms against LLVM. Respective unstripped executable sizes were 18,304, 26,144 and 34,512 bytes. These include different headers. They do not measure compiler frontend speed.

### Canonical PHS consumer

A separate native loop calls an externally compiled PHS function one million times. The reference uses an equivalent noinline Clang std::string function. Each builds a four-byte binary literal, copies it, self-appends, writes a byte, compares two pairs and reads a varying byte. This measures the generated consumer and SDK boundary together. It does not isolate a single operation.

| Provider | Consumer | ns/call | Allocations/call | Binary bytes |
|---|---|---:|---:|---:|
| std::string | Clang C++ | 14.30 | 0 | 17456 |
| C++ | C++ | 122.31 | 6 | 25448 |
| C++ | LLVM | 134.41 | 6 | 26480 |
| LLVM | C++ | 132.09 | 6 | 25624 |
| LLVM | LLVM | 144.48 | 6 | 30744 |

LLVM emits two literal constructions, three copies and one append that grows. The two comparisons each copy a previously available operand. Both backends have the same measured allocation count. No inline storage was implemented. The result argues against a production switch today.

## Limits and next decisions

- Keep the candidate isolated. No public import mechanism or application selector was added. The production SDK, optional modules, general reflection, carriers and generic instantiations have not switched. SDK-only tools currently rebuild a single unit and deduplicate content at publication. They do not implement per-body incremental compilation.
- The private facade supports the exercised subset. The provider has nine bound authored roles. Lifetime and native spans remain C++ glue. LLVM uses a C++ mirror of the one-field record and a generated arithmetic comparison adapter. Extend the binding inventory and avoid shipping comparison copies where the evaluation and alias proof permits. Do not silently add case folding, formatters or general C++ string methods.
- Static errors carry bounded diagnostic bytes. The allocation test exercises a host converting a recoverable diagnostic once and propagating allocation failure without recursion. This is not a production language catch or uncaught-reporting implementation. Check exception categories and source locations before migration.
- Snapshotting is demonstrated explicitly by the grouped callback test. Compiler insertion for arbitrary callbacks and full pinning coverage remain open. No automatic borrow was added.
- Inline storage is separate debt. Keep the 32-bit length limit, clear capacity policy, compatibility with existing inline observers, archive selection and coordinated rebuild as explicit migration decisions. Compare emitters again after reducing redundant transient copies.
