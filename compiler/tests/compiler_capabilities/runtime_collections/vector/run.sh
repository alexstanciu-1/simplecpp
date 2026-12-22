#!/usr/bin/env bash
# On demand. Publish the vector source independently of other collection exports.
set -euo pipefail
export SCPP_COMPACT_BUFFER=1 SCPP_SHARED_GENERICS=unified XDEBUG_MODE=off
root=$PWD
src=compiler/tests/compiler_capabilities/runtime_collections/vector
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir "$work/lib" "$work/app"
cp runtime_next/src/collections/vector.phs "$work/lib/"
cp "$src/main.phs" "$work/app/"
cd "$work"
echo '{"kind":"library","name":"collections","sources":["vector.phs"]}' >lib/module.json
echo '{"cxx":"clang++","flags":["-std=c++23","-stdlib=libc++","-I","'$root'/runtime/generated/public","-I","'$root'/compiler/05_backend/native"],"cache":"'$root'/build/clang/native-qualification"}' >config.json
build() {
    php "$root/compiler/main.php" build "$1" "$root/build/clang/native-layout/facts.json" "$2/gen" "$2/bin" "$work/config.json" "--ir-$3" >report 2>&1 || { tail -c 2000 report; return 1; }
}
client() {
    echo '{"name":"app","general_api":true,"sources":["main.phs"],"dependencies":{"collections":{"path":"../'$1'"}}}' >app/module.json
    build app "$2" "$3"
    actual=$("$2/bin/program") || { echo "$2 failed with status $?"; return 1; }
    test "$actual" = "vector passed"
    echo "$2 passed"
}
for backend in cpp llvm; do
    client lib "source-$backend" "$backend"
    build lib "provider-$backend" "$backend"
    nm -g --defined-only "provider-$backend/bin/"*/*.a >symbols
    test "$(grep -c ' T scpp_g_' symbols)" = 11
done
rm -rf lib
for provider in cpp llvm; do
    for target in cpp llvm; do
        client "provider-$provider/bin" "$provider-$target" "$target"
    done
done
