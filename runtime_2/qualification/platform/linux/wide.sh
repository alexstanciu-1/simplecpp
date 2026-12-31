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
# The runner can provide an unrelated pcre2.h ahead of Ubuntu's development package.
# Diagnose the default search and publish against one package's header, archive and notice.
archive=$(dpkg-query -L libpcre2-dev | grep -E '/libpcre2-8\.a$')
default_archive=$(realpath -e "$(clang -print-file-name=libpcre2-8.a)")
{
    echo "Clang default archive: $default_archive"
    clang -H -fsyntax-only "$publisher/runtime_2/regex/abi.c" 2>&1 | grep 'pcre2.h'
    clang -std=c17 "$publisher/runtime_2/regex/abi.c" "$default_archive" -o default-pcre2
    status=0
    ./default-pcre2 || status=$?
    echo "Default PCRE2 ABI status: $status"
    sha256sum "$default_archive" "$archive" /usr/include/pcre2.h
} | tee pcre2.txt
apt-get download "libpcre2-dev=$(dpkg-query -W -f='${Version}' libpcre2-dev)"
dpkg-deb -x libpcre2-dev_*.deb pcre2
export CPATH="$out/pcre2/usr/include"
cp "pcre2$archive" libpcre2-8.a
cp pcre2/usr/share/doc/libpcre2-dev/copyright copyright
sha256sum libpcre2-8.a "$CPATH/pcre2.h" | tee -a pcre2.txt
jq -n --arg origin "$(dpkg-query -W -f='${binary:Package} ${Version}' libpcre2-dev)" \
    --arg archive "$(sha256sum libpcre2-8.a | cut -d' ' -f1)" \
    --arg notice "$(sha256sum copyright | cut -d' ' -f1)" \
    '{origin:$origin,archive:{path:"libpcre2-8.a",sha256:$archive},notice:{path:"copyright",sha256:$notice}}' > pcre2.json
clang -std=c17 "$publisher/runtime_2/regex/abi.c" libpcre2-8.a -o ubuntu-pcre2
./ubuntu-pcre2
sdk="$out/installed Wide"
bash "$publisher/runtime_2/stage.sh" "$out/staging" "--target=$target" --boxed-sdk --wide "--pcre2-input=$out/pcre2.json" 2>&1 | tee stage.log
mv "$out/staging" "$sdk"
"$sdk/scpp" doctor "--target=$target" | tee doctor.txt
python3 -B "$publisher/runtime_2/qualification/platform/check_handles.py" "$sdk" php --streams
python3 -B "$publisher/runtime_2/qualification/platform/check_handles.py" "$sdk" php --pipes
PHP="$SCPP_PHP_EXECUTABLE" python3 -B "$publisher/runtime_2/qualification/datetime_utc/read_errors.py" "$sdk"
cp "$sdk/runtime_2/module.json" catalog.json
fixture="$publisher/runtime_2/qualification/wide_selection"
jq -e --slurpfile request "$fixture/module.json" '
    $request[0].dependencies.runtime.modules as $required |
    ($required | sort) == (["numeric","datetime","json","regex","filesystem","io","process","curl","mysqli","ui","webview","fcgi"] | sort)
    and (($required - (.modules | keys)) == [])
' catalog.json
xvfb-run -a dbus-run-session -- python3 -Bu "$fixture/check.py" "$sdk" "$out/consumer" 2>&1 | tee selection.log
for profile in debug release; do
    product="consumer/boxed/build/$profile/boxed"
    readelf -h -d "$product" > "$profile.elf.txt"
    grep -F 'Machine:' "$profile.elf.txt" | grep -F "$machine"
    sha256sum "$product" >> products.sha256
done
