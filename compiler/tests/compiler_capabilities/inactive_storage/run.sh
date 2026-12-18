#!/usr/bin/env bash
# On-demand Linux/Clang check from the repository root with the JSON archives built.
set -eu
src=compiler/tests/compiler_capabilities/inactive_storage
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
objcopy --redefine-sym main=scpp_archive_entry "$build/libscpp_llvm_support.a" "$work/support.a"
status=0
mkdir "$work/input"
cp "$src/module.json" "$src/main.phs" "$work/input/"
clang++ -std=c++23 -fsanitize=address,undefined -fno-sanitize-recover=all "$src/slot.cpp" -o "$work/slot"
"$work/slot"
for backend in cpp llvm; do
    out="$work/$backend"
    php compiler/tools/lowered_ir.php "$backend" "$work/input/module.json" "$out"
    flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public -O0 -fsanitize=address,undefined -fno-sanitize-recover=all)
    if [[ $backend == cpp ]]; then flags+=(-DCPP); fi
    objects=()
    while read -r f; do
        if [[ $f == *.ll ]]; then sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; fi
        clang++ "${flags[@]}" -c "$f" -o "$f.o"
        objcopy --redefine-sym main=scpp_unused_main "$f.o"
        objects+=("$f.o")
    done < <(find "$out" -name '*.cpp' -o -name '*.ll')
    clang++ "${flags[@]}" "$src/probe.cpp" "${objects[@]}" -Wl,--wrap=_ZN4scpp16json_pull_readerC1Ev \
        "$work/support.a" "$build"/libscpp_{json,runtime}.a -o "$out/run"
    "$out/run" || status=1
done
exit "$status"
