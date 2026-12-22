#!/usr/bin/env bash
# Run in isolation on dev002 with fresh output and the two installed collections SDK roots.
set -euo pipefail
out=$(realpath -m "$1")
src=experiments/runtime_feasibility
mkdir -p "$out"
for arm in manual production cpp ll; do
    sdk=$2
    if [[ $arm = ll ]];then sdk=$3; fi
    bash "$src/build.sh" "$out" "$arm" "$sdk"
    if [[ $arm = cpp || $arm = ll ]]; then
        BYTE_VIEWS=${BYTE_VIEWS:-1} bash "$src/build.sh" "$out/views" "$arm" "$sdk"
        ln -s "views/$arm" "$out/view-$arm"
    fi
done
taskset -c 6 python3 "$src/measure.py" "$out" production manual cpp ll view-cpp view-ll
