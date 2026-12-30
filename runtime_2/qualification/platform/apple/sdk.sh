#!/usr/bin/env bash
# Stage the joined checkout outside its tree, then consume it from a new project.
set -euo pipefail
source_root=$(cd "$1" && pwd)
work=$2
helper=$(cd "$(dirname "$0")/../../../.." && pwd)/compiler/host/llvm_macho.php
sdk="$work/sdk"
export SCPP_PHP_EXECUTABLE=php XDEBUG_MODE=off
export PATH="$(brew --prefix coreutils)/libexec/gnubin:$(brew --prefix llvm@18)/bin:$PATH"
mkdir "$work"
test "$(uname -m)" = arm64
sw_vers
xcodebuild -version
php -v
clang --version
llvm-ar --version
realpath --version
git -C "$source_root" rev-parse HEAD
bash "$source_root/runtime_2/stage.sh" "$sdk" --target=macos-arm64
# Stage the Apple driver under test without changing the joined checkout.
cp "$helper" "$sdk/compiler/host/llvm_macho.php"
sha256sum "$sdk/compiler/host/llvm_macho.php"
cd "$work"
php "$sdk/compiler/metadata/publish.php" "$sdk/compiler/generated"
php "$sdk/publish_text.php"
php "$sdk/publish_text_archive.php" "$work/text-archive" -O2
"$sdk/scpp" targets | tee targets.txt
grep -Fx 'macos-arm64 arm64-apple-macosx15.0.0' targets.txt
"$sdk/scpp" doctor | tee doctor.txt
grep -Fx 'Target catalog verified' doctor.txt
"$sdk/scpp" new starter
printf 'Hello, world!\n' > expected.txt
for mode in debug release; do
  args=(starter)
  if [[ "$mode" == release ]]; then args+=(--release); fi
  "$sdk/scpp" build "${args[@]}"
  program=$(realpath "starter/build/$mode/starter")
  test "$(xcrun lipo -archs "$program")" = arm64
  xcrun vtool -show-build "$program" | tee "$mode-build.txt"
  grep -Eq 'platform[[:space:]]+MACOS$' "$mode-build.txt"
  grep -Eq 'minos[[:space:]]+15\.0$' "$mode-build.txt"
  xcrun otool -L "$program" | tee "$mode-libraries.txt"
  grep -F '/usr/lib/libSystem.B.dylib' "$mode-libraries.txt"
  if grep -Ei 'libphp|libLLVM|libclang|libc\+\+|libstdc\+\+' "$mode-libraries.txt"; then exit 1; fi
  "$sdk/scpp" run "${args[@]}" > "$mode-run.txt"
  cmp expected.txt "$mode-run.txt"
  env -i PATH=/usr/bin:/bin "$program" > "$mode-native.txt"
  cmp expected.txt "$mode-native.txt"
  echo "macOS $mode starter passed"
done
