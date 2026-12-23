#!/bin/bash
set -eu
d=$(realpath -m "$1")
mkdir -p "$d/input"
cp "$(dirname "$0")/current.phs" "$d/input/"
echo '{"sources":["current.phs","main.phs"],"entry":"main.phs"}' >"$d/input/module.json"
echo 'echo strong(3); return 0;' >"$d/input/main.phs"
cd "$(dirname "$0")/../.."
for m in cpp llvm; do
    XDEBUG_MODE=off php compiler/tools/lowered_ir.php "$m" "$d/input/module.json" "$d/$m"
done
cp "$d/cpp/input/current.cpp" "$d/llvm/input/current.ll" "$d/"
