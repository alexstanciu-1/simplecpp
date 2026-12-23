#!/usr/bin/env bash
# From the project root on dev002, with the runtime composition profile.
set -euo pipefail
out=$(realpath -m "$1")
qa=$(dirname "$0")
export SCPP_COMPACT_BUFFER=1
php "$qa/width_layout.php"
mkdir -p "$out/invalid"
cp "$qa/widths/module.json" "$qa/widths/ops.phs" "$out/invalid/"
for backend in cpp llvm; do
    while IFS='|' read -r source expected; do
        echo "$source" >"$out/invalid/main.phs"
        if php compiler/tools/lowered_ir.php "$backend" "$out/invalid/module.json" "$out/invalid-out" >"$out/error" 2>&1 ||
            ! grep -Fq "$expected" "$out/error"; then cat "$out/error"; exit 1; fi
    done <<'PHS'
$b buffer<int,256,32>;|Inline buffer exceeds local storage budget
$a buffer<byte,4>;$b buffer<byte,5>;$a->copy_from(0,$b,0,0);|exact storage type
$b buffer<byte,2049,64>;|Inline buffer exceeds local storage budget
$b buffer<int,0,16>;|Buffer counter width
$a buffer<int>;$b buffer<int,0,64>;relay<int>($a,$b,1);|exact storage type
PHS
done
for opt in O0 O2 O3 Os; do
    dir="$out/$opt"
    mkdir "$dir"
    cp -r "$qa/widths" "$dir/"
    cp -r "$qa/permutations" "$dir/wide"
    sed -i -E 's/buffer<([a-zA-Z]+)>/buffer<\1,0,64>/g' "$dir/wide/"*.phs
    OPT=-$opt bash "$qa/../native.sh" "$dir"
    for group in widths wide; do
        expected=3
        if [[ $group == wide ]]; then expected=11; fi
        for file in "$dir-build/$group"/{cpp/*/ops.cpp,llvm/*/ops.ll}; do
            test "$(grep -Ec '^(define .*@|extern .*void )scpp_g_.*\{' "$file")" = "$expected"
            if grep -Eq '^(define .*@|void )fn_.*generic.*\{' "$file"; then exit 1; fi
        done
    done
done
