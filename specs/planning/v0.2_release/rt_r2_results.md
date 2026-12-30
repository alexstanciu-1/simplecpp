# RT-R2 — Physical ownership provider

Doc Status: planning

Migration branch `codex/runtime-migration`, starting from [RT-R1](rt_r1_results.md) at `25e8c667d`. The [private provider](rt_r2_primitives_audit.md) supersedes the [physical source view](rt_r2_audit.md) proposal for this goal. No new application syntax, unsafe source interface, indexed weak pool or production switch.

## Delivery and checkpoints

1. **Isolated provider.** [Ownership metadata](../../../runtime_next/metadata/ownership.json) describes 17 compiler-private roles. The [publisher](../../../runtime_next/bootstrap/primitives.py) generates C++ declarations checked against the actual definitions. Clang emits one LLVM module from the existing direct and exact implementations. The archive object and index come from that module. The visibility tool accepts an explicit export inventory and verifies the restricted physical ABI. Thirteen functions have optimization bodies. The four allocation and construction entries use external definitions. The installed capsule pins the index, headers, target facts and archives. At checkpoint 1 the installed scalar matrix and standalone ABI client passed on dev002. Undefined ownership object references were allocation and matching delete (ordinary and aligned), bad allocation, exception and unwind support, memcpy and the bootstrap empty-access error. No reverse import of an application or authored runtime function.
2. **Binding.** The compilation session carries the selected physical service publication. Existing closed-group qualification and cleanup placement stay in common lowering. C++ supplies typed guards and callbacks through a [thin facade](../../../runtime_next/bootstrap/scpp/owned_record.hpp). LLVM selects only referenced bodies and declarations. The production SDK retains its original paths. Direct unique has no count prefix. Exact strong and weak handles are one pointer each with two 32-bit counts before the aligned payload. Per-record application callbacks remain necessary.
3. **Lifetime.** At checkpoint 2 [installed clients](../../../runtime_next/bootstrap/tests/verify.py) passed C++ and LLVM. The grouped trace `192354466` covers replacement, alias retention, expired locks, unique movement and implicit shared classes. Failed shared and unique replacement emitted only the old payload's 6 and the original division failure. The [ABI client](../../../runtime_next/bootstrap/tests/ownership.cpp) covers all 17 entries, including release during reentrant destruction, survival of expired observers, constructor unwinding, publication order, over-alignment and counter overflow. ASan with leak detection and UBSan instrumented the provider and native harness. The emitted application tests used normal builds.
4. **Installed verification.** The relocated compiler is tested without its legacy ownership index. Checks include no-op reuse, error recovery followed by byte-identical fresh and incremental owner executables, both producer and consumer backends for scalar exports, rejection of damaged artifacts and incompatible callback metadata, and zero application C++ objects for LLVM.

## Reproduction on dev002

Use PHP 8.5 and Linux x86-64 Clang, libc++ and LLVM development tools 18. The build host needs LLVM development tools for offline publication. Consumers do not invoke the publisher. On dev002 the shell default was PHP 8.2 and libc++ was absent from the default linker search. A disposable directory supplied a PHP 8.5 path and libc++ 18 headers and libraries.

```sh
cmake --preset default -DSCPP_BOOTSTRAP_ONLY=ON
cmake --build --preset default --target scpp_bootstrap_verify
bash runtime_next/bootstrap/tests/sanitize.sh build/clang/bootstrap-sdk
python3 -B runtime_next/bootstrap/tests/measure.py build/clang/bootstrap-sdk
```

## Remaining boundaries

The reduced provider supports compiler-proven closed groups over integer-field records. Unsupported escaping and erased owners, managed field layouts, general destructor bodies and explicit exception handlers remain outside its qualification. Existing full SDK transport stays available separately. No production parity claim. Retain the checked ABI and index tests before admitting further representations. The C++ consumer still calls archive functions for small operations. The publisher still depends on the restricted LLVM printer index and the C++ standard allocation and unwind ABI. Worker imports remain separate and optional for the production provider.

## dev002 measurements

The [on-demand comparison](../../../runtime_next/bootstrap/tests/measure.py) builds a fresh output directory and requests an unchanged rebuild for each configuration. These are individual wall-time observations with shared toolchain caches, excluding SDK production and transfer. Execution is the median of 11 processes per optimized configuration, including startup, with 2,000,000 iterations each. Every iteration creates a shared cell, writes the loop index, observes it, locks it and reads it before scope cleanup. All six builds produced 1999999000000. Direct call sites count static disassembly matches, including cleanup edges, not dynamic calls per iteration.

| Build | Fresh ms | No-op ms | Executable bytes | Direct owner call sites | ns/iteration |
|---|---:|---:|---:|---:|---:|
| C++ -O0 | 638 | 95 | 24688 | 7 | — |
| LLVM archive -O0 | 388 | 229 | 24136 | 12 | — |
| LLVM visible -O0 | 402 | 245 | 24136 | 12 | — |
| C++ -O2 | 707 | 100 | 19608 | 17 | 28.10 |
| LLVM archive -O2 | 418 | 245 | 19896 | 11 | 24.54 |
| LLVM visible -O2 | 417 | 236 | 19896 | 3 | 17.92 |

Visible LLVM reduced median time by 27% relative to the same archive with visibility disabled. The remaining direct sites were one allocation and two shared drops. An earlier run measured 28.06, 25.80 and 18.19 ns respectively. This is one ownership loop with independent compilation, no ThinLTO or worker imports. The build observations do not establish compile-time equivalence.

The separate grouped -O1 lifetime fixture extracted two C++ archive members (24432 bytes) and four LLVM members (24136 bytes). Empty clients extracted one and two members respectively. Integer output extracted one and three. No additional member was extracted by the empty clients compared with RT-R1.

See the [consolidation audit](rt_r2_consolidation_audit.md) for the next ownership, managed field and destructor boundaries.
