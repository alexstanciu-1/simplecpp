#!/bin/bash
# Use a staged SDK and instrument the physical implementation as well as the ABI client.
set -eu
stage=$(realpath "$1")
cd "$(dirname "$0")"/../../..
out=$(mktemp -d)
trap 'rm -rf "$out"' EXIT
clang++ -std=c++23 -stdlib=libc++ -O1 -fno-omit-frame-pointer -fsanitize=address,undefined \
    -I"$stage/primitives" -Icompiler/05_backend/native -Icompiler/05_backend/emit_llvm/native \
    -Iruntime_next/bootstrap runtime_next/bootstrap/{core,ownership,tests/ownership}.cpp -o "$out/check"
ASAN_OPTIONS=detect_leaks=1 UBSAN_OPTIONS=halt_on_error=1 "$out/check"
