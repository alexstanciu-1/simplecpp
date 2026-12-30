#!/usr/bin/env bash
# This x86-64 consumer runs natively and under emulation on an ARM64 runner.
set -euo pipefail
[[ $(uname -m) == x86_64 && ! -e /usr/aarch64-linux-gnu && ! -e /usr/lib/gcc-cross ]]
sdk='/opt/SDK trial'
scpp=(env -i PATH= "$sdk/scpp")
manager=(env -i PATH= "$sdk/host-tools/manage-target")
target=--target=linux-arm64
cd /tmp
for tool in php clang ld.lld ninja aarch64-linux-gnu-gcc; do
    if command -v "$tool"; then exit 1; fi
done
"${scpp[@]}" targets | cmp - <(printf 'linux-x86_64 x86_64-pc-linux-gnu\n')
cp -r /project service_app
"${scpp[@]}" new starter
native=$("${scpp[@]}" build starter --release)
sha256sum "$native" > native.sha256
"${manager[@]}" add /core
core=$("${scpp[@]}" build starter "$target" --release)
sha256sum "$core" > core.sha256
# A native Core SDK and a foreign Core SDK must both refuse the Wide-only request.
if "${scpp[@]}" build service_app > native-error 2>&1; then exit 1; fi
if "${scpp[@]}" build service_app "$target" > core-error 2>&1; then exit 1; fi
grep -Fx 'Unknown submodule: runtime::regex' native-error
cmp native-error core-error
cp "$sdk/targets/selection.json" installed
if "${manager[@]}" add /incomplete > incomplete-error 2>&1; then exit 1; fi
grep -F 'Unexpected ARM64 companion library set' incomplete-error
cmp installed "$sdk/targets/selection.json"
"${manager[@]}" add /wide
"${scpp[@]}" doctor "$target"
if "${scpp[@]}" build service_app > native-error 2>&1; then exit 1; fi
grep -Fx 'Unknown submodule: runtime::regex' native-error
for mode in debug release; do
    flags=()
    if [[ $mode == release ]]; then flags+=(--release); fi
    product=$("${scpp[@]}" build service_app "$target" "${flags[@]}")
    [[ $product == "/tmp/service_app/build/$mode-linux-arm64/service_app" ]]
    cp -L "$product" "/products/service-$mode"
    sha256sum "$product" >> wide.sha256
done
"${manager[@]}" rollback
if "${scpp[@]}" build service_app "$target" > rollback-error 2>&1; then exit 1; fi
cmp core-error rollback-error
sha256sum --check native.sha256 core.sha256 wide.sha256
"${scpp[@]}" build starter "$target" --release
sha256sum --check core.sha256
"${manager[@]}" remove
sha256sum --check native.sha256
"${scpp[@]}" run starter --release | cmp - <(printf 'Hello, world!\n')
echo 'Core isolation and Wide rollback verified'
