#!/usr/bin/env bash
# A link-only fixture for WSL/Linux. No Apple headers or system libraries are needed.
set -euo pipefail
root=$(realpath "$(dirname "$0")/../../../..")
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
cd "$work"
clang=${CLANG:-clang-18}
linker=${LD64_LLD:-/usr/lib/llvm-18/bin/ld64.lld}
echo 'int sample(void) { return 7; }' > sample.c
for arch in arm64 x86_64; do
    "$clang" --target="$arch-apple-macosx15.0" -c sample.c -o "$arch.o"
    for version in 15 16; do
        "$linker" -arch "$arch" -platform_version macos "$version.0" "$version.0" \
            -dylib -install_name '@rpath/libexample.3.dylib' "$arch.o" -o "$arch-$version.dylib"
    done
done
head -c 64 arm64-15.dylib > short.dylib
php "$root/runtime_2/qualification/platform/companions/check.php" "$root"
