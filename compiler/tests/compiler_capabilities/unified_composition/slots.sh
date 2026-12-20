#!/usr/bin/env bash
# From the repository root on dev002. Give each run a fresh disposable root.
set -euo pipefail
src=$(dirname "$0")
root=${1:?supply a fresh output directory}
mkdir "$root"
for route in unified 0; do
    export SCPP_SHARED_GENERICS=$route
    for suite in references resumption; do
        out="$root/$route-$suite"
        php "$src/$suite.php" "$out"
        bash "$src/native.sh" "$out"
    done
done
for backend in cpp llvm; do
    SCPP_SHARED_GENERICS=unified php "$src/edits.php" "$root/edits-$backend" "$backend" visible --slots
done
