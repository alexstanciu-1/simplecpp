#!/usr/bin/env bash
set -euo pipefail
sdk=runtime_next/string
out=${1:?scratch directory}
mkdir -p "$out"
flags=(-std=c++23 -stdlib=libc++ -O2)
if [[ ${SANITIZE:-0} == 1 ]]; then flags+=(-fsanitize=address,undefined -fno-sanitize-recover=all); fi
for m in cpp llvm; do
    php compiler/tools/lowered_ir.php "$m" "$sdk/tests/consumer/module.json" "$out/use-$m"
done
for provider in cpp llvm; do
    bash "$sdk/build.sh" "$provider" "$out/$provider"
    dir=$(php "$sdk/package.php" check "$out/$provider")
    for mode in cpp llvm; do
        if [[ $mode == cpp ]]; then
            clang++ "${flags[@]}" -I"$dir" -Iruntime/generated/public -c "$out/use-cpp/consumer/use.cpp" -o "$out/use.o"
        else
            file="$out/use-llvm/consumer/use.ll"
            if [[ ${SANITIZE:-0} == 1 ]]; then sed '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$file" >"$out/use.ll"; file="$out/use.ll"; fi
            clang++ "${flags[@]}" -Wno-unused-command-line-argument -Wno-override-module -c "$file" -o "$out/use.o"
        fi
        exe="$out/$provider-$mode"
        clang++ "${flags[@]}" -I"$dir" "$sdk/tests/client.cpp" "$out/use.o" "$dir/provider.a" -o "$exe"
        "$exe"
        echo "$provider -> $mode passed"
    done
done
if [[ ${SANITIZE:-0} == 0 ]]; then
    for m in cpp llvm; do
        dir=$(php "$sdk/package.php" check "$out/$m")
        clang++ "${flags[@]}" -I"$dir" "$sdk/tests/fail.cpp" "$dir/provider.a" -o "$out/fail"
        "$out/fail"
        echo "$m allocation rollback passed"
    done
fi
