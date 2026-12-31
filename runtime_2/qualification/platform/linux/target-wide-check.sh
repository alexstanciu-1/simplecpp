#!/usr/bin/env bash
# The offline x64 installation runs on both architectures. Final execution is always native ARM64.
set -euo pipefail
lane=$(realpath "$(dirname "$0")")
tools=$(realpath "$lane/../../../platform/linux/tools")
work=$(realpath "${2:?expected target qualification directory}")
phase=${1:?expected native or cross}
cd "$work"
case "$phase:$(uname -m)" in
    native:aarch64|cross:aarch64|install:x86_64) ;;
    *) exit 2 ;;
esac
if [[ $phase == native ]]; then
    bash "$tools/package.sh" --wide "$work/arm-native"
    cd arm-native
    sha256sum --check SHA256SUMS
    tar -xzf scpp-linux-arm64-wide.tar.gz
    python3 -B - "$tools" <<'PYTHON'
import json, sys, tempfile
from pathlib import Path
sys.path.insert(0, sys.argv[1])
from wide_target import service_inputs
with tempfile.TemporaryDirectory() as temporary:
    directory = Path(temporary)
    (directory / "sysroot/usr/aarch64-linux-gnu/lib").mkdir(parents=True)
    (directory / "notices").mkdir()
    service_inputs(directory, json.loads(Path("manifest.json").read_text()))
PYTHON
    [[ ! -e /tmp/service_app ]]
    cp -r "$lane/target-wide" /tmp/service_app
    for mode in debug release; do
        flags=()
        if [[ $mode == release ]]; then flags+=(--release); fi
        product=$(env -i PATH= "$PWD/scpp/scpp" build /tmp/service_app "${flags[@]}")
        cp -L "$product" "service-$mode"
        readelf -d "$product" | grep -F 'Shared library: [libcurl.so.4]'
        sha256sum "service-$mode"
    done
    sha256sum service-debug service-release | tee wide-checksums
    echo "wide_digest=$(sha256sum wide-checksums | cut -d' ' -f1)" >> "${GITHUB_OUTPUT:?}"
    sha256sum --check wide-checksums
    echo "Recorded native ARM64 Wide builds for comparison"
    exit 0
fi
if [[ $phase == cross ]]; then
    (cd arm-native && sha256sum --check wide-checksums)
    python3 -B "$tools/wide_target.py" linux-arm64 arm-native/scpp wide
    tar --sort=name --owner=0 --group=0 --numeric-owner --mtime=@0 -czf scpp-linux-arm64-target-wide.tar.gz wide
    sha256sum scpp-linux-arm64-target-wide.tar.gz > wide.sha256
    sha256sum --check wide.sha256
    mkdir transfer
    tar -xzf scpp-linux-arm64-target-wide.tar.gz -C transfer
fi
python3 -B "$tools/source_review.py" transfer/wide --core linux-arm64 > wide-sources.json
jq '{inputs,receipt_sha256,unindexed_packages,sources:(.sources|keys),runtime_notices}' wide-sources.json
jq -e '.unindexed_packages == []' wide-sources.json
# Hard-link the immutable inputs. Replace the receipt separately for each negative fixture.
cp -al transfer/wide incomplete
# First retain the payload but change only the source-package version. The
# independent Core comparison must catch this even though all ELF hashes match.
jq '.packages["libc6-arm64-cross"].source_version += ".wrong"' transfer/wide/target.json > incomplete-receipt
mv incomplete-receipt incomplete/target.json
if python3 -B "$tools/source_review.py" incomplete --core linux-arm64 > negative.log 2>&1; then exit 1; fi
grep -F 'Changed Core input in Wide: packages' negative.log
jq 'del(.application_libraries["libcurl.so.4"])' transfer/wide/target.json > incomplete-receipt
mv incomplete-receipt incomplete/target.json
docker run --rm --platform linux/amd64 --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges \
    --user "$(id -u):$(id -g)" --tmpfs /tmp:exec,mode=1777 \
    --mount "type=bind,src=$work/scpp,dst=/opt/SDK trial,readonly" \
    --mount "type=bind,src=$work/scpp/targets,dst=/opt/SDK trial/targets" \
    -v "$work/incomplete:/incomplete:ro" -v "$work/linux-arm64:/core:ro" -v "$work/transfer/wide:/wide:ro" -v "$work/products:/products" \
    -v "$lane/target-wide:/project:ro" -v "$lane/target-wide-consume.sh:/consume.sh:ro" \
    --entrypoint /bin/bash scpp-consumer /consume.sh
if [[ $phase == install ]]; then exit 0; fi
docker build --platform linux/arm64 -t scpp-arm64-runtime -f "$lane/target-wide-runtime.Dockerfile" "$lane"
for mode in debug release; do
    file="service-$mode"
    sha256sum "arm-native/$file" "products/$file"
    cmp "arm-native/$file" "products/$file"
    readelf -h -d "products/$file" > "$file.elf"
    grep -Eq 'Machine: +AArch64' "$file.elf"
    grep -F 'Shared library: [libcurl.so.4]' "$file.elf"
    if grep -Eq 'NEEDED.*(libstdc\+\+|libc\+\+|libpcre2)' "$file.elf"; then exit 1; fi
    docker run --rm --platform linux/arm64 --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges \
        --user 1000:1000 -v "$work/products/$file:/program:ro" scpp-arm64-runtime \
        /usr/bin/env -i /program | cmp - <(printf '{"route":"c"}|closed')
    echo "Native ARM64 matched the emulated x86-64 cross build and executed Wide $mode offline"
done
