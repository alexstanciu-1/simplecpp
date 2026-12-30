#!/usr/bin/env bash
# The fresh Ubuntu image contains the system C development files, without compiler tools.
set -euo pipefail
sdk="/opt/SDK trial"
tools="$sdk/host-tools"
for name in php php8.5 clang clang-18 llvm-ar ld.lld ninja; do
    if command -v "$name"; then echo "Unexpected system tool: $name" >&2; exit 1; fi
done
cd "$tools"
sha256sum --check SHA256SUMS
[[ -f /usr/share/zoneinfo/UTC ]]
[[ $(readlink bin/ar) == llvm-ar && $(readlink bin/ld) == ld.lld && $(readlink bin/ldd) == /usr/bin/ldd ]]
[[ $(readlink bin/mv) == /usr/bin/mv && $(readlink bin/rm) == /usr/bin/rm ]]
for command in php clang llvm-ar ld.lld ninja; do
    env -i PATH= "$tools/bin/$command" --version
done
ldd bin/clang | tee /tmp/clang-libs
grep -F "libLLVM.so.18.1 => $tools/" /tmp/clang-libs
grep -F "libclang-cpp.so.18.1 => $tools/" /tmp/clang-libs
cd /tmp
launcher=(env -i PATH= "$sdk/scpp")
"${launcher[@]}" targets
"${launcher[@]}" doctor
"${launcher[@]}" new starter
"${launcher[@]}" check starter
for profile in debug release; do
    flags=()
    if [[ $profile == release ]]; then flags+=(--release); fi
    product=$("${launcher[@]}" build starter "${flags[@]}")
    [[ $product == "/tmp/starter/build/$profile/"* && -x $product ]]
    sha256sum "$product"
    ldd "$product" | tee /tmp/product-libs
    if grep -Eq 'lib(LLVM|clang|php|stdc\+\+|c\+\+)|not found' /tmp/product-libs; then exit 1; fi
    env -i PATH= "$product" | cmp - <(printf 'Hello, world!\n')
    "${launcher[@]}" run starter "${flags[@]}" | cmp - <(printf 'Hello, world!\n')
    "${launcher[@]}" test starter "${flags[@]}"
    echo "$profile starter build, run and test passed with empty incoming PATH"
done
# The starter may never invoke Ninja or ar. Publish a real authored library too.
mkdir library
printf '%s\n' '{"name":"example","kind":"library","sources":["main.phs"]}' > library/module.json
printf '%s\n' 'export function answer(): int { return 42; }' > library/main.phs
published=$("${launcher[@]}" build library)
[[ -f $published/module.json ]]
for archive in "$published"/*/*.a; do
    env -i PATH= "$tools/bin/llvm-ar" t "$archive" | grep -Ec '\.o$'
done
