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
"${scpp[@]}" targets | cmp - <(printf 'linux-x86_64 x86_64-pc-linux-gnu\nlinux-arm64 aarch64-unknown-linux-gnu\n')
"${scpp[@]}" doctor
"${scpp[@]}" doctor "$arm"
"${scpp[@]}" new starter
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
