#!/usr/bin/env bash
set -euo pipefail
export ASAN_OPTIONS=detect_leaks=1
for mode in cpp llvm; do
    sdk="$1/sdk-$mode"
    SANITIZE=1 php runtime_next/string/package.php publish-collections "$sdk" "$mode" runtime_next/string/src runtime_next/string/provider.json
    arm=cpp
    if [[ $mode == llvm ]];then arm=ll;fi
    CHECK_LIFETIME=1 bash experiments/runtime_feasibility/build.sh "$1" "$arm" "$sdk"
    echo "$arm unwind passed"
done
grep -q __asan_report "$1/ll/unit0.ll.checked.ll.o.ll"
