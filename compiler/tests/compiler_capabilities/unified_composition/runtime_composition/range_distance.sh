#!/usr/bin/env bash
# Run after byte_text_bench.py, passing the same output directory.
set -euo pipefail
out=$(realpath "$1")
qa=$(dirname "$0")
flags=(-O2 -std=c++23 -stdlib=libc++)
clang++ "${flags[@]}" -fno-builtin-memmove "$qa/range_distance.cpp" -o "$out/distance"
taskset -c 6 "$out/distance" >"$out/distance.csv"
for arm in cpp llvm hand; do
    inputs=("$out/${arm}run.o" "$out/$arm/ops.o" build/clang/libscpp_{llvm_support,json,runtime}.a)
    clang++ "${flags[@]}" -fuse-ld=lld -Wl,--wrap=memmove "$qa/range_trace.cpp" "${inputs[@]}" -o "$out/$arm/trace"
    "$out/$arm/trace" >/dev/null 2>"$out/$arm/trace.log"
    clang++ "${flags[@]}" -fuse-ld=lld -DPAD_SOURCE -Wl,--wrap=_Znwm "$qa/range_trace.cpp" "${inputs[@]}" -o "$out/$arm/padded"
    for exe in run padded; do
        for i in {1..21}; do taskset -c 6 "$out/$arm/$exe" |sed -n '57p'; done |sort -n >"$out/$arm/$exe.samples"
        echo "$arm,$exe,$(sed -n '11p' "$out/$arm/$exe.samples")"
    done
    head -1 "$out/$arm/trace.log"
done
