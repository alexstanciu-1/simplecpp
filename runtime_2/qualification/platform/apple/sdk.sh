#!/usr/bin/env bash
# Stage the joined checkout outside its tree, then consume it from a new project.
set -euo pipefail
source_root=$(cd "$1" && pwd)
work=$2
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
sha256sum "$sdk/compiler/host/llvm_macho.php"
cd "$work"
php "$sdk/compiler/metadata/publish.php" "$sdk/compiler/generated"
php "$sdk/publish_text.php"
php "$sdk/publish_text_archive.php" "$work/text-archive" -O2
mv "$sdk" "$work/moved SDK"
sdk="$work/moved SDK"
"$sdk/scpp" targets | tee targets.txt
grep -Fx 'macos-arm64 arm64-apple-macosx15.0.0' targets.txt
"$sdk/scpp" doctor | tee doctor.txt
grep -Fx 'Target catalog verified' doctor.txt
"$sdk/scpp" new starter
"$sdk/scpp" check starter --target=macos-arm64
cp starter/main.phs original.phs
printf 'Hello, world!\n' > expected.txt
for mode in debug release; do
  args=(starter)
  if [[ "$mode" == release ]]; then args+=(--release); fi
  cp original.phs starter/main.phs
  "$sdk/scpp" build "${args[@]}" --target=macos-arm64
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
  "$sdk/scpp" test "${args[@]}" > "$mode-test.txt"
  test ! -s "$mode-test.txt"
  echo "macOS $mode starter passed"
done
for mode in debug release; do
  args=(starter)
  if [[ "$mode" == release ]]; then args+=(--release); fi
  product="starter/build/$mode/starter"
  sha256sum "$product" > "$mode.sha256"
  printf 'return ; )\n' > starter/main.phs
  if "$sdk/scpp" build "${args[@]}" > "$mode-failed.txt" 2>&1; then exit 1; fi
  sha256sum -c "$mode.sha256"
  "$product" > "$mode-retained.txt"
  cmp expected.txt "$mode-retained.txt"
  printf 'echo "Recovered!\\n";\nreturn 0;\n' > starter/main.phs
  "$sdk/scpp" run "${args[@]}" > "$mode-retry.txt"
  printf 'Recovered!\n' | cmp - "$mode-retry.txt"
  echo keep > "starter/build/$mode/unrelated"
done
"$sdk/scpp" clean starter
for mode in debug release; do
  test ! -L "starter/build/$mode/starter"
  test ! -e "starter/.scpp/$mode/compiler"
  grep -Fx keep "starter/build/$mode/unrelated"
done
echo 'macOS build recovery and cleanup passed'
