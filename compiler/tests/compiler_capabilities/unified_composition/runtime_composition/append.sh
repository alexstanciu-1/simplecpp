#!/usr/bin/env bash
# On dev002 from the project root. Use the same input module as the paired benchmark.
set -euo pipefail
here=$(dirname "$0")
root=$1
mkdir -p "$root/input"
cp "$here/../destination_ops.inc" "$root/input/ops.phs"
cp "$here/../destination_workload.inc" "$root/input/main.phs"
echo '{"entry":"main.phs","sources":["main.phs","ops.phs"],"general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}' >"$root/input/module.json"
export SCPP_SHARED_GENERICS=unified SCPP_GENERIC_VISIBILITY=visible
for backend in cpp llvm; do
    out="$root/$backend"
    php compiler/tools/lowered_ir.php "$backend" "$root/input/module.json" "$out" >"$out.log"
    if [[ $backend == llvm ]]; then
        grep -q 'call ptr @scpp_seq_fresh_slot' "$out/input/ops.ll"
        grep -q 'call void @scpp_seq_append_snapshot' "$out/input/ops.ll"
        sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$out/input/ops.ll"
    else
        grep -q 'fresh_slot(sizeof' "$out/input/ops.cpp"
        grep -q 'append_copy(' "$out/input/ops.cpp"
    fi
    clang++ -std=c++23 -stdlib=libc++ -Iruntime/generated/public -Icompiler/05_backend/native "${OPT:--O2}" \
        -fsanitize=address,undefined -fno-sanitize-recover=all -Wl,--wrap=_Znwm "$here/append.cpp" "$out"/input/ops.* \
        build/clang/libscpp_{llvm_support,json,runtime}.a -o "$out/check"
    "$out/check"
    echo "$backend staged append and rollback passed"
done
# The same value-semantic checks must hold independently of sharing and visibility.
for mode in shared visible inline forced; do
    out="$root/$mode"
    mkdir -p "$out/aliases"
    cp "$here/aliases.phs" "$out/aliases/main.phs"
    echo '{"entry":"main.phs","general_api":true,"sources":["main.phs"]}' >"$out/aliases/module.json"
    if [[ $mode == forced ]]; then
        SCPP_SHARED_GENERICS=0 bash "$here/../native.sh" "$out"
    else
        SCPP_GENERIC_VISIBILITY="$mode" bash "$here/../native.sh" "$out"
    fi
done
