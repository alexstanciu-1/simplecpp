#!/usr/bin/env bash
# Inspect definitions in each independent application, excluding declarations and calls.
set -euo pipefail
root=$(realpath "$1")
echo family,backend,shared,concrete,forced
total=0
for manifest in "$root"/*/module.json; do
    name=$(basename "$(dirname "$manifest")")
    expected=8
    case "$name" in entry|optional_text) expected=5 ;; esac
    for backend in cpp llvm; do
        ext=cpp
        shared='^extern .*void scpp_g_.* \{'
        concrete='^[[:alnum:]_:<> ,*&]+ fn_.*generic.* \{'
        if [[ $backend == llvm ]]; then
            ext=ll
            shared='^define .*@scpp_g_'
            concrete='^define .*@fn_.*generic'
        fi
        for mode in "" "-forced"; do
            grep -Fxq "$name $backend passed" "$root$mode.log"
            file="$root$mode-build/$name/$backend/$name/ops.$ext"
            test -s "$file"
            s=$(grep -Ec "$shared" "$file" || true)
            c=$(grep -Ec "$concrete" "$file" || true)
            if [[ -z $mode ]]; then
                echo -n "$name,$backend,$s,$c,"
                (( s == expected && c == 8 - expected ))
                if [[ $backend == llvm ]]; then
                    grep -Fq '@scpp_g_grow(ptr %layout1' "$file"
                fi
            else
                echo "$c"
                (( s == 0 && c == 8 ))
            fi
        done
        (( ++total ))
    done
done
(( total == 56 ))
