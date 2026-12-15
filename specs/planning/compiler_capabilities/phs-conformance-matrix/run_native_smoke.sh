#!/usr/bin/env bash
set -euo pipefail

snapshot=$1
backend=$2
folder=$(cd "$(dirname "$0")" && pwd)
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
cp "$folder/evidence/representative-native.phs" "$work/main.phs"
printf '%s\n' '{"entry":"main.phs","sources":["main.phs"]}' > "$work/module.json"
export XDEBUG_MODE=off
cd "$snapshot"

php compiler/tools/lowered_ir.php "$backend" "$work/module.json" "$work/units"
mapfile -t units < <(find "$work/units" -name '*.cpp' -type f | sort)
if [[ $backend == llvm ]]; then
    while IFS= read -r unit; do
        opt-18 -passes=verify -disable-output "$unit"
        units+=("$unit")
    done < <(find "$work/units" -name '*.ll' -type f | sort)
    units+=(compiler/05_backend/emit_llvm/native/{entry,cleanup,boxed}.cpp)
fi
clang++-18 -O0 -std=c++23 -stdlib=libc++ -Iruntime/generated/public "${units[@]}" build/clang/libscpp_runtime.a -o "$work/app"
actual=$("$work/app")
printf 'output=%s\n' "$actual"
test "$actual" = '2.5|0|5|12'
