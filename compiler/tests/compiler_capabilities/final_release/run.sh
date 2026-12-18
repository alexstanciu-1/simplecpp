#!/usr/bin/env bash
# On-demand Linux/Clang test. Run from the repository root with JSON archives built.
set -eu
src=compiler/tests/compiler_capabilities/final_release
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir "$work/input"
cp "$src/module.json" "$src/main.phs" "$work/input/"
# A dash marks an actual reader destructor. An incomplete parent has no authored drop.
check() {
    local at=$1 siblings=$2 constructed=$3 nested=$4 heap=$5 expected actual
    expected="SML1SML0SML0aRML0RML0PD2-D1-${siblings}CBD4-D3-${constructed}T"
    expected+="ARML0WL0NVL0-E--E-XE-E-${nested}Y${heap}HML0QGML0"
    actual=$(FAIL_AT=$at "$out/run")
    if [[ $actual != "$expected" ]]; then
        printf '%s failure at %s\nexpected %s\nactual   %s\n' "$backend" "$at" "$expected" "$actual" >&2
        exit 1
    fi
}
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
    clang++ "${flags[@]}" "${objects[@]}" "$src/probe.cpp" \
        -Wl,--wrap=_ZN4scpp16json_pull_readerC1Ev,--wrap=_ZN4scpp16json_pull_readerD1Ev \
        "$build"/libscpp_{llvm_support,json,runtime}.a -o "$out/run"
    check  0 PD2-D1- D4-D3- PD0-D0- D4-D3-
    check  3 ''      D4-D3- PD0-D0- D4-D3-
    check  4 D0-     D4-D3- PD0-D0- D4-D3-
    check  7 PD2-D1- ''     PD0-D0- D4-D3-
    check  8 PD2-D1- D0-    PD0-D0- D4-D3-
    check 13 PD2-D1- D4-D3- ''      D4-D3-
    check 14 PD2-D1- D4-D3- D0-     D4-D3-
    check 15 PD2-D1- D4-D3- PD0-D0- ''
    check 16 PD2-D1- D4-D3- PD0-D0- D0-
done
