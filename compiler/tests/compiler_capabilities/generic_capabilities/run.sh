#!/usr/bin/env bash
# On-demand Linux/Clang test. Run from the repository root with runtime and LLVM support archives built.
set -eu
src=compiler/tests/compiler_capabilities/generic_capabilities
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
php "$src/matrix.php" "$work"
php "$src/revisions.php" "$work"
for src in "$src" compiler/tests/compiler_capabilities/generic_collections; do
    mkdir -p "$work/input/${src##*/}"
    cp "$src/module.json" "$src"/*.phs "$work/input/${src##*/}/"
    for backend in cpp llvm; do
        out="$work/${src##*/}-$backend"
        php compiler/tools/lowered_ir.php "$backend" "$work/input/${src##*/}/module.json" "$out"
        flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public -Icompiler/05_backend/native "${OPT:--O0}" -fsanitize=address,undefined -fno-sanitize-recover=all)
        objects=()
        while read -r f; do
            if [[ $f == *.ll ]]; then sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; fi
            clang++ "${flags[@]}" -c "$f" -o "$f.o"
            objects+=("$f.o")
        done < <(find "$out" -name '*.cpp' -o -name '*.ll')
        clang++ "${flags[@]}" "${objects[@]}" \
            "$build"/libscpp_{llvm_support,runtime}.a -o "$out/run"
        "$out/run"
        echo "$backend passed"
    done
done
