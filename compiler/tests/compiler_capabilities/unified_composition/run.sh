#!/usr/bin/env bash
# On demand on dev002, from the repository root. Supply a new directory outside the tree.
# Set SCPP_GENERIC_VISIBILITY to replay one policy. Run scale.sh separately for the Cartesian grids.
set -euo pipefail
src=$(dirname "$0")
root=${1:?supply a fresh output directory}
mkdir "$root"
export SCPP_SHARED_GENERICS=unified
export SCPP_GENERIC_VISIBILITY=${SCPP_GENERIC_VISIBILITY:-visible}
suites=$(php "$src/matrix.php" --list)
for suite in $suites; do
    echo "$suite"
    php "$src/matrix.php" "$root/$suite" compiler --verify "--$suite"
    bash "$src/native.sh" "$root/$suite"
done
bash "$src/lifetime.sh" "$root/lifetime"
for backend in cpp llvm; do
    for extra in "" --methods; do
        php "$src/edits.php" "$root/edit-$backend$extra" "$backend" "$SCPP_GENERIC_VISIBILITY" "$extra"
    done
done
