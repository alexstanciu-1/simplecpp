#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
source experiments/sparse_hash/env.sh
flags+=(-DNDEBUG)
libs=(-nostdlib++ -Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a /usr/lib/llvm-18/lib/{libc++,libc++abi,libunwind}.a -Wl,--end-group -lpthread)
# Host and its concrete descriptor bindings always stay outside LTO.
for mode in normal growth; do
    defs=()
    if [[ $mode == normal ]];then defs+=(-DSPARSE_LEGACY_PRODUCT);fi
    clang++ "${flags[@]}" "${defs[@]}" -c "$s/bench.cpp" -o "$out/$mode-host.o"
done
for lang in cpp llvm;do
    ext=cpp
    if [[ $lang == llvm ]]; then ext=ll; fi
    clang++ "${flags[@]}" -flto -c "$out/$lang/work/collections/library-$lang/"*."$ext" -o "$out/$lang-bc.o"
done
for mode in opaque word visible both growth;do
    opts=()
    defs=()
    host=normal
    suffix=
    case $mode in
        word|both) defs+=(-DSPARSE_WORD_EQUAL);;
        growth) defs+=(-DSPARSE_DENSE_PLAN); host=growth;;
    esac
    if [[ $mode != growth ]];then defs+=(-DSPARSE_LEGACY_PRODUCT);fi
    if [[ $mode == visible || $mode == both ]];then opts+=(-flto);suffix=-bc;fi
    clang++ "${flags[@]}" "${opts[@]}" "${defs[@]}" -c "$s/abi.cpp" -o "$out/$mode-abi.o"
    for lang in cpp llvm;do
        exe=$out/$lang-$mode-bench
        clang++ -O2 -fuse-ld=lld "${opts[@]}" "$out/$host-host.o" "$out/$lang$suffix.o" "$out/$mode-abi.o" "${libs[@]}" -o "$exe"
        "$exe" 128 | cut -d, -f1-3,5 | diff "$out/cpp.check" -
        echo "PASS $exe"
    done
done
cp "$s/lookup.py" "$out/"
