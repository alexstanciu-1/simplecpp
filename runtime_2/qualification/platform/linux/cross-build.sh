#!/usr/bin/env bash
# Ubuntu's cross libc linker script uses absolute /usr/aarch64-linux-gnu paths.
set -euo pipefail
export LC_ALL=C
[[ $(uname -m) == x86_64 ]]
publisher=$(realpath "${1:?expected publisher checkout}")
out=$(realpath -m "${2:?expected fresh result directory}")
lane=$(realpath "$(dirname "$0")")
mkdir "$out"
cd "$out"
export SCPP_PHP_EXECUTABLE=php SCPP_MOBILE_CLANG=clang-18 SCPP_MOBILE_AR=llvm-ar-18
triple=aarch64-unknown-linux-gnu
target_root=/usr/aarch64-linux-gnu
cc=(clang-18 --no-default-config "--target=$triple" --sysroot=/ --gcc-toolchain=/usr
    -march=armv8-a -nostdlibinc -isystem "$target_root/include" -std=c17 -O2 -Wall -Wextra -Werror)
link=(--ld-path=/usr/bin/ld.lld-18)
{
    git -C "$publisher" rev-parse HEAD
    uname -smr
    php -v
    clang-18 --version
    ld.lld-18 --version
    dpkg-query -W gcc-aarch64-linux-gnu libc6-dev-arm64-cross libgcc-13-dev-arm64-cross
    printf '%q ' "${cc[@]}" "${link[@]}"
    printf '\n'
    for input in Scrt1.o crti.o crtbeginS.o libgcc.a libc.so; do
        file=$(realpath -e "$("${cc[@]}" "-print-file-name=$input")")
        [[ $file == /usr/*aarch64-linux-gnu/* ]]
        echo "$input $file"
    done
} | tee toolchain.txt
bash "$publisher/runtime_2/qualification/mobile/publish.sh" linux-arm64 "$out/sdk"
cp sdk/manifest.json .
archive=libscpp_embedded_smoke_v1.a
jq -e --arg triple "$triple" --arg archive "$archive" \
    '.target == "linux-arm64" and .triple == $triple and .object_format == "elf" and .archive == $archive' manifest.json
echo "$(jq -er .sha256 manifest.json)  sdk/$archive" | sha256sum --check
cp "$publisher/runtime_2/qualification/mobile/check_host.c" .
"${cc[@]}" -Isdk -c check_host.c -o host.o
"${cc[@]}" -S -emit-llvm "$lane/stamp.c" -o stamp.ll
grep -Fx "target triple = \"$triple\"" stamp.ll
clang-18 --no-default-config "--target=$triple" -march=armv8-a -Werror=override-module -O2 -c stamp.ll -o stamp.o
"${cc[@]}" -c "$lane/probe.c" -o probe.o
# Keep the driver's actual link plan, including startup objects and the dynamic loader.
driver=(clang-18 --no-default-config "--target=$triple" --sysroot=/ --gcc-toolchain=/usr -march=armv8-a "${link[@]}")
"${driver[@]}" -### host.o "sdk/$archive" -o authored 2> link.txt
"${driver[@]}" host.o "sdk/$archive" -o authored
"${driver[@]}" probe.o stamp.o -o filesystem
bash "$lane/cross-sdk.sh" "$publisher" "$out"
products=(authored filesystem starter-debug starter-release)
for product in "${products[@]}"; do
    readelf -h -l -d "$product" > "$product.elf.txt"
    grep -Eq 'Machine: +AArch64' "$product.elf.txt"
    grep -F 'Requesting program interpreter: /lib/ld-linux-aarch64.so.1' "$product.elf.txt"
    [[ $(sed -n 's/.*(NEEDED).*\[\(.*\)\].*/\1/p' "$product.elf.txt") == libc.so.6 ]]
done
sha256sum "${products[@]}" | tee SHA256SUMS
