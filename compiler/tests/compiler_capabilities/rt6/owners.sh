#!/usr/bin/env bash
# Run from a built checkout, optionally against an installed SDK content directory.
set -eu
out=$(mktemp -d)
trap 'rm -rf "$out"' EXIT
include=runtime/generated/public
libraries=(build/clang/libscpp_{llvm_support,runtime}.a)
if [[ $# -gt 0 ]]; then
    include=$1
    libraries=("$1/libscpp_llvm_support.a" "$1/provider.a" "$1/independent.a")
fi
clang++ -std=c++23 -stdlib=libc++ -O1 -fsanitize=address,undefined -fno-sanitize-recover=all \
    -Icompiler/05_backend/native -I"$include" "$(dirname "$0")/owners.cpp" \
    -Wl,--start-group "${libraries[@]}" -Wl,--end-group -o "$out/check"
ASAN_OPTIONS=detect_leaks=1 "$out/check"
