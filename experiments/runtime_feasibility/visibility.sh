#!/usr/bin/env bash
# Experiment. Expose only real checked size/read definitions and their dependencies.
set -euo pipefail
src=experiments/runtime_feasibility
work=$(realpath "$1")
arm=$2
sdk=$3
pkg=$(realpath "$sdk/$(cat "$sdk/current")")
out="$work/$arm-visible"
mkdir -p "$out"
defs=(-DAUTHORED)
flags=(-std=c++23 -stdlib=libc++ -O2 -Wno-unused-command-line-argument -Wno-override-module
    -I"$src/include" -I"$pkg" -Iruntime_next/string -Icompiler/05_backend/native
    -Iruntime/generated/private -Iruntime/generated/public -Iruntime/src)
if [[ $arm = ll ]];then
    defs+=(-DLLVM)
    lib="$sdk/work/library-llvm"
    clang++ "${flags[@]}" -c -emit-llvm runtime_next/string/llvm_client.cpp -o "$out/client.bc"
    extras=("$out/client.bc" "$lib/storage.ll")
    names=(--func=scpp_string_size --func=scpp_string_at)
else
    lib="$sdk/work/library-cpp"
    extras=()
    names=(--func=sdk_text_size --func=sdk_text_read)
fi
clang++ "${flags[@]}" -c -emit-llvm "$lib/provider.cpp" -o "$out/provider.bc"
llvm-link-18 "$out/provider.bc" "${extras[@]}" -o "$out/full.bc"
llvm-extract-18 --recursive --rglob='^([.]str|literal[.])' "${names[@]}" "$out/full.bc" -o "$out/ops.bc"
if [[ $arm = ll ]]; then
    file="$work/$arm/unit0.ll"
else
    file="$out/base.bc"
    clang++ "${flags[@]}" -Dmain=app_main -c -emit-llvm "$work/$arm/unit0.cpp" -o "$file"
fi
llvm-link-18 --internalize "$file" "$out/ops.bc" -o "$out/joined.bc"
clang++ -O2 -S -emit-llvm "$out/joined.bc" -o "$out/optimized.ll"
clang++ -O2 -c "$out/joined.bc" -o "$out/unit.o"
objdump -drC "$out/unit.o" >"$out/unit.asm"
for mode in time count;do
    if [[ $mode = count ]];then defs+=(-DCOUNT);fi
    clang++ "${flags[@]}" "${defs[@]}" "$src/driver.cpp" "$out/unit.o" -Wl,--start-group "$pkg"/collections/*/*.a "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a -Wl,--end-group -o "$out/$mode"
    CHECK_ONLY=1 "$out/$mode" >"$out/$mode.csv"
done
diff "$work/$arm/count.csv" "$out/count.csv"
