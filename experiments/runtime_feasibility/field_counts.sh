#!/usr/bin/env bash
# Relink only the counter driver. Timed units and the installed SDK stay fixed.
set -euo pipefail
out=$1
shift
for policy in "$@"; do
    for target in cpp llvm; do
        root="$out/sdk-$target"
        pkg="$root/$(cat "$root/current")"
        arm=cpp
        defs=(-DAUTHORED -DCOUNT -DFIELDS_ONLY -DCOUNT_TRANSFERS)
        if [[ $target == llvm ]];then defs+=(-DLLVM); arm=ll;fi
        dir="$out/$policy/$arm"
        clang++ -O2 -std=c++23 -stdlib=libc++ -I"$pkg" "${defs[@]}" experiments/runtime_feasibility/driver.cpp \
            "$dir"/unit[0-9]."$arm".o -Wl,--start-group "$pkg"/collections/*/*.a "$pkg"/libscpp_llvm_support.a \
            "$pkg/provider.a" -Wl,--end-group -Wl,--wrap=sdk_text_{copy,assign,move,replace} -o "$dir/transfers"
        "$dir/transfers" >"$dir/transfers.csv"
    done
done
