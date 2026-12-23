#!/usr/bin/env bash
# Run from the repository root with a disposable output directory.
set -euo pipefail
export SCPP_COMPACT_BUFFER=1 SCPP_SHARED_GENERICS=unified
root=$PWD
src=$root/compiler/tests/compiler_capabilities/runtime_collections/coordinator
out=$1
mkdir -p "$out"
cd "$out"
printf '{"cxx":"clang++","flags":["-std=c++23","-stdlib=libc++","-I","%s/runtime/generated/public","-I","%s/compiler/05_backend/native"],"cache":"%s/build/clang/native-qualification"}' "$root" "$root" "$root" >config.json
flags=(-std=c++23 -stdlib=libc++ -O1 -Wno-override-module -fsanitize=address,undefined -fno-sanitize-recover=all -I. -I"$root/compiler/05_backend/native" -I"$root/runtime/generated/public")
cp -R "$root/runtime_next/src/collections" lib
for mode in cpp llvm; do
    php "$root/compiler/main.php" build lib "$root/build/clang/native-layout/facts.json" "$mode/gen" "$mode/bin" "$PWD/config.json" "--ir-$mode" >"$mode.json"
    if [[ $mode == cpp ]]; then
        files=(cpp/gen/library-cpp/*.cpp)
        python3 - "${files[@]}" >exports.hpp <<'PY'
from pathlib import Path
import re,sys
functions = {'RuntimeVector::resize', 'RuntimeHash::put', 'RuntimeHash::remove', 'RuntimeHash::clear'}
for src in sys.argv[1:]:
    for line in Path(src).read_text().splitlines():
        m = re.match(r'^extern "C" void (scpp_g_\w+_export_\w+_([a-f0-9]+))\(.*\) \{$', line)
        if not m: continue
        name = bytes.fromhex(m[2]).decode()
        if name in functions:
            functions.remove(name)
            print(line[:-2] + ';')
            print('#define', name.split('::')[1] + '_export', m[1])
assert not functions, functions
PY
    else
        files=()
        for f in llvm/gen/library-llvm/*.ll; do
            sed '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f" >"${f##*/}"
            files+=("${f##*/}")
        done
    fi
    clang++ "${flags[@]}" "$src/rollback.cpp" "${files[@]}" "$root"/build/clang/libscpp_{llvm_support,runtime}.a -o "rollback-$mode"
    ASAN_OPTIONS=detect_leaks=1 "./rollback-$mode"
    echo "$mode rollback passed"
done
