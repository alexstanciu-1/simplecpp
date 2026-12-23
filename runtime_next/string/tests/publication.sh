#!/usr/bin/env bash
set -euo pipefail
out=$(mktemp -d)
trap 'rm -rf "$out"' EXIT
sdk=$(dirname "$0")/..
for m in cpp llvm; do
    SCPP_COMPACT_BUFFER=1 "$1" "$sdk/production.php" "$m" "$out/$m" "$2"
    if [[ $m == cpp ]]; then
        cmp "$out/cpp/authored_string.inc" "$sdk/../../runtime/src/sequence/authored_string.inc"
    else
        grep -q '@scpp_text_inline64_range(' "$out/llvm/authored_string.ll"
        ! grep -Eq '@scpp_(inline64_|buffer_|cleanup_throw)' "$out/llvm/authored_string.ll" || exit 1
    fi
    grep -q sdk_text_append "$out/$m/private/provider.cpp"
    grep -q sdk_text_compare "$out/$m/private/sdk_text.h"
    [[ $(grep -c ' sdk_text_' "$out/$m/private/sdk_text.h") == 20 ]]
    if [[ $m == llvm ]]; then grep -Fq '%r_StringStorage = type { [3 x i64] }' "$out/$m/private/storage.ll"; fi
done
