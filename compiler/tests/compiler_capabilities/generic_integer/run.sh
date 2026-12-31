#!/usr/bin/env bash
# On-demand grouped arithmetic and worker checks. Invoke from repository root.
set -euo pipefail
src=compiler/tests/compiler_capabilities/generic_integer
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir "$work/input"
php "$src/cases.php" "$work/input"
php "$src/../specialize.php" "$work/input" "$work/specialized"
for backend in cpp llvm; do
    for mode in spec shared visible inline; do
        input="$work/input"
        if [[ $mode == spec ]]; then input="$work/specialized"; fi
        out="$work/$backend$mode"
        SCPP_GENERIC_VISIBILITY=$mode php compiler/tools/lowered_ir.php "$backend" "$input/module.json" "$out"
        flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public -O2 -fsanitize=address,undefined -fno-sanitize-recover=all)
        objects=()
        while read -r f; do
            if [[ $f == *.ll ]]; then sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; fi
            clang++ "${flags[@]}" -c "$f" -o "$f.o"
            objects+=("$f.o")
        done < <(find "$out" -name '*.cpp' -o -name '*.ll')
        clang++ "${flags[@]}" "${objects[@]}" "$build"/libscpp_{llvm_support,runtime}.a -o "$out/run"
        "$out/run"
        args=()
        for pair in 118:integer_cast_out_of_range 250:integer_cast_out_of_range 4294967295:integer_cast_out_of_range 0:division_by_zero 0:modulo_by_zero; do
            args+=(x)
            status=0
            "$out/run" "${args[@]}" > "$work/stdout" 2> "$work/stderr" || status=$?
            test "$status" = 1 && test "$(cat "$work/stdout")" = "${pair%:*}" && test "$(cat "$work/stderr")" = "${pair#*:}" || {
                cat "$work/stdout" "$work/stderr"; exit 1;
            }
        done
        if [[ $mode != spec ]]; then
            nm -g --defined-only "${objects[@]}" | awk '/ [TW] scpp_g_/ {if ($2 != "T" || seen[$3]++) exit 1} END {if (length(seen) != 35) exit 1}'
        fi
        echo "$backend $mode passed"
    done
done
