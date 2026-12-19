#!/usr/bin/env bash
# On demand. From the repository root with the usual Clang runtime archives.
set -euo pipefail
src=compiler/tests/compiler_capabilities/shared_generics
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir "$work/input"
cp "$src/module.json" "$src"/*.phs "$work/input/"
export SCPP_SHARED_GENERICS=1
php "$src/revisions.php" "$work"
php "$src/counts.php" "$work"
for backend in cpp llvm; do
    flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public -Icompiler/05_backend/native "${OPT:--O0}" -fsanitize=address,undefined -fno-sanitize-recover=all)
    libs=("$build"/libscpp_{llvm_support,runtime}.a)
    for mode in 0 1; do
        out="$work/$backend$mode"
        SCPP_SHARED_GENERICS=$mode php compiler/tools/lowered_ir.php "$backend" "$work/input/module.json" "$out"
        objects=()
        algorithms=()
        while read -r f; do
            if [[ $f == *.ll ]]; then sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; fi
            clang++ "${flags[@]}" -c "$f" -o "$f.o"
            objects+=("$f.o")
            if [[ $f == */relay.* || $f == */outer.* ]]; then algorithms+=("$f.o"); fi
        done < <(find "$out" -name '*.cpp' -o -name '*.ll')
        clang++ "${flags[@]}" "${objects[@]}" "${libs[@]}" -o "$out/run"
        "$out/run"
        if [[ $mode == 1 ]]; then
            clang++ "${flags[@]}" "$src/lifetime.cpp" "${algorithms[@]}" "${libs[@]}" -o "$out/lifetime"
            "$out/lifetime"
        fi
    done
    echo "$backend passed including composed lifetime checks"
done
