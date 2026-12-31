#!/usr/bin/env bash
# Report the width boundary independently. A lowering limitation never counts as a runtime pass.
set -euo pipefail
src=$(dirname "$0")
root=${1:?supply a fresh output directory}
mkdir "$root"
for route in unified forced; do
    options=()
    if [[ $route == forced ]]; then options=(--specialize); fi
    out="$root/$route"
    php "$src/references.php" "$out" --conflicts
    status=0
    bash "$src/native.sh" "$out" "${options[@]}" >"$out.log" || status=$?
    run=0
    blocked=0
    required=0
    while read -r group backend result; do
        # A compact field already has a descriptor for these reads and writes.
        # A new lowering diagnostic here is a regression even if the totals still balance.
        if [[ $route == unified && $group =~ ^slots_[^_]+_(view|forward|equal|write)_field$ ]]; then
            if [[ $result != passed ]]; then
                echo "Lost a working compact borrow for $group $backend" >&2
                exit 1
            fi
            ((++required))
        fi
        if [[ $result == passed ]]; then
            ((++run))
        elif [[ $result == 'emission failed' ]] && grep -q 'Unavailable reference storage conversion' "$out-build/$group/$backend.log"; then
            ((++blocked))
        else
            echo "Unexpected result for $route $group $backend $result" >&2
            exit 1
        fi
    done <"$out.log"
    echo "$route  $run native passes  $blocked unavailable reference layouts"
    [[ $route != unified || $required == 64 ]]
    [[ $((run+blocked)) == 158 && $status == $((blocked>0)) ]]
done
