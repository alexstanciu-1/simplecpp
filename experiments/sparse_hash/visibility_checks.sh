#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
export OUT=${OUT:-build/visibility}/san SANITIZE=1 SPARSE_POLICIES=1 SPARSE_VISIBLE=1 SPARSE_CHECK_SLOT=1
source experiments/sparse_hash/env.sh
bash "$s/build.sh"
libs=(-nostdlib++ -Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a /usr/lib/llvm-18/lib/{libc++,libc++abi,libunwind}.a -Wl,--end-group -lpthread)
mkdir -p "$out/checks"
flags+=(-DSPARSE_BITMAP_PLAN -DSPARSE_WORD_EQUAL)
clang++ "${flags[@]}" -c "$s/abi.cpp" -o "$out/native.o"
unset SPARSE_CHECK_SLOT
for lang in cpp llvm;do
    clang++ "${flags[@]}" -DSPARSE_CANDIDATES -DSPARSE_CHECK_SLOT "$s/grid.cpp" "$out/$lang.o" "$out/native.o" "${libs[@]}" -o "$out/checks/$lang-grid"
    scan=$out/scan-$lang
    SPARSE_SCAN=1 php "$s/publish.php" "$scan" "$lang"
    php "$s/scan/bind.php" "$scan/pkg/"*/interface.json >"$scan/scan.inc"
    ext=cpp
    if [[ $lang == llvm ]];then ext=ll;fi
    clang++ "${flags[@]}" -iquote "$scan" "$s/scan/bench.cpp" "$scan/work/collections/library-$lang/"*."$ext" "${libs[@]}" -o "$out/checks/$lang-scan"
done
for test in storage transfer;do
    clang++ "${flags[@]}" "$s/$test.cpp" "${libs[@]}" -o "$out/checks/$test"
done
