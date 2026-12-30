#!/usr/bin/env bash
# Produce a private archive only. Leave an existing output directory untouched.
set -euo pipefail
umask 022
tools=$(realpath "$(dirname "$0")")
source_root=$(realpath "${2:-$tools/../../../..}")
destination=$(realpath -m -s "${1:?expected a fresh package directory}")
if [[ $# -gt 2 || -e $destination || -L $destination ]]; then
    echo 'Usage: package.sh NEW_DIRECTORY [SOURCE_CHECKOUT]' >&2
    exit 2
fi
case $(uname -m) in
    x86_64) target=linux-x86_64 ;;
    aarch64) target=linux-arm64 ;;
    *) exit 2 ;;
esac
export PATH="/usr/lib/llvm-18/bin:$PATH" SCPP_PHP_EXECUTABLE=php8.5
work=$(mktemp -d -- "$(dirname "$destination")/.scpp-core.XXXXXXXX")
trap 'rm -rf -- "$work"' EXIT
sdk="$work/scpp"
bash "$source_root/runtime_2/stage.sh" "$sdk" "--target=$target" --boxed-sdk --cooperative-async --threaded-workers
python3 -B "$tools/bundle.py" "$sdk"
# Published data must also work for a user other than the producer.
find "$sdk" -type d -exec chmod 0755 {} +
find "$sdk" -type f ! -perm /111 -exec chmod 0644 {} +
find "$sdk" -type f -perm /111 -exec chmod 0755 {} +
env -i PATH= "$sdk/scpp" doctor | grep -F "Clang $sdk/host-tools/bin/clang"
mkdir "$work/output"
archive="scpp-$target-core.tar.gz"
tar --sort=name --owner=0 --group=0 --numeric-owner --mtime=@0 -C "$work" -czf "$work/output/$archive" scpp
cp "$sdk/host-tools/"{packages.txt,manifest.json} "$work/output/"
(cd "$work/output" && sha256sum "$archive" packages.txt manifest.json > SHA256SUMS)
mv -Tn -- "$work/output" "$destination"
[[ ! -e $work/output ]]
