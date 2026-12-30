#!/usr/bin/env bash
# Produce a private archive only. Leave an existing output directory untouched.
set -euo pipefail
umask 022
tools=$(realpath "$(dirname "$0")")
profile=core
if [[ ${1:-} == --wide ]]; then profile=wide; shift; fi
cross=false
if [[ ${1:-} == --with-linux-arm64 ]]; then cross=true; shift; fi
source_root=$(realpath "${2:-$tools/../../../..}")
destination=$(realpath -m -s "${1:?expected a fresh package directory}")
if [[ $# -gt 2 || -e $destination || -L $destination ]]; then
    echo 'Usage: package.sh [--wide] [--with-linux-arm64] NEW_DIRECTORY [SOURCE_CHECKOUT]' >&2
    exit 2
fi
case $(uname -m) in
    x86_64) target=linux-x86_64 ;;
    aarch64) target=linux-arm64 ;;
    *) exit 2 ;;
esac
if $cross && [[ $target != linux-x86_64 || $profile != core ]]; then
    echo 'The optional linux-arm64 target requires the x86-64 Core producer' >&2
    exit 2
fi
export PATH="/usr/lib/llvm-18/bin:$PATH" SCPP_PHP_EXECUTABLE=php8.5
work=$(mktemp -d -- "$(dirname "$destination")/.scpp-package.XXXXXXXX")
trap 'rm -rf -- "$work"' EXIT
sdk="$work/scpp"
options=(--boxed-sdk)
bundle_options=()
if [[ $profile == wide ]]; then
    # Hosted producers may have headers from a different PCRE installation.
    # Take the archive, include files and notice from one signed package.
    (
        cd "$work"
        apt-get download "libpcre2-dev=$(dpkg-query -W -f='${Version}' libpcre2-dev)"
        dpkg-deb -x libpcre2-dev_*.deb pcre2
        cp pcre2/usr/lib/*/libpcre2-8.a .
        cp pcre2/usr/share/doc/libpcre2-dev/copyright .
        jq -n --arg origin "$(dpkg-query -W -f='${binary:Package} ${Version}' libpcre2-dev)" \
            --arg archive "$(sha256sum libpcre2-8.a | cut -d' ' -f1)" \
            --arg notice "$(sha256sum copyright | cut -d' ' -f1)" \
            '{origin:$origin,archive:{path:"libpcre2-8.a",sha256:$archive},notice:{path:"copyright",sha256:$notice}}' > pcre2.json
    )
    export CPATH="$work/pcre2/usr/include"
    bundle_options+=(--pcre2-package "$work"/libpcre2-dev_*.deb)
    options+=(--wide)
fi
options+=(--cooperative-async)
if [[ $profile == wide ]]; then options+=("--pcre2-input=$work/pcre2.json"); fi
bash "$source_root/runtime_2/stage.sh" "$sdk" "--target=$target" "${options[@]}" --threaded-workers
if [[ $profile == wide && $target == linux-x86_64 ]]; then
    # Core and Wide pin different platform observation archives. Reproduce the
    # exact Core metadata used by the independent ARM64 target producer.
    core="$work/core-identity"
    bash "$source_root/runtime_2/stage.sh" "$core" --target=linux-x86_64
    "$SCPP_PHP_EXECUTABLE" "$core/compiler/metadata/publish.php" "$core/compiler/generated" \
        --profile=private-boxed-packed-history-proof-v1 --cooperative-async
    bundle_options+=(--desktop-core "$core")
fi
if $cross; then
    mkdir "$sdk/targets"
    bash "$source_root/runtime_2/stage.sh" "$sdk/targets/linux-arm64" --target=linux-arm64 "${options[@]}" --threaded-workers
fi
python3 -B "$tools/bundle.py" "$sdk" "${bundle_options[@]}"
# Published data must also work for a user other than the producer.
find "$sdk" -type d -exec chmod 0755 {} +
find "$sdk" -type f ! -perm /111 -exec chmod 0644 {} +
find "$sdk" -type f -perm /111 -exec chmod 0755 {} +
env -i PATH= "$sdk/scpp" doctor | grep -F "Clang $sdk/host-tools/bin/clang"
if [[ $target == linux-x86_64 ]]; then
    linker=$(python3 -c 'import json, sys; print(json.load(sys.stdin)["cross"]["linker"])' \
        < "$source_root/runtime_2/platform/linux/arm64.sdk.json")
    [[ $(readlink "$sdk/host-tools/bin/$linker") == ld.lld ]]
    env -i PATH= "$sdk/host-tools/bin/$linker" --version | grep -F 'LLD 18.'
fi
mkdir "$work/output"
if $cross; then
    mv "$sdk/targets/linux-arm64" "$work/"
    tar --anchored --no-wildcards-match-slash --exclude='linux-arm64/*-build' \
        --sort=name --owner=0 --group=0 --numeric-owner --mtime=@0 -C "$work" \
        -czf "$work/output/scpp-linux-arm64-target-core.tar.gz" linux-arm64
fi
archive="scpp-$target-$profile.tar.gz"
# Provider build directories contain unpublished ABI probes, object files and compiler caches.
tar --anchored --no-wildcards-match-slash --exclude='scpp/*-build' --exclude='scpp/targets/linux-arm64/*-build' \
    --sort=name --owner=0 --group=0 --numeric-owner --mtime=@0 -C "$work" -czf "$work/output/$archive" scpp
cp "$sdk/host-tools/"{packages.txt,manifest.json} "$work/output/"
(cd "$work/output" && sha256sum ./*.tar.gz packages.txt manifest.json > SHA256SUMS)
mv -Tn -- "$work/output" "$destination"
[[ ! -e $work/output ]]
