#!/usr/bin/env bash
set -euo pipefail
lane=$(realpath "$(dirname "$0")")
publisher=$(realpath "${1:?expected source checkout}")
work=$(realpath -m "${2:?expected fresh work directory}")
mkdir "$work"
echo "Runner $(uname -m), package host x86_64, application target aarch64"
git -C "$publisher" rev-parse HEAD
docker build --platform linux/amd64 -t scpp-producer -f "$lane/target-producer.Dockerfile" "$lane"
docker run --rm --platform linux/amd64 --network=none --user "$(id -u):$(id -g)" \
    -v "$publisher:/source:ro" \
    -v "$work:/work" scpp-producer bash /source/runtime_2/platform/linux/tools/package.sh --with-linux-arm64 /work/package /source
cd "$work"
(cd package && sha256sum --check SHA256SUMS)
tar -xzf package/scpp-linux-x86_64-core.tar.gz
[[ ! -e scpp/host-tools/sysroot && -z $(ls -A scpp/targets) ]]
tar -xzf package/scpp-linux-arm64-target-core.tar.gz
python3 -B "$lane/../../../platform/linux/tools/source_review.py" linux-arm64 > core-sources.json
jq '{inputs,receipt_sha256,unindexed_packages,sources:(.sources|keys),runtime_notices}' core-sources.json
jq -e '.unindexed_packages == []' core-sources.json
mkdir image products
cp package/packages.txt "$lane/target-consume.sh" image/
docker build --platform linux/amd64 -t scpp-consumer -f "$lane/target-consumer.Dockerfile" image
docker run --rm --platform linux/amd64 --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges \
    --user "$(id -u):$(id -g)" --tmpfs /tmp:exec,mode=1777 \
    --mount "type=bind,src=$work/scpp,dst=/opt/SDK trial,readonly" \
    --mount "type=bind,src=$work/scpp/targets,dst=/opt/SDK trial/targets" \
    -v "$work/linux-arm64:/candidate:ro" -v "$work/products:/products" scpp-consumer
cd products
products=(starter-debug starter-release edited-debug edited-release)
for product in "${products[@]}"; do
    readelf -h -l -d "$product" > "$product.elf"
    grep -Eq 'Machine: +AArch64' "$product.elf"
    grep -F 'Requesting program interpreter: /lib/ld-linux-aarch64.so.1' "$product.elf"
    [[ $(sed -n 's/.*(NEEDED).*\[\(.*\)\].*/\1/p' "$product.elf") == libc.so.6 ]]
done
sha256sum "${products[@]}" | tee SHA256SUMS
case $(uname -m) in
    x86_64) ;;
    aarch64)
        sha256sum --check SHA256SUMS
        for product in "${products[@]}"; do
            expected='Hello, world!'
            if [[ $product == edited-* ]]; then expected='Cache, again!'; fi
            docker run --rm --platform linux/arm64 --network=none --read-only --cap-drop=ALL \
                --security-opt=no-new-privileges --user 1000:1000 -v "$PWD/$product:/program:ro" \
                ubuntu:24.04 /usr/bin/env -i /program | cmp - <(printf '%s\n' "$expected")
            echo "Native ARM64 execution matched: $product"
        done
        sha256sum --check SHA256SUMS
        ;;
    *) exit 2 ;;
esac
echo "digest=$(sha256sum SHA256SUMS | cut -d' ' -f1)" >> "${GITHUB_OUTPUT:?}"
