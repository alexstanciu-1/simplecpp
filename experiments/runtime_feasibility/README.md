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
