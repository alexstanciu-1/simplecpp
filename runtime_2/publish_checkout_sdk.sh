#!/bin/bash
# Keep each published checkout SDK available to launchers already using it.
set -euo pipefail
root=$1
export SCPP_PHP_EXECUTABLE=$2
mkdir -p -- "$root"
generation=$(mktemp -d -- "$root/sdk.XXXXXXXX")
trap 'rm -rf -- "$generation"' EXIT
bash "$(dirname "$0")/stage.sh" "$generation/simplecpp" --boxed-sdk --cooperative-async --threaded-workers

# Only this rename changes which complete generation new launchers see.
ln -s -- "${generation##*/}/simplecpp" "$generation/current"
trap - EXIT
mv -Tf -- "$generation/current" "$root/current"
