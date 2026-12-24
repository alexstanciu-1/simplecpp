#!/usr/bin/env bash
# Run from a built checkout on Linux with Clang and libc++.
set -eu
out=$(mktemp -d)
trap 'rm -rf "$out"' EXIT
flags=(-std=c++23 -stdlib=libc++ -O1 -Iruntime_next/string -Icompiler/05_backend/native -Iruntime/generated/public)
for symbol in _Znwm _Znam _ZnwmSt11align_val_t _ZdlPv _ZdaPv _ZdlPvSt11align_val_t; do
    flags+=("-Wl,--wrap=$symbol")
done
clang++ "${flags[@]}" "$@" "$(dirname "$0")/storage.cpp" -o "$out/check"
"$out/check"
