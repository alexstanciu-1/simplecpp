#!/usr/bin/env bash
# Inject failures at each private-parameter and result acquisition, outside the source language.
set -euo pipefail
shopt -s nullglob
src=$(dirname "$0")
root=$1
mkdir -p "$root/input"
cp "$src/module.json" "$root/input/"
cp "$src/lifetime.inc" "$root/input/ops.phs"
cat >"$root/input/main.phs" <<'PHS'
$p Probe<bool,int> = {first:false,second:1};echo $p->rewrite<string>("one","two");
$a=1;$b=2;echo publish_pair<int>($a,$b,3);reversed<int>($a,$b,4,5);advance_one<int>($a);
PHS
for backend in cpp llvm; do
    out="$root/$backend"
    php compiler/tools/lowered_ir.php "$backend" "$root/input/module.json" "$out" >"$out.log"
    for f in "$out"/input/*.ll; do
        sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"
    done
    clang++ -std=c++23 -stdlib=libc++ -Iruntime/generated/public -Icompiler/05_backend/native "${OPT:--O2}" \
        -fsanitize=address,undefined -fno-sanitize-recover=all "$src/lifetime.cpp" "$out"/input/ops.* \
        build/clang/libscpp_{llvm_support,json,runtime}.a -o "$out/check"
    "$out/check"
    echo "$backend private parameter rollback passed"
done
