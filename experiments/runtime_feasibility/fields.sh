#!/usr/bin/env bash
# Build the split and single-record CSV comparisons from the project root.
set -euo pipefail
out=$1
shift
src=experiments/runtime_feasibility
export FIELDS_ONLY=1 BYTE_VIEWS=2
for policy in "$@"; do
    if [[ $policy == references ]]; then
        for kind in manual production; do bash "$src/build.sh" "$out" "$kind"; done
    fi
    for target in cpp llvm; do
        sdk="$out/sdk-$target"
        if [[ $policy == references ]]; then
            for kind in sdk sdk-move; do bash "$src/build.sh" "$out/$target" "$kind" "$sdk"; done
        else
            arm=cpp
            if [[ $target == llvm ]]; then arm=ll; fi
            FIELD_POLICY="$policy" bash "$src/build.sh" "$out/$policy" "$arm" "$sdk"
        fi
    done
done
