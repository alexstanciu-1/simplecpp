#!/usr/bin/env bash
# Run from the project root on dev002, with the runtime composition profile.
set -euo pipefail
out=$(realpath -m "$1")
qa=$(dirname "$0")
mkdir "$out"
export SCPP_COMPACT_BUFFER=1
for backend in cpp llvm; do
    php "$qa/../edits.php" "$out/edit-$backend" "$backend" visible --permutations
done
for opt in O0 O2 O3 Os; do
    for policy in visible shared inline forced; do
        dir="$out/$opt-$policy"
        mkdir "$dir"
        cp -r "$qa/permutations" "$dir/"
        options=()
        if [[ $policy == forced ]]; then options=(--specialize); fi
        SCPP_GENERIC_VISIBILITY=${policy/forced/shared} OPT=-$opt bash "$qa/../native.sh" "$dir" "${options[@]}"
        for file in "$dir-build"/permutations/{cpp/*/ops.cpp,llvm/*/ops.ll}; do
            test -s "$file"
            shared=$(grep -Ec '^(define .*@|extern .*void )scpp_g_.*\{' "$file" || true)
            concrete=$(grep -Ec '^(define .*@|void )fn_.*generic.*\{' "$file" || true)
            echo "$opt $policy ${file##*.} shared=$shared concrete=$concrete"
            if [[ $policy == forced ]]; then
                (( shared == 0 && concrete == 20 ))
            else
                (( shared == 11 && concrete == 0 ))
                # A relay that only reserves or clears needs independent layouts, no value or stride descriptors.
                for name in reorder reserve_all finish; do
                    signature=$(grep -E "^(define .*@|extern .*void )scpp_g_$name\\(.*\\{" "$file")
                    [[ $(grep -oE 'layout[0-9]+' <<<"$signature" | sort | xargs) == 'layout0 layout1 layout2' ]]
                    if grep -Eq '\b(stride|d)[0-9]+\b' <<<"$signature"; then exit 1; fi
                done
            fi
        done
    done
done
