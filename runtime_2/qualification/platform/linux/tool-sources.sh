#!/usr/bin/env bash
# Resolve the exact source versions in an extracted SDK using the producer's
# authenticated APT indexes. Never unpack or execute downloaded source code.
set -euo pipefail
sdk=$(realpath "${1:?expected relocated SDK}")
work=$(realpath "${2:?expected evidence directory}")
review=$(realpath "$(dirname "$0")/../../../platform/linux/tools/source_review.py")
options=()
if [[ -n ${3:-} ]]; then options+=(--core "$(realpath "$3")"); fi
python3 -B "$review" "$sdk" "${options[@]}" > "$work/source-inventory.json"
jq -er '.sources | keys[]' "$work/source-inventory.json" > "$work/source-versions.txt"
mapfile -t versions < "$work/source-versions.txt"
(( ${#versions[@]} > 0 ))
mkdir "$work/source-archives"
cd "$work/source-archives"
apt-get --download-only --only-source source "${versions[@]}"
python3 -B "$review" "$sdk" "${options[@]}" --sources "$PWD" > "$work/source-receipt.json"
jq -e '(.unindexed_packages == []) and
       (all(.sources[]; (.source_files | length) >= 2))' "$work/source-receipt.json"
