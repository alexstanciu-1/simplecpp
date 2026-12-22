#!/usr/bin/env bash
# Run after building the default C++ and provider-llvm runtime and support targets.
set -euo pipefail
out=$(realpath -m "$1")
tests=$(dirname "$0")
sdk=$tests/..
flags=(-std=c++23 -stdlib=libc++ -O2 -Iruntime/generated/public)
for mode in cpp llvm; do
    build=build/clang
    if [[ $mode == llvm ]]; then build=build/provider-llvm; fi
    dir=$out/$mode
    mkdir -p "$dir"
    bash "$tests/literals/production.sh" "$dir/pairs" "$build"
    libs=("$build"/libscpp_{llvm_support,runtime}.a)
    clang++ "${flags[@]}" "$tests/production.cpp" "${libs[@]}" -o "$dir/test"
    "$dir/test"
    SANITIZE=1 SCPP_COMPACT_BUFFER=1 php "$sdk/production.php" "$mode" "$dir" build/clang/native-layout/facts.json
    units=(runtime/generated/src/runtime.cpp)
    if [[ $mode == llvm ]]; then units+=("$dir/authored_string.ll"); fi
    clang++ "${flags[@]}" -I"$dir" -Iruntime/generated/private -Iruntime/src/{numeric,sequence,hash} \
        -fsanitize=address,undefined -fno-sanitize-recover=all -Wno-override-module -Wno-unused-command-line-argument \
        "$tests/production.cpp" "${units[@]}" "${libs[@]}" -o "$dir/sanitized"
    "$dir/sanitized"
    echo "$mode public surface and sanitizer checks passed"
done
