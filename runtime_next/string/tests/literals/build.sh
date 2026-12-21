#!/usr/bin/env bash
set -euo pipefail
out=${1:?scratch}
sdk=runtime_next/string
p=$sdk/tests/literals
flags=(-O2 -std=c++23 -stdlib=libc++ -Wno-override-module -Wno-unused-command-line-argument)
for m in cpp llvm; do
    php compiler/tools/lowered_ir.php "$m" "$p/module.json" "$out/lit-$m"
done
for option in plain count; do
    if [[ $option == count ]]; then flags+=(-DCOUNT); fi
    clang++ "${flags[@]}" "$p/bench.cpp" -o "$out/native-$option"
    for m in cpp llvm; do
        dir=$(php "$sdk/package.php" check "$out/$m")
        for backend in cpp llvm; do
            ext=cpp
            if [[ $backend == llvm ]]; then ext=ll; fi
            if [[ $option == plain ]]; then
                clang++ "${flags[@]}" -DLITERAL_WORKLOAD -I"$dir" -Iruntime/generated/public "$sdk/tests/fail.cpp" \
                    "$out/lit-$backend/consumer/use.$ext" "$dir/provider.a" -o "$out/literal-fail"
                "$out/literal-fail"
            fi
            clang++ "${flags[@]}" -DAUTHORED -I"$dir" -Iruntime/generated/public "$p/bench.cpp" \
                "$out/lit-$backend/consumer/use.$ext" "$dir/provider.a" -o "$out/$m-$backend-$option"
        done
    done
done
