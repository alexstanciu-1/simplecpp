#!/usr/bin/env bash
# On demand from the repository root with Clang and the default runtime archives.
set -euo pipefail
src=compiler/tests/compiler_capabilities/unified_generics
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
export SCPP_SHARED_GENERICS=unified
mkdir "$work/input"
cp "$src/module.json" "$src"/*.phs "$work/input/"
php "$src/verify.php" "$work"
flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public -Icompiler/05_backend/native -O2 -fsanitize=address,undefined -fno-sanitize-recover=all)
libs=("$build"/libscpp_{llvm_support,runtime}.a)
for backend in cpp llvm; do
    for mode in shared visible inline; do
        out="$work/$backend$mode"
        SCPP_GENERIC_VISIBILITY=$mode php compiler/tools/lowered_ir.php "$backend" "$work/input/module.json" "$out"
        objects=()
        algorithms=()
        while read -r f; do
            if [[ $f == *.ll ]]; then sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; fi
            clang++ "${flags[@]}" -c "$f" -o "$f.o"
            objects+=("$f.o")
            if [[ $f == */leaf.* || $f == */use.* ]]; then algorithms+=("$f.o"); fi
        done < <(find "$out" -name '*.cpp' -o -name '*.ll')
        clang++ "${flags[@]}" "${objects[@]}" "${libs[@]}" -o "$out/run"
        "$out/run"
        clang++ "${flags[@]}" "$src/lifetime.cpp" "${algorithms[@]}" "${libs[@]}" -o "$out/lifetime"
        "$out/lifetime"
        echo "$backend $mode passed"
    done
done
