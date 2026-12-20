#!/usr/bin/env bash
# Run the groups produced by matrix.php under a fresh disposable root on dev002.
set -euo pipefail
shopt -s nullglob
root=$(realpath "$1")
compiler=${2:-compiler}
libs=(build/clang/libscpp_{llvm_support,json,runtime}.a)
flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public -I"$compiler/05_backend/native" -O2 -fsanitize=address,undefined -fno-sanitize-recover=all)
failed=0
export SCPP_SHARED_GENERICS=${SCPP_SHARED_GENERICS:-unified}
[[ -f "$root/results.csv" && -e "$root/copy/module.json" ]]
for src in "$root"/*/module.json; do
    group=$(basename "$(dirname "$src")")
    for backend in cpp llvm; do
        out="$root-build/$group/$backend"
        mkdir -p "$out"
        if ! php "$compiler/tools/lowered_ir.php" "$backend" "$src" "$out" >"$out.log" 2>&1; then
            echo "$group $backend emission failed"; failed=1; continue
        fi
        for f in "$out"/*/*.ll; do sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; done
        if ! clang++ "${flags[@]}" "$out"/*/*.{cpp,ll} "$out"/*.cpp "${libs[@]}" -o "$out/run" >>"$out.log" 2>&1; then
            echo "$group $backend build failed"; failed=1; continue
        fi
        status=0
        "$out/run" >"$out.stdout" 2>"$out.stderr" || status=$?
        if [[ $group == overflow && $status == 1 && $(<"$out.stdout") == 127 && $(<"$out.stderr") == integer_cast_out_of_range ]]; then
            echo "$group $backend checked failure passed"
            continue
        fi
        if [[ $group == overflow || $status != 0 || -s "$out.stdout" || -s "$out.stderr" ]]; then
            cat "$out.stdout" "$out.stderr" >>"$out.log"
            echo "$group $backend execution failed"; failed=1; continue
        fi
        echo "$group $backend passed"
    done
done
exit "$failed"
