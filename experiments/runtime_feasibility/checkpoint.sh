#!/usr/bin/env bash
# First run the runtime_visibility check on an LLVM SDK to create the profiles.
set -euo pipefail
src=experiments/runtime_feasibility
work=$(realpath -m "$1")
profiles=$(realpath "$2")
mkdir -p "$work"
for selection in abi size read both; do
    bash "$src/build.sh" "$work/$selection" ll "$profiles/$selection" &
done
wait
for selection in abi size read both; do
    ln -s "$work/$selection/ll" "$work/ll-$selection"
    test -s "$work/ll-$selection/count.csv"
done
taskset -c 6 python3 "$src/measure.py" "$work" ll-abi ll-size ll-read ll-both
grep -E '^(1,4096|5,19|8,4096),' "$work/results.csv"
