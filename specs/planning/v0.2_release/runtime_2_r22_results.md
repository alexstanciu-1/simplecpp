# R2-2 synchronous returns and cleanup

Doc Status: planning

[Contract](../../native_abi.md#runtime-2-synchronous-returns-r2-2) · [Original audit](runtime_2_failure_audit.md) · [Runner](../../../runtime_2/README.md) · [Timings and quartiles](../benchmarks/runtime_2_returns/r22.csv)

## Scope and checkpoints

1. The Linux x86-64 ABI fingerprint includes the four-tag revision, service catalog, diagnostic codes and matched allocation roles. Both declarations and call sites use Llvm2_Return. Only the physical implementation packs the aggregate or encodes failure tags. The standalone compiler catalog still omits optional vectors. Two field routines stopped eagerly resolving missing singleton classes.
2. **Checkpoint 1 passed.** Direct payloads and references use a pair, void returns a word. Normalized floating values keep the existing i64 transport. A guard-free relay forwarded the first failure without executing a later effect. Direct source and installed provider consumers agreed. Re-sealed stale target and value ABI manifests failed before linking. An edited provider changed output from 17 to 18. Removing the export preserved the previous executable and restoring it produced the same bytes as a clean consumer build. A two-source edit compiled 2, 0, 1 objects on cold, unchanged and changed builds.
3. **Checkpoint 2 passed.** The private strong reference pilot uses a 16-byte count, completion flag and release callback header, with LLVM computing allocation size and projections from the qualified field layout. A callee returns a shared handle via an indirect destination, publishing only on success. A pending transfer retains before cleanup. Rollback uses the same final release with the authored destructor disarmed. The Guard trace was 7. Constructor traces were 1, 21 and 921. A second layout with reordered children and a floating field printed 12. Injecting allocation failure for the parent and each child printed nothing, nothing and 1 respectively. Failed replacement preserved the old value. The physical probe created a real managed object through the compiler-generated factory, then injected a test provider for tags 01 and 10. Forwarding, consumption, ordinary discard and replacement of a pending throw each released exactly once.
4. **Final replay passed.** Normal, nested and superseding finalizers, delayed return cancellation, loop transfers and fatal destructor failure used the shared cleanup edges. A reduced catalog explicitly offers protected exits. Typed catches and throws require the unavailable exceptions service and produce source diagnostics.

## Verification

A focused local WSL compile, link and execution took 0.43–0.63 s for four small fixtures in a staged compiler. This is a feasibility observation. The final dev002 isolated run took 21.43 s for 56 build attempts including seven expected rejections, 48 application executions and one library publication. The runner also rebuilt all 18 grouped R2-2 fixtures and eight injected variants with Clang 18.1.3, explicit LLVM sanitize_address attributes, ASan and leak detection. The undefined-behavior runtime was linked but pre-emitted IR does not get frontend UBSan checks. The intentional fatal destructor exit skips process teardown.

The production-style test builds used Clang -O1 on LLVM IR and system C startup. The dependency check inspected 41 object/archive paths. Only authored function references and malloc, free, write, dprintf and _Exit appeared. Programs depended only on libc.so.6. No C++ source, C++ runtime, helper archive or native unwind personality was used. This is the isolated target suite, not a full reference SDK replay.

## Return test experiment

Run the [LLVM generator](../../../experiments/runtime_2_returns/probe.py) in a fresh directory with
`taskset -c 7 python3 probe.py --tags --merge`. Same synthetic workload method as [the earlier comparison](../benchmarks/runtime_2_returns/README.md). Clang 18.1.3 -O2, Linux x86-64, CPU 7, no LTO. 216 oracle checks and 2,430 timed samples. Columns show median ns per iteration without injected failures.

| Case | Previous high bit | Four tags, always test bit 0 | Four tags, test zero when equivalent |
|---|---:|---:|---:|
| Split scalar | 1.324 | 1.320 | 1.323 |
| Split managed | 1.325 | 1.320 | 1.328 |
| Split eight calls | 7.513 | 8.179 | 8.160 |
| Visible eight calls | 0.466 | 1.887 | 0.457 |
| Visible scalar | 0.359 | 0.360 | 0.357 |
| Visible result | 0.763 | 0.937 | 0.937 |
| Visible nullable result | 0.783 | 0.996 | 0.990 |

The low-bit probe left repeated selects and masks in the inlined chain. Zero testing where the only ordinary state is zero enabled vectorization and a single addition of 28. Compact results retain the bit test and incur model-specific packing and decoding costs. Split .text sizes were 1,886 / 1,960 / 1,848 bytes, visible 2,178 / 2,160 / 2,210. These are isolated synthetic shared objects. No universal speedup is inferred. The split chain and compact carriers deserve later profiling.

The actual emitted eight-call division fixture independently reduced from 45 to 17 optimized IR lines locally. The dev002 opt-18 verifier showed one zero check, division, addition of 28 and one aggregate pack. Clang returned diagnostic 23 in EDX with a zero payload on failure. GNU size reported 1,780 text, 592 data and 8 BSS bytes for the -O1 fixture.

## Boundaries

General authored Exception construction, matching, full result source bindings, weak and polymorphic ownership, non-word fields, arbitrary record delivery, suspension and foreign callback propagation remain unqualified. The four-tag probe tests physical transport independently of those future features. No reference provider or production default changed. The emitter still uses internal release routines and a private strong-only header. This is not a decision on long-term ownership layout.

The first dev002 directory request encountered an automatic permission-review timeout. The single retry succeeded. No sustained benchmark ran locally.
