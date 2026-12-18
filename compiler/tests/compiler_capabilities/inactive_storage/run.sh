#!/usr/bin/env bash
# On-demand Linux/Clang check from the repository root with the JSON archives built.
set -eu
src=compiler/tests/compiler_capabilities/inactive_storage
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
objcopy --redefine-sym main=scpp_archive_entry "$build/libscpp_llvm_support.a" "$work/support.a"
status=0
php "$src/revisions.php" "$work"
mkdir "$work/input"
cp "$src/module.json" "$src/main.phs" "$work/input/"
clang++ -std=c++23 -fsanitize=address,undefined -fno-sanitize-recover=all "$src/slot.cpp" -o "$work/slot"
"$work/slot"
for backend in cpp llvm; do
    out="$work/$backend"
    php compiler/tools/lowered_ir.php "$backend" "$work/input/module.json" "$out"
    if [[ $backend == llvm ]]; then
        unit=$(find "$out" -name main.ll)
        ! grep -q 'slot_reserve' "$unit" || exit 1
        sed -n '/^define .*@fn_copied(/,/^}/p' "$unit" | grep -q '@scpp_json_pull_reader_slot_acquire'
        sed -n '/^define .*@fn_branch(/,/^}/p' "$unit" | grep -q '@scpp_json_pull_reader_slot_move'
        sed -n '/^define .*@fn_snapshots(/,/^}/p' "$unit" >"$work/snapshots.ll"
        ! grep -Eq 'slot_drop|invoke void @scpp_json_pull_reader_slot_|scpp_runtime_construct_json_pull_reader' "$work/snapshots.ll" || exit 1
        sed -n '/^define .*@fn_joined(/,/^}/p' "$unit" | sed -n '/@fn_control(/,$p' >"$work/joined.ll"
        [[ $(grep -c '@scpp_json_pull_reader_drop(' "$work/joined.ll") == 2 ]]
        sed -n '/^define .*@fn_changed(/,/^}/p' "$unit" | sed -n '/@fn_clearHolder(/,$p' | grep -q 'slot_drop'
        sed -n '/^define .*@fn_repeated(/,/^}/p' "$unit" >"$work/repeated.ll"
        [[ $(grep -c 'unwind label' "$work/repeated.ll") == 3 ]]
        [[ $(grep -c 'landingpad ' "$work/repeated.ll") == 1 ]]
        sed -n '/^define .*@fn_pair(/,/^}/p' "$unit" >"$work/pair.ll"
        [[ $(grep -c '@scpp_json_pull_reader_drop(' "$work/pair.ll") == 3 ]]
        ! grep -q 'slot_drop' "$work/pair.ll" || exit 1
    fi
    flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public "${OPT:--O0}" -fsanitize=address,undefined -fno-sanitize-recover=all)
    if [[ $backend == cpp ]]; then flags+=(-DCPP); fi
    objects=()
    while read -r f; do
        if [[ $f == *.ll ]]; then sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; fi
        clang++ "${flags[@]}" -c "$f" -o "$f.o"
        objcopy --redefine-sym main=scpp_unused_main "$f.o"
        objects+=("$f.o")
    done < <(find "$out" -name '*.cpp' -o -name '*.ll')
    clang++ "${flags[@]}" "$src/probe.cpp" "${objects[@]}" -Wl,--wrap=_ZN4scpp16json_pull_readerC1Ev \
        "$work/support.a" "$build"/libscpp_{json,runtime}.a -o "$out/run"
    "$out/run" || status=1
done
exit "$status"
