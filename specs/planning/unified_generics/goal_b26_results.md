# B2.6 — numeric lowering and private buffer headers

Doc Status: planning

[Roadmap](runtime_roadmap.md) · [Baseline](goal_b25_results.md) · [Measurements](goal_b26_buffer.csv) · [Reproduction](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/README.md#goal-b26)

## Decisions and evidence

1. Compared the same two-unit compact application against `6f72215d2` on dev002. The checked byte fill called an integer AND adapter and a checked conversion on each iteration. Even the preconverted fill exposed the owner's live count to potentially aliasing payload stores.
2. Select the existing integer word strategy for signed 64-bit AND, alongside OR and XOR. The ordinary preparation guards still apply. Both emitters consume the same operation.
3. Carry width and signedness on checked normalized integer narrowing. LLVM shares the descriptor range check and existing exceptional continuation. C++ retains the runtime conversion contract. Other representations still use their prepared adapters.
4. Materialize a temporary header only for synchronous growth and release of direct-word compact locals outside tasks. The two internal LLVM definitions are shared within a unit and inline away. Growth publishes on success and leaves the old allocation intact on failure. Drop clears the owner. There is no second cleanup registration.
5. Keep references, field projections, managed elements and task storage addressable. User calls operate on the real owner, including exceptional mutation. For direct words, clear resets the live count and truncate checks the full unsigned index before narrowing and publishing. Managed destruction still uses the native provider.
6. Verify lifetime and numeric boundaries with cross-unit fixtures, the eligibility matrix and the existing retained controls.
7. Compare emitted and optimized code, stack, linked size, compile time, runtime, alignment and allocation reuse.
8. Keep the 16-byte layout opt-in. The 24-byte retained layout stays the default. No source permission, public ABI, runtime library or per-element implementation was added.

## dev002 measurements

Clang 18, libc++, O2, no LTO, 4,096 elements. Median of three separate runs, each with five shuffled builds and 21 shuffled executions per arm pinned to CPU 6 for execution. Each run checks sums. The alternate reuse run has eight passes per allocation.

| Metric | B2.5 C++ | B2.6 C++ | B2.5 LLVM | B2.6 LLVM |
|---|---:|---:|---:|---:|
| Integer ns/element | 0.464 | 0.473 | 0.748 | 0.444 |
| Checked byte ns/element | 1.590 | 1.595 | 3.201 | 0.476 |
| Preconverted byte ns/element | 0.263 | 0.256 | 1.271 | 0.260 |
| Managed text ns/element | 153.802 | 153.050 | 156.485 | 157.582 |
| PHP wall ms | 120.029 | 119.744 | 122.087 | 118.385 |
| Lower and emit ms | 2.054 | 2.003 | 1.832 | 1.819 |
| Native compile and link ms | 305.279 | 301.966 | 120.855 | 101.833 |
| PHP peak bytes | 23,609,240 | 23,608,960 | 23,666,136 | 23,680,736 |
| Emitted bytes | 18,108 | 17,938 | 19,710 | 20,288 |
| Optimized IR bytes | 51,814 | 51,812 | 25,326 | 37,943 |
| Stripped executable bytes | 641,080 | 641,080 | 661,456 | 662,080 |

The reuse run measured LLVM integer, checked and preconverted byte at 0.310, 0.258 and 0.244 ns/element against 0.779, 3.407 and 1.250. C++ measured 0.269, 1.287 and 0.131. Repeated constant fills therefore still favor C++. Do not interpret small timing differences as general compiler improvements.

With all four LLVM functions aligned to 64 bytes, checked and preconverted bytes measured 3.889 → 0.476 and 1.263 → 0.253. A separate variable-count driver used 15 shuffled rounds and verified tails at 1, 15, 16, 17, 255, 257 and 4,097. Absolute times vary with the driver.

| Elements | C++ checked / ready | LLVM checked / ready | B2.5 LLVM checked / ready |
|---|---:|---:|---:|
| 64 | 1.634 / 0.583 | 0.696 / 0.636 | 4.179 / 1.333 |
| 4,096 | 1.425 / 0.253 | 0.349 / 0.250 | 3.897 / 1.253 |
| 65,536 | 1.415 / 0.246 | 0.350 / 0.246 | 3.860 / 1.278 |

## Optimized code and remaining costs

LLVM eliminates the checked conversion after the mask. Both byte fills use a `store <16 x i8>`. The checked loop stores with `movdqu` and advances the packed induction variable with `paddb`. The word fill uses two stores of `<2 x i64>`. No ABI calls remain in the successful scalar fill or scan loops. Native growth, drop and cold failure edges remain. C++ still calls `checked_int64_to_uint8` inside the checked loop. No blanket alias promises or loop flags were required.

LLVM's larger optimized IR includes vector loops and scalar tails. Clang reports 72-byte static frames for all three LLVM scalar functions, previously 24/56/24 bytes respectively. Optimized checked IR contains separate growth, normal release and unwind scratch slots. C++ uses 24 bytes. Text frames remain 152 bytes in C++ and 136 in LLVM. The physical header stays 16 bytes. Scratch reuse, visibility of C++ checked conversions, generator-specific yield conversions and managed storage remain separate opportunities. No B3 work is included.

## Verification

- Cross-unit private owners, aliasing, RHS replacement, copied returns, repeated scope exit, invalid growth, truncation and post-throw observation. Eight successful executions at O0/O2/O3/Os and 24 expected failures for both sides of six narrow ranges on C++ and LLVM. Native conversion failures print the finalizer marker and terminate with `integer_cast_out_of_range`.
- ASan/UBSan harness with allocation/deallocation mismatch detection disabled as in B2.5. Both native lifetime fixtures passed. Compact and retained groups passed 32 runs each, with 72 and 64 incremental comparisons. Permutations passed 32 runs and 16 edits, plus two retained controls. Shared permutation builds each have 11 shared definitions and zero concrete fallbacks. Forced controls have 20 concrete definitions.
- All 112 compact matrix runs matched [B2.5 eligibility](goal_b25_eligibility.csv). Per backend across 28 independent programs, 218 shared and six concrete definitions versus 224 forced. Three each remain for the managed record and optional text.
- The retained replay matched all 4,518 applications across 48 suites. 4,407 shared, 32 expected rejections, 76 unpublished combinations and three arity limits. 4,568 executions include 472 intended failures. The 57 physical groups passed 570 executions with 76 shared and zero concrete definitions per shared policy versus 646 forced.
- Default preset on dev002 reported 975/982 in the libc++ environment. Three tests using the host standard library passed individually with the extra libc++ include path unset. The four outstanding B2.5 failures are compiler style (same 413 normalized findings), generator parity (G1 baseline), runtime family contract (frozen strings) and scalar contract (missing key). The full suite and retained replay preceded the compact-only truncate/clear refinement. The compact suites ran after it.
