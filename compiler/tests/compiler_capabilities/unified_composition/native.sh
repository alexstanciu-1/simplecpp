#!/usr/bin/env bash
# Run the groups produced by matrix.php under a fresh disposable root on dev002.
set -euo pipefail
shopt -s nullglob
root=$(realpath "$1")
compiler=${2:-compiler}
specialize=false
if [[ $compiler == --specialize ]]; then
    compiler=compiler
    specialize=true
fi
mkdir "$root-build"
libs=(build/clang/libscpp_{llvm_support,json}.a)
for module in process filesystem io regex fcgi; do
    archive="build/clang/libscpp_$module.a"
    if [[ -f $archive ]]; then libs+=("$archive"); fi
done
libs+=(build/clang/libscpp_runtime.a)
flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public -I"$compiler/05_backend/native" "${OPT:--O2}" -fsanitize=address,undefined -fno-sanitize-recover=all)
failed=0
[[ -n "$(find "$root" -mindepth 2 -name module.json -print -quit)" ]]
for src in "$root"/*/module.json; do
    group=$(basename "$(dirname "$src")")
    expected=$(dirname "$src")/failure
    if $specialize; then
        php "$(dirname "$0")/../specialize.php" "$(dirname "$src")" "$root-build/source/$group"
        src="$root-build/source/$group/module.json"
    fi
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
        if [[ -f $expected ]]; then
            read -r before error <"$expected"
            if [[ $status == 1 && $(<"$out.stdout") == "$before" && $(<"$out.stderr") == "$error" ]]; then
                echo "$group $backend checked failure passed"
                continue
            fi
        fi
        if [[ -f $expected || $status != 0 || -s "$out.stdout" || -s "$out.stderr" ]]; then
            cat "$out.stdout" "$out.stderr" >>"$out.log"
            echo "$group $backend execution failed"; failed=1; continue
        fi
        echo "$group $backend passed"
    done
done
exit "$failed"
