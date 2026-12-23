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
    symbol=$(php -r 'echo json_decode(file_get_contents($argv[1]),true)["records"]["SparseProbe"]["methods"]["masks"]["symbol"];' "$out/$lang/pkg/$pin/interface.json")
    clang++ "${flags[@]}" -c "${files[0]}" -o "$out/$lang.o"
    clang++ "${flags[@]}" -DOBSERVE="$symbol" "$s/storage.cpp" "$out/$lang.o" "$s/abi.cpp" "${libs[@]}" -o "$out/$lang-check"
    "$out/$lang-check"
done
