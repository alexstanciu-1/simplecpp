#!/usr/bin/env bash
# No network or producer mounts. Only the SDK and the local product directory are visible.
set -euo pipefail
[[ $(uname -m) == x86_64 && ! -e /usr/aarch64-linux-gnu && ! -e /usr/lib/gcc-cross ]]
for name in php clang ld.lld ninja aarch64-linux-gnu-gcc; do
    if command -v "$name"; then exit 1; fi
done
sdk='/opt/SDK trial'
scpp=(env -i PATH= "$sdk/scpp")
arm=--target=linux-arm64
cd /tmp
(cd "$sdk/host-tools" && sha256sum --check SHA256SUMS)
# A detached compiler owns its own PHP classes. Target discovery must leave them unloaded.
env -i PATH= "$sdk/host-tools/bin/php" -n -r '
    require $argv[1] . "/host-tools/targets.php";
    target_selection($argv[1] . "/targets");
    if (class_exists("scpp\\compiler\\Host_Path", false)) exit(1);
' "$sdk"
manager=(env -i PATH= "$sdk/host-tools/manage-target")
"${scpp[@]}" targets | cmp - <(printf 'linux-x86_64 x86_64-pc-linux-gnu\n')
"${scpp[@]}" new starter
native=$("${scpp[@]}" build starter)
sha256sum "$native" > original-native
if "${scpp[@]}" doctor "$arm" >bad-log 2>&1; then exit 1; fi
grep -F 'Expected an installed SDK target' bad-log
"${manager[@]}" add /candidate
sha256sum --check original-native
cp "$sdk/targets/selection.json" installed
cp -r /candidate /tmp/revision
sed -i 's/"compiler_sha256":/"wrong_compiler":/' revision/target.json
if "${manager[@]}" add revision >bad-log 2>&1; then exit 1; fi
grep -F 'Incompatible ARM64 target and host SDK' bad-log
cmp installed "$sdk/targets/selection.json"
cp /candidate/target.json revision/
input=sysroot/usr/aarch64-linux-gnu/lib/libc.so
echo bad >> "revision/$input"
if "${manager[@]}" add revision >bad-log 2>&1; then exit 1; fi
grep -F 'Target file checksum mismatch' bad-log
cmp installed "$sdk/targets/selection.json"
if compgen -G "$sdk/targets/.install-*" >/dev/null; then exit 1; fi
cp "/candidate/$input" "revision/$input"
# A byte-distinct receipt with identical contents exercises replacement and rollback.
echo >> revision/target.json
"${manager[@]}" add revision
if cmp -s installed "$sdk/targets/selection.json"; then exit 1; fi
"${manager[@]}" rollback
id=$(sha256sum /candidate/target.json | cut -d' ' -f1)
grep -F "\"active\":\"$id\"" "$sdk/targets/selection.json"
"${scpp[@]}" targets | cmp - <(printf 'linux-x86_64 x86_64-pc-linux-gnu\nlinux-arm64 aarch64-unknown-linux-gnu\n')
"${scpp[@]}" doctor
"${scpp[@]}" doctor "$arm"
for bad in '--target=../../other' '--target=unknown' '--target='; do
    if "${scpp[@]}" build starter "$bad" >bad-log 2>&1; then exit 1; fi
    grep -F 'Expected an installed SDK target' bad-log
done
if "${scpp[@]}" build starter "$arm" "$arm" >bad-log 2>&1; then exit 1; fi
grep -F 'Duplicate SDK target' bad-log
for profile in debug release; do
    flags=()
    if [[ $profile == release ]]; then flags+=(--release); fi
    native=$("${scpp[@]}" build starter "${flags[@]}")
    [[ $native == "/tmp/starter/build/$profile/starter" ]]
    sha256sum "$native" >> native-checksums
    foreign=$("${scpp[@]}" build starter "$arm" "${flags[@]}")
    [[ $foreign == "/tmp/starter/build/$profile-linux-arm64/starter" ]]
    [[ -d starter/.scpp/$profile/compiler && -d starter/.scpp/$profile-linux-arm64/compiler ]]
    cp -L "$foreign" "/products/starter-$profile"
    sha256sum --check native-checksums
    "${scpp[@]}" run starter "${flags[@]}" -- "$arm" | cmp - <(printf 'Hello, world!\n')
    cmp "$foreign" "/products/starter-$profile"
    for operation in run test; do
        if "${scpp[@]}" "$operation" "$arm" starter "${flags[@]}" >bad-log 2>&1; then exit 1; fi
        grep -F 'Cannot execute a foreign SDK target' bad-log
    done
done
"${scpp[@]}" clean starter "$arm"
sha256sum --check native-checksums
for profile in debug release; do
    [[ ! -L starter/build/$profile-linux-arm64/starter && ! -e starter/.scpp/$profile-linux-arm64/compiler ]]
done
echo 'Native and ARM64 caches, execution gate and target-specific cleanup verified'
"${manager[@]}" remove
"${scpp[@]}" targets | cmp - <(printf 'linux-x86_64 x86_64-pc-linux-gnu\n')
if "${scpp[@]}" build starter "$arm" >bad-log 2>&1; then exit 1; fi
grep -F 'Expected an installed SDK target' bad-log
[[ $(ls -A "$sdk/targets") == selection.json ]]
sha256sum --check native-checksums
"${scpp[@]}" run starter | cmp - <(printf 'Hello, world!\n')
echo 'Offline add, identity refusal, interrupted staging, rollback and removal passed'
