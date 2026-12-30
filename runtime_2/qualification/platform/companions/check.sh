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
mkdir -p 'relocated sdk/compiler/metadata' 'relocated sdk/host-tools/runtime'
mkdir -p 'relocated sdk/compiler/host'
cp "$root/compiler/host/llvm_macho.php" 'relocated sdk/compiler/host/'
cp "$root/compiler/metadata/sdk_target.php" 'relocated sdk/compiler/metadata/'
for name in '@rpath/libsupport.1.dylib' '/opt/homebrew/lib/libexample.3.dylib'; do
    "$linker" -arch arm64 -platform_version macos 15.0 15.0 -dylib -install_name "$name" arm64.o -o "${name##*/}"
done
php "$root/runtime_2/qualification/platform/companions/packaged.php" "$root"

# A Wide SDK also supports platform-only clients without loading a UI object.
cat > observation.c <<'C'
#include <stdint.h>
#define SCPP_WITH_WEBVIEW 1
#include "desktop.h"
C
cat > view.c <<'C'
#include <stdint.h>
int64_t scpp_webview_host_attached(void) { return 1; }
void attach_view(void) {}
C
for name in observation view; do
    "$clang" --target=arm64-apple-macosx15.0 -ffreestanding -O2 -Wall -Wextra -Werror \
        -I "$root/runtime_2/platform" -c "$name.c" -o "$name.o"
    llvm-ar-18 rcs "$name.a" "$name.o"
done
for mode in standalone attached; do
    extra=()
    if [[ $mode == attached ]]; then extra=(-u _attach_view view.a); fi
    "$linker" -arch arm64 -platform_version macos 15.0 15.0 -e _scpp_platform_webview \
        observation.a "${extra[@]}" -o "$mode"
    llvm-nm-18 -m "$mode" | grep '_scpp_webview_host_attached' > "$mode.binding"
done
grep -F 'weak external' standalone.binding
if grep -F 'weak external' attached.binding; then exit 1; fi
grep -F 'external _scpp_webview_host_attached' attached.binding
