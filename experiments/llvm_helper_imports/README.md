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
