# G2B.2 — Optimizer visibility and temporary storage

Doc Status: planning

Audit of `f6c20a91d`. Discussion before implementation. Preserve the [shared convention](../../metaprogramming_contract.md#shared-generic-implementations), opt-in default, ordinary argument delivery, checked failures and public ABI. [G2B.1 measurements](generic_direct_calls.md#dev002-measurements) are the reference.

## Evidence

The single-unit integer drivers take 1.10 ns specialized and 4.80 ns shared C++ or 5.02 ns shared LLVM. Split results are 1.54 / 5.25 ns C++ and 1.53 / 5.27 ns LLVM. The constant driver can become a literal return. The float driver includes conversion, and equality still specializes. These are limited controls.

On dev002 Clang 18.1.3, both unmodified single-unit outputs at -O2 with `-Rpass=inline -Rpass-missed=inline` report relay inlined into outer (cost -20, threshold 337). For outer into each of the four drivers the reported reason is `(cost=never): dynamic alloca`. A higher ordinary cost threshold does not address this decision.

A separate inspection compiled main, outer and relay independently with -O2 -flto=thin -fPIC, linked their objects with LLD -shared --save-temps, and inspected main's import and optimized bitcode without running further optimization passes. Both C++ and LLVM imported outer and relay as available_externally. All three word calls and the string invoke to outer survived in each optimized caller. This is a shared-object visibility control only. No new executable timings. The [older forced-inline observation](generic_capabilities_and_descriptors.md#execution-and-optimizer-visibility) predates direct calls.

## Where the cost comes from

1. [Direct call lowering](../../../compiler/05_backend/lowering/calls.php) already evaluates operands in order and supplies fixed word places or borrowed addresses and an output slot. [Physical projection](../../../compiler/05_backend/lowering/scalar_ir.php) knows word versus string. Narrow integers and floating bits use a transported word.
2. [Preparation](../../../compiler/04_analyze/prepare/shared_generics.php) records the source parameter, forwarded parameter indices, binder permutations, by-value copies and transitive descriptor positions. A copy occurrence and a descriptor are different. Repeated inputs can need two live copies of the same type.
3. [C++](../../../compiler/05_backend/emit_cpp/generics.php) and [LLVM](../../../compiler/05_backend/emit_llvm/generics.php) independently reserve stride plus alignment minus one for each forwarded copy inside the shared body. This happens even with a constant descriptor at the caller. The leaf copies into the output directly.
4. After inner inlining the success path still has a dynamic allocation, alignment arithmetic, two indirect copies and one indirect drop. A second static drop site handles unwinding. The output must stay inactive until construction succeeds. The [native harness](../../../compiler/tests/compiler_capabilities/shared_generics/lifetime.cpp) observes two distinct copies, reverse drops and three failure positions with alignment 128.
5. [Unit publication](../../../compiler/05_backend/lowering/structured.php) imports arities and local descriptors. It provides no foreign algorithm body. The [binding invalidation](../../../compiler/04_analyze/prepare/generics.php) checks descriptor positions and route. An edited callee can change scratch needs or an inlined computation without changing either.

## Proposed experiment order

| Step | Question and control |
|---|---|
| V1 | Add runtime-dependent word inputs alongside the constant controls. Compare direct identity, unused borrow, one forwarding copy, repeated and reordered inputs, longer chains and mixed string/word calls. Keep the opaque split reference. |
| V2 | Measure ordinary versus selective forced inlining on unchanged direct-call bodies in one unit and with ThinLTO. Limit the experiment to small acyclic chains. Check for remaining allocation, stack restore inside loops, indirect operations, code size and compile cost. |
| V3 | Isolate storage from visibility. Test a bounded fixed-size aligned local buffer with the dynamic path outlined into a separate cold helper. Keep one shared algorithm. Derive bounds from physical projections and cap total stack use. Check actual inlining remarks. A dynamic fallback inside the same function can retain the original blocker. |
| V4 | If visibility still limits ordinary split builds, test a compact forwarding summary for paths with proven unobservable copies and drops, no failure and no address observation. Compose positional maps to a returned parameter or literal. Preserve all operand effects and snapshots before using that result. Keep ordinary shared calls when proof is absent. Compare against making small bodies visible in consuming units. Count any duplicated code explicitly. |
| V5 | Consider caller-supplied scratch only if the previous controls justify changing the private convention. Calculate simultaneous live copies along an acyclic chain, including repeated positions, nested alignment and checked bounds. Keep unknown layouts and recursive components on the existing path. Reserve distinct storage for overlapping lifetimes and retain callee cleanup ownership. |
| V6 | Verify resident versus fresh builds after edits with identical descriptor lists but changed copy counts, return position or forwarding chain. Track consumed summary or layout dependencies transitively. Repeat sanitizer, worker, generator and failure controls. |
| V7 | Compare optimized IR and assembly, runtime, emitted and stripped sizes, preparation and peak memory, native compilation stages and wall times. Report forced, ordinary, opaque and ThinLTO separately. Keep specialization as reference. |

The summary experiment can optimize the present forwarding subset across units without generating implementations per tuple. It provides no evidence about arithmetic or arbitrary future generic bodies. Keep its results separate from the general descriptor experiment. Element alone does not establish that a copy has no observable effects. A descriptor address, equal width or zero-cost destruction alone is also insufficient.

## V1–V3 experiment on dev002

Status complete for review. Production output and default policy remain unchanged. V4 and V5 remain proposals.

[Experiment](../../../experiments/generic_visibility/run.py) and [all 40 configurations](generic_visibility_dev002.csv). The benchmark starts from G2B.1 emission. A fixture-specific transformation changes only eight known acyclic algorithms. Its small allowlist is an experimental control, not a production selection policy. The compiler does not yet produce these annotations or buffers itself.

* V1 compares specialization and ordinary sharing for constants, runtime identity, ignored borrow, forwarding, repeated arguments, four functions, reordered pairs, mixed word/string and string return. The separately compiled native driver takes a seed and changes the input each iteration. A per-driver checksum checks all nine workloads. Timing includes the native driver call boundary. Ratios near the harness floor are sensitive to code placement.
* V2 marks the eight small bodies always-inline. This does not expose a foreign body to ordinary separate compilation.
* V3 uses a separate 32-byte slot aligned to 16 for each forwarded copy, at most two per activation in this fixture. Check all descriptors before acquiring anything. If any slot is too small or insufficiently aligned, call a cold noinline copy of that algorithm with the original dynamic storage. This duplicates algorithm code per forwarding definition, independent of concrete tuples. The general path inherits the compiler's trusted descriptor and stack assumptions. The combined variant also applies V2.

### Protocol

AMD Ryzen 9 5950X, Clang and LLD 18.1.3, -O2 -g0, C++23 libc++, one compilation at a time, one linker thread and one ThinLTO job. No PCH or compile cache. Reused native driver and existing LLVM support, JSON and runtime archives. The driver stays outside LTO. Each backend uses a single application unit or three units containing callers, forwarders and leaves. The middle unit contains multiple levels of the deep chain. The LLVM fixture needs no generated C++ bridge.

Five shuffled native builds per configuration. Native wall covers compilation and linking. Frontend and backend are sums of Clang trace times, with optimizer nested in backend. ThinLTO link includes further optimization and code generation. Three separate whole builds include fresh PHP processes, emission, rewriting when applicable, trace processing and linking. They check the executable after timing. Timings are independent medians. Small differences in wall time should be treated as noise. This experiment measures the cost of the resulting code and a test rewrite, not a production implementation of the transformation.

Fifteen shuffled executable runs per configuration pinned to CPU 6 with 250,000 calls per workload, 5,400 workload timings. Optimized IR bytes sum textual application IR from -S -emit-llvm or saved post-ThinLTO optimized modules. Debug names, file paths and metadata affect these counts. Stripped executable sizes include driver and runtime. Compare within each build mode. The unstripped executable was used for timing. No generated sources, binaries or traces are tracked.

Reproduce from the repository root with the usual dev002 toolchain environment and a fresh scratch directory.

```bash
work=$(mktemp -d)
exp=experiments/generic_visibility
python3 -B "$exp/run.py" "$work"
python3 -B "$exp/verify.py" "$work"
python3 -B "$exp/wall.py" "$work"
```

The runner writes info.json, build.json, time.json and wall.json under the scratch directory. The CSV combines these medians and counts. All execution checks passed. The native lifetime harness tested both backends and all four shared variants with a small aligned object, an oversized object and an alignment-128 object. It injected failures at each of three acquisitions and verified reverse release, preservation of the input and final result destruction. C++ and the harness used ASan and UBSan, LLVM functions used ASan. These are isolated split-body checks without LTO.

### Results

One means ordinary single unit and split below means three units with ThinLTO. The CSV also contains single-unit ThinLTO and ordinary separate compilation. Forward, deep and pair are nanoseconds. Stage times are milliseconds. Sizes are bytes.

| Mode | Forward | Deep | Pair | Frontend | Backend | Opt | Link | Native | Overall | IR | .text | Stripped |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| one cpp spec | 1.969 | 1.973 | 1.971 | 10.405 | 13.93 | 5.664 | 52.061 | 97.423 | 213.121 | 18570 | 421929 | 638272 |
| one cpp shared | 5.692 | 21.708 | 7.887 | 18.246 | 21.04 | 9.517 | 48.256 | 113.482 | 230.717 | 28845 | 422713 | 639424 |
| one cpp force | 1.757 | 1.743 | 1.755 | 18.96 | 23.072 | 11.865 | 47.997 | 114.938 | 234.39 | 28383 | 422745 | 639200 |
| one cpp fixed | 1.743 | 7.662 | 7.649 | 19.709 | 29.333 | 13.335 | 46.409 | 120.443 | 238.615 | 44683 | 423401 | 640608 |
| one cpp both | 1.752 | 1.758 | 1.752 | 20.042 | 32.864 | 15.538 | 46.303 | 120.154 | 243.208 | 49838 | 423577 | 640528 |
| split cpp spec | 1.756 | 1.743 | 1.754 | 17.743 | 8.548 | 7.921 | 72.061 | 154.886 | 274.933 | 23090 | 421860 | 638176 |
| split cpp shared | 5.473 | 11.899 | 7.91 | 36.566 | 11.03 | 10.391 | 82.232 | 189.657 | 305.151 | 31291 | 422663 | 639376 |
| split cpp force | 1.752 | 1.752 | 1.754 | 37.441 | 11.718 | 11.109 | 79.361 | 187.302 | 301.032 | 27594 | 422486 | 638864 |
| split cpp fixed | 1.743 | 7.216 | 7.438 | 40.136 | 13.97 | 13.323 | 91.532 | 214.744 | 315.53 | 47725 | 423358 | 640576 |
| split cpp both | 1.968 | 1.963 | 1.975 | 37.339 | 14.885 | 14.317 | 85.16 | 191.286 | 320.958 | 48284 | 423343 | 640208 |
| one llvm spec | 1.75 | 1.754 | 1.743 | 0 | 14.985 | 7.46 | 47.016 | 84.538 | 207.973 | 10471 | 424841 | 643472 |
| one llvm shared | 5.684 | 12.074 | 7.909 | 0 | 20.879 | 10.154 | 46.889 | 90.751 | 209.005 | 15655 | 425609 | 644912 |
| one llvm force | 1.753 | 1.974 | 1.752 | 0 | 23.168 | 12.002 | 50.2 | 97.542 | 213.271 | 23879 | 425817 | 644944 |
| one llvm fixed | 1.972 | 8.093 | 7.866 | 0 | 29.371 | 14.124 | 47.542 | 100.546 | 217.758 | 29482 | 426489 | 646384 |
| one llvm both | 1.752 | 1.743 | 1.752 | 0 | 30.866 | 14.79 | 47.376 | 101.312 | 224.837 | 34841 | 426665 | 646416 |
| split llvm spec | 1.746 | 1.743 | 1.756 | 0 | 9.861 | 8.895 | 74.056 | 154.467 | 266.557 | 11763 | 424804 | 643504 |
| split llvm shared | 5.907 | 11.869 | 7.909 | 0 | 9.909 | 9.06 | 79.892 | 147.19 | 263.797 | 17070 | 425598 | 644952 |
| split llvm force | 1.972 | 2.192 | 1.971 | 0 | 13.093 | 12.063 | 79.766 | 159.96 | 282.048 | 22818 | 425558 | 644672 |
| split llvm fixed | 1.972 | 7.886 | 7.87 | 0 | 12.386 | 11.543 | 91.415 | 162.945 | 288.758 | 31453 | 426465 | 646424 |
| split llvm both | 1.972 | 1.978 | 1.971 | 0 | 17.666 | 16.651 | 89.731 | 177.132 | 271.461 | 33525 | 426436 | 646112 |

### Findings

1. With visibility, forcing small bodies removes the shared call from all four numeric forwarding drivers. Ordinary split compilation retains the call on both targets. Forward still costs 6.13 ns with forcing on both targets versus 2.19 ns specialized. ThinLTO alone still costs 5.47 and 5.91 ns. Visibility and inlining are separate conditions.
2. A constant-size LLVM alloca in the fast branch still triggered the dynamic alloca rejection. Moving reservation to the entry block gave outer a cost of 130 against a threshold of 225. Construction still happens after the capacity checks. Both emitters then eliminated the simple and repeated calls. In ordinary single-unit compilation the remaining third and pair costs were 285 and 240 in C++, 275 and 230 in LLVM. Both exceeded 225.
3. In the single LLVM unit force alone leaves address rounding and a redundant stack write in the runtime forward driver. Fixed and combined reduce it to a register move and return. The combined option grows ordinary single-unit IR from 28,845 to 49,838 bytes on C++ and 15,655 to 34,841 on LLVM. ThinLTO can discard unused paths, especially in the single-unit case.
4. The split LLVM forced-only pair without LTO measured 17.13 ns versus 8.13 shared. A second 15-run check gave 17.04 versus 8.08. The normalized pair and forwarder assembly matched apart from address placement. The cause remains unresolved. Avoid applying these annotations blindly at opaque boundaries.
5. Favor a bounded inlining experiment when the caller can see the chain. Retain the ordinary path for opaque calls. Fixed slots merit a narrower use where they remove residual alignment or stack work. Evaluate V4 for ordinary split visibility before changing the private calling convention in V5. A forwarding summary would only establish a result for the proven subset. Preserve a separate general descriptor benchmark.
