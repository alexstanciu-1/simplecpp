#!/usr/bin/env bash
# Run from a fresh dev002 checkout with the same profile as buffer_check.sh.
set -euo pipefail
out=$(realpath -m "$1")
mkdir "$out"
qa=$(dirname "$0")
export SCPP_COMPACT_BUFFER=1
clang++ -std=c++23 -stdlib=libc++ -O2 -fsanitize=address,undefined -fno-sanitize-recover=all \
    -Icompiler/05_backend/native -Iruntime/generated/public "$qa/compact_lifetime.cpp" \
    -Wl,--wrap=_Znwm build/clang/libscpp_{llvm_support,json,runtime}.a -o "$out/check"
"$out/check"
for backend in cpp llvm; do
    php "$qa/../edits.php" "$out/$backend" "$backend" visible --buffers
    mkdir "$out/reject-$backend"
    cp "$qa/compact/module.json" "$out/reject-$backend/"
    echo 'function unrelated():int {return 1;}' >"$out/reject-$backend/ops.phs"
    for type in 'vector<int>'; do
        echo "\$b buffer<$type>;" >"$out/reject-$backend/main.phs"
        if php compiler/tools/lowered_ir.php "$backend" "$out/reject-$backend/module.json" "$out/error" >"$out/diag" 2>&1 ||
            ! grep -Fq 'Unavailable experimental buffer layout' "$out/diag"; then cat "$out/diag"; exit 1; fi
    done
done
for opt in O0 O2 O3 Os; do
    for policy in visible shared inline forced; do
        id="$out/$opt-$policy"
        mkdir "$id"
        cp -r "$qa/compact" "$id/"
        options=()
        if [[ $policy == forced ]]; then options=(--specialize); fi
        SCPP_GENERIC_VISIBILITY=${policy/forced/shared} OPT=-$opt bash "$qa/../native.sh" "$id" "${options[@]}"
        if grep -Eq '@scpp_seq_|alloca \[4 x i64\]' "$id-build"/compact/llvm/*/*.ll; then
            echo "Unexpected retained sequence in $id"; exit 1
        fi
    done
done
