#!/usr/bin/env bash
# On demand. Accept a published collections SDK, with no producer source required.
set -euo pipefail
export XDEBUG_MODE=off
sdk=$(realpath "${1:?collections SDK root}")
pin=$(cat "$sdk/current")
src=compiler/tests/compiler_capabilities/runtime_collections/native_io
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir "$work/app"
cp "$src"/{main.phs,client.cpp,client.js} "$work/app/"
echo '{"name":"example","sources":["main.phs","client.cpp","client.js"],"entry":"main.phs","general_api":true}' >"$work/app/module.json"
echo '{"cxx":"clang++","flags":["-std=c++23","-stdlib=libc++","-O2"],"cache":"'$work'/cache","sdk":{"root":"'$sdk'","sha256":"'$pin'"}}' >"$work/toolchain.json"
long="long enough to exceed the inline string capacity"
for backend in cpp llvm; do
    out="$work/$backend"
    php compiler/main.php build "$work/app" "$sdk/$pin/native-layout/facts.json" "$out/gen" "$out/bin" \
        "$work/toolchain.json" "--ir-$backend" >"$work/report" 2>&1 || { tail -c 2400 "$work/report"; exit 1; }
    actual=$("$out/bin/program" test "" "$long") || { echo "$backend failed with status $?"; exit 1; }
    test "$actual" = "start,test,,$long|start;test;;$long"
    echo "$backend native collection I/O passed"
done
# All applied records share an implementation class. The exact applied type must still match.
echo '$items vector<int>; echo implode("", $items);' >"$work/app/main.phs"
if php compiler/main.php build "$work/app" "$sdk/$pin/native-layout/facts.json" "$work/bad/gen" "$work/bad/bin" \
    "$work/toolchain.json" --ir-llvm >"$work/report" 2>&1; then
    echo "accepted a non-string vector"
    exit 1
fi
grep -q 'implode requires' "$work/report" || { cat "$work/report"; exit 1; }
