#!/usr/bin/env bash
# Package the published Runtime 2 probe and run it inside a fresh Android app.
set -euo pipefail
export LC_ALL=C

if [[ $# != 3 ]]; then
    echo "Usage: $0 SDK_DIRECTORY EXPECTED_ARCHIVE_SHA256 NEW_WORK_DIRECTORY" >&2
    exit 2
fi
here="$(cd "$(dirname "$0")" && pwd)"
sdk="$(realpath -e -- "$1")"
expected_sha="$2"
work="$(realpath -m -- "$3")"
android_home="${ANDROID_HOME:-${ANDROID_SDK_ROOT:-}}"
ndk_home="${ANDROID_NDK_HOME:-}"
: "${android_home:?Set ANDROID_HOME to the provisioned Android SDK}"
: "${ndk_home:?Set ANDROID_NDK_HOME to the provisioned Android NDK}"
android_home="$(realpath -e -- "$android_home")"
ndk_home="$(realpath -e -- "$ndk_home")"
api=${SCPP_ANDROID_API:-35}
case "$api" in
    33|35) ;;
    *) echo "Unsupported emulator API $api" >&2; exit 2 ;;
esac
image="system-images;android-$api;google_apis;x86_64"
build_tools="$android_home/build-tools/${ANDROID_BUILD_TOOLS_VERSION:-35.0.0}"
platform="$android_home/platforms/android-$api/android.jar"
tools="$ndk_home/toolchains/llvm/prebuilt/linux-x86_64/bin"
clang="$tools/x86_64-linux-android$api-clang"
avdmanager="$android_home/cmdline-tools/latest/bin/avdmanager"
emulator="$android_home/emulator/emulator"
adb="$android_home/platform-tools/adb"
port="${SCPP_ANDROID_EMULATOR_PORT:-5554}"
if [[ ! "$port" =~ ^[0-9]{4}$ ]] || (( 10#$port < 5554 || 10#$port > 5682 || 10#$port % 2 != 0 )); then
    echo "SCPP_ANDROID_EMULATOR_PORT must be even and between 5554 and 5682" >&2
    exit 2
fi
serial="emulator-$port"
package=dev.simplecpp.smoke

for executable in "$clang" "$tools/llvm-nm" "$tools/llvm-readelf" "$avdmanager" "$emulator" "$adb" \
    "$build_tools/d8" "$build_tools/aapt2" "$build_tools/zipalign" "$build_tools/apksigner"; do
    if [[ ! -x "$executable" ]]; then
        echo "Missing Android tool: $executable" >&2
        exit 2
    fi
done
if [[ ! -f "$platform" || ! -d "$android_home/system-images/android-$api/google_apis/x86_64" ]]; then
    echo "Install platforms;android-$api and $image first" >&2
    exit 2
fi

mkdir -p -- "$(dirname "$work")"
mkdir -- "$work"
mkdir -- "$work/sdk" "$work/classes" "$work/dex" "$work/payload"
archive="$(python3 - "$sdk" "$expected_sha" "$work/sdk" "$api" <<'PY'
import hashlib
import json
from pathlib import Path
import re
import shutil
import sys

source = Path(sys.argv[1])
expected = sys.argv[2]
snapshot = Path(sys.argv[3])
api = sys.argv[4]
manifest = (source / "manifest.json").read_bytes()
receipt = json.loads(manifest)
name = "libscpp_embedded_smoke_v1.a"
if (not re.fullmatch(r"[a-f0-9]{64}", expected)
        or receipt.get("sha256") != expected
        or receipt.get("archive") != name
        or receipt.get("target") != f"android-x86_64-api{api}"
        or receipt.get("object_format") != "elf"
        or not re.fullmatch(r"runtime_2-[a-f0-9]{64}", str(receipt.get("abi")))
        or receipt.get("triple") not in {f"x86_64-unknown-linux-android{api}", f"x86_64-linux-android{api}"}):
    sys.exit(f"Expected a published x86_64 Android API {api} SDK with the independently pinned archive digest")
with (source / name).open("rb") as supplied, (snapshot / name).open("xb") as owned:
    shutil.copyfileobj(supplied, owned)
with (snapshot / name).open("rb") as owned:
    actual = hashlib.file_digest(owned, "sha256").hexdigest()
if actual != expected:
    sys.exit(f"Published archive hash mismatch: {actual}")
(snapshot / "manifest.json").write_bytes(manifest)
shutil.copyfile(source / "embedded_smoke.h", snapshot / "embedded_smoke.h")
print(snapshot / name)
PY
)"

mkdir -p "$work/payload/lib/x86_64"
lib="$work/payload/lib/x86_64/libscpp_mobile_smoke.so"
apk="$work/mobile-smoke.apk"
printf 'Building APK; log: %s\n' "$work/build.log"
trap 'tail -n 40 "$work/build.log" >&2' ERR
{
    "$clang" --version
    sha256sum "$archive"
    "$tools/llvm-nm" --defined-only --extern-only "$archive" > "$work/archive-symbols.txt"
    grep -E '[[:space:]]T[[:space:]]scpp_embedded_smoke_v1$' "$work/archive-symbols.txt"
    if [[ -n ${SCPP_ANDROID_PRODUCER:-} ]]; then
        python3 - "$sdk" "$expected_sha" "$lib" "$api" <<'PYTHON'
import hashlib, json, os, sys
from pathlib import Path

sdk = Path(sys.argv[1])
receipt = json.loads((sdk / 'linked.json').read_bytes())
library = (sdk / 'libscpp_mobile_smoke.so').read_bytes()
expected = dict(host=os.environ['SCPP_ANDROID_PRODUCER'], revision=os.environ['GITHUB_SHA'],
                target='android-x86_64-api' + sys.argv[4], archive_sha256=sys.argv[2],
                library_sha256=hashlib.sha256(library).hexdigest())
if receipt != expected:
    raise SystemExit('Wrong desktop producer, revision, archive or linked JNI bytes')
Path(sys.argv[3]).write_bytes(library)
print(receipt)
PYTHON
    else
        "$clang" -std=c17 -Wall -Wextra -Werror -fPIC -fvisibility=hidden -shared \
            -I "$work/sdk" "$here/app/host.c" "$archive" \
            -Wl,--no-undefined -Wl,--exclude-libs,ALL \
            -Xlinker -Map -Xlinker "$work/link-map.txt" -o "$lib"
        grep -F "$archive(" "$work/link-map.txt" > "$work/linked-archive.txt"
    fi
    "$tools/llvm-readelf" --file-header --dynamic --dyn-syms --wide "$lib" > "$work/elf.txt"
    grep -E '^ *Machine:.*X86-64' "$work/elf.txt"
    grep -E '^ *Type:.*DYN' "$work/elf.txt"
    grep -E 'Java_dev_simplecpp_smoke_ScppMobileSmokeActivity_nativeObserve$' "$work/elf.txt"
    if grep -Eq 'NEEDED.*(libc\+\+|libstdc\+\+)' "$work/elf.txt"; then
        echo 'Unexpected C++ shared-library dependency' >&2
        exit 1
    fi

    javac --release 17 -classpath "$platform" -d "$work/classes" \
        "$here/app/src/dev/simplecpp/smoke/ScppMobileSmokeActivity.java"
    mapfile -d '' -t classes < <(find "$work/classes" -name '*.class' -print0 | sort -z)
    "$build_tools/d8" --min-api "$api" --lib "$platform" --output "$work/dex" "${classes[@]}"
    "$build_tools/aapt2" compile --dir "$here/app/res" -o "$work/resources.zip"
    "$build_tools/aapt2" link -I "$platform" --min-sdk-version "$api" --manifest "$here/app/AndroidManifest.xml" \
        -o "$work/unsigned.apk" "$work/resources.zip"
    cp -- "$work/dex/classes.dex" "$work/payload/classes.dex"
    (cd "$work/payload" && zip -q "$work/unsigned.apk" classes.dex lib/x86_64/libscpp_mobile_smoke.so)
    "$build_tools/zipalign" -f 4 "$work/unsigned.apk" "$work/aligned.apk"
    keytool -genkeypair -keystore "$work/debug.keystore" -storepass android -keypass android \
        -alias scpp-smoke -keyalg RSA -keysize 2048 -validity 30 -dname 'CN=SimpleCpp Android smoke'
    "$build_tools/apksigner" sign --ks "$work/debug.keystore" --ks-pass pass:android --key-pass pass:android \
        --out "$apk" "$work/aligned.apk"
    "$build_tools/apksigner" verify "$apk"
    python3 - "$apk" "$lib" <<'PY'
from pathlib import Path
import sys
import zipfile

with zipfile.ZipFile(sys.argv[1]) as apk:
    name = "lib/x86_64/libscpp_mobile_smoke.so"
    if ([entry for entry in apk.namelist() if entry.startswith("lib/") and entry.endswith(".so")] != [name]
            or apk.read(name) != Path(sys.argv[2]).read_bytes()):
        sys.exit("APK library bytes differ from the consumer linked with the pinned Runtime 2 archive")
PY
    sha256sum "$lib" "$apk"
} > "$work/build.log" 2>&1
trap - ERR

export ANDROID_AVD_HOME="$work/avd"
mkdir -- "$ANDROID_AVD_HOME"
timeout 20 "$adb" start-server > "$work/adb.log" 2>&1
if timeout 10 "$adb" devices | grep -E "^${serial}[[:space:]]" > /dev/null; then
    echo "Android emulator serial $serial is already in use" >&2
    exit 1
fi
"$emulator" -accel-check >> "$work/adb.log" 2>&1
timeout 30 "$avdmanager" create avd --name scpp_mobile_smoke --package "$image" \
    --device pixel_2 <<< no > "$work/avd-create.log" 2>&1
"$emulator" -avd scpp_mobile_smoke -port "$port" -no-window -no-audio -no-boot-anim \
    -no-metrics -no-snapshot -wipe-data -gpu swiftshader_indirect -accel on \
    > "$work/emulator.log" 2>&1 &
emulator_pid=$!

device() {
    timeout 15 "$adb" -s "$serial" "$@"
}

cleanup() {
    local code=$?
    trap - EXIT
    device logcat -d > "$work/logcat.txt" 2>&1 || true
    device shell dumpsys window > "$work/window.txt" 2>&1 || true
    kill "$emulator_pid" 2>/dev/null || true
    exit "$code"
}
trap cleanup EXIT

timeout 120 "$adb" -s "$serial" wait-for-device
deadline=$((SECONDS + 120))
until [[ "$(device shell getprop sys.boot_completed | tr -d '\r')" == 1 ]]; do
    if (( SECONDS >= deadline )) || ! kill -0 "$emulator_pid" 2>/dev/null; then
        echo "Android emulator did not boot; see $work/emulator.log" >&2
        exit 1
    fi
    sleep 2
done
[[ "$(device shell getprop ro.build.version.sdk | tr -d '\r')" == "$api" ]]
[[ "$(device shell getprop ro.product.cpu.abi | tr -d '\r')" == x86_64 ]]
timeout 60 "$adb" -s "$serial" install "$apk" > "$work/app-install.log" 2>&1
device shell am start -W -n "$package/.ScppMobileSmokeActivity" > "$work/app-launch.log" 2>&1

deadline=$((SECONDS + 60))
until device shell -T run-as "$package" test -s files/report.json > /dev/null 2>&1; do
    if (( SECONDS >= deadline )) || ! kill -0 "$emulator_pid" 2>/dev/null; then
        echo "Android app did not publish its smoke report; see $work/logcat.txt" >&2
        exit 1
    fi
    sleep 1
done
device shell -T run-as "$package" cat files/report.json > "$work/report.json"
python3 - "$work/report.json" <<'PY'
import json
from pathlib import Path
import sys

report = json.loads(Path(sys.argv[1]).read_bytes())
if report.get("complete") is not True:
    sys.exit(f"Android Activity failed: {report}")
PY
for phase in initial attached detached; do
    device shell -T run-as "$package" cat "files/$phase.json" > "$work/$phase.json"
done
python3 -B "$here/verify.py" "$work"
