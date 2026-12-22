#!/usr/bin/env bash
set -euo pipefail
out=$1
src=experiments/runtime_feasibility/fields_oracle.cpp
flags=(-O2 -std=c++23 -stdlib=libc++)
clang++ "${flags[@]}" -DPRODUCTION -Iruntime/generated/public "$src" build/clang/libscpp_runtime.a -o "$out/oracle"
"$out/oracle" >"$out/reference.bin"
for m in cpp llvm; do
    sdk="$out/sdk-$m"
    pkg="$sdk/$(cat "$sdk/current")"
    clang++ "${flags[@]}" -I"$pkg" -Icompiler/05_backend/native "$src" -Wl,--start-group \
        "$pkg"/collections/*/*.a "$pkg"/provider.a -Wl,--end-group -o "$out/oracle-$m"
    "$out/oracle-$m" >"$out/$m.bin"
    cmp "$out/reference.bin" "$out/$m.bin"
    echo "$m matched 25000 CSV and 25000 split results"
done
