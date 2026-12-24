#!/usr/bin/env bash
# Build the two visibility arms as independent native objects. No link-time IR.
set -euo pipefail
cd "$(dirname "$0")/../.."
export OUT=${OUT:-build/visibility}
source experiments/sparse_hash/env.sh
d=$out/run
mkdir -p "$d"
libs=(-nostdlib++ -Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a /usr/lib/llvm-18/lib/{libc++,libc++abi,libunwind}.a -Wl,--end-group -lpthread)
export SPARSE_POLICIES=1
modes=(opaque visible)
if [[ -n ${BASELINE:-} ]];then modes=(visible);fi
for mode in "${modes[@]}"; do
    export SPARSE_VISIBLE=0
    if [[ $mode == visible ]];then export SPARSE_VISIBLE=1;fi
    dir=$out/$mode
    OUT="$dir" bash "$s/build.sh"
    for lang in cpp llvm;do
        ext=cpp
        if [[ $lang == llvm ]];then ext=ll;fi
        scan=$dir/scan-$lang
        SPARSE_SCAN=1 php "$s/publish.php" "$scan" "$lang"
        php "$s/scan/bind.php" "$scan/pkg/"*/interface.json >"$scan/scan.inc"
        src=("$dir/$lang/work/collections/library-$lang/"*."$ext")
        scan_src=("$scan/work/collections/library-$lang/"*."$ext")
        for unit in hash scan;do
            file=$src
            if [[ $unit == scan ]]; then file=$scan_src;fi
            clang++ "${flags[@]}" -S -emit-llvm "$file" -o "$dir/$lang-$unit.ll"
            clang++ "${flags[@]}" -S "$file" -o "$dir/$lang-$unit.s"
        done
        clang++ "${flags[@]}" -iquote "$scan" "$s/scan/bench.cpp" "$scan_src" "${libs[@]}" -o "$d/scan-$lang-$mode"
    done
done
if [[ -z ${BASELINE:-} ]];then
    for f in contexts.inc calls.inc;do cmp "$out/opaque/$f" "$out/visible/$f";done
fi
flags+=(-I"$out/visible" -DSPARSE_BITMAP_PLAN -DSPARSE_WORD_EQUAL)
clang++ "${flags[@]}" -c "$s/abi.cpp" -o "$out/native.o"
clang++ "${flags[@]}" -DNDEBUG -DSPARSE_CANDIDATES -c "$s/bench.cpp" -o "$out/lookup.o"
clang++ "${flags[@]}" -DNDEBUG -c "$s/bench.cpp" -o "$out/general.o"
for lang in cpp llvm;do
    for mode in "${modes[@]}";do
        for arm in lookup general;do
            suffix=general
            if [[ $arm == lookup ]];then suffix=bench;fi
            clang++ -O2 -fuse-ld=lld "$out/$arm.o" "$out/$mode/$lang.o" "$out/native.o" "${libs[@]}" -o "$d/$lang-$mode-$suffix"
        done
    done
    if [[ -n ${BASELINE:-} ]];then
        for suffix in bench general;do
            cp "$BASELINE/$lang-visible-$suffix" "$d/$lang-v4-$suffix"
            mv "$d/$lang-visible-$suffix" "$d/$lang-n8-$suffix"
        done
    fi
    if nm -u "$out/visible/$lang.o" |grep -E 'scpp_sparse_(equal|hash|control|capacity|count)$';then exit 1;fi
done
flags+=(-DNDEBUG -DSPARSE_CANDIDATES -fuse-ld=lld)
clang++ "${flags[@]}" -DTYPED "$s/bench.cpp" "${libs[@]}" -o "$d/typed-bench"
ab=${AB_BUILD:-../ab}
clang++ "${flags[@]}" -DSWISS -I"${AB_INCLUDE:-../abseil-cpp-20250127.1}" "$s/bench.cpp" -Wl,--start-group $(find "$ab" -name 'libabsl*.a') -Wl,--end-group "${libs[@]}" -o "$d/swiss-bench"
cp "$s/policy.py" "$d/"
