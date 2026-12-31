#!/usr/bin/env bash
# No network or checkout. Only a packaged SDK, detached targets and an external NDK.
set -euo pipefail
sdk='/opt/SDK trial'
scpp=(env -i PATH= "$sdk/scpp")
manager=(env -i PATH= "$sdk/host-tools/manage-target")
android=("${manager[@]}" android)
tools=/ndk/toolchains/llvm/prebuilt/linux-x86_64/bin
cd /tmp
"${scpp[@]}" new starter
native=$("${scpp[@]}" build starter --release)
if [[ -d /core ]]; then
    "${manager[@]}" add /core
    arm=$("${scpp[@]}" build starter --target=linux-arm64 --release)
    sha256sum "$native" "$arm" "$sdk/targets/selection.json" > desktop.sha256
else
    sha256sum "$native" > desktop.sha256
    # A legacy Wide host remains valid for Android even without a desktop identity.
    # shellcheck disable=SC2016 # The bundled PHP interpreter reads the fixture.
    env -i PATH= "$sdk/host-tools/bin/php" -n -r '
        $root = $argv[1] . "/host-tools";
        require "$root/host.php";
        require "$root/targets.php";
        require "$root/android.php";
        if ($manifest["profile"] !== "wide") exit(1);
        unset($manifest["linux_arm64_host"]);
        verify_identity($argv[1], $manifest["native"]);
        android_record($argv[2], $manifest, hash_file("sha256", $argv[2] . "/target.json"));
        try {
            desktop_host_identity($manifest);
            exit(1);
        } catch (RuntimeException $error) {
            if ($error->getMessage() !== "Missing ARM64 desktop compatibility identity") throw $error;
        }
    ' "$sdk" /packages/baseline
    if "${manager[@]}" add /packages/baseline >bad 2>&1; then exit 1; fi
    grep -F 'Incompatible ARM64 target and host SDK' bad
    [[ ! -e "$sdk/targets/selection.json" ]]
fi
"${scpp[@]}" targets > desktop
"${android[@]}" add /packages/baseline
"${scpp[@]}" targets > baseline
grep -Fx 'android-arm64-api33 aarch64-unknown-linux-android33' baseline
grep -Fx 'android-x86_64-api33 x86_64-unknown-linux-android33' baseline
if grep -F 'api35' baseline; then exit 1; fi
if "${scpp[@]}" doctor --target=android-arm64-api33 > no-ndk 2>&1; then exit 1; fi
grep -F 'Set ANDROID_NDK_HOME' no-ndk
mkdir wrong-ndk
echo 'Pkg.Revision = 26.0.0' > wrong-ndk/source.properties
if env -i PATH= ANDROID_NDK_HOME="$PWD/wrong-ndk" "$sdk/scpp" doctor --target=android-arm64-api33 >bad 2>&1; then exit 1; fi
grep -F 'Set ANDROID_NDK_HOME' bad
cp "$sdk/targets/android/selection.json" original
cp -r /packages/expanded damaged
printf 'stale' >> damaged/android-x86_64-api35/libscpp_embedded_smoke_v1.a
if "${android[@]}" add damaged >bad 2>&1; then exit 1; fi
grep -F 'Android target file checksum mismatch' bad
cmp original "$sdk/targets/android/selection.json"
if "${android[@]}" add /packages/mismatch >bad 2>&1; then exit 1; fi
grep -F 'Incompatible Android publication' bad
cmp original "$sdk/targets/android/selection.json"
"${android[@]}" add /packages/expanded
"${scpp[@]}" targets | grep -Fx 'android-x86_64-api35 x86_64-unknown-linux-android35'
for target in android-arm64-api33 android-x86_64-api33 android-x86_64-api35; do
    env -i PATH= ANDROID_NDK_HOME=/ndk "$sdk/scpp" doctor "--target=$target"
    if "${scpp[@]}" run starter "--target=$target" >bad 2>&1; then exit 1; fi
    grep -F 'Embedded Android targets use manage-target android export' bad
    out="/products/$target"
    "${android[@]}" export "$target" "$out"
    cmp "$out/manifest.json" "/packages/expanded/$target/manifest.json"
    arch=x86_64
    machine=X86-64
    if [[ $target == android-arm64-* ]]; then arch=aarch64; machine=AArch64; fi
    "$tools/clang" "--target=$arch-unknown-linux-android${target: -2}" -std=c17 -Wall -Wextra -Werror \
        -fPIC -fvisibility=hidden -shared "$out/host.c" "$out/libscpp_embedded_smoke_v1.a" \
        -Wl,--no-undefined -Wl,--exclude-libs,ALL "-Wl,-Map,$out/link.map" -o "$out/libscpp_mobile_smoke.so"
    grep -Fq 'libscpp_embedded_smoke_v1.a(' "$out/link.map"
    "$tools/llvm-readelf" --file-header --dynamic --dyn-syms --wide "$out/libscpp_mobile_smoke.so" > elf
    grep -E "Machine:.*$machine" elf
    grep -E 'Java_dev_simplecpp_smoke_ScppMobileSmokeActivity_nativeObserve$' elf
    if grep -E 'NEEDED.*\+\+' elf; then exit 1; fi
    sha256sum "$out/libscpp_mobile_smoke.so"
done
"${scpp[@]}" run starter --release -- --target=android-x86_64-api35 | cmp - <(printf 'Hello, world!\n')
"${android[@]}" rollback
"${scpp[@]}" targets | cmp - baseline
if "${android[@]}" export android-x86_64-api35 absent; then exit 1; fi
[[ ! -e absent ]]
"${android[@]}" remove
"${scpp[@]}" targets | cmp - desktop
[[ $(ls -A "$sdk/targets/android") == selection.json ]]
sha256sum --check desktop.sha256
if [[ -d /core ]]; then
    "${scpp[@]}" doctor --target=linux-arm64
    "${manager[@]}" remove
else
    [[ ! -e "$sdk/targets/selection.json" ]]
    "${scpp[@]}" doctor
fi
"${scpp[@]}" run starter --release | cmp - <(printf 'Hello, world!\n')
echo 'Android offline add, upgrade, export, rollback and removal preserved the installed Linux targets'
