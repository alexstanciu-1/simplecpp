#!/usr/bin/env bash
set -euo pipefail
export SPARSE_VISIBLE=1 SPARSE_POLICIES=1 SPARSE_TRACE=1
source experiments/sparse_hash/env.sh
mkdir -p "$out/run"
libs=(-nostdlib++ -Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a /usr/lib/llvm-18/lib/{libc++,libc++abi,libunwind}.a -Wl,--end-group -lpthread)
clang++ "${flags[@]}" -c "$s/abi.cpp" -o "$out/abi.o"
for arm in control probe direct both; do
    unset SPARSE_COST_CONTROL SPARSE_REPLACE_CONTROL
    if [[ $arm == control || $arm == direct ]]; then export SPARSE_COST_CONTROL=1;fi
    if [[ $arm == control || $arm == probe ]]; then export SPARSE_REPLACE_CONTROL=1;fi
    for l in cpp llvm;do
        d=$out/$arm-$l
        php "$s/publish.php" "$d" "$l"
        ext=cpp
        if [[ $l == llvm ]];then ext=ll;fi
        src=("$d/work/collections/library-$l/"*."$ext")
        clang++ "${flags[@]}" -c "$src" -o "$d/hash.o"
        clang++ "${flags[@]}" -S -emit-llvm "$src" -o "$d/hash.ll"
        objdump -dr "$d/hash.o" >"$d/hash.s"
        if [[ $arm == control && $l == cpp ]];then
            php "$s/bind.php" "$d/pkg/"*/interface.json "$out" int string
            clang++ "${flags[@]}" -DNDEBUG -c "$s/bench.cpp" -o "$out/general.o"
        fi
        clang++ -fuse-ld=lld "$out/general.o" "$d/hash.o" "$out/abi.o" "${libs[@]}" -o "$out/run/$l-$arm"
    done
done
cp "$s/paired.py" "$out/run"
