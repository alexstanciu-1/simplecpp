#!/bin/bash
# Publish two optional Android packages and consume them under the relocated macOS SDK.
set -euo pipefail
checkout=$(cd "$1" && pwd -P)
sdk=$(cd "$2" && pwd -P)
mkdir "$3"
work=$(cd "$3" && pwd -P)
cd "$work"
ndk=${ANDROID_NDK_HOME:?expected Android NDK 27.2.12479018}
tools="$ndk/toolchains/llvm/prebuilt/darwin-x86_64/bin"
SCPP_PHP_EXECUTABLE=php XDEBUG_MODE=off python3 -B "$checkout/runtime_2/platform/tools/android_package.py" "$ndk" "$sdk" "$work/packages"
for setname in baseline expanded; do
  COPYFILE_DISABLE=1 /usr/bin/tar -czf "$setname.tar.gz" -C packages "$setname"
  /usr/bin/shasum -a 256 "$setname.tar.gz" > "$setname.sha256"
  /usr/bin/shasum -a 256 -c "$setname.sha256"
  /usr/bin/tar -xzf "$setname.tar.gz"
done
mkdir home
chmod u+w "$sdk/targets"
trap 'chmod a-w "$sdk/targets"' EXIT
profile='(version 1) (allow default) (deny network-outbound (remote ip "*:*"))'
consumer=(env -i PATH= HOME="$work/home" /usr/bin/sandbox-exec -p "$profile")
launcher=("${consumer[@]}" "$sdk/scpp")
manager=("${consumer[@]}" "$sdk/host-tools/manage-target" android)
"${launcher[@]}" targets > desktop
"${manager[@]}" add "$work/baseline"
"${launcher[@]}" targets > initial
grep -Fx 'android-arm64-api33 aarch64-unknown-linux-android33' initial
grep -Fx 'android-x86_64-api33 x86_64-unknown-linux-android33' initial
if grep -F 'api35' initial; then exit 1; fi
if "${launcher[@]}" doctor --target=android-arm64-api33 > diagnostic 2>&1; then exit 1; fi
grep -F 'Set ANDROID_NDK_HOME' diagnostic
cp "$sdk/targets/android/selection.json" saved
cp -R expanded damaged
printf 'stale' >> damaged/android-x86_64-api35/libscpp_embedded_smoke_v1.a
if "${manager[@]}" add "$work/damaged" > diagnostic 2>&1; then exit 1; fi
grep -F 'Android target file checksum mismatch' diagnostic
cmp saved "$sdk/targets/android/selection.json"
"${manager[@]}" add "$work/expanded"
"${launcher[@]}" targets | grep -Fx 'android-x86_64-api35 x86_64-unknown-linux-android35'
for target in android-arm64-api33 android-x86_64-api33 android-x86_64-api35; do
  env -i PATH= HOME="$work/home" ANDROID_NDK_HOME="$ndk" /usr/bin/sandbox-exec -p "$profile" \
    "$sdk/scpp" doctor "--target=$target"
  if "${launcher[@]}" run starter "--target=$target" > diagnostic 2>&1; then exit 1; fi
  grep -F 'Embedded Android targets use manage-target android export' diagnostic
  "${manager[@]}" export "$target" "$work/$target"
  archive="$target/libscpp_embedded_smoke_v1.a"
  cmp "$archive" "expanded/$archive"
  arch=x86_64
  machine=X86-64
  if [[ $target == android-arm64-* ]]; then arch=aarch64; machine=AArch64; fi
  product="$target/libscpp_mobile_smoke.so"
  "$tools/clang" "--target=$arch-unknown-linux-android${target: -2}" -std=c17 -Wall -Wextra -Werror \
    -fPIC -fvisibility=hidden -shared "$target/host.c" "$archive" -Wl,--no-undefined -Wl,--exclude-libs,ALL \
    "-Wl,-Map,$target/link.map" -o "$product"
  grep -Fq 'libscpp_embedded_smoke_v1.a(' "$target/link.map"
  "$tools/llvm-readelf" --file-header --dynamic --dyn-syms --wide "$product" > elf
  grep -E "Machine:.*$machine" elf
  grep -E 'Java_dev_simplecpp_smoke_ScppMobileSmokeActivity_nativeObserve$' elf
  if grep -E 'NEEDED.*\+\+' elf; then exit 1; fi
  /usr/bin/shasum -a 256 "$archive" "$product"
done
"${manager[@]}" rollback
"${launcher[@]}" targets | cmp - initial
if "${manager[@]}" export android-x86_64-api35 "$work/absent"; then exit 1; fi
test ! -e absent
"${manager[@]}" remove
"${launcher[@]}" targets | cmp - desktop
[[ $(ls -A "$sdk/targets/android") == selection.json ]]
echo 'macOS Android offline installation, upgrade, export, rollback and removal passed'
