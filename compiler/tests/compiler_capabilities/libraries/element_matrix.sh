#!/usr/bin/env bash
set -euo pipefail
export XDEBUG_MODE=off
root=$PWD
work=$1
export root
php compiler/tests/compiler_capabilities/libraries/element_matrix.php "$work" | xargs -P8 -n1 bash -c '
    dir=$0
    for target in cpp llvm; do
        if ! php compiler/tools/lowered_ir.php "$target" "$dir/module.json" "$dir-$target" >"$dir/out" 2>"$dir/error"; then
            echo "$(cat "$dir/type") $target $(head -c 210 "$dir/error")"
            exit 1
        fi
        if ! grep -ERq "(call void @scpp_g_|invoke void @scpp_g_|^ +scpp_g_)" "$dir-$target"; then
            echo "$(cat "$dir/type") $target missing shared call"; exit 1
        fi
        if ! find "$dir-$target" -name "*.cpp" -o -name "*.ll" | xargs -n1 clang++ -c -std=c++23 -stdlib=libc++ -Wno-override-module -I"$root/runtime/generated/public" -S -emit-llvm -o /dev/null >"$dir/out" 2>"$dir/error"; then
            echo "$(cat "$dir/type") $target $(head -c 210 "$dir/error")"
            exit 1
        fi
    done'
