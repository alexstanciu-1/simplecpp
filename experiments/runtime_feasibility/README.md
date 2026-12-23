# Runtime feasibility experiment

Run from the checkout root on dev002 with Clang 18, libc++, the LLVM 18 tools and PHP 8.5. Use disposable absolute paths under the home directory. Build the production runtime and compiler bindings using the root presets first.

```bash
set -e
cmake --preset default
cmake --build --preset default --target scpp_runtime scpp_llvm_support -j12
work=$(mktemp -d "$HOME/tmp/g40-bench.XXXXXXXX")
src=experiments/runtime_feasibility
for mode in cpp llvm; do
    php runtime_next/string/package.php publish-collections "$work/$mode" "$mode" runtime_next/string/src runtime_next/string/provider.json
done
bash "$src/build.sh" "$work/out" production
bash "$src/build.sh" "$work/out" manual
for arm in cpp ll; do
    sdk="$work/cpp"
    if [[ $arm = ll ]]; then sdk="$work/llvm"; fi
    bash "$src/build.sh" "$work/out" "$arm" "$sdk"
    bash "$src/visibility.sh" "$work/out" "$arm" "$sdk"
done
taskset -c 6 python3 "$src/measure.py" "$work/out"
bash "$src/check.sh" "$work/sanitized"
```

The generated files and raw samples stay outside Git. See [measurements and limitations](../../specs/planning/unified_generics/runtime_g40.md). Each arm retains its optimized LLVM IR, object disassembly, allocation counts and time executable. The visible arms use the publication build tree as an experimental source of bodies. LLVM 18 may report an empty data layout on generated IR when linking to the host C++ module. All objects in the experiment target the same host.

The driver calls the emitted workload from another translation unit. The C++ main is renamed at compile time. LLVM uses its existing external symbol. No application source is rewritten after emission. The benchmark supplies the missing checked byte-slice subset in a separate include directory and uses the matching generated call ABI for LLVM. The exception test injects a failure on the second slice after the first heap-backed field is live. CHECK_ONLY runs each other valid workload once after warmup. Sanitizer runs mark emitted application IR for AddressSanitizer before compiling and check for instrumentation. C++ support uses ASan and UBSan.

## G4.1 qualification

Use fresh output paths. After publishing both collections SDKs above, run the following from the checkout root. Run each timing step alone on dev002.

```bash
tests=compiler/tests/compiler_capabilities
php "$tests/runtime_reader_capture.php" "$work/capture"
php "$tests/runtime_byte_views.php" "$work/bytes"
for mode in cpp llvm; do
    python3 "$tests/runtime_visibility/check.py" "$work/$mode" "$work/profiles-$mode"
    python3 "$tests/runtime_visibility/slice.py" "$work/$mode" "$work/slice-$mode"
done
bash "$src/checkpoint.sh" "$work/checkpoint" "$work/profiles-llvm"
bash "$src/qualify.sh" "$work/qualified" "$work/cpp" "$work/llvm"
taskset -c 6 python3 "$src/inspect.py" "$work/qualified" "$work/cpp" "$work/llvm"
bash "$src/check.sh" "$work/checked"
```

The benchmark host grants private operations only to its own assembled runtime fixture. The view arms replace the matching functions, preserving the dispatcher and untouched controls. The isolated LLVM driver supplies the slice adapter. The ordinary installed consumer in slice.py exercises compiler-generated adapters. The injected-failure run deliberately interposes the experiment header. Release qualification and private bounds tests use the published header.

## G4.2 managed delivery

Keep the G4.1 installed collections SDKs under old-cpp and old-llvm. Publish
the new compiler's SDKs under new-cpp and new-llvm. The new compiler reads
both publications. Run from the repository root on dev002, with absolute
paths for work and the SDKs. Use an isolated CPU for each timing run.

```bash
src=experiments/runtime_feasibility
for arm in cpp ll; do
    mode=cpp
    if [[ $arm = ll ]]; then mode=llvm; fi
    for entry in original:0:old baseline:1:old transfer:0:new viewtransfer:1:new output:2:new; do
        IFS=: read -r name variant sdk <<< "$entry"
        DELIVERY=1 BYTE_VIEWS=$variant bash "$src/build.sh" "$work/$name" "$arm" "$work/$sdk-$mode"
    done
done
taskset -c 6 python3 "$src/delivery.py" "$work" {original,baseline,transfer,viewtransfer,output}/{cpp,ll}
BYTE_VIEWS=2 bash "$src/qualify.sh" "$work/qualified" "$work/new-cpp" "$work/new-llvm"
bash "$src/check.sh" "$work/checked"
```

Kind 2 uses an owned slice in the output variant. Kind 8 uses range append and
explicit transfer. Kind 4 uses a contiguous slice where possible and bulk
appends for disjoint quoted runs. The sanitizer builds interpose the test slice
header to fail after a live heap field. They inspect every produced field
length and byte for selected cases independently of the timed checksum.

## G4.4 field construction

Use two directories under the disposable work directory. Publish the G4.3
SDKs as `$work/sdk-cpp` and `$work/sdk-llvm`, then publish the current SDKs
as `$work/fresh/sdk-cpp` and `$work/fresh/sdk-llvm`. The client compiler can
consume both publications. The old profile retains ordinary append. The new
profile permits a checked spare-slot construction. The production and manual
arms keep their original string. The sdk and sdk-move arms use the indicated
SDK string with the same handwritten algorithm and libc++ vector. Build
everything before timing on an isolated core.

```bash
src=experiments/runtime_feasibility
bash "$src/fields.sh" "$work" references current small estimate exact
bash "$src/fields.sh" "$work/fresh" current exact sample quoted
bash "$src/field_counts.sh" "$work" current exact
bash "$src/field_counts.sh" "$work/fresh" current exact sample quoted
for target in cpp llvm; do
    pkg="$work/sdk-$target/$(cat "$work/sdk-$target/current")"
    clang++ -O2 -std=c++23 -stdlib=libc++ -I"$pkg" "$src/phases.cpp" \
        "$pkg/libscpp_llvm_support.a" "$pkg/provider.a" -o "$work/$target/phases"
done
taskset -c 6 python3 "$src/measure.py" "$work" production manual {cpp,llvm}/{sdk,sdk-move} \
    {current,small,estimate,exact}/{cpp,ll}
cp "$work/results.csv" "$work/policy.csv"
cp "$work/samples.csv" "$work/policy-samples.csv"
taskset -c 6 python3 "$src/measure.py" "$work" production manual {cpp,llvm}/{sdk,sdk-move} \
    {current,exact,fresh/current,fresh/exact,fresh/sample,fresh/quoted}/{cpp,ll}
for target in cpp llvm; do
    for i in {1..5}; do taskset -c 6 "$work/$target/phases"; done > "$work/$target/phase.csv"
done
FIELD_POLICY=sample bash "$src/check.sh" "$work/san"
FIELD_POLICY=quoted bash "$src/check.sh" "$work/san-quoted"
```

Kind 1 counts commas, kind 2 splits and kind 4 parses one CSV record.
The additional inputs cover delimiter-only data, long sparse data and a
single quoted field with internal commas. The sampled count stops if the
first 64 bytes contain no separator outside quotes. The quoted variant
also handles contiguous quoted runs before initializing scratch storage.
Transfer counters use separate executables. The phase probe uses predecoded
fields and preallocated slots to separate construction from destruction.
It reports the median of 1,001 passes in nanoseconds.

For the first-separator sensitivity test, also build and check the following
after preserving the primary samples.

```bash
cp "$work/results.csv" "$work/primary.csv"
cp "$work/samples.csv" "$work/primary-samples.csv"
bash "$src/fields.sh" "$work/fresh" first
bash "$src/field_counts.sh" "$work/fresh" first
FIELD_POLICY=first bash "$src/check.sh" "$work/san-first"
taskset -c 6 python3 "$src/measure.py" "$work" production manual cpp/sdk llvm/sdk \
    {current,fresh/quoted,fresh/first}/{cpp,ll}
```

## G4.5 installed split and CSV

Build production and publish collections SDKs under `$work/sdk-cpp` and
`$work/sdk-llvm` as above. The installed arm compiles an ordinary application
without byte-view authorization. It calls the installed library through the
public PHP surface and uses the same checksum as the quoted G4.4 experiment.
The native oracle compares length-prefixed output, independently of timing.

```bash
src=experiments/runtime_feasibility
tests=compiler/tests/compiler_capabilities/standard_collections
bash "$src/check.sh" "$work/san"
python3 -B "$tests/fields.py" "$work"
python3 -B "$tests/fields.py" "$work" --sanitize --libcxxabi-workaround
bash "$src/fields_oracle.sh" "$work"
bash "$src/fields.sh" "$work" references quoted installed
taskset -c 6 python3 "$src/measure.py" "$work" production manual cpp/sdk llvm/sdk \
    quoted/cpp quoted/ll installed/cpp installed/ll
```

Omit `--libcxxabi-workaround` outside the affected dev002 toolchain. It
disables allocation family mismatch detection only for instrumented cases
expected to throw ValueError. On dev002 even a library invalid_argument
message allocated via operator new can be released with free by libc++abi.
The separate count executable observes ordinary operator new requests.
The installed arm omits the unrelated comma-count control. Each SDK work
directory contains `fields-MODE/fields.o` for disassembly and the private
producer input to Clang in `fields.cpp` or `fields.ll`.
