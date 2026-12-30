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

device_info=$(run_for 20 xcrun simctl list devices available --json | python3 -c '
import json, sys
requested = sys.argv[1]
devices = [device for group in json.load(sys.stdin)["devices"].values() for device in group
           if device.get("isAvailable") and device["name"].startswith("iPhone")
           and device["state"] in ("Booted", "Booting", "Shutdown")
           and (not requested or device["udid"] == requested)]
if not devices:
    raise SystemExit("No usable iPhone Simulator. Install a Simulator runtime or select an available iPhone UDID.")
device = min(devices, key=lambda row: ("Booted", "Booting", "Shutdown").index(row["state"]))
print(device["udid"], device["state"])
' "$requested")
read -r device state <<< "$device_info"

mkdir -- "$output"
output=$(cd -- "$output" && pwd)
app="$output/SimpleCppRuntime2IPhoneSmoke.app"
executable="$app/SimpleCppRuntime2IPhoneSmoke"
reports="$output/reports"
mkdir -- "$app" "$reports"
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
plutil -replace CFBundleIdentifier -string "$bundle_id" "$app/Info.plist"
plutil -insert MinimumOSVersion -string "$minimum" "$app/Info.plist"

sysroot=$(run_for 20 xcrun --sdk iphonesimulator --show-sdk-path)
run_for 120 xcrun --sdk iphonesimulator clang -target "$triple" -isysroot "$sysroot" \
  -fobjc-arc -Wall -Wextra -Werror -I"$sdk" "$root/main.m" "$archive" \
  -framework Foundation -framework UIKit -framework WebKit \
  -Xlinker -map -Xlinker "$output/link-map.log" -o "$executable"
python3 -B "$root/verify.py" simulator-binary "$executable"
grep -F "$archive(" "$output/link-map.log" > "$output/linked-archive.log"
run_for 20 xcrun --sdk iphonesimulator otool -L "$executable" > "$output/libraries.log"
if grep -Eq 'libc\+\+|libstdc\+\+' "$output/libraries.log"; then
  echo 'Unexpected direct C++ dependency' >&2
  exit 1
fi
run_for 30 codesign --force --sign - "$app"
if [[ "$state" == Shutdown ]]; then
  run_for 30 xcrun simctl boot "$device"
fi
run_for 180 xcrun simctl bootstatus "$device" -b
run_for 120 xcrun simctl install "$device" "$app"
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
python3 -B "$root/verify.py" report "$reports"
