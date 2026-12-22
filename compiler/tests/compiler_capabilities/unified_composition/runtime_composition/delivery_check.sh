#!/usr/bin/env bash
# Run from the project root on dev002 with a fresh disposable directory.
set -euo pipefail
out=$(realpath -m "$1")
qa=$(dirname "$0")
for profile in compact retained; do
    for width in 32 64; do
        for slots in 0 4; do
            if [[ $profile == retained && ($width != 32 || $slots != 0) ]]; then continue; fi
            group="$out/$profile/slots${slots}_$width"
            mkdir -p "$group"
            cp -r "$qa/delivery/." "$group/"
            sed -i "s/,4,32>/,$slots,$width>/g" "$group/"*.phs
        done
    done
    compact=1
    if [[ $profile == retained ]]; then compact=0; fi
    SCPP_COMPACT_BUFFER=$compact bash "$qa/../native.sh" "$out/$profile"
done
