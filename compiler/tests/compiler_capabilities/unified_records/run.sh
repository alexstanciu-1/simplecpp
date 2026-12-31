#!/usr/bin/env bash
# On demand. From repository root with the default runtime archives.
set -euo pipefail
shopt -s nullglob
src=compiler/tests/compiler_capabilities/unified_records
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
php "$src/bindings.php"
mkdir "$work/input"
cp "$src"/{*.phs,module.json} "$work/input/"
php "$src/../specialize.php" "$work/input" "$work/spec"
flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public -Icompiler/05_backend/native -O2 -fsanitize=address,undefined -fno-sanitize-recover=all)
libs=("$build"/libscpp_{llvm_support,json,runtime}.a)
for backend in cpp llvm; do
    for mode in spec shared visible inline; do
        input="$work/input"
        if [[ $mode == spec ]]; then input="$work/spec"; fi
        out="$work/$backend$mode"
        SCPP_GENERIC_VISIBILITY=${mode/spec/shared} php compiler/tools/lowered_ir.php "$backend" "$input/module.json" "$out"
        objects=()
        while read -r f; do
            if [[ $f == *.ll ]]; then sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; fi
            clang++ "${flags[@]}" -c "$f" -o "$f.o"
            objects+=("$f.o")
        done < <(find "$out" -name '*.cpp' -o -name '*.ll')
        clang++ "${flags[@]}" "${objects[@]}" "${libs[@]}" -o "$out/run"
        result=$("$out/run")
        [[ $result == 'ra18|4bee|x2|hello7hello|8world' ]] || { echo "unexpected $result"; exit 1; }
        if [[ $mode == spec ]]; then
            [[ $(nm --defined-only "$out/run" | grep -c ' T scpp_g_' || true) == 0 ]]
        else
            [[ $(nm --defined-only "$out/run" | grep -c ' T scpp_g_') == 8 ]]
            clang++ "${flags[@]}" "$src/lifetime.cpp" "$out"/*/{ops,records}.*.o "${libs[@]}" -o "$out/lifetime"
            "$out/lifetime"
        fi
        echo "$backend $mode passed"
    done
done
for mode in spec unified; do
    options=()
    if [[ $mode == spec ]]; then options=(--specialize); fi
    php "$src/scale.php" "$work/$mode" "${options[@]}"
    for backend in cpp llvm; do
        out="$work/scaled-$mode-$backend"
        php compiler/tools/lowered_ir.php "$backend" "$work/$mode/r33/module.json" "$out"
        clang++ "${flags[@]}" "$out"/r33/*.{cpp,ll} "$out"/*.cpp "${libs[@]}" -o "$out/run"
        "$out/run" >"$work/$mode-$backend.txt"
        cmp "$work/spec-cpp.txt" "$work/$mode-$backend.txt"
        if [[ $mode == unified ]]; then
            for policy in shared visible inline; do
                php "$src/edits.php" "$work/edit-$backend-$policy" "$backend" "$policy"
            done
        fi
    done
done
