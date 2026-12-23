#!/usr/bin/env bash
# On demand. From the repository root with default Clang archives.
set -euo pipefail
src=compiler/tests/compiler_capabilities/libraries
out=$(mktemp -d)
trap 'rm -rf "$out"' EXIT
flags=(-std=c++23 -stdlib=libc++ -O1 -Wno-override-module -fsanitize=address,undefined -fno-sanitize-recover=all -Icompiler/05_backend/native -Iruntime/generated/public)
libs=(build/clang/libscpp_{llvm_support,json,runtime}.a)
clang++ "${flags[@]}" "$src/record_ranges.cpp" "${libs[@]}" -o "$out/lifetime"
"$out/lifetime"
php "$src/nesting.php" "$out" 8
for dir in "$out"/{Box,Dict}{1,2,4,8}; do
    for backend in cpp llvm; do
        files=("$dir/cpp/app/"*.cpp)
        if [[ $backend == llvm ]]; then
            files=("$dir/llvm/app/"*.ll)
            sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "${files[@]}"
        fi
        clang++ "${flags[@]}" "${files[@]}" "${libs[@]}" -o "$out/run"
        test "$("$out/run")" = 2
        echo "${dir##*/} $backend sanitized"
    done
done
