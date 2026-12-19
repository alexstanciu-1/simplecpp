#!/usr/bin/env bash
# On demand from the repository root with Clang and the default runtime archives.
set -euo pipefail
src=compiler/tests/compiler_capabilities/unified_generics
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
export SCPP_SHARED_GENERICS=unified
mkdir "$work/input"
cp "$src/module.json" "$src"/*.phs "$work/input/"
php "$src/verify.php" "$work"
flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public -Icompiler/05_backend/native -O2 -fsanitize=address,undefined -fno-sanitize-recover=all)
libs=("$build"/libscpp_{llvm_support,json,runtime}.a)
for backend in cpp llvm; do
    for mode in shared visible inline; do
        out="$work/$backend$mode"
        SCPP_GENERIC_VISIBILITY=$mode php compiler/tools/lowered_ir.php "$backend" "$work/input/module.json" "$out"
        objects=()
        algorithms=()
        while read -r f; do
            if [[ $f == *.ll ]]; then sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; fi
            clang++ "${flags[@]}" -c "$f" -o "$f.o"
            objects+=("$f.o")
            if [[ $f == */leaf.* || $f == */use.* ]]; then algorithms+=("$f.o"); fi
        done < <(find "$out" -name '*.cpp' -o -name '*.ll')
        clang++ "${flags[@]}" "${objects[@]}" "${libs[@]}" -o "$out/run"
        "$out/run"
        clang++ "${flags[@]}" "$src/lifetime.cpp" "${algorithms[@]}" "${libs[@]}" -o "$out/lifetime"
        "$out/lifetime"
        echo "$backend $mode passed"
    done
done

# Compile one cross-module provider matrix without opening any external resources.
mkdir "$work/providers"
echo '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["json","process","filesystem","fcgi"]}}}' >"$work/providers/module.json"
providers=(json_document json_node)
# Optional modules are published according to the active build profile.
for n in fcgi_exchange fcgi_listener file_lock_handle file_pin_handle fragment_session process_channel process_handle file_stamp; do
    if grep -q "require_once .*/$n.php" compiler/generated/types/registry.php; then providers+=("$n"); fi
done
echo "Checking ${#providers[@]} published native providers"
{
    echo 'function deliver<T>(T $x):T { $y T=$x; $y=$x; return $y; }'
    for n in "${providers[@]}"; do
        echo "function test_$n($n \$v):$n {return deliver<$n>(\$v);}"
    done
    echo 'return 0;'
} >"$work/providers/main.phs"
for backend in cpp llvm; do
    out="$work/providers-$backend"
    php compiler/tools/lowered_ir.php "$backend" "$work/providers/module.json" "$out"
    for n in "${providers[@]}"; do grep -q "g_element_$n" "$out"/providers/main.*; done
    while read -r f; do
        clang++ "${flags[@]}" -c "$f" -o "$f.o"
    done < <(find "$out" -name '*.cpp' -o -name '*.ll')
    echo "$backend providers passed"
done
