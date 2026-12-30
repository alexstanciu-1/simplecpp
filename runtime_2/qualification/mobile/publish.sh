#!/usr/bin/env bash
# Build the isolated Runtime 2 embedded qualification archive.
set -euo pipefail

if [[ $# != 2 || -e "$2" || -L "$2" ]]; then
    echo 'Usage: publish.sh TARGET FRESH_OUTPUT_DIRECTORY' >&2
    exit 1
fi
source_dir=$(cd "$(dirname "$0")" && pwd)
repo=$(cd "$source_dir/../../.." && pwd)
output_parent=$(cd "$(dirname "$2")" && pwd)
output="$output_parent/$(basename "$2")"
work=$(mktemp -d "$output_parent/.scpp-mobile.XXXXXXXX")
trap 'rm -rf -- "$work"' EXIT
php_driver=${SCPP_PHP_EXECUTABLE:-php8.5}
clang_driver=${SCPP_MOBILE_CLANG:-clang}
if [[ -n ${SCPP_MOBILE_AR:-} ]]; then
    archive_driver=$SCPP_MOBILE_AR
elif command -v llvm-ar >/dev/null; then
    archive_driver=llvm-ar
elif command -v llvm-ar-18 >/dev/null; then
    archive_driver=llvm-ar-18
elif [[ $(uname -s) == Darwin ]]; then
    archive_driver=$(xcrun --find ar)
else
    echo 'Set SCPP_MOBILE_AR to a target-compatible archive tool' >&2
    exit 1
fi

mkdir -p "$work/runtime_2/platform" "$work/tools" "$work/source" "$work/bundle"
rsync -a --exclude=/generated/ --exclude=/tests/ --exclude=/docs/ "$repo/compiler/" "$work/compiler/"
cp -R "$repo/tools/api_generator" "$work/tools/"
cp "$repo/runtime_2/platform/embedded.json" "$work/runtime_2/platform/"
cp -R "$repo/runtime_2/collections" "$work/runtime_2/"
cp -R "$repo/runtime_2/string" "$work/string"
cp "$repo/runtime_2/"{module.json,numeric.module.json} "$work/runtime_2/"
cp "$repo/runtime_2/publish_text.php" "$work/"
cp "$source_dir/"{publish.php,embedded_smoke.c,embedded_smoke.h,smoke.phs} "$work/source/"
cp "$repo/runtime_2/platform/observation."{phs,h,json} "$work/source/"
printf '\n' >> "$work/source/observation.phs"
cat "$repo/runtime_2/platform/embedded.phs" >> "$work/source/observation.phs"

"$php_driver" "$work/compiler/metadata/publish.php" "$work/compiler/generated" "--embedded-target=$1"
"$php_driver" "$work/publish_text.php" "--embedded-target=$1"
ZERO_AR_DATE=1 "$php_driver" "$work/source/publish.php" "$1" "$work" "$clang_driver" "$archive_driver"
mv "$work/bundle" "$output"
