#!/usr/bin/env bash
# Run after building the default scpp_standard_sdk target.
set -euo pipefail
cd "$(dirname "$0")/../.."
study=experiments/ordered_hash
sdk=build/clang/standard-sdk
pkg=$sdk/$(cat "$sdk/current")
out=$(mktemp -d "$PWD/build/ordered-hash.XXXXXXXX")
echo "Study output in $out"
flags=(-I"$out" -O2 -DNDEBUG -std=c++23 -stdlib=libc++ -I"$pkg" -Iruntime_next/string -Icompiler/05_backend/native -Wno-override-module -Wno-unused-command-line-argument)
libs=(-nostdlib++ -Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a /usr/lib/llvm-18/lib/{libc++,libc++abi,libunwind}.a -Wl,--end-group -lpthread)
if [[ ${SANITIZE:-0} == 1 ]]; then
    flags+=(-O1 -g -fsanitize=address,undefined -fno-sanitize-recover=all)
    libs=(-Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a -Wl,--end-group -lpthread)
fi
if [[ ${AVX2:-0} == 1 ]]; then flags+=(-mavx2); fi
for lang in cpp llvm hand; do
    source="$study/erased.cpp"
    if [[ $lang != hand ]]; then
        php "$study/publish.php" "$out/$lang" "$lang"
        php "$study/bind.php" "$out/$lang/pkg/"*/interface.json "$out/$lang" int string byte int16 int32
        if [[ $lang == cpp ]]; then
            cp "$out/cpp/"*.inc "$out/"
            for test in bench fault; do
                clang++ "${flags[@]}" -c "$study/$test.cpp" -o "$out/$test.o"
            done
        else
            for file in contexts.inc calls.inc; do cmp "$out/$file" "$out/$lang/$file"; done
        fi
        ext=cpp
        if [[ $lang == llvm ]]; then ext=ll; fi
        files=("$out/$lang/work/collections/library-$lang/"*."$ext")
        [[ ${#files[@]} == 1 ]]
        source=${files[0]}
        if [[ $lang == llvm ]]; then opt-18 -passes=verify -disable-output "$source"; fi
        sha256sum "$source"
    fi
    clang++ "${flags[@]}" -c "$source" -o "$out/$lang.o"
    for test in bench fault; do
        clang++ "${flags[@]}" "$out/$test.o" "$out/$lang.o" "${libs[@]}" -o "$out/$lang-$test"
    done
    "$out/$lang-fault"
    STRESS=1 "$out/$lang-bench" 256 >"$out/$lang.csv"
    cut -d, -f1-3,5 "$out/$lang.csv" >"$out/$lang.check"
    [[ $(wc -l <"$out/$lang.check") == 45 ]]
    diff "$out/cpp.check" "$out/$lang.check"
    echo "PASS $lang"
done
