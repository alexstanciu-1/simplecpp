#!/usr/bin/env bash
set -euo pipefail
sdk=runtime_next/string
out=$(mktemp -d)
trap 'rm -rf "$out"' EXIT
cp -r "$sdk/src" "$out/src"
for m in cpp llvm; do
    pkg="$out/$m"
    base=$(bash "$sdk/build.sh" "$m" "$pkg")
    cp "$sdk/src/storage.phs" "$out/src/"
    sed -i 's/"text index"/"changed index"/g' "$out/src/storage.phs"
    changed=$(bash "$sdk/build.sh" "$m" "$pkg" "$out/src")
    [[ $base != "$changed" ]]
    cmp "$base/string.hpp" "$changed/string.hpp"
    sed 's/"push": "StringStorage::push"/"push": "StringStorage::clear"/' "$sdk/provider.json" >"$out/bad.json"
    if bash "$sdk/build.sh" "$m" "$pkg" "$out/src" "$out/bad.json" >"$out/error" 2>&1; then exit 1; fi
    grep -q 'Invalid SDK string binding: push' "$out/error"
    [[ $(php "$sdk/package.php" check "$pkg") == "$changed" ]]
    sed 's/inline_terminated_bytes_v2/compact_terminated_bytes_v1/' "$sdk/provider.json" >"$out/bad.json"
    if bash "$sdk/build.sh" "$m" "$pkg" "$out/src" "$out/bad.json" >"$out/error" 2>&1; then exit 1; fi
    grep -q 'Invalid SDK string binding: profile' "$out/error"
    sed -i 's/byte,23,64/byte,22,64/g' "$out/src/storage.phs"
    if bash "$sdk/build.sh" "$m" "$pkg" "$out/src" >"$out/error" 2>&1; then exit 1; fi
    grep -q 'Invalid SDK string binding: byte storage policy' "$out/error"
    [[ $(php "$sdk/package.php" check "$pkg") == "$changed" ]]
    cp "$sdk/src/storage.phs" "$out/src/"
    sed -i '/function compare_bytes(const StringStorage/,$d' "$out/src/storage.phs"
    if bash "$sdk/build.sh" "$m" "$pkg" "$out/src" >"$out/error" 2>&1; then exit 1; fi
    [[ $(php "$sdk/package.php" check "$pkg") == "$changed" ]]
    restored=$(bash "$sdk/build.sh" "$m" "$pkg")
    [[ $base == "$restored" ]]
    fresh=$(bash "$sdk/build.sh" "$m" "$out/new-$m")
    cmp "$fresh/interface.json" "$restored/interface.json"
    echo stale >>"$fresh/provider.a"
    if php "$sdk/package.php" check "$out/new-$m" >"$out/error" 2>&1; then exit 1; fi
    grep -q 'Incompatible string SDK' "$out/error"
    echo "$m interface, body change, error recovery and fresh equivalence passed"
done
