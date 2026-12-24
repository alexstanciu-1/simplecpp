#!/usr/bin/env bash
set -euo pipefail
export SPARSE_VISIBLE=1 SPARSE_POLICIES=1 SPARSE_VISIT=1
source experiments/sparse_hash/env.sh
mkdir -p "$out/run"
libs=(-nostdlib++ -Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a /usr/lib/llvm-18/lib/{libc++,libc++abi,libunwind}.a -Wl,--end-group -lpthread)
clang++ "${flags[@]}" -c "$s/abi.cpp" -o "$out/abi.o"
for arm in owned borrowed;do
    unset SPARSE_OWN_VISIT
    flags+=(-UHAND_OWNED)
    if [[ $arm == owned ]];then flags+=(-DHAND_OWNED);fi
    if [[ $arm == owned ]];then export SPARSE_OWN_VISIT=1;fi
    for l in cpp llvm;do
        d="$out/$arm-$l"
        php "$s/publish.php" "$d" "$l"
        pin=$(php -r 'echo json_decode(file_get_contents($argv[1]),true)["publication"];' "$d/pkg/module.json")
        php "$s/bind.php" "$d/pkg/$pin/interface.json" "$out" int string
        ext=cpp
        if [[ $l == llvm ]];then ext=ll;fi
        src=("$d/work/collections/library-$l/"*."$ext")
        clang++ "${flags[@]}" -S -emit-llvm "$src" -o "$d/hash.ll"
        clang++ "${flags[@]}" -S "$src" -o "$d/hash.s"
        clang++ "${flags[@]}" -fuse-ld=lld "$s/visit.cpp" "$s/visit_hand.cpp" "$out/abi.o" "$d/pkg/$pin/"*.a "${libs[@]}" -o "$out/run/$l-$arm"
    done
done
cp "$s/visit.py" "$out/run"
