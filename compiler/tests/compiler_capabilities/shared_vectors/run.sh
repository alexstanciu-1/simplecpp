#!/usr/bin/env bash
# On demand. From the repository root with the usual Clang runtime archives.
set -euo pipefail
src=compiler/tests/compiler_capabilities/shared_vectors
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir "$work/input"
cp "$src"/{module.json,main.phs,ops.phs} "$work/input/"
export SCPP_GENERIC_VISIBILITY=inline
php "$src/composition.php" "$work"
php "$src/locals.php" "$work"
for fixture in transfer mutate main parameters compose integer locals; do
    cp "$src/$fixture.phs" "$work/input/main.phs"
    if [[ $fixture == compose || $fixture == locals || $fixture == integer ]]; then cp "$src/$fixture.inc" "$work/input/ops.phs"; fi
    if [[ $fixture == main ]]; then sed -i "/vempty<S>/r $src/presence.inc" "$work/input/main.phs"; fi
    php "$src/counts.php" "$work/input/module.json" "$fixture"
    # Default publication uses application storage. Regex publishes a distinct native type without parameter storage.
    if [[ $fixture == transfer ]] && ! grep -q 'class type_vector_nullable_string ' compiler/generated/types/vectors.php; then
        sed -i "/return 25;/r $src/replacement.inc" "$work/input/main.phs"
        cat >>"$work/input/ops.phs" <<'PHS'
#[Specialize] function push_optional<T>(vector<T> &$a,T $v):void {$a[]=$v;}
#[Specialize] function head_optional<T>(vector<T> &$a,T $v):void {$a[0]=$v;}
#[Specialize] function set_optional<T>(vector<T> &$a,int $i,T $v):void {$a[$i]=$v;}
PHS
    fi
    php "$src/../specialize.php" "$work/input" "$work/specialized"
    for backend in cpp llvm; do
        flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public -Icompiler/05_backend/native "${OPT:--O0}" -fsanitize=address,undefined -fno-sanitize-recover=all)
        libs=("$build"/libscpp_{llvm_support,runtime}.a)
        for mode in spec shared visible inline; do
            input="$work/input"
            if [[ $mode == spec ]]; then input="$work/specialized"; fi
            out="$work/$fixture$backend$mode"
            SCPP_GENERIC_VISIBILITY=$mode php compiler/tools/lowered_ir.php "$backend" "$input/module.json" "$out"
            objects=()
            algorithms=()
            while read -r f; do
                if [[ $f == *.ll ]]; then sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; fi
                clang++ "${flags[@]}" -c "$f" -o "$f.o"
                objects+=("$f.o")
                if [[ $f == */ops.* || $f == */runtime_bindings.cpp ]]; then algorithms+=("$f.o"); fi
            done < <(find "$out" -name '*.cpp' -o -name '*.ll')
            clang++ "${flags[@]}" "${objects[@]}" "${libs[@]}" -o "$out/run"
            if [[ $fixture == integer ]]; then
                "$out/run"
                args=()
                for pair in 65530:integer_cast_out_of_range 65530:integer_cast_out_of_range 24:division_by_zero 24:modulo_by_zero 25:division_by_zero 4:integer_cast_out_of_range 25:sequence_index_out_of_range; do
                    args+=(x)
                    status=0
                    ASAN_OPTIONS=alloc_dealloc_mismatch=0 "$out/run" "${args[@]}" > "$work/stdout" 2> "$work/stderr" || status=$?
                    test "$status" = 1 && test "$(cat "$work/stdout")" = "${pair%:*}" && test "$(cat "$work/stderr")" = "${pair#*:}" || {
                        cat "$work/stdout" "$work/stderr"; exit 1;
                    }
                done
                if [[ $mode != spec ]]; then
                    nm -g --defined-only "${objects[@]}" | awk '/ [TW] scpp_g_/ {if ($2 != "T" || seen[$3]++) exit 1} END {if (length(seen) != 12) exit 1}'
                fi
                continue
            fi
            "$out/run"
            if [[ $mode != spec && $fixture != parameters ]]; then
                harness=lifetime
                expected=7
                if [[ $fixture == mutate ]]; then harness=mutation_lifetime; expected=4; fi
                if [[ $fixture == transfer ]]; then harness=transfer_lifetime; fi
                if [[ $fixture == compose ]]; then harness=compose_lifetime; expected=4; fi
                if [[ $fixture == locals ]]; then harness=locals_lifetime; expected=12; fi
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
