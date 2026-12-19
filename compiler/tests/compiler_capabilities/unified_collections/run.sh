#!/usr/bin/env bash
# On demand from the repository root with Clang and the default runtime archives.
set -euo pipefail
src=compiler/tests/compiler_capabilities/unified_collections
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
env -u SCPP_SHARED_GENERICS -u SCPP_GENERIC_VISIBILITY php "$src/census.php" "$work" --verify
export SCPP_SHARED_GENERICS=unified
mkdir "$work/input"
cp "$src/module.json" "$src"/*.phs "$work/input/"
php "$src/verify.php" "$work"
flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public -Icompiler/05_backend/native -O2 -fsanitize=address,undefined -fno-sanitize-recover=all)
libs=("$build"/libscpp_{llvm_support,json,runtime}.a)
for backend in cpp llvm; do
    for mode in spec shared visible inline; do
        export SCPP_SHARED_GENERICS=unified
        cp "$src/main.phs" "$work/input/main.phs"
        if [[ $mode == spec ]]; then
            export SCPP_SHARED_GENERICS=0
        else
            sed -i '/^return verify()+more()+composed();/d' "$work/input/main.phs"
            cat "$src/extra.inc" >>"$work/input/main.phs"
            echo 'return verify()+more()+composed()+additional();' >>"$work/input/main.phs"
        fi
        out="$work/$backend$mode"
        SCPP_GENERIC_VISIBILITY=${mode/spec/shared} php compiler/tools/lowered_ir.php "$backend" "$work/input/module.json" "$out"
        objects=()
        while read -r f; do
            if [[ $f == *.ll ]]; then sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; fi
            clang++ "${flags[@]}" -c "$f" -o "$f.o"
            objects+=("$f.o")
        done < <(find "$out" -name '*.cpp' -o -name '*.ll')
        clang++ "${flags[@]}" "${objects[@]}" "${libs[@]}" -o "$out/run"
        "$out/run" || { echo "exit code $?"; exit 1; }
        if [[ $mode != spec ]]; then
            clang++ "${flags[@]}" "$src/lifetime.cpp" "$out"/input/ops.*.o "${libs[@]}" -o "$out/lifetime"
            "$out/lifetime"
        fi
        echo "$backend $mode passed"
    done
done
