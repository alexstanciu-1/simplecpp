#!/usr/bin/env bash
# On demand. From the repository root with the usual Clang runtime archives.
set -euo pipefail
src=compiler/tests/compiler_capabilities/shared_vectors
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir "$work/input"
cp "$src"/{module.json,main.phs,ops.phs} "$work/input/"
export SCPP_SHARED_GENERICS=1 SCPP_GENERIC_VISIBILITY=inline
php "$src/composition.php" "$work"
for fixture in transfer mutate main parameters compose; do
    cp "$src/$fixture.phs" "$work/input/main.phs"
    if [[ $fixture == compose ]]; then cp "$src/compose.inc" "$work/input/ops.phs"; fi
    if [[ $fixture == main ]]; then sed -i "/vempty<S>/r $src/presence.inc" "$work/input/main.phs"; fi
    php "$src/counts.php" "$work/input/module.json" "$fixture"
    # Default publication uses application storage. Regex publishes a distinct native type without parameter storage.
    if [[ $fixture == transfer ]] && ! grep -q 'class type_vector_nullable_string ' compiler/generated/types/vectors.php; then
        sed -i "/return 25;/r $src/replacement.inc" "$work/input/main.phs"
    fi
    for backend in cpp llvm; do
        flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public -Icompiler/05_backend/native "${OPT:--O0}" -fsanitize=address,undefined -fno-sanitize-recover=all)
        libs=("$build"/libscpp_{llvm_support,runtime}.a)
        for mode in spec shared visible inline; do
            sharing=1
            if [[ $mode == spec ]]; then sharing=0; fi
            out="$work/$fixture$backend$mode"
            SCPP_SHARED_GENERICS=$sharing SCPP_GENERIC_VISIBILITY=$mode php compiler/tools/lowered_ir.php "$backend" "$work/input/module.json" "$out"
            objects=()
            algorithms=()
            while read -r f; do
                if [[ $f == *.ll ]]; then sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; fi
                clang++ "${flags[@]}" -c "$f" -o "$f.o"
                objects+=("$f.o")
                if [[ $f == */ops.* || $f == */runtime_bindings.cpp ]]; then algorithms+=("$f.o"); fi
            done < <(find "$out" -name '*.cpp' -o -name '*.ll')
            clang++ "${flags[@]}" "${objects[@]}" "${libs[@]}" -o "$out/run"
            "$out/run"
            if [[ $sharing == 1 && $fixture != parameters ]]; then
                harness=lifetime
                expected=7
                if [[ $fixture == mutate ]]; then harness=mutation_lifetime; expected=4; fi
                if [[ $fixture == transfer ]]; then harness=transfer_lifetime; fi
                if [[ $fixture == compose ]]; then harness=compose_lifetime; expected=3; fi
                nm -g --defined-only "${objects[@]}" | awk -v expected="$expected" '/ [TW] scpp_g_/ {if ($2 != "T" || seen[$3]++) exit 1} END {if (length(seen) != expected) exit 1}'
                clang++ "${flags[@]}" "$src/$harness.cpp" "${algorithms[@]}" "${libs[@]}" -o "$out/lifetime"
                "$out/lifetime"
                # dev002 libc++abi exception messages use a mismatched allocator under ASan.
                ASAN_OPTIONS=alloc_dealloc_mismatch=0 "$out/lifetime" bounds
            fi
        done
        echo "$backend $fixture passed"
    done
done
