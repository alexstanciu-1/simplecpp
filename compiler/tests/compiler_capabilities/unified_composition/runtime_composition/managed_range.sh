#!/usr/bin/env bash
# Run in the B5 tree with the B4 root and a disposable output directory.
set -euo pipefail
qa=$(dirname "$0")
mkdir "$2"
for variant in b4 b5; do
    flags=(-I"$1/compiler/05_backend/native")
    if [[ $variant == b5 ]]; then flags=(-DATOMIC -Icompiler/05_backend/native); fi
    clang++ -O2 -std=c++23 -stdlib=libc++ "${flags[@]}" -Iruntime/generated/public "$qa/managed_range.cpp" \
        -Wl,--wrap=_Znwm build/clang/libscpp_{llvm_support,json,runtime}.a -o "$2/$variant"
    taskset -c 6 "$2/$variant" >"$2/$variant.csv"
done
