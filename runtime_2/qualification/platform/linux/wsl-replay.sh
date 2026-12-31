#!/usr/bin/env bash
# Replay an existing private Core archive outside its producer checkout.
set -euo pipefail
[[ $(uname -m) == x86_64 && ${EUID} -ne 0 ]]
grep -qi microsoft-standard-wsl2 /proc/sys/kernel/osrelease
package=$(realpath "${1:?expected a checked Linux archive directory}")
work=$(realpath -m "${2:?expected a new private user directory}")
archive=$package/scpp-linux-x86_64-core.tar.gz
umask 077
mkdir "$work"
(cd "$package" && sha256sum --check SHA256SUMS)
sha256sum "$archive"
mkdir "$work/home" "$work/projects" "$work/standalone"
tar -xzf "$archive" -C "$work/home"
sdk="$work/home/Core SDK"
mv "$work/home/scpp" "$sdk"
cd "$work/projects"
commands=(env -i HOME="$work/home" "$sdk/scpp")
(cd "$sdk/host-tools" && sha256sum --check SHA256SUMS --quiet)
"${commands[@]}" doctor
"${commands[@]}" targets | cmp - <(printf 'linux-x86_64 x86_64-pc-linux-gnu\n')
"${commands[@]}" new starter
for mode in debug release; do
    flags=()
    if [[ $mode == release ]]; then flags+=(--release); fi
    product=$("${commands[@]}" build starter "${flags[@]}")
    [[ $product == "$PWD/starter/build/$mode/starter" ]]
    "${commands[@]}" run starter "${flags[@]}" | cmp - <(printf 'Hello, world!\n')
    "${commands[@]}" test starter "${flags[@]}"
    cp -L "$product" "../standalone/$mode"
    sha256sum "$product" >> compiled.sha256
    readelf -d "$product" > "$mode.dynamic"
    [[ $(sed -n 's/.*(NEEDED).*\[\(.*\)\].*/\1/p' "$mode.dynamic") == libc.so.6 ]]
done
# A whitespace-only change keeps JSON valid but breaks the pinned receipt.
receipt=$sdk/host-tools/manifest.json
printf '\n' >> "$receipt"
if "${commands[@]}" build starter > expected-error 2>&1; then exit 1; fi
grep -Fx 'Expected a matching Linux host tools manifest' expected-error
sha256sum --check compiled.sha256
tar -xOf "$archive" scpp/host-tools/manifest.json > "$receipt.new"
mv "$receipt.new" "$receipt"
(cd "$sdk/host-tools" && sha256sum --check SHA256SUMS --quiet)
"${commands[@]}" doctor
"${commands[@]}" build starter --release
sha256sum --check compiled.sha256
mv "$sdk" "$work/retired"
cd "$work/standalone"
for mode in debug release; do
    env -i "./$mode" | cmp - <(printf 'Hello, world!\n')
    sha256sum "$mode"
done
echo 'WSL2 relocated Core, receipt recovery and standalone execution passed'
