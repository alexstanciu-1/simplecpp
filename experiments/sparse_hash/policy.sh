#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
source experiments/sparse_hash/env.sh
ref=${REF:-build/read1}
dir=$out/policy
mkdir -p "$dir"
cmp "$ref/contexts.inc" "$out/contexts.inc"
cmp "$ref/calls.inc" "$out/calls.inc"
flags+=(-DNDEBUG -DSPARSE_BITMAP_PLAN -DSPARSE_WORD_EQUAL)
libs=(-nostdlib++ -Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a /usr/lib/llvm-18/lib/{libc++,libc++abi,libunwind}.a -Wl,--end-group -lpthread)
clang++ "${flags[@]}" -c "$s/abi.cpp" -o "$dir/native.o"
for lang in cpp llvm;do
    ext=cpp
    if [[ $lang == llvm ]];then ext=ll;fi
    clang++ "${flags[@]}" -flto -c "$out/$lang/work/collections/library-$lang/"*."$ext" -o "$dir/$lang.o"
    for mode in base policy;do
        scan=$out/scan-$lang-$mode
        enabled=0
        src=$ref
        if [[ $mode == policy ]];then enabled=1;src=$out;fi
        SPARSE_SCAN=1 SPARSE_POLICIES=$enabled php "$s/publish.php" "$scan" "$lang"
        php "$s/scan/bind.php" "$scan/pkg/"*/interface.json >"$scan/scan.inc"
        cmp "$out/scan-cpp-base/scan.inc" "$scan/scan.inc"
        clang++ "${flags[@]}" -iquote "$scan" "$s/scan/bench.cpp" "$scan/work/collections/library-$lang/"*."$ext" "${libs[@]}" -o "$dir/scan-$lang-$mode"
        "$dir/scan-$lang-$mode" >/dev/null
        clang++ -O2 -fuse-ld=lld "$ref/candidate/host.o" "$src/$lang.o" "$dir/native.o" "${libs[@]}" -o "$dir/$lang-$mode-opaque-bench"
    done
    clang++ -O2 -flto -fuse-ld=lld "$ref/candidate/host.o" "$dir/$lang.o" "$ref/candidate/e.o" "${libs[@]}" -o "$dir/$lang-policy-bench"
    clang++ -O2 -flto -fuse-ld=lld "$ref/read-host.o" "$dir/$lang.o" "$ref/candidate/e.o" "${libs[@]}" -o "$dir/$lang-general"
    "$dir/$lang-general" 128 |cut -d, -f1-3,5 |diff "$ref/read.check" -
    cp "$ref/dispatch/general/$lang-e-bench" "$dir/$lang-control"
done
cp "$ref"/dispatch/{cpp-base,llvm-base,cpp-e,llvm-e,cpp-splitpair,llvm-splitpair,typed,swiss}-bench "$dir/"
for exe in "$dir"/*-bench;do "$exe" 256|cut -d, -f1-3,5-6 |diff "$ref/candidate/check" -;done
cp "$s/policy.py" "$dir/"
echo PASS
