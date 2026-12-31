#!/bin/bash
# Produce and consume a fresh development bundle without Homebrew on the consumer PATH.
set -euo pipefail
source_root=$(cd "$1" && pwd -P)
work=$2
tools=$(cd "$(dirname "$0")" && pwd -P)
checks="$source_root/runtime_2/qualification"
python=$(command -v python3)
mkdir "$work"
work=$(cd "$work" && pwd -P)
cd "$work"
git -C "$source_root" rev-parse HEAD | tee revision.txt
test "$(uname -m)" = arm64
sw_vers
xcodebuild -version
export PATH="$(brew --prefix coreutils)/libexec/gnubin:$(brew --prefix llvm@18)/bin:$PATH"
export SCPP_PHP_EXECUTABLE=php XDEBUG_MODE=off
command -v php
php -n -m
for binary in "$(command -v php)" "$(brew --prefix llvm@18)/bin/clang" "$(brew --prefix ninja)/bin/ninja"; do
  /usr/bin/otool -L "$binary"
done
"$python" -B "$tools/../../../qualification/platform/apple/pcre2.py" "$work/pcre2"
C_INCLUDE_PATH="$work/pcre2" bash "$source_root/runtime_2/stage.sh" "$work/sdk" --target=macos-arm64 \
  --boxed-sdk --wide --cooperative-async --pcre2-input="$work/pcre2/input.json" --threaded-workers
PHP="$(command -v php)" "$python" -B "$checks/datetime_utc/sample_check.py" "$work/sdk"
"$python" -B "$tools/bundle.py" "$work/sdk" --shared-tools "$source_root/runtime_2/platform/tools"
cp sdk/host-tools/manifest.json tools.json
cp sdk/host-tools/runtime/manifest.json runtime.json
cp sdk/SHA256SUMS sdk.sha256
COPYFILE_DISABLE=1 /usr/bin/tar -czf sdk.tar.gz sdk
/usr/bin/shasum -a 256 sdk.tar.gz | tee archive.sha256
mkdir "moved workspace" home
/usr/bin/tar -xzf sdk.tar.gz -C "moved workspace"
sdk="$work/moved workspace/sdk"
(cd "$sdk" && /usr/bin/shasum -a 256 -c SHA256SUMS > "$work/verified.log")
# Exercise the installed source-service rollback on a separate writable tree.
env -i PATH=/usr/bin:/bin HOME="$work/home" "$python" -B "$checks/platform/check_observation.py" "$work/sdk"
env -i PATH=/usr/bin:/bin HOME="$work/home" "$python" -B "$checks/platform/check_system_error.py" "$work/sdk"
env -i PATH=/usr/bin:/bin HOME="$work/home" "$python" -B "$tools/runtime_test.py" "$work/sdk" "$checks/wide_selection" "$work/closure"
chmod -R a-w "$sdk"
env -i PATH= HOME="$work/home" "$sdk/scpp" targets | tee targets.txt
env -i PATH= HOME="$work/home" "$sdk/scpp" doctor | tee doctor.txt
grep -Fx 'macos-arm64 arm64-apple-macosx15.0.0' targets.txt
grep -Fx "Clang $sdk/host-tools/bin/clang" doctor.txt
env -i PATH= HOME="$work/home" "$sdk/scpp" new starter
for mode in debug release; do
  flags=(starter)
  if [[ $mode == release ]]; then flags+=(--release); fi
  env -i PATH= HOME="$work/home" "$sdk/scpp" run "${flags[@]}" | grep -Fx 'Hello, world!'
  env -i PATH= HOME="$work/home" "$sdk/scpp" test "${flags[@]}"
done
env -i PATH=/usr/bin:/bin HOME="$work/home" "$python" -B "$checks/wide_selection/check.py" "$sdk" "$work/wide"
mkdir deployed
cp -L wide/original/build/release/original deployed/application
cp -R "$sdk/host-tools/runtime" deployed/lib
/usr/bin/otool -L deployed/application | tee deployment.txt
grep -F '@rpath/libfcgi.0.dylib' deployment.txt
grep -F '@rpath/libmariadb.3.dylib' deployment.txt
if grep -E 'homebrew|libLLVM|libphp' deployment.txt; then exit 1; fi
# Darwin requires root-directory write permission to change its parent.
# Keep the entire SDK read-only through every installed consumer above.
chmod u+w "$sdk"
mv "$sdk" "$work/retired"
chmod a-w "$work/retired"
env -i PATH= HOME="$work/home" "$work/deployed/application" | grep -Fx 'wide selection verified'
echo 'Moved Apple SDK and detached application passed'
