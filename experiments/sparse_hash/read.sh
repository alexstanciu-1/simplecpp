#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
source experiments/sparse_hash/env.sh
flags+=(-DNDEBUG -DSPARSE_BITMAP_PLAN)
libs=(-nostdlib++ -Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a /usr/lib/llvm-18/lib/{libc++,libc++abi,libunwind}.a -Wl,--end-group -lpthread)
for variant in shared local read;do
    dir=$out/$variant
    if [[ $variant == read ]];then dir=$out;fi
    # Preparation projects only required fields and capabilities for each body.
    clang++ -iquote "$dir" "${flags[@]}" -c "$s/bench.cpp" -o "$out/$variant-host.o"
done
for vis in opaque visible;do
    opts=()
    if [[ $vis == visible ]];then opts+=(-flto);fi
    clang++ "${flags[@]}" "${opts[@]}" -c "$s/abi.cpp" -o "$out/$vis.o"
    for variant in shared local read;do
        dir=$out/$variant
        if [[ $variant == read ]];then dir=$out;fi
        for lang in cpp llvm;do
            ext=cpp
            if [[ $lang == llvm ]];then ext=ll;fi
            exe=$out/$lang-$variant-$vis-bench
            clang++ "${flags[@]}" "${opts[@]}" -fuse-ld=lld "$out/$variant-host.o" "$dir/$lang/work/collections/library-$lang/"*."$ext" "$out/$vis.o" "${libs[@]}" -o "$exe"
        done
    done
done
for variant in shared read;do
    defs=()
    if [[ $variant == shared ]];then defs+=(-DSPARSE_SHARED_POSITION);fi
    clang++ "${flags[@]}" "${defs[@]}" -fuse-ld=lld -DHAND "$s/bench.cpp" "$s/hand.cpp" "${libs[@]}" -o "$out/hand-$variant-bench"
    clang++ "${flags[@]}" "${defs[@]}" -fuse-ld=lld -DTYPED "$s/bench.cpp" "${libs[@]}" -o "$out/typed-$variant-bench"
done
ab=${AB_BUILD:-../ab}
clang++ "${flags[@]}" -fuse-ld=lld -DSWISS -I"${AB_INCLUDE:-../abseil-cpp-20250127.1}" "$s/bench.cpp" -Wl,--start-group $(find "$ab" -name 'libabsl*.a') -Wl,--end-group "${libs[@]}" -o "$out/swiss-bench"
"$out/swiss-bench" 128 | cut -d, -f1-3,5 > "$out/read.check"
for exe in "$out"/*-bench;do "$exe" 128 |cut -d, -f1-3,5 |diff "$out/read.check" -;done
cp "$s/lookup.py" "$out/"
echo 'PASS matched lookup smoke'
