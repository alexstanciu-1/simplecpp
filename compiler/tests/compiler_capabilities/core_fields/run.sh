#!/usr/bin/env bash
# On-demand Linux/Clang test. Run from the repository root with runtime and LLVM support archives built.
set -eu
src=compiler/tests/compiler_capabilities/core_fields
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir "$work/input"
cp "$src/module.json" "$src/main.phs" "$work/input/"
for backend in cpp llvm; do
    out="$work/$backend"
    php compiler/tools/lowered_ir.php "$backend" "$work/input/module.json" "$out"
    flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public "${OPT:--O0}" -fsanitize=address,undefined -fno-sanitize-recover=all)
    objects=()
    while read -r f; do
        if [[ $f == *.ll ]]; then sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f"; fi
        clang++ "${flags[@]}" -c "$f" -o "$f.o"
        objects+=("$f.o")
    done < <(find "$out" -name '*.cpp' -o -name '*.ll')
    clang++ "${flags[@]}" "${objects[@]}" "$src/probe.cpp" -Wl,--wrap=_ZN4scpp20string_parts_builderC1ERKS0_ \
        "$build"/libscpp_{llvm_support,runtime}.a -o "$out/run"
    "$out/run"
done

# Exercise reference diagnostics with the same general API publication.
reject() {
    printf '%s\n' "$1 return 0;" >"$work/input/main.phs"
    if php compiler/tools/lowered_ir.php cpp "$work/input/module.json" "$work/rejected" >"$work/log" 2>&1; then
        echo "Unexpected field admission: $1" >&2
        exit 1
    fi
    grep -Fq "$2" "$work/log" || { cat "$work/log"; exit 1; }
}
for holder in H 'unique<H>'; do
    reject 'struct H {public text_builder $slot;} function f('"$holder"' $h):void {text_builder_clear($h->slot);}' 'stable variable storage'
done
reject 'class H {public readonly text_builder $slot; public function __construct(text_builder $x){$this->slot=$x;}}
    function f(H $v):void {text_builder_clear($v->slot);}' 'Cannot modify readonly property'
