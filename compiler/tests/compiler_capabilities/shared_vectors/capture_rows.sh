#!/usr/bin/env bash
# On demand in a regex-enabled build with the runtime and LLVM support archives.
set -euo pipefail
build=${1:-build/clang}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir "$work/input"
cp compiler/tests/compiler_capabilities/shared_vectors/capture_rows.phs "$work/input/main.phs"
echo '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["regex"]}}}' > "$work/input/module.json"
for backend in cpp llvm; do
    out="$work/$backend"
    php compiler/tools/lowered_ir.php "$backend" "$work/input/module.json" "$out"
    mapfile -t units < <(find "$out" -name '*.cpp' -o -name '*.ll')
    clang++ -std=c++23 -stdlib=libc++ -O2 -Iruntime/generated/public -Icompiler/05_backend/native \
        "${units[@]}" "$build"/libscpp_{llvm_support,regex,runtime}.a "$build/regex-deps/libpcre2-8.so" -o "$out/check"
    "$out/check"
    echo "$backend capture rows passed"
done
