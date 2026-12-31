#!/usr/bin/env bash
# On demand from the repository root with the default runtime archives.
set -euo pipefail
shopt -s nullglob
src=compiler/tests/compiler_capabilities/unified_callbacks
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cp "$src"/{ops.phs,main.phs,module.json} "$work/"
php "$src/../specialize.php" "$work" "$work/spec"
flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public -Icompiler/05_backend/native -O2 -fsanitize=address,undefined -fno-sanitize-recover=all)
libs=("$build"/libscpp_{llvm_support,json,runtime}.a)
for backend in cpp llvm; do
    for mode in spec shared visible inline; do
        input=$work
        if [[ $mode == spec ]]; then input="$work/spec"; fi
        out="$work/$backend$mode"
        SCPP_GENERIC_VISIBILITY=${mode/spec/shared} php compiler/tools/lowered_ir.php "$backend" "$input/module.json" "$out"
        for f in "$out"/*/*.ll; do sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; done
        clang++ "${flags[@]}" "$out"/*/*.{cpp,ll} "$out"/*.cpp "${libs[@]}" -o "$out/run"
        result=$("$out/run")
        [[ $result == '04falsetrue|736false3|12|43|11|12:12|3true' ]] || { echo "unexpected $result"; exit 1; }
        if [[ $mode == spec ]]; then
            [[ $(nm --defined-only "$out/run" | grep -c ' T scpp_g_' || true) == 0 ]]
        else
            [[ $(nm --defined-only "$out/run" | grep -c ' T scpp_g_') == 6 ]]
            if [[ $backend == llvm ]]; then
                [[ $(grep -c '^define internal void @g_callback_' "$out"/*/main.ll) == 4 ]]
            else
                clang++ "${flags[@]}" -O0 -S -emit-llvm "$out"/*/main.cpp -o "$out/check.ir"
                [[ $(grep -c '^define .*scpp_generic.*bind.*__invoke' "$out/check.ir") == 7 ]]
            fi
        fi
        echo "$backend $mode passed"
    done
done

# Increasing target count alone must not multiply adapters or algorithm definitions.
for n in 1 16 64; do
    {
        for ((i=1; i<=n; ++i)); do
            printf 'function target%d(int $x):int { return $x + %d; }\n' "$i" "$i"
            printf 'echo apply_value<int,int>(0,target%d(...)), "|";\n' "$i"
        done
    } > "$work/main.phs"
    for backend in cpp llvm; do
        out="$work/scale-$backend-$n"
        SCPP_GENERIC_VISIBILITY=visible php compiler/tools/lowered_ir.php "$backend" "$work/module.json" "$out"
        clang++ "${flags[@]}" "$out"/*/*.{cpp,ll} "$out"/*.cpp "${libs[@]}" -o "$out/run"
        [[ $("$out/run") == "$(seq -s '|' 1 "$n")|" ]]
        [[ $(nm --defined-only "$out/run" | grep -c ' T scpp_g_') == 1 ]]
        if [[ $backend == llvm ]]; then
            [[ $(grep -c '^define internal void @g_callback_' "$out"/*/main.ll) == 1 ]]
        else
            clang++ "${flags[@]}" -O0 -S -emit-llvm "$out"/*/main.cpp -o "$out/check.ir"
            [[ $(grep -c '^define .*scpp_generic.*bind.*__invoke' "$out/check.ir") == 1 ]]
        fi
        echo "$backend $n targets passed"
    done
done
for backend in cpp llvm; do
    for policy in shared visible inline; do
        php "$src/edits.php" "$work/edit-$backend-$policy" "$backend" "$policy"
    done
done
