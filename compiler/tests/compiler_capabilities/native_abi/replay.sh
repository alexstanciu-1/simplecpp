#!/usr/bin/env bash
# Run in a disposable SDK copy to exercise qualification, stale data and recovery.
set -euo pipefail
export XDEBUG_MODE=off
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
facts="$PWD/build/clang/native-layout/facts.json"
cp -r compiler runtime_next "$work/"
ln -s "$PWD/runtime" "$work/runtime"
ln -s "$PWD/tools" "$work/tools"
cd "$work"
meta=runtime_next/metadata/core.json
pub=build/clang/runtime_next/core/abi.json
mkdir -p "$(dirname "$pub")"
qualify() { php runtime_next/qualify.php core "$pub" clang++; }
emit() { php compiler/main.php project runtime_next/src/core "$facts" "$2" "--ir-$1"; }
qualify
cp -p "$meta" original
cp -p "$pub" reference
for backend in cpp llvm; do emit "$backend" "out-$backend" > /dev/null; done
sed -i 's/"constant":64/"constant":96/' "$meta"
touch -r original "$meta"
for backend in cpp llvm; do
    if emit "$backend" "out-$backend" >error 2>&1 || ! grep -q 'Stale ABI publication' error; then cat error; exit 1; fi
done
qualify
touch -r reference "$pub"
for backend in cpp llvm; do
    emit "$backend" "out-$backend" > /dev/null
    emit "$backend" "fresh-$backend" > /dev/null
    grep -rE 'malloc\(.*96\)' "out-$backend" --include='*.cpp' --include='*.ll' >/dev/null
    for f in "out-$backend/"*.ll "out-$backend/units/"*/*.cpp "out-$backend/entry.cpp"; do
        [[ -f $f ]] || continue
        cmp "$f" "fresh-$backend/$(realpath --relative-to="out-$backend" "$f")"
    done
done
# A mismatched function declaration must fail Clang qualification, retaining the last good publication.
cp "$pub" good
sed -i 's/"symbol":"ffsll"/"symbol":"ffs"/' "$meta"
if qualify >error 2>&1 || ! grep -q 'header/signature/link mismatch' error; then cat error; exit 1; fi
cmp "$pub" good
cp original "$meta"
qualify
cmp "$pub" reference
for backend in cpp llvm; do
    emit "$backend" "out-$backend" > /dev/null
    grep -rE 'malloc\(.*64\)' "out-$backend" --include='*.cpp' --include='*.ll' >/dev/null
done
echo 'Both backends rejected stale metadata, matched clean builds and recovered after a signature mismatch'
