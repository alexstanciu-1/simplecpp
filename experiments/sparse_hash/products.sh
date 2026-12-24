#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
export OUT=${OUT:-build/visibility}/products SANITIZE=1 SPARSE_POLICIES=1 SPARSE_VISIBLE=1
source experiments/sparse_hash/env.sh
libs=(-nostdlib++ -Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a /usr/lib/llvm-18/lib/{libc++,libc++abi,libunwind}.a -Wl,--end-group -lpthread)
mkdir -p "$out/checks"
for fixture in short wrong unknown;do
    if SPARSE_PRODUCT_TEST=$fixture php "$s/publish.php" "$out/$fixture" llvm >"$out/$fixture.log" 2>&1;then exit 1;fi
    case $fixture in
        short) msg='Sparse product arity mismatch';;
        wrong) msg='Sparse entry field mismatch';;
        unknown) msg='Expected a declared sparse member';;
    esac
    grep -q "$msg" "$out/$fixture.log" || { head "$out/$fixture.log";exit 1; }
done
for lang in cpp llvm;do
    SPARSE_PRODUCT_TEST=three php "$s/publish.php" "$out/$lang" "$lang"
    php "$s/bind.php" "$out/$lang/pkg/"*/interface.json "$out/$lang" int string
    ext=cpp
    if [[ $lang == llvm ]];then ext=ll;opt-18 -passes=verify -disable-output "$out/$lang/work/collections/library-llvm/"*.ll;fi
    clang++ "${flags[@]}" -I"$out/$lang" -DSPARSE_BITMAP_PLAN -DSPARSE_REORDERED "$s/grid.cpp" "$s/abi.cpp" "$out/$lang/work/collections/library-$lang/"*."$ext" "${libs[@]}" -o "$out/checks/$lang-reordered"
done
