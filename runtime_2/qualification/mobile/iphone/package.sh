#!/bin/bash
# Publish two separate optional fixture payloads and link only their restored bytes.
set -euo pipefail
source_root=$(cd "$1" && pwd -P)
host=$(cd "$2" && pwd -P)
work=$3
iphone=$(cd "$(dirname "$0")" && pwd -P)
mkdir "$work"
work=$(cd "$work" && pwd -P)
mkdir "$work/bundles"
llvm="$(brew --prefix llvm@18)/bin"
export SCPP_MOBILE_CLANG="$llvm/clang" SCPP_MOBILE_AR="$llvm/llvm-ar"
export SCPP_PHP_EXECUTABLE=php XDEBUG_MODE=off
for target in ios-arm64-device ios-arm64-simulator; do
  bash "$source_root/runtime_2/qualification/mobile/publish.sh" "$target" "$work/bundles/$target"
done
pair="$work/restored"
python3 -B "$iphone/check_package.py" "$source_root" "$host" "$work/bundles" "$pair"
(cd "$pair/moved pair" && /usr/bin/shasum -a 256 -c ./*.sha256)
python3 -B "$iphone/device.py" "$pair/ios-arm64-device" "$pair/ios-arm64-simulator" "$work/device"
udid=$(xcrun simctl list devices available --json | jq -er '
  [.devices | to_entries[] | select(.key | contains(".iOS-18-")) |
     .value[] | select(.isAvailable and (.name | startswith("iPhone")))] |
     sort_by(.name != "iPhone SE (3rd generation)") | first.udid')
sdk="$pair/ios-arm64-simulator"
bash "$iphone/run.sh" "$sdk" "$(jq -er .sha256 "$sdk/manifest.json")" "$work/ios-smoke" "$udid"
