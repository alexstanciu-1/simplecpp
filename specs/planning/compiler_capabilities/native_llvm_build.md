# Goal II · Incremental LLVM native builds

Doc Status: planning

2026-12-17 · dev002 · baseline `7b5db1a6a` · [Graph audit](native_build_graph_plan.md) · [Host usage](../../../compiler/docs/native_build.md#llvm-native-builds)

## Review checkpoint

The eight implementation slices cover graph stages 4 and 5. C++ remains the default. No helper imports, thread pool or changes to source contracts or native calling conventions.

| Slice | Implemented boundary |
|---|---|
| 1. Context | [Clang qualification](../../../compiler/host/llvm_toolchain.php) uses compile options independently of linker selection. Check Linux x86-64, libc++, the entry width and supplied layout against the default SDK. |
| 2. Objects | Project-local key over IR digest, path, compiler/frontend component hashes, version, target, flags, layout and working directory. Separate object SHA-256 receipts detect loss or damage. |
| 3. Reference executor | [Plan before execution](../../../compiler/host/llvm_objects.php). Launch ordinary Clang per dirty unit in bounded groups. Drain siblings on failure and retain validated objects. |
| 4. Native companions | Ninja owns the object-only C++ graph, command changes and header dependencies. Snapshot verified outputs before linking. Skip Ninja without companions. |
| 5. SDK | CMake and the publisher read the [same nine-source list](../../../compiler/05_backend/emit_llvm/native/sources.txt). Reuse the prebuilt support archive and the module-selected runtime. |
| 6. Link | [The coordinator](../../../compiler/host/llvm_build.php) pins the emitted inventory and records ordered objects, explicit library bytes including duplicates, linker, qualification and options. Recheck library identities before committing a link. |
| 7. Publication | [The store](../../../compiler/host/llvm_store.php) stages an executable and record together. One symlink rename selects the generation. Reclaim under the writer lock, keeping current, previous and complete objects from the latest failed attempt. Successful retry clears that extra root. |
| 8. Proof | [Grouped tests](../../../compiler/tests/retention/llvm_native.py) cover clean comparison, failure and retry, object and executable repairs, removal, invalidation, locks, interruption and timing. |

Two decisions in the native coordinator illustrate the separation.

```php
$inputs = $tools->link_plan($ordered, $libraries);
$key = llvm_toolchain::key($inputs);
$link = !$store->runnable($key);
```

The object planner independently selects work.

```php
$this->planned[$path] = $output;
if (!$store->reuse($output)) $this->dirty[$path] = $output;
```

## Incremental equivalence

Each of PHP, C++ and JavaScript ran six fresh comparisons. Initial, unchanged, body edit, signature recovery and removal matched artifact digests, executable bytes and expected stdout. The invalid call failed both ways and retained the previous runnable. These 15 successes and three rejections extend [Goal I](incremental_llvm_emission.md) at the executable boundary. A separate generated C++ conversion companion matched a fresh build and retired after its last use.

The native tests repaired a missing and a damaged object independently without relinking identical bytes. A missing alias required no link. A missing binary required only linking. Optimization changes rebuilt every object, job-count changes reused everything and link option, archive order or content changes required only linking. A changed SDK layout was rejected. Broken IR, C++ header and library tests preserved the last executable. Failed-link retry compiled zero LLVM units. The suite checked exact generation and object membership, blocked publication under a shared native reader and killed a process group during linking before retry. This tests process interruption, not filesystem durability.

The manifest loader consumes prebuilt dependency artifacts. The external header test therefore injects a companion into a sealed test bundle at the native boundary. The generated binding and repeated archive tests go through actual project discovery. No new dependency source discovery was introduced. A separate two-unit `strace -f -e trace=execve` check observed only PHP on a warm pure build, PHP plus Ninja on a warm mixed build and two Clang driver invocations plus LLD after one pure IR edit. The latter includes the link driver. Cold qualification also launches Python and probe tools.

## Measurements

Run `CXX=clang++-18 python3 -Bu compiler/tests/retention/llvm_native.py --full` after the default SDK build. Eight new retained sessions, each with a fresh native directory, 64 scalar units, warm shared qualification and filesystem caches. Clang 18.1.3, O2/g0, libc++, eight jobs, LLD and section GC, prebuilt SDK and runtime, no PCH, LTO or external object cache. All binaries ran and their output was checked. Times are medians in milliseconds inside the retained call through publication, excluding process startup and subsequent execution checks. Columns are independent medians. The qualification column includes inventory verification and locking. The plan column includes companion checks and explicit input hashing.

| Change | IR compiled | Link | Overall | Native | Qualification | IR objects | Plan | Link and publication |
|---|---:|---|---:|---:|---:|---:|---:|---:|
| Initial | 64 | yes | 292.69 | 273.90 | 6.26 | 204.88 | 7.31 | 56.06 |
| Unchanged | 0 | no | 25.54 | 22.12 | 9.24 | 2.43 | 9.70 | 0.60 |
| Body edit | 1 | yes | 116.71 | 111.00 | 9.27 | 31.09 | 11.09 | 59.91 |
| Restore prior body | 0 | yes | 81.99 | 77.01 | 9.38 | 2.28 | 8.52 | 59.12 |
| Link option | 0 | yes | 82.82 | 80.29 | 9.22 | 2.23 | 8.74 | 62.73 |

Six warm one-shot CLI invocations including startup took a median 123.46 ms. A separate instrumented serial replay of the same 64 emitted units with function and data sections took 1898.20 ms native wall including 53.61 ms link. Nested cumulative Clang trace totals were 0 ms C++ frontend, 93.52 ms optimizer and 69.50 ms code generation passes for pure IR. These timers omit driver and other work. The replay has different concurrency and instrumentation and provides no like-for-like speedup estimate.

**Next review.** Repeated verification dominates unchanged builds. Measure safe digest reuse separately from worker throughput. A thread pool can address the initial 64 Clang launches. It cannot remove a required link or improve a no-op with no worker launches. Keep ordinary Clang as the reference for the same planned jobs. Include larger workloads before changing defaults.

## Regression checks

The final dev002 default preset at 24 jobs passed 954 of 979 in 89.82 seconds. The 25 failing names matched the saved Goal I baseline. The new native check passed in 2.27 seconds. The earlier LLVM emission check passed in 2.34 seconds in isolation after exceeding three seconds under load. The runtime archive matched the saved pre-build bytes. Local LLVM emission and build report checks passed. Touched PHP files passed syntax checks with the same 13 existing style findings and no additions. Line counts against Goal I pair replacement lines as changes and count CMake with tests.
