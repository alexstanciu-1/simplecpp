#!/usr/bin/env bash
# Build the embedded smoke against the supplied, pinned Runtime 2 SDK.
set -euo pipefail

if (( $# < 3 || $# > 4 )); then
  echo 'usage: run.sh BUNDLE EXPECTED_ARCHIVE_SHA256 FRESH_OUTPUT_DIR [SIMULATOR_UDID]' >&2
  exit 2
fi
root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
bundle=$(cd -- "$1" && pwd)
expected=$2
output=$3
requested=${4:-}
timeout=${SCPP_IOS_SMOKE_TIMEOUT:-60}
if [[ ! "$timeout" =~ ^[1-9][0-9]*$ ]]; then
  echo 'SCPP_IOS_SMOKE_TIMEOUT must be a positive number of seconds' >&2
  exit 2
fi
triple=$(python3 -B "$root/verify.py" bundle "$bundle" "$expected")
if [[ $(uname -s):$(uname -m) != Darwin:arm64 ]]; then
  echo 'The iPhone smoke needs an ARM64 macOS host with Xcode and an installed iPhone Simulator runtime' >&2
  exit 1
fi

run_for() {
  python3 -c '
import subprocess, sys
try:
    sys.exit(subprocess.run(sys.argv[2:], timeout=int(sys.argv[1])).returncode)
except subprocess.TimeoutExpired as error:
    print(error, file=sys.stderr)
    sys.exit(124)
' "$@"
}

mkdir -- "$output"
output=$(cd -- "$output" && pwd)
case ${SCPP_IOS_REQUIRE_MINIMUM:-0} in
  0) policy=prefer ;;
  1) policy=minimum ;;
  *) echo 'SCPP_IOS_REQUIRE_MINIMUM must be 0 or 1' >&2; exit 2 ;;
esac
device_info=$(run_for 30 xcrun simctl list --json |
  python3 -B "$root/simulator.py" --reports "$output/reports" --udid "$requested" --policy "$policy")
read -r device state label <<< "$device_info"
reports="$output/reports/$label"
cat "$reports/simulator.json"
app="$output/SimpleCppRuntime2IPhoneSmoke.app"
executable="$app/SimpleCppRuntime2IPhoneSmoke"
mkdir -- "$app"
sdk="$output/sdk"
mkdir -- "$sdk"
archive="$sdk/libscpp_embedded_smoke_v1.a"
cp -- "$bundle/manifest.json" "$output/sdk-manifest.json"
cp -- "$bundle/manifest.json" "$bundle/embedded_smoke.h" "$bundle/libscpp_embedded_smoke_v1.a" "$sdk/"
snapshot_triple=$(python3 -B "$root/verify.py" bundle "$sdk" "$expected")
[[ "$snapshot_triple" == "$triple" ]]
cp -- "$root/Info.plist" "$app/Info.plist"
bundle_id="dev.simplecpp.runtime2.iphone-smoke.$(python3 -c 'import uuid; print(uuid.uuid4().hex)')"
minimum=${triple#arm64-apple-ios}
minimum=${minimum%-simulator}
# The iOS 18.0 installer rejects a plist requiring 18.0.0. Keep the LLVM
# triple intact and omit only a redundant third zero component in the plist.
if [[ "$minimum" =~ ^[0-9]+\.[0-9]+\.0$ ]]; then minimum=${minimum%.0}; fi
plutil -replace CFBundleIdentifier -string "$bundle_id" "$app/Info.plist"
plutil -insert MinimumOSVersion -string "$minimum" "$app/Info.plist"
plutil -extract MinimumOSVersion raw -o - "$app/Info.plist" > "$reports/minimum.log"
[[ "$(cat "$reports/minimum.log")" == 18.0 ]]

# First Xcode invocations after installing a runtime can exceed 20 seconds.
inspect_timeout=20
if [[ "$policy" == minimum ]]; then inspect_timeout=120; fi
sysroot=$(run_for "$inspect_timeout" xcrun --sdk iphonesimulator --show-sdk-path)
run_for 120 xcrun --sdk iphonesimulator clang -target "$triple" -isysroot "$sysroot" \
  -fobjc-arc -Wall -Wextra -Werror -I"$sdk" "$root/main.m" "$archive" \
  -framework Foundation -framework UIKit -framework WebKit \
  -Xlinker -map -Xlinker "$output/link-map.log" -o "$executable"
python3 -B "$root/verify.py" simulator-binary "$executable"
run_for "$inspect_timeout" xcrun vtool -show-build "$executable" > "$reports/simulator-build.log"
grep -F "$archive(" "$output/link-map.log" > "$output/linked-archive.log"
run_for "$inspect_timeout" xcrun --sdk iphonesimulator otool -L "$executable" > "$output/libraries.log"
if grep -Eq 'libc\+\+|libstdc\+\+' "$output/libraries.log"; then
  echo 'Unexpected direct C++ dependency' >&2
  exit 1
fi
run_for 120 codesign --force --sign - "$app"
# A newly imported runtime can spend more than 30 seconds starting CoreSimulator.
# Let bootstatus start a shut-down device and wait for migration in one bounded call.
echo "Waiting for iPhone Simulator $device (initial state $state)"
run_for 420 xcrun simctl bootstatus "$device" -b 2>&1 | tee "$reports/boot.log"
run_for 240 xcrun simctl install "$device" "$app"
finish() {
  local result=$?
  if (( result != 0 )); then
    run_for 25 xcrun simctl spawn "$device" log show --last 4m \
      --predicate "process == \"SimpleCppRuntime2IPhoneSmoke\" OR eventMessage CONTAINS \"$bundle_id\"" \
      > "$output/simulator.log" 2>&1 || true
  fi
  run_for 20 xcrun simctl terminate "$device" "$bundle_id" >/dev/null 2>&1 || true
}
trap finish EXIT
container=$(run_for 60 xcrun simctl get_app_container "$device" "$bundle_id" data)
# CoreSimulatorBridge allows 300 seconds for a cold launch after migration.
run_for 330 xcrun simctl launch "$device" "$bundle_id" 2>&1 | tee "$output/launch.log"

deadline=$((SECONDS + timeout))
until [[ -f "$container/Documents/report.json" ]]; do
  if (( SECONDS >= deadline )); then
    echo "Timed out waiting for the Runtime 2 app receipt: $bundle_id ($device)" >&2
    exit 1
  fi
  sleep 1
done
cp -- "$container/Documents/report.json" "$reports/"
for phase in initial attached detached; do
  if [[ -f "$container/Documents/$phase.json" ]]; then
    cp -- "$container/Documents/$phase.json" "$reports/"
  fi
done
python3 -B "$root/verify.py" report "$reports" --policy "$policy"
