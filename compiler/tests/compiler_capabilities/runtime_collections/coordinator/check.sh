#!/usr/bin/env bash
# From the repository root, against a fresh CMake default build.
set -euo pipefail
export SCPP_SHARED_GENERICS=unified
root=$PWD
t=$root/compiler/tests/compiler_capabilities/runtime_collections/coordinator
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cd "$work"
mkdir app
echo '{"name":"app","general_api":true,"sources":["main.phs"]}' >app/module.json
printf '{"cxx":"clang++","flags":["-std=c++23","-stdlib=libc++","-I","%s/runtime/generated/public","-I","%s/compiler/05_backend/native"],"cache":"%s/build/clang/native-qualification"}' "$root" "$root" "$root" >config.json
for policy in 0 1; do
    export SCPP_COMPACT_BUFFER=$policy
    cp "$t/buffer.phs" app/main.phs
    if [[ $policy == 1 ]]; then cat "$t/policy.inc" >>app/main.phs; fi
    for target in cpp llvm; do
        out=$policy-$target
        php "$root/compiler/main.php" build app "$root/build/clang/native-layout/facts.json" "$out/gen" "$out/bin" "$PWD/config.json" "--ir-$target" >report
        test "$("$out/bin/program")" = reused
        echo "erase/reset $out passed"
    done
done
