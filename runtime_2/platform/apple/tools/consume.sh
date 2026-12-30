#!/bin/bash
# Replay a trusted private package on a Mac with only Xcode and system utilities.
set -euo pipefail
export PATH=/usr/bin:/bin
archive=${1:?expected SDK archive}
expected=${2:?expected SHA-256 from the producer}
work=${3:?expected fresh workspace}
fixture=${4:?expected Wide module.json and main.phs directory}
test "$(uname -m)" = arm64
sw_vers
xcodebuild -version
actual=$(shasum -a 256 < "$archive" | awk '{print $1}')
test "$actual" = "$expected"
echo "Verified SDK archive $actual"
mkdir "$work"
tar -xzf "$archive" -C "$work"
mkdir "$work/home" "$work/wide" "$work/clock"
cp "$fixture/main.phs" "$fixture/module.json" "$work/wide/"
cd "$work"
work=$(pwd -P)
sdk="$work/sdk"
(cd "$sdk" && shasum -a 256 -c SHA256SUMS > "$work/verified.log")
chmod -R a-w "$sdk"
cat > clock/module.json <<'JSON'
{"name":"clock","sources":["main.phs"],"general_api":true,"dependencies":{"runtime":{"modules":["datetime"]}}}
JSON
cat > clock/main.phs <<'PHS'
$before int = dt_monotonic_ms();
dt_sleep_ms(2);
$after int = dt_monotonic_ms();
if ($after <= $before || dt_now() <= 0 || strlen(microtime()) < 12) { return 1; }
echo "clock samples verified";
PHS
profile='(version 1)
(allow default)
(deny file-read* (subpath "/opt/homebrew") (subpath "/usr/local"))
(deny network-outbound (remote ip "*:*"))'
isolated() {
  env -i PATH= HOME="$work/home" /usr/bin/sandbox-exec -p "$profile" "$@"
}
for prefix in /opt/homebrew /usr/local; do
  if test -r "$prefix"; then
    isolated /bin/sh -c 'test ! -r "$1"' check "$prefix"
  fi
done
installed() {
  if ! isolated "$sdk/scpp" "$@" 2> "$work/diagnostics"; then
    cat "$work/diagnostics" >&2
    return 1
  fi
  if grep -F 'MIB search path:' "$work/diagnostics"; then return 1; fi
  cat "$work/diagnostics" >&2
}
installed targets | grep -Fx 'macos-arm64 arm64-apple-macosx15.0.0'
installed doctor | grep -Fx "Clang $sdk/host-tools/bin/clang"
installed new starter
for project in starter clock wide; do
  installed check "$project"
  case "$project" in
    starter) message='Hello, world!' ;;
    clock) message='clock samples verified' ;;
    wide) message='wide selection verified' ;;
  esac
  installed run "$project" | grep -Fx "$message"
  installed run "$project" --release | grep -Fx "$message"
done
echo 'Isolated Apple consumer passed both profiles'

# Preserve the actual executables, not the build tree's development symlinks.
mkdir detached
cp -R "$sdk/host-tools/runtime" detached/lib
for mode in debug release; do
  cp -L "wide/build/$mode/wide" "detached/$mode"
  test ! -L "detached/$mode"
  /usr/bin/otool -L "detached/$mode" | tee "dependencies-$mode.txt"
  grep -F '@rpath/libfcgi.0.dylib' "dependencies-$mode.txt"
  grep -F '@rpath/libmariadb.3.dylib' "dependencies-$mode.txt"
  if grep -Ei 'homebrew|/usr/local/|libLLVM|libphp|libc\+\+|libstdc\+\+' "dependencies-$mode.txt"; then
    exit 1
  fi
done
# Remove the original SDK, project and cache locations before either launch.
mkdir retired
chmod u+w "$sdk"
mv "$sdk" wide home retired/
chmod a-w retired/sdk
mkdir home
cd detached
for mode in debug release; do
  isolated "$work/detached/$mode" | grep -Fx 'wide selection verified'
  echo "Detached Wide $mode passed after SDK retirement"
done
