#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
source experiments/sparse_hash/env.sh
dir=$out/dispatch
mkdir -p "$dir"
pin=$(php -r 'echo json_decode(file_get_contents($argv[1]),true)["publication"];' "$out/llvm/pkg/module.json")
SPARSE_DISPATCH=1 php "$s/bind.php" "$out/llvm/pkg/$pin/interface.json" "$dir" int string
cmp "$out/contexts.inc" "$dir/contexts.inc"
flags=(-iquote "$dir" "${flags[@]}" -DNDEBUG -DSPARSE_BITMAP_PLAN -DSPARSE_CANDIDATES)
libs=(-nostdlib++ -Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a /usr/lib/llvm-18/lib/{libc++,libc++abi,libunwind}.a -Wl,--end-group -lpthread)
clang++ "${flags[@]}" -c "$s/bench.cpp" -o "$dir/host.o"
for mode in entry pair inline dual split splitpair;do
    defs=()
    if [[ $mode == split* ]];then defs+=(-DSPARSE_OUTLINE_FALLBACK);fi
    if [[ $mode == split || $mode == inline || $mode == dual || $mode == splitpair ]];then defs+=(-DSPARSE_INLINE_SITE);fi
    if [[ $mode == pair || $mode == dual || $mode == splitpair ]];then defs+=(-DSPARSE_PAIR);fi
    clang++ "${flags[@]}" "${defs[@]}" -flto -c "$s/dispatch.cpp" -o "$dir/$mode.o"
    for lang in cpp llvm;do
        exe=$dir/$lang-$mode-bench
        clang++ -O2 -flto -fuse-ld=lld "$dir/host.o" "$dir/$mode.o" "$out/candidate/$lang.o" "$out/candidate/e.o" "${libs[@]}" -o "$exe"
        "$exe" 256 | cut -d, -f1-3,5-6 |diff "$out/candidate/check" -
        nm -S --radix=d "$exe" |grep -E 'candidate_dispatch|3a3a706f736974696f6e$'
    done
done
cp "$out"/candidate/{cpp-base,llvm-base,cpp-e,llvm-e,typed,hand,swiss}-bench "$dir/"
cp "$s/candidate.py" "$dir/"
full=$dir/general
mkdir -p "$full"
clang++ "${flags[@]}" -USPARSE_CANDIDATES -c "$s/bench.cpp" -o "$full/host.o"
for lang in cpp llvm;do
    for mode in base e split splitpair;do
        inputs=("$out/read-host.o" "$out/candidate/$mode.o")
        if [[ $mode == split* ]];then inputs=("$full/host.o" "$dir/$mode.o" "$out/candidate/e.o");fi
        clang++ -O2 -flto -fuse-ld=lld "${inputs[@]}" "$out/candidate/$lang.o" "${libs[@]}" -o "$full/$lang-$mode-bench"
    done
done
cp "$out/typed-read-bench" "$full/typed-bench"
cp "$out/swiss-bench" "$full/swiss-bench"
for exe in "$full"/*-bench;do "$exe" 128 |cut -d, -f1-3,5 |diff "$out/read.check" -;done
cp "$s/lookup.py" "$full/"
