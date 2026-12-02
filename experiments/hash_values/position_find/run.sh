#!/usr/bin/env bash
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
root=$(cd "$here/../../.." && pwd)
out=$(mktemp -d)
trap 'rm -rf "$out"' EXIT
python3 "$here/variants.py" "$root" "$out"
flags=(-std=c++23 -stdlib=libc++ -O3 -DNDEBUG -I"$root/runtime/generated/public" -I"$out")
prefix=
if [[ ${1:-} == coalesced ]]; then
    python3 "$here/coalesced.py" "$root" "$out"
    flags+=(-DBENCH_COALESCED)
    prefix=coalesced-
fi
link=("$root/build/clang/libscpp_runtime.a" -Wl,--gc-sections -fuse-ld=mold)
clang++ "${flags[@]}" -c "$out/variants.cc" -o "$out/variants.o"
for phase in time heap; do
    extra=()
    if [[ $phase == heap ]]; then extra=(-DCOUNT_ALLOCATIONS); fi
    clang++ "${flags[@]}" "${extra[@]}" "$here/bench.cpp" "$out/variants.o" "${link[@]}" -o "$out/$phase"
    taskset -c "${BENCH_CPU:-6}" "$out/$phase" > "$here/$prefix$phase.csv"
done
