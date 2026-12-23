#!/usr/bin/env bash
# The complete grid runs on dev002. Use a fresh path and pass an optional cohort size.
set -euo pipefail
src=$(dirname "$0")
root=$1
case ${2:-} in
    --*) mode=$2; batch= ;;
    *) mode=${3:-}; batch=${2:-} ;;
esac
case $mode in
    "") total=4096; batch=${batch:-64} ;;
    --tags) total=64; batch=${batch:-64} ;;
    --integers) total=343; batch=${batch:-49} ;;
    --optional) total=1000; batch=${batch:-50} ;;
    --predicates) total=512; batch=${batch:-64} ;;
    *) echo "Unknown grid $mode" >&2; exit 2 ;;
esac
[[ $batch =~ ^[1-9][0-9]*$ && $((total % batch)) == 0 ]]
mkdir "$root"
for ((start=0; start<total; start+=batch)); do
    php "$src/scale.php" "$root/part$start" "$start" "$batch" "$mode"
done
bash "$src/native.sh" "$root"
