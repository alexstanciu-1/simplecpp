#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
source experiments/sparse_hash/env.sh
libs=(-nostdlib++ -Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a /usr/lib/llvm-18/lib/{libc++,libc++abi,libunwind}.a -Wl,--end-group -lpthread)
for variant in base dense trivial combined bitmap;do
    args=()
    if [[ $variant == dense || $variant == combined ]];then args+=(-DSPARSE_DENSE_PLAN);fi
    if [[ $variant == base || $variant == dense ]];then args+=(-DSPARSE_LEGACY_PRODUCT);fi
    if [[ $variant == bitmap ]];then args+=(-DSPARSE_BITMAP_PLAN);fi
    clang++ "${flags[@]}" "${args[@]}" -c "$s/growth.cpp" -o "$out/growth.o"
    clang++ "${flags[@]}" "${args[@]}" -DSPARSE_PROFILE -c "$s/abi.cpp" -o "$out/timed-$variant.o"
    for lang in cpp llvm;do
        clang++ "$out/growth.o" "$out/$lang.o" "$out/timed-$variant.o" "${libs[@]}" -o "$out/$lang-$variant"
        "$out/$lang-$variant" >/dev/null
    done
done
cp "$s/growth.py" "$out/"
