# Carrier lowering probes on dev002

Doc Status: planning

**Study scope.** The dev002 run covers 14 builds and 16 workloads, plus two escape controls. Across 13 rounds this gives 2,938 samples. The measurements inform a separate design discussion. Production representation, ABI and implementation order remain open.

[Source and scripts](../../../../experiments/descriptor_carriers/) · [All medians, ranges and call targets](medians.csv) · [Raw samples](samples.csv) · [Sizes](sizes.csv) · [Assembly excerpts](assembly.txt)

## What the experiment measures

[Production input](../../../../experiments/descriptor_carriers/current.phs) was emitted by the PHP compiler to C++ and LLVM. The current-visible build feeds the same emitted LLVM into llvm-link with bitcode for the existing owners, errors, cleanup and boxed helpers before O3. Current-thin uses separate files with ThinLTO. Both keep the ordinary native runtime archive. The runtime columns also give ThinLTO the generated runtime.cpp translation unit, including the native carrier methods.

[The standalone model](../../../../experiments/descriptor_carriers/probe.cpp) uses concrete caller storage, a constant [descriptor](../../../../experiments/descriptor_carriers/model.hpp) and shared put, transfer and clear algorithms. [C++](../../../../experiments/descriptor_carriers/ops.cpp) and [handwritten LLVM](../../../../experiments/descriptor_carriers/ops.ll) implement those three operations. Both use the same C++ caller, compiled to bitcode for the visible comparison. Shared and weak reuse the existing C++ control block. Implicit and explicit sharing use the same model kernel. The production emitter comparisons provide the independent full C++ and LLVM paths. No compiler or published ABI changes were made.

Each number is median ns per complete kernel invocation, including a common opaque driver call. The model C++ and IR columns expose both bodies before optimization without LTO. The runtime columns use ThinLTO across kernels, helpers and runtime.cpp. Lower is better.

| Probe | C++ | LLVM | LLVM + helpers | Model C++ | Model IR | C++ + runtime | LLVM + runtime | Model IR + runtime |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| inline_box | 2.00 | 1.98 | 1.79 | 2.11 | 1.78 | 1.79 | 1.80 | 1.80 |
| nullable | 1.35 | 1.35 | 1.12 | 1.35 | 1.12 | 1.12 | 1.36 | 1.12 |
| optional_record | 2.02 | 2.93 | 1.80 | 2.02 | 1.80 | 1.81 | 1.81 | 1.81 |
| fallback | 1.99 | 1.99 | 1.80 | 2.00 | 1.78 | 2.01 | 2.02 | 1.79 |
| sentinel | 2.00 | 2.00 | 1.79 | 2.02 | 1.80 | 1.78 | 1.80 | 1.80 |
| success | 20.65 | 36.62 | 32.14 | 1.35 | 1.12 | 11.62 | 24.78 | 1.13 |
| errors | 32.84 | 49.55 | 49.97 | 11.32 | 11.09 | 18.26 | 32.81 | 6.60 |
| nested | 3.32 | 4.65 | 3.14 | 2.00 | 1.78 | 1.78 | 1.80 | 1.79 |
| text_len | 111.07 | 147.55 | 138.59 | 42.31 | 41.31 | 92.37 | 122.94 | 35.99 |
| strong | 21.24 | 26.91 | 21.41 | 21.39 | 21.27 | 20.67 | 22.00 | 21.47 |
| implicit_box | 21.45 | 27.35 | 21.41 | 21.77 | 21.54 | 21.30 | 21.99 | 21.33 |
| observe | 21.51 | 30.47 | 21.47 | 21.91 | 21.45 | 21.08 | 22.02 | 21.69 |
| expire | 22.07 | 30.92 | 21.80 | 22.58 | 21.80 | 21.77 | 22.41 | 22.20 |
| shared_result | 25.15 | 31.87 | 24.95 | 21.55 | 21.23 | 21.65 | 21.74 | 21.55 |
| exclusive | 2.03 | 28.49 | 1.81 | 2.02 | 1.80 | 1.81 | 1.81 | 1.80 |
| consume | 24.39 | 36.26 | 24.15 | 2.03 | 1.80 | 1.81 | 1.81 | 1.81 |

## Findings

- **Keep the simple paths.** Inline value copies, nullable scalars and both sentinel protocols already optimize well. The two sentinel probes use take, where either sentinel selects the same fallback. They do not measure distinguishing true from false. Opaque descriptor operations regressed nullable integer from 1.35 ns in current LLVM to 5.61 ns for split IR. Visibility eliminates put and clear in the simple kernels. A compiler can resolve trivial operations directly.
- **Expose existing helpers.** With identical emitted IR, shared construction and copy fell from 26.91 to 21.41 ns, weak creation and live lock from 30.47 to 21.47 ns and expired lock from 30.92 to 21.80 ns. These include creation and cleanup. Helper visibility alone already approaches C++ here. No ownership layout migration is needed for this experiment.
- **Avoid allocated wrappers for local results where safe.** The current generated result_int64 constructor allocates storage. The success-only kernel still contains allocation with runtime visibility. The model reduces that kernel to the driver call floor. The errors kernel also constructs a real SCPP exception on negative input, stores the active alternative and destroys it. Nested success with an absent payload remains distinct from failure. The benefits include changed storage and fewer temporaries. They cannot be attributed to descriptor passing alone.
- **Nullable text needs a borrow policy.** The current nullable_string copy constructs separate backing storage supporting pinned borrows. The model uses inline text, copies once and reads length directly. This measures a possible local optimization when no pin escapes. It omits the native borrow contract and several materializations. Changing the published wrapper globally would require additional work.
- **Separate local elimination from escaping unique owners.** The local exclusive and consumed-result probes can reduce to a register return under ThinLTO. In a separate [escape control](../../../../experiments/descriptor_carriers/escape.cpp), an external reader observes the address of the live field in both cases. The current control plus payload took **22.25 ns** versus **11.68 ns** for a pointer-only owner. Linked code shows two allocation calls versus one. This tests an exact trivial struct. Polymorphism, custom destruction, nullable aliases and ABI conversion are outside this comparison.
- **Generated surface.** The checkout's public carriers.hpp contains 28 concrete final nullable/result classes, including imports outside this benchmark. Exported layouts, constructor symbols, pinning and exception behavior still need compatible adapters. The prototype removes zero production branches. No estimate of deletable classes follows from executable size alone.

## Layout, lifetime and size

The 40-byte x86-64 descriptor contains size, alignment and copy, move and drop hooks. Target-specific callers allocate aligned storage. Trivial byte operations use null hooks. A move-only payload rejects copying, and preparation would have to enforce that restriction. The move hook ends the old lifetime. A cleared state suppresses subsequent drops. Self-aliasing replacement stages an independent value before clearing the old one. The model fixes the tag values per protocol and stores no descriptor in each value. It still needs per-layout storage and managed hooks. This is a feasibility study of selected operations, with no general-purpose generic binder or escaping borrow implementation.

[Checks](../../../../experiments/descriptor_carriers/checks.cpp) exercise over-aligned managed values, payload and failure transfer, failed copy, unwinding, self-replacement, repeated clearing, owner self-replacement, expiration and pointer moves. Both operation implementations passed on dev002 and under local ASan/UBSan with leak detection disabled because ptrace prevented LeakSanitizer. Raw LLVM instructions lack frontend sanitizer instrumentation. The checks use explicit live counts.

Stripped current C++ and LLVM executables were 623,440 and 627,240 bytes. Visible model C++ and IR were 620,936 and 620,952. Recompiling the runtime with ThinLTO and function sections changes archive retention substantially. Within that configuration, current C++ and LLVM were 42,600 and 47,144 bytes, and both models 38,720. The linked binaries showed no descriptor vtable or dynamic_cast symbol. Lifecycle hooks can still be indirect. Call counts are static instructions in the selected function body, including cold paths, and exclude callees.

## Reproduction

The run used dev002, Ryzen 9 5950X, logical CPU 7, Clang/LLVM 18.1.3, libc++, LLD, O3. Each of 13 rounds shuffled build order. Each kernel verified every input before timing 256 repetitions of the same 1,024 signed integers with positive, zero and negative values. Kernel order within a build was fixed. The escape control used 300,000 invocations per sample. Near 1–2 ns, code placement and caller overhead limit interpretation. These are microbenchmarks of representative operations.

Production emission used checkout bdb1ed5aa. The remote native runtime archive and helper sources came from the earlier bda06d878 build. The only intervening runtime source-tree change was publication metadata for nullable int8 and int16 instance fields, neither used here. Both backend native helper directories were unchanged. SHA-256 for current.cpp was `24e1e92d79425ec1e8969a2f215d2f9183a8910aaee91087b3635ce3eb23571e` and current.ll was `e363314646935696c4006d4bbfe082082686e9fa2ac78ecfd8e5a0f174ff7e37`.

With generated sources, PHP compiler and matching toolchain available, use an isolated scratch directory. Run sustained measurements on dev002.

```bash
cmake --preset default
cmake --build --preset default --target scpp_runtime
work=$(mktemp -d)
bash experiments/descriptor_carriers/emit.sh "$work"
cp experiments/descriptor_carriers/* "$work/"
ln -s "$PWD/runtime" "$PWD/compiler" "$work/"
cp build/clang/libscpp_runtime.a "$work/"
cd "$work"
bash build.sh
taskset -c 7 python3 -B measure.py
python3 -B summarize.py
```
