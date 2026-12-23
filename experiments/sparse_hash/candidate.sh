#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
source experiments/sparse_hash/env.sh
flags+=(-DNDEBUG -DSPARSE_BITMAP_PLAN -DSPARSE_CANDIDATES)
libs=(-nostdlib++ -Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a /usr/lib/llvm-18/lib/{libc++,libc++abi,libunwind}.a -Wl,--end-group -lpthread)
dir=$out/candidate
mkdir -p "$dir"
clang++ "${flags[@]}" -c "$s/bench.cpp" -o "$dir/host.o"
for lang in cpp llvm;do
    ext=cpp
    if [[ $lang == llvm ]];then ext=ll;fi
    clang++ "${flags[@]}" -flto -c "$out/$lang/work/collections/library-$lang/"*."$ext" -o "$dir/$lang.o"
done
for mode in base s a e sa se ae sae;do
    defs=()
    if [[ $mode != base ]];then
        if [[ $mode == *s* ]];then defs+=(-DSPARSE_SENTINEL_CHECK);fi
        if [[ $mode == *a* ]];then defs+=(-DSPARSE_SHIFT_OFFSET);fi
        if [[ $mode == *e* ]];then defs+=(-DSPARSE_WORD_EQUAL);fi
    fi
    clang++ "${flags[@]}" "${defs[@]}" -flto -c "$s/abi.cpp" -o "$dir/$mode.o"
    for lang in cpp llvm;do
        clang++ -O2 -flto -fuse-ld=lld "$dir/host.o" "$dir/$lang.o" "$dir/$mode.o" "${libs[@]}" -o "$dir/$lang-$mode-bench"
    done
done
clang++ "${flags[@]}" -fuse-ld=lld -DHAND "$s/bench.cpp" "$s/hand.cpp" "${libs[@]}" -o "$dir/hand-bench"
clang++ "${flags[@]}" -fuse-ld=lld -DTYPED "$s/bench.cpp" "${libs[@]}" -o "$dir/typed-bench"
ab=${AB_BUILD:-../ab}
clang++ "${flags[@]}" -fuse-ld=lld -DSWISS -I"${AB_INCLUDE:-../abseil-cpp-20250127.1}" "$s/bench.cpp" -Wl,--start-group $(find "$ab" -name 'libabsl*.a') -Wl,--end-group "${libs[@]}" -o "$dir/swiss-bench"
"$dir/swiss-bench" 256 | cut -d, -f1-3,5-6 > "$dir/check"
for exe in "$dir"/*-bench;do "$exe" 256 |cut -d, -f1-3,5-6 |diff "$dir/check" -;done
cp "$s/candidate.py" "$dir/"
echo 'PASS matched candidate checks'
