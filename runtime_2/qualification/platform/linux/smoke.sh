#!/usr/bin/env bash
# Build the private authored archive, verify the delivered bytes, then consume it.
set -euo pipefail
publisher=$(realpath "${1:?expected publisher checkout}")
output=$(realpath -m "${2:?expected fresh result directory}")
mobile=$(realpath "$(dirname "$0")/../../mobile")
case "$(uname -m)" in
    x86_64) target=linux-x86_64; cpu=x86-64-v2; machine='Advanced Micro Devices X86-64' ;;
    aarch64) target=linux-arm64; cpu=armv8-a; machine=AArch64 ;;
    *) echo 'Unsupported Linux CPU' >&2; exit 1 ;;
esac
mkdir "$output"
cd "$output"
export SCPP_PHP_EXECUTABLE=php SCPP_MOBILE_CLANG=clang-18 SCPP_MOBILE_AR=llvm-ar-18
bash "$publisher/runtime_2/qualification/mobile/publish.sh" "$target" "$output/sdk"
archive=libscpp_embedded_smoke_v1.a
jq -e --arg target "$target" --arg archive "$archive" \
    '.target == $target and .object_format == "elf" and .archive == $archive' sdk/manifest.json
echo "$(jq -er .sha256 sdk/manifest.json)  sdk/$archive" | sha256sum --check
cp "$mobile/check_host.c" .
clang-18 -std=c17 -O2 -Wall -Wextra -Werror -march="$cpu" --ld-path=ld.lld-18 \
    -Isdk check_host.c "sdk/$archive" -o check_host
LC_ALL=C readelf -h -d check_host > elf.txt
grep -F 'Machine:' elf.txt | grep -F "$machine"
grep -F '(NEEDED)' elf.txt
env -i ./check_host | tee reports.jsonl
