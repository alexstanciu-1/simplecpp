# RT-R2B — Consolidated lifetime services

Doc Status: planning

The [audit](rt_r2_consolidation_audit.md) identified three boundaries in the reduced SDK. The development snapshot `c5f0d687c` preserves the RT-R2 implementation plus the approved contracts. The migration worktree integrates the three worker branches through `codex/r2b-integration`. The standard SDK remains the production default.

## Delivery

1. **Admission and destruction.** [SDK validation](../../../compiler/host/bootstrap_sdk.php) checks the transitive layout tables already produced by lowering, including fields without explicit reads, projected storage, signatures and ordinary destructor bodies. Indirect handles stop recursion. The existing LLVM noexcept invocation trampoline now builds without cursor or string services. A destructor can call ordinary qualified helpers. Escaping exceptions terminate on both targets.
2. **Compact storage.** Compact storage is available before collection publication. The shared element layout and typed placement operations are staged without the full vector implementation. Raw byte and inline storage have separate archive members. Bootstrap entry catches the existing static failure payload, including bounded message and available source location. **Checkpoint 1 passed** on deployed C++ and LLVM clients with nested cleanup, destructor termination, inline and spilled byte storage, caller delivery, independent copies, bounds failure and incremental recovery.
3. **Escaping owners.** General owner functions come from the same implementation as the standard SDK. The [manifest](../../../runtime_next/metadata/ownership.json) grew from 17 to 38 ownership roles, with 21 visible bodies, up from 13. The two identity-sensitive dynamic lifecycle callbacks are address-only. General controls and exact closed groups retain their distinct existing representations. The compiler still selects the lifetime and supplies record callbacks. **Checkpoint 2 passed** on both backends with creation and use in separate source units, shared arguments and returns, unique transfer, weak return, construction visibility, reentrant lock, failed construction and expired observation.
4. **Composition.** The [installed test runner](../../../runtime_next/bootstrap/tests/lifetimes.py) covers direct strong and weak slots, records with both handles and authored destruction, and records containing a heap-backed inline buffer. Managed replacement retires the old resource. Growth transfers the obligation without an extra authored destructor. Failed shared and unique constructors release their completed owner field and spilled storage and skip the incomplete enclosing destructor. These tests use ordinary preparation, common lowering and application-specific callbacks. No source permission changed.

## dev002 verification

Linux x86-64, PHP 8.5, Clang and libc++ 18. The relocated installation contained only the staged compiler and tools, published libraries and pinned SDK. Its legacy ownership index was removed. Normal LLVM builds produced zero application C++ translation units. SDK production and instrumentation still need C++. Normal default and both checkpoint runs used ordinary linkage.

| Group | Observable result | C++ bytes | LLVM bytes |
|---|---|---:|---:|
| Nested destructor and helper | 3214 | 34768 | 34944 |
| Inline, spilled and transferred bytes | 780780 | 24232 | 71880 |
| Failed read | 78078 and buffer_index_out_of_range | 24232 | 71880 |
| Pending and completed weak self | 1237 | 25216 | 35448 |
| Failed weak self construction | 17 and division_by_zero | 25216 | 35448 |
| Cross-unit escapes | 113442 | 19744 | 35136 |
| Managed record buffer | 1342668675 | 56288 | 66760 |
| Direct strong and weak buffers | 4546 | 41552 | 66672 |
| Buffer of records owning spilled bytes | 78 | 42784 | 71944 |
| Partial shared construction | 6 and division_by_zero | 36176 | 75368 |
| Partial unique construction | 6 and division_by_zero | 36144 | 75368 |

All eleven groups per backend passed normal and instrumented execution. The separate throwing destructor check required SIGABRT. The emitted LLVM tests add ASan function attributes. C++ clients and the matching rebuilt physical helpers use ASan and UBSan, with leak detection. LLVM IR does not receive frontend UBSan checks. A standalone Clang throw/catch of std::domain_error reproduced a new/free mismatch inside the host shared libc++abi exception destructor. Linking the same libc++, libc++abi and unwind libraries statically for instrumented tests passed the control and the complete matrix without suppressions.

No-op builds reused prior outputs. Recovery from a missing function and a deleted declaration in another source matched clean binaries after edits. Scalar cross-backend library clients and all four existing flavor recovery probes passed. The separate standard native isolation test linked four objects with eighteen physical headers. The new buffer and inline objects had no undefined project symbols. The handle layout object imports only the four general retain/drop operations. The byte-only and nested byte clients have no scpp_owner_ symbols. The isolated provider still uses the platform allocator, unwind ABI and physical C++ helpers.

## Measurements

The [RT-R2 loop](rt_r2_results.md) was rebuilt from the baseline snapshot and run immediately before RT-R2B on dev002. Each execution number is the median of eleven processes over two million iterations, including startup. Build times are single observations excluding SDK production. The loop exercises closed ownership, not the cost of each newly admitted operation.

| -O2 | Build ms before → after | No-op ms | ns/iteration | Executable bytes | Direct owner call sites |
|---|---:|---:|---:|---:|---:|
| C++ | 698 → 660 | 94 → 93 | 30.66 → 27.88 | 19608 → 34424 | 17 → 17 |
| LLVM archive | 394 → 399 | 244 → 232 | 26.02 → 24.93 | 19896 → 34712 | 11 → 11 |
| LLVM visible | 404 → 395 | 235 → 233 | 18.01 → 18.33 | 19896 → 34712 | 3 → 3 |

An earlier RT-R2B run measured 30.08, 27.02 and 20.72 ns. Timing differences between revisions are inconclusive. The size increase is repeatable. Exact and general functions currently share one ownership object. The -O1 owners fixture rose from 24432 to 35064 bytes in C++ and 24136 to 34856 in LLVM. Empty clients rose by 400 bytes each to 18168 and 18224, still extracting one and two archive members respectively. Investigate packaging granularity separately, including the larger inline LLVM client. Keep one authoritative implementation.

## Remaining boundaries

This qualifies storage for RT-R3. The reduced SDK still rejects canonical string services, generic algorithms, ordinary collection publication, explicit handlers, globals, callbacks and suspended execution. A variable checked integer-to-byte conversion still requests the unavailable checked.integer service. Test that boundary with actual string algorithms. Foreign controls and polymorphic casts are outside the verified set. Cross-unit tests exercise separate application translation units, not exported ownership between arbitrary libraries. General application destruction and buffer cleanup continue to depend on native physical services. No claim of full release suite or production switch.

## Reproduction

Use an isolated build with the repository default preset and matching LLVM tools. The static library option is only needed for the observed sanitizer toolchain issue.

```sh
cmake --preset default -DSCPP_BOOTSTRAP_ONLY=ON
cmake --build --preset default --target scpp_bootstrap_sdk
stage=build/clang/bootstrap-sdk
python3 -B runtime_next/bootstrap/tests/verify.py "$stage" --checkpoint 1
python3 -B runtime_next/bootstrap/tests/verify.py "$stage" --checkpoint 2
cmake --build --preset default --target scpp_bootstrap_verify
bash runtime_next/bootstrap/tests/sanitize.sh "$stage"
SCPP_TEST_STATIC_LIBCXX=1 python3 -B runtime_next/bootstrap/tests/verify.py "$stage" --sanitize
python3 -B runtime_next/bootstrap/tests/measure.py "$stage"
```
