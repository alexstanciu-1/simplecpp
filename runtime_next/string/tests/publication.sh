#!/usr/bin/env bash
set -euo pipefail
out=$(mktemp -d)
trap 'rm -rf "$out"' EXIT
sdk=$(dirname "$0")/..
for m in cpp llvm; do
    mkdir "$out/$m"
    SCPP_COMPACT_BUFFER=1 "$1" "$sdk/publish.php" "$m" "$out/$m" "$sdk/src" "$sdk/provider.json" "$2"
    grep -q sdk_text_append "$out/$m/provider.cpp"
    grep -q sdk_text_compare "$out/$m/sdk_text.h"
    [[ $(grep -c ' sdk_text_' "$out/$m/sdk_text.h") == 20 ]]
    if [[ $m == llvm ]]; then grep -Fq '%r_StringStorage = type { [2 x i64] }' "$out/$m/storage.ll"; fi
done
