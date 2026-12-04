# Function assets and resident LLVM on dev002

A function can be an independently reusable native object. The compiler can give a method that reads fields the record definition and give a caller that only passes the receiver the method declaration. The 16-field fixture exercises this distinction directly. The second benchmark applies the same object granularity to the existing 800,169-byte hotel inventory CLI. It keeps the production PHP frontend and partitions its published IR in an experimental driver. The normal compiler commands retain their existing behavior.

## Stage 3 edit-to-executable latency

Median wall milliseconds across three runs per configuration on dev002, LLVM 18, x86-64 PIC, O2, warm OS caches and a prebuilt runtime. Pool startup precedes these timings. Cold means empty project output and object caches. Parallel work is capped at 21 tasks on 32 available logical CPUs. Split, native compilation, packing and final linking run in successive phases. The LLD configuration passes `--threads=21`. Concurrent task count measures work in flight, not CPU utilization.

| Revision | Objects compiled, unit / asset | Unit + LLD | Asset + LLD | Asset + cached packs + LLD |
|---|---:|---:|---:|---:|
| Cold | 457 / 2,297 | 2,278 | 2,723 | 2,776 |
| One supplier rate | 1 / 1 | 132 | 178 | 148 |
| Five files, about 30 changed lines each | 5 / 11 | 156 | 209 | 174 |
| Add a field to NightlyStock | 1 / 7 | 705 | 770 | 713 |
| Restart and audit | 0 / 0 | 186 | 441 | 440 |
| Remove one cached object and repair | 1 / 1 | 182 | 487 | 457 |

| One-rate edit, ms | PHP through IR publication | Inventory and partition | LLVM to object | Pack | Final link |
|---|---:|---:|---:|---:|---:|
| Source unit | 47.0 | 4.4 | 16.1 | – | 62.2 |
| Function | 46.3 | 7.9 | 5.0 | – | 108.2 |
| Function, packed | 47.3 | 9.3 | 6.7 | 11.3 | 64.8 |

A pack is a relocatable object made by `ld -r` from the cached objects of one source unit. Only changed packs need regeneration. The final linker consumes 457 inputs again. Phase medians need not sum to the median total. With the system GNU linker, the same observed edit took 195 ms for the unit, 384 ms for loose function objects and 208 ms for packs. Checking every cached input and object on every edit raised the loose-function GNU result to 704 ms.

The Stage 3 case uses its existing record accessors. The layout edit therefore exercises the backend's existing layout encapsulation. PHP publication alone took 610–629 ms across the LLD modes on that edit. At restart the driver starts a new PHP compiler, reads the persisted inventory and verifies file digests. The native workers remain available. Resident targeted checking assumes private outputs and source-change notification. The repair case explicitly requests a cache audit. This research cache is scoped to one target, set of flags and toolchain. A production cache also needs their fingerprints, durable atomic output publication and deletion handling.

For every revision the harness executes the default scenario, three quote paths and a booking/amendment/cancellation batch. The rate edit increased the expected seven-night quote by six. All five output digests match across granularities, linkers and cache strategies for each revision. The published asset total includes runtime support definitions and data. A layout change brought the final inventory to 2,298.

## Direct layout and signature dependencies

The synthetic invoice fixture contains 12 suppliers, 144 pricing rules, 12 receiver methods, 12 aggregators and one checkout. Each rule accepts an integer. Each method reads three fields by offset. An aggregator declares its callees and passes the receiver pointer. The checkout allocates and initializes the record. See `fixture.py` for the emitted definitions and the separate arithmetic oracle.

| Synthetic edit | Unit / function objects compiled | Unit LLVM, ms | Function LLVM, ms |
|---|---:|---:|---:|
| Cold | 13 / 169 | 21.76 | 27.44 |
| One rule | 1 / 1 | 16.10 | 2.29 |
| Five rules in different suppliers | 5 / 5 | 22.65 | 2.64 |
| Append a field | 13 / 13 | 23.41 | 8.14 |
| Swap two same-typed fields | 6 / 6 | 17.25 | 7.14 |
| Add an argument and update the caller | 1 / 2 | 14.50 | 2.81 |

These are five-run medians with persistent workers. A field append rebuilt the checkout and all 12 field-reading methods. The other 156 function objects were reused. Swapping two i64 fields left the LLVM type spelling identical but changed the IR of the functions using the affected indices. A frontend must track resolved field uses as well as type text. Per-asset content comparison can then suppress object work when regenerated IR is identical.

Twenty-one concurrent backend requests were observed on cold function builds. A fresh Clang process per function took 311 ms for cold object compilation and 21.7 ms for the one-rule edit. Each resident worker instead retains its LLVM target machine and receives multiple IR paths over a pipe. The 512-invoice synthetic batch on the active runner took about 0.9 ms with function objects and 0.2 ms with unit objects, including the control request. Its small pricing rules benefit from within-module optimization. Build granularity affects execution time too.

## Running without executable startup

The LLVM ORC runner installs cached objects into a fresh JITDylib for each generation. The synthetic fixture calls the resolved entry point in process. On the one-rule edit, median emission through first verified result was 9.0 ms with ORC versus 45.4 ms with the system linker and a fresh executable. Rejected IR and a generation missing the entry point preserved the previous fixture result.

For the real Stage 3 CLI the resident parent loads the generation and forks a child for each invocation to isolate globals and exit handling. There is no exec in this path. The probe verifies exception unwinding through a JIT frame. Across three runs per mode, the runner switched from the original generation to an edited rate and back. The default CLI, quote (delta 600) and batch stdout matched native executions byte for byte.

| Stage 3 post-layout inputs | Load generation, ms | Quote, resident fork / native exec, ms | Batch, resident fork / native exec, ms |
|---|---:|---:|---:|
| 457 unit objects | 57.8 | 7.1 / 1.4 | 28.7 / 23.6 |
| 2,298 function/support objects | 157.1 | 28.1 / 1.6 | 45.6 / 23.7 |
| 457 packs of function objects | 57.1 | 7.3 / 1.4 | 29.8 / 23.8 |

These load times start with objects already compiled. The prototype reloads a complete generation. Replacing single functions while retaining callers and live application state would require a separate indirection and lifetime design.

## Reproduction

Run sustained benchmarks on dev002. Use a checkout containing the Stage 3 sample, PHP 8.5, Clang and LLVM development tools 18, LLD 18, GNU ld, and the project's matching native layout facts and prebuilt runtime in `build/clang`. Use the host SDK's libc++ library search path for application links if required. Compile the LLVM tools against the system LLVM SDK's C++ ABI. Use a fresh writable directory for each run. From this experiment directory:

```bash
repo=$(git rev-parse --show-toplevel)
work=$(mktemp -d)
cp invoice_runner.cpp "$work/"
clang++-18 worker.cpp $(llvm-config-18 --cxxflags --ldflags --libs all --system-libs) -std=c++20 -O2 -o "$work/worker"
clang++-18 split.cpp $(llvm-config-18 --cxxflags --ldflags --libs all --system-libs) -std=c++20 -O2 -o "$work/split"
python3 run.py "$work/fixture"
python3 stage3.py "$repo" "$work/audit"
python3 stage3.py "$repo" "$work/observed" --observed
python3 stage3.py "$repo" "$work/packed" --observed --packed
python3 stage3.py "$repo" "$work/lld" --observed --linker lld
python3 stage3.py "$repo" "$work/lld-packed" --observed --packed --linker lld
python3 runner_bench.py "$repo" "$work"
```

The Stage 3 splitter keeps one externally visible root per asset and traces its private dependencies. It rejects shared private identity that would be unsafe to duplicate. The focused fixture generates assets directly. The measured Stage 3 harness uses a splitter to avoid changing production lowering. The frontend still publishes changed source units first. The harness covers the Stage 3 IR subset and tested edits.

Individual trials, phase measurements and output digests are in `dev002-results.json.gz`. Times are in milliseconds. Use `gzip -dc dev002-results.json.gz | jq 'keys'` to see the run groups.

## Split a source unit on its first edit

The follow-up benchmark starts from the retained Stage 3 executable and 457 source-unit objects. It keeps an initial IR digest for each of the airport-retreat supplier's five definitions. The first changed digest identifies the function to compile independently. At that point the driver merges the other four definitions with llvm-link and optimizes them together into a remainder object. It compiles the changed function in parallel with that remainder. This regenerates any siblings that could have inlined the original body. Subsequent edits compile one function and link 456 untouched unit objects, the saved remainder and the new function. This experiment handles repeated edits to a single body with a stable ABI.

Median dev002 wall milliseconds at O2, warm compiler and LLVM workers, warm filesystem, prebuilt runtime and up to 21 linker threads. Four trials rotate the configuration order. Each trial alternates a supplier rate six times. The first edit has four observations per configuration and the repeat-edit median has twenty. Initializing the hybrid inventory for this supplier costs another 2.5–2.6 ms before the first timed edit. This focused driver already knows the affected unit, so its wall times exclude the general project-wide object-cache bookkeeping of the preceding benchmark.

| Linker and compilation strategy | First edit total | Repeat PHP publication | Repeat partition | Repeat LLVM | Repeat final link | Repeat total |
|---|---:|---:|---:|---:|---:|---:|
| LLD 18, whole unit | 126.7 | 42.8 | 0.0 | 19.1 | 58.5 | 119.9 |
| LLD 18, split on edit | 136.7 | 42.7 | 2.3 | 5.7 | 58.8 | 110.1 |
| mold 2.30, whole unit | 156.0 | 43.6 | 0.0 | 19.2 | 82.5 | 145.3 |
| mold 2.30, split on edit | 160.9 | 43.0 | 2.4 | 5.7 | 82.2 | 133.7 |

Each of the 96 edits checked the quote, default scenario, unknown-supplier path and batch against expected outputs. The quote alternated by 600, and all repeat edits verified the remainder's digest. The main mold runs used --no-fork. A separate 12-run rotating link-only comparison on the same 458 inputs measured 58.4 ms for LLD, 79.7 ms for default mold and 81.2 ms for mold with --no-fork. These are full executable links.

Upstream described incremental ELF linking as a design under exploration. The 3.0.0 release retained the 2.42.1 command-line interface. The installed dev002 version rejects --incremental. [Upstream roadmap](https://github.com/rui314/mold/releases/tag/v2.42.1) · [3.0.0 release notes](https://github.com/rui314/mold/releases/tag/v3.0.0)

To reproduce after the observed Stage 3 run above, install the matching LLVM 18 tools (including llvm-link) and mold, then run `python3 hybrid.py "$repo" "$work"`. Results from this run are in `hybrid-dev002.json.gz`.
