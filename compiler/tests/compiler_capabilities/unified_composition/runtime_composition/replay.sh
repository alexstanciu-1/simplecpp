#!/usr/bin/env bash
# On demand from the project root on dev002. Use two checkouts with identical runtime publication.
set -euo pipefail
out=$(realpath -m "${1:?fresh output directory}")
reference=$(realpath "${2:?reference checkout}")
here=$(dirname "$0")
src="$here/.."
mkdir -p "$out"
mkdir "$out/matrix"
mapfile -t suites < <(php "$src/matrix.php" --list | tr ' ' '\n')

shard() {
    local mode=$1 id=$2 tool=compiler filter=--verify suite dest n
    local options=()
    export SCPP_GENERIC_VISIBILITY=visible
    case $mode in
        forced) options=(--specialize); filter='/.*/' ;;
        previous) export SCPP_SHARED_GENERICS=unified; tool="$reference/compiler"; options=(--reference); filter='/.*/' ;;
        *) export SCPP_GENERIC_VISIBILITY="$mode" ;;
    esac
    for ((n=id;n<${#suites[@]};n+=5)); do
        suite=${suites[n]}
        dest="$out/matrix/$mode/$suite"
        echo "$suite"
        php "$src/matrix.php" "$dest" "$tool" "$filter" "--$suite" "${options[@]}"
        if [[ $mode != previous ]]; then bash "$src/native.sh" "$dest" "$tool"; fi
    done
    echo completed "$mode" "$id"
}

physical() {
    local mode=$1 tool=compiler dest="$out/physical-$1"
    local options=()
    export SCPP_GENERIC_VISIBILITY=visible
    case $mode in
        forced) options=(--specialize) ;;
        previous) export SCPP_SHARED_GENERICS=unified; tool="$reference/compiler" ;;
        *) export SCPP_GENERIC_VISIBILITY="$mode" ;;
    esac
    php "$src/physical_scale.php" "$dest" "$tool" "${options[@]}" >"$dest.counts"
    bash "$src/native.sh" "$dest" "$tool"
    echo done
}

modes=(previous forced visible shared inline)
jobs=()
for mode in "${modes[@]}"; do
    for id in {0..4}; do
        shard "$mode" "$id" >"$out/matrix/$mode-$id.log" 2>&1 &
        jobs+=($!)
    done
done
failed=0
for id in "${jobs[@]}"; do wait "$id" || failed=1; done
if ((failed)); then echo "Check $out/matrix/*.log" >&2; exit 1; fi
php "$src/compare.php" "$out"/matrix/{previous,forced,visible,shared,inline} >"$out/matrix/output.csv"
jobs=()
for mode in "${modes[@]}"; do
    physical "$mode" >"$out/physical-$mode.log" 2>&1 &
    jobs+=($!)
done
for id in "${jobs[@]}"; do wait "$id" || failed=1; done
if ((failed)); then echo "Check $out/physical-*.log" >&2; exit 1; fi
python3 -B "$here/review.py" "$out"
