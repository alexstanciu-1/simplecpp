#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
source experiments/sparse_hash/env.sh
for lang in cpp llvm; do
    php "$s/publish.php" "$out/$lang" "$lang"
    ext=cpp
    if [[ $lang == llvm ]]; then ext=ll; fi
    files=("$out/$lang/work/collections/library-$lang/"*."$ext")
    [[ ${#files[@]} == 1 ]]
    if [[ $lang == llvm ]]; then opt-18 -passes=verify -disable-output "${files[0]}"; fi
    pin=$(php -r 'echo json_decode(file_get_contents($argv[1]),true)["publication"];' "$out/$lang/pkg/module.json")
    php "$s/bind.php" "$out/$lang/pkg/$pin/interface.json" "$out/$lang" int string
    clang++ "${flags[@]}" -c "${files[0]}" -o "$out/$lang.o"
    nm -g --defined-only "$out/$lang.o" |grep -c ' T scpp_g_'
done
for file in calls.inc contexts.inc;do cmp "$out/cpp/$file" "$out/llvm/$file";cp "$out/cpp/$file" "$out/$file";done
clang++ "${flags[@]}" -c "$s/abi.cpp" -o "$out/abi.o"
for test in storage transfer; do
    clang++ "${flags[@]}" "$s/$test.cpp" "${libs[@]}" -o "$out/$test"
    "$out/$test"
done

for lang in cpp llvm;do clang++ "${flags[@]}" "$s/grid.cpp" "$out/$lang.o" "$out/abi.o" "${libs[@]}" -o "$out/$lang-grid"; "$out/$lang-grid";done
