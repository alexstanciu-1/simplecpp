#!/usr/bin/env bash
# Publish the ordinary Wide catalog and exercise its existing combined desktop witness.
set -euo pipefail
export LC_ALL=C.UTF-8 SCPP_PHP_EXECUTABLE=php
export PATH="/usr/lib/llvm-18/bin:$PATH"
publisher=$(realpath "${1:?expected publisher checkout}")
out=$(realpath -m "${2:?expected fresh work directory}")
mkdir "$out"
cd "$out"
case "$(uname -m)" in
    x86_64) target=linux-x86_64; machine='Advanced Micro Devices X86-64' ;;
    aarch64) target=linux-arm64; machine=AArch64 ;;
    *) exit 2 ;;
esac
{
    git -C "$publisher" rev-parse HEAD
    uname -smr
    php -v
    clang --version
    dpkg-query -W libcurl4-openssl-dev libmariadb-dev libpcre2-dev libgtk-3-dev \
        libwebkit2gtk-4.1-dev libjson-glib-dev libfcgi-dev
    pkg-config --modversion gtk+-3.0 webkit2gtk-4.1 json-glib-1.0 gio-unix-2.0
} | tee dependencies.txt
sdk="$out/installed Wide"
bash "$publisher/runtime_2/stage.sh" "$out/staging" "--target=$target" --boxed-sdk --wide 2>&1 | tee stage.log
mv "$out/staging" "$sdk"
"$sdk/scpp" doctor "--target=$target" | tee doctor.txt
cp "$sdk/runtime_2/module.json" catalog.json
fixture="$publisher/runtime_2/qualification/wide_selection"
jq -e --slurpfile request "$fixture/module.json" '
    $request[0].dependencies.runtime.modules as $required |
    ($required | sort) == (["numeric","datetime","json","regex","filesystem","io","process","curl","mysqli","ui","webview","fcgi"] | sort)
    and (($required - (.modules | keys)) == [])
' catalog.json
dbus-run-session -- xvfb-run -a python3 -Bu "$fixture/check.py" "$sdk" "$out/consumer" 2>&1 | tee selection.log
for profile in debug release; do
    product="consumer/boxed/build/$profile/boxed"
    readelf -h -d "$product" > "$profile.elf.txt"
    grep -F 'Machine:' "$profile.elf.txt" | grep -F "$machine"
    sha256sum "$product" >> products.sha256
done
