#!/usr/bin/env bash
# From the project root, with the same dev002 profile as compact_check.sh.
set -euo pipefail
out=$(realpath -m "$1")
qa=$(dirname "$0")
mkdir "$out"
export SCPP_COMPACT_BUFFER=1
for backend in cpp llvm; do
    php "$qa/../edits.php" "$out/edit-$backend" "$backend" visible --byte-text
done
for opt in O0 O2 O3 Os; do
    mkdir "$out/$opt"
    cp -r "$qa/byte_text" "$out/$opt/"
    OPT=-$opt bash "$qa/../native.sh" "$out/$opt"
done
for backend in cpp llvm; do
    dir="$out/O2-build/byte_text/$backend/byte_text"
    args=(-DCPP -I"$dir")
    if [[ $backend == llvm ]]; then args=("$dir/ops.ll"); fi
    clang++ -std=c++23 -stdlib=libc++ -O2 -fsanitize=address,undefined -fno-sanitize-recover=all \
        -Icompiler/05_backend/native -Iruntime/generated/public "$qa/byte_text_fault.cpp" "${args[@]}" \
        -Wl,--wrap=_Znwm build/clang/libscpp_{llvm_support,json,runtime}.a -o "$out/fault-$backend"
    "$out/fault-$backend"
    echo "$backend failed allocation and cleanup passed"
done
