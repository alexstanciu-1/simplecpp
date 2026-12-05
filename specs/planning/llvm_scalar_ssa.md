# Stage 4 scalar promotion on dev002

Doc Status: planning

Date: 2026-12-05

## Implementation and limits

[LLVM body emission](../../compiler/05_backend/llvm_try1/string_body.php) now lets an integer consumer request the native i64 from a declared call. Argument evaluation and cleanup still run in the original order. Reference results, runtime slots and other types retain their existing handling. An earlier operand is read before a later call can mutate it.

The companion change keeps native arithmetic results available to integer consumers and gives ordinary literal-initialized int64 locals in blocks containing tested or for loops an entry-block stack slot. Initialization still occurs at the original declaration, including on repeated entry into a nested scope. Direct assignments and increments use native stores. Printing snapshots the integer outside the slot. LLVM performs promotion and builds merge values at optimization time. An address passed to opaque code remains valid. Suspended, reference-returning, lambda and exception-region bodies are excluded from local selection. The pass does not attempt to promote every scalar, compound update or implicit binding.

No layout, call signature, C++ emission, runtime helper or language change. The LLVM publication identity includes the scalar mode. Normal builds use both changes. The previous invoice-specific plan stays opt-in. No experiment here uses the private record layout.

## Method

Use the configured dev002 lean build and the existing matching C++ Stage 4 execution fixture. The runs compare ordinary lowering (off), native call results (calls), promotable locals and arithmetic results (locals), both changes (both), and both plus the previous typed invoice plan (combined). Clang is an execution and IR reference using the existing C++ executable. The compile comparison is between direct LLVM modes.

Fresh application outputs for three rotating build rounds per mode. Prebuilt runtime, warm filesystem caches, -O2, resident LLVM workers capped at eight. Execution is measured after all builds with startup included, in 31 shuffled rounds after warmup. All three workloads check exact output. Cycles runs 30,000 bookings. Audit checks 937 supplier rows. Times below are milliseconds. Phase medians are separate observations and exclude some driver work. Peak RSS is per process in MiB, not an aggregate across workers. PHP and worker values are the largest observed process high-water marks. Executable RSS is from one separate booking run.

## Optimized IR

The [saved caller IR and counts](../../tests/on_demand/llvm_quantity_plan/evidence/scalars/) cover the loop's strongly connected blocks. Static sites exclude LLVM intrinsics, unwind-only blocks and callees. In both.loop.ll.gz, lines 207–208 carry the sum and counter, lines 250–256 copy and stage the owner and request, then add the call result directly. Lines 287–291 increment and test the counter. Clang also has two loop-carried i64 values. It uses a stack request and byval argument, whereas direct lowering preserves the existing opaque record ABI. The combined and both caller inputs are identical.

## Reproduction

```sh
q=tests/on_demand/llvm_quantity_plan
export CPP_EXECUTION_BUILD=/path/to/stage4/execution/cpp
python3 -B "$q/run.py" /tmp/ssa-trial 3 scalars
python3 -B "$q/loop.py" /tmp/ssa-trial "$CPP_EXECUTION_BUILD"
python3 -B "$q/scalar_report.py" /tmp/ssa-trial
ctest --preset default -R compiler_llvm_scalar_loop
```

Set SCPP_LLVM_SCALARS to off, calls, locals or both before starting a compiler session. Combined additionally sets SCPP_LLVM_QUANTITY_PLAN to typed.

## Execution and optimized booking loop

| Mode | Cycles | Audit | Startup | i64 phis | Call sites | Integer slots | Marks | Releases |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| off | 92.24 | 14.72 | 0.96 | 0 | 86 | 11 | 19 | 21 |
| calls | 88.22 | 10.91 | 0.97 | 0 | 83 | 8 | 19 | 21 |
| locals | 87.27 | 13.49 | 0.98 | 2 | 75 | 6 | 18 | 20 |
| both | 83.64 | 10.17 | 0.98 | 2 | 72 | 3 | 18 | 20 |
| combined | 83.66 | 10.17 | 0.97 | 2 | 72 | 3 | 18 | 20 |
| clang | 11.08 | 1.73 | 0.91 | 2 | 29 | 0 | 0 | 0 |

## Build phase medians

| Build | Mode | Frontend | Prepare | Emit | Objects | Link | Total |
| --- | --- | --- | --- | --- | --- | --- | --- |
| cold | off | 7124.7 | 1767.4 | 724.5 | 1905.9 | 229.4 | 12294.7 |
| cold | calls | 7159.9 | 1771.6 | 740.4 | 1865.1 | 230.1 | 12324.0 |
| cold | locals | 7143.9 | 1856.8 | 759.8 | 1912.3 | 241.3 | 12566.6 |
| cold | both | 7192.5 | 1809.2 | 755.1 | 1903.6 | 262.1 | 12429.8 |
| cold | combined | 7106.2 | 1786.4 | 751.9 | 1873.6 | 225.4 | 12329.8 |
| caller | off | 29.7 | 110.3 | 1.7 | 23.6 | 228.2 | 516.4 |
| caller | calls | 30.7 | 111.7 | 1.7 | 23.3 | 213.9 | 506.2 |
| caller | locals | 30.3 | 110.5 | 1.6 | 23.0 | 220.6 | 500.4 |
| caller | both | 31.1 | 110.4 | 1.6 | 22.8 | 229.4 | 521.7 |
| caller | combined | 30.1 | 108.6 | 1.6 | 22.3 | 229.9 | 511.3 |
| body | off | 52.3 | 192.1 | 2.2 | 7.8 | 226.4 | 594.8 |
| body | calls | 49.7 | 185.9 | 2.2 | 7.8 | 226.2 | 598.7 |
| body | locals | 50.0 | 190.2 | 2.2 | 7.9 | 224.3 | 601.6 |
| body | both | 49.5 | 190.7 | 2.2 | 8.0 | 231.7 | 603.0 |
| body | combined | 49.2 | 191.1 | 2.1 | 5.8 | 215.1 | 574.6 |
| layout | off | 29.3 | 184.2 | 2.2 | 8.1 | 222.9 | 567.8 |
| layout | calls | 28.9 | 184.4 | 2.3 | 8.3 | 214.4 | 547.5 |
| layout | locals | 30.2 | 200.5 | 2.3 | 12.2 | 220.7 | 586.7 |
| layout | both | 29.7 | 187.2 | 2.3 | 8.4 | 218.8 | 570.2 |
| layout | combined | 28.3 | 184.8 | 2.1 | 6.2 | 218.1 | 557.6 |
| restart | off | 301.1 | 24.7 | 0.6 | 22.0 | 214.2 | 933.6 |
| restart | calls | 303.2 | 25.4 | 0.6 | 25.7 | 223.6 | 967.9 |
| restart | locals | 303.3 | 27.7 | 0.7 | 19.8 | 231.7 | 981.2 |
| restart | both | 293.8 | 20.9 | 0.6 | 22.5 | 224.0 | 961.7 |
| restart | combined | 287.5 | 20.3 | 0.5 | 17.4 | 217.3 | 927.0 |
| noop | off | 49.5 | 0 | 0 | 0 | 0 | 141.3 |
| noop | calls | 48.8 | 0 | 0 | 0 | 0 | 142.1 |
| noop | locals | 49.8 | 0 | 0 | 0 | 0 | 169.9 |
| noop | both | 49.5 | 0 | 0 | 0 | 0 | 130.4 |
| noop | combined | 49.0 | 0 | 0 | 0 | 0 | 133.9 |

## Memory and cold build ranges

| Mode | PHP | Largest worker | Booking process | Cold range (ms) |
| --- | --- | --- | --- | --- |
| off | 322.2 | 62.8 | 4.25 | 12169–12407 |
| calls | 319.3 | 63.2 | 4.0 | 12040–12329 |
| locals | 322.2 | 62.8 | 4.0 | 12379–15847 |
| both | 319.6 | 63.0 | 4.25 | 12310–28577 |
| combined | 324.1 | 62.8 | 4.25 | 12111–12350 |
| clang | – | – | 3.5 | – |

## Interpretation

Both changes together reduced the median booking duration by 9.3% and supplier audit duration by 30.9%. The median of the paired percentage reductions for bookings was 8.45% (95% within-series percentile bootstrap interval 6.2–10.0%, 5,000 resamples of rounds, seed 314). The combined invoice plan did not show an additional booking benefit in this series. The provider body did change from 701 to 245 machine-code bytes, checked with nm -S. These measurements use the same invocation order and host across modes. Avoid comparing absolute durations with previous days.

LLVM object time was essentially unchanged. One cold run in both mode took 28.58 s. Compilation and peak memory show no convincing improvement. Across all 15 sequences the cold build compiled 988 objects with eight concurrent jobs. Changing the iteration count to 29,999 or restoring it prepared one body and rebuilt only main. Changing the provider's success result to 2, adding a leading integer field and reverting those edits prepared three bodies and rebuilt only invoice_write. The restarted body edit prepared one body and rebuilt the same provider. Each edit linked once. The subsequent no-op prepared zero bodies, rebuilt zero objects and skipped linking.

The permanent regression checks nested initialization, continue and break, mutation through a reference parameter after a left-hand snapshot, lazy evaluation, a reference return, a restarted edit, provider deletion with preservation of the last executable, recovery and no-op. The IR probe asserts loop promotion and direct consumption of the quantity result.

The remaining loop contains 18 marks and 20 releases. Two consecutive releases use the same mark near the backedge. A separate experiment could omit scopes proven to own no temporary and coalesce redundant releases, with failure and destructor-order checks. Static site counts alone do not establish where the remaining time goes.

The dev002 default preset passed 1,201 of 1,210 in 96.21 s. All nine failing names match the previous baseline. The new scalar regression passed in 1.06 s in isolation. PHP writing checks, lint, Python parsing and git diff --check passed.
