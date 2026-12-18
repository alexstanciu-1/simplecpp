#!/usr/bin/env bash
# On-demand Linux/Clang test. Run from the repository root with JSON archives built.
set -eu
src=compiler/tests/compiler_capabilities/borrowing
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir "$work/input"
cp "$src/module.json" "$src/main.phs" "$work/input/"
for backend in cpp llvm; do
    out="$work/$backend"
    php compiler/tools/lowered_ir.php "$backend" "$work/input/module.json" "$out"
    flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public "${OPT:--O0}" -fsanitize=address,undefined -fno-sanitize-recover=all)
    objects=()
    while read -r f; do
        if [[ $f == *.ll ]]; then sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; fi
        clang++ "${flags[@]}" -c "$f" -o "$f.o"
        objects+=("$f.o")
    done < <(find "$out" -name '*.cpp' -o -name '*.ll')
    clang++ "${flags[@]}" "${objects[@]}" \
        "$build"/libscpp_{llvm_support,json,runtime}.a -o "$out/run"
    actual=$("$out/run")
    [[ $actual == released ]]
done
