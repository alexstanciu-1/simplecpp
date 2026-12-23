# B1.1 native helper import experiment

See the [review and measurements](../../specs/planning/compiler_capabilities/physical_descriptor_b11.md).
Use a disposable build directory on dev002 with LLVM 18 development headers,
libclang-cpp 18.1, LLD, libc++, the configured Simple C++ SDK and the
root clang preset runtime archive. The worker targets x86_64-pc-linux-gnu.
Run from the checkout root. Do not run these scripts in the source directory.
They overwrite scratch files. Python assertions must be enabled.

```bash
export root="$PWD"
scratch=$(mktemp -d)
cp -a experiments/llvm_helper_imports/. "$scratch/"
cd "$scratch"
bash build.sh
taskset -c 7 python3 -u benchmark.py emit builds bench
taskset -c 7 python3 -u diagnose.py
taskset -c 7 python3 -u pieces.py llvm cpp cache
taskset -c 4-7 python3 -u pool.py
taskset -c 7 python3 -u pipeline.py
python3 verify.py
```

The timing harness writes builds.jsonl, runs.csv, disassembly, executables
and objects in scratch. The full arm exposes four support units. ThinLTO
requires -flto=thin at both compile and link. The C++ worker takes cc1
arguments qualified once by the driver for the homogeneous fixture.
The LLVM worker reads one request per line with mode, quoted input and
quoted output, then reports body count and four stage times in ms. Both
tools exit on error. Use trusted local fixtures with ordinary filenames.

The scripts are measurement tools. The in-memory cache models one build
session on one fixed installation. The declaration-only transform in
diagnose.py matches only the current emitter's function formatting.
A production implementation would emit declarations directly.

## Build-scoped worker comparison

See the [three-way review](../../specs/planning/compiler_capabilities/llvm_build_workers.md).
Use a new scratch directory prepared as above through `bash build.sh`. No
bitcode bundle is loaded. On the 16-core dev002 host, run the following
commands sequentially with Python 3.12 and Linux procfs available.

```bash
taskset -c 0-7 python3 -u batch.py setup timings
taskset -c 0-7 python3 -u batch_checks.py memory incremental
taskset -c 0-15 python3 -u batch_checks.py scaling
```

The timing script produces timings.jsonl in scratch. The incremental test
deliberately submits invalid IR and kills one of its own backend children
per arm. Diagnostics are expected. Successful retries print recovered.
The native executable accepts `--batch N` followed by one quoted input and
quoted temporary object path per line on stdin, terminated by EOF. Use only
trusted generated manifests with distinct output paths in this experiment.
