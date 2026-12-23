#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
source experiments/sparse_hash/env.sh
ab=${AB_BUILD:-../ab}
inc=${AB_INCLUDE:-../abseil-cpp-20250127.1}
flags+=(-DNDEBUG)
libs=(-nostdlib++ -Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a /usr/lib/llvm-18/lib/{libc++,libc++abi,libunwind}.a -Wl,--end-group -lpthread)
clang++ "${flags[@]}" -c "$s/hand.cpp" -o "$out/hand.o"
for arm in cpp llvm hand typed swiss;do
    case $arm in
      cpp|llvm) inputs=("$out/$arm.o" "$out/abi.o");;
      hand) inputs=(-DHAND "$out/hand.o");;
      typed) inputs=(-DTYPED);;
      swiss) inputs=(-DSWISS -I"$inc" -Wl,--start-group $(find "$ab" -name 'libabsl*.a') -Wl,--end-group);;
    esac
    clang++ "${flags[@]}" "$s/bench.cpp" "${inputs[@]}" "${libs[@]}" -o "$out/$arm-bench"
    "$out/$arm-bench" 128 >"$out/$arm.csv"
    cut -d, -f1-3,5 "$out/$arm.csv" >"$out/$arm.check"
    diff "$out/cpp.check" "$out/$arm.check"
    echo "PASS $arm"
done

for lang in cpp llvm;do
    export SPARSE_BY_VALUE=1
    php "$s/publish.php" "$out/by-value/$lang" "$lang"
    ext=cpp
    if [[ $lang == llvm ]];then ext=ll;fi
    files=("$out/by-value/$lang/work/collections/library-$lang/"*."$ext")
    [[ ${#files[@]} == 1 ]]
    clang++ "${flags[@]}" -c "${files[0]}" -o "$out/copy$lang.o"
    clang++ "${flags[@]}" "$s/bench.cpp" "$out/copy$lang.o" "$out/abi.o" "${libs[@]}" -o "$out/copy$lang-bench"
    "$out/copy$lang-bench" 128 >"$out/copy$lang.csv"
    cut -d, -f1-3,5 "$out/copy$lang.csv" >"$out/copy$lang.check"
    diff "$out/cpp.check" "$out/copy$lang.check"
done
cp "$s/run.py" "$out/run.py"
