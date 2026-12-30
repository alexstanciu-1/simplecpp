#!/usr/bin/env bash
# Keep the ARM64 producer and all of its libraries off the native x64 consumer.
set -euo pipefail
[[ $(uname -m) == x86_64 ]]
source_root=$(realpath "${1:?expected source checkout}")
work=$(realpath "${2:?expected Core package directory}")
lane=$(realpath "$(dirname "$0")")
cd "$work"
mkdir prebuilt
docker build --platform linux/arm64 -t scpp-wide-producer -f "$lane/target-wide-producer.Dockerfile" "$lane"
docker run --rm --platform linux/arm64 --user "$(id -u):$(id -g)" \
    -v "$source_root:/source:ro" -v "$work/linux-arm64:/core:ro" -v "$work/prebuilt:/work" \
    -w /work scpp-wide-producer bash -euo pipefail -c '
        [[ $(uname -m) == aarch64 ]]
        echo "Emulated ARM64 producer on native x86-64"
        tools=/source/runtime_2/platform/linux/tools
        bash "$tools/package.sh" --wide /work/package /source
        (cd package && sha256sum --check SHA256SUMS)
        tar -xzf package/scpp-linux-arm64-wide.tar.gz
        python3 -B "$tools/wide_target.py" /core scpp wide
        tar --sort=name --owner=0 --group=0 --numeric-owner --mtime=@0 -cf - wide | gzip -1 > target.tar.gz
        sha256sum target.tar.gz > target.sha256
    '
(cd prebuilt && sha256sum --check target.sha256)
mkdir -p fresh/{transfer,products}
tar -xzf prebuilt/target.tar.gz -C fresh/transfer
tar -xzf package/scpp-linux-x86_64-core.tar.gz -C fresh
tar -xzf package/scpp-linux-arm64-target-core.tar.gz -C fresh
[[ -z $(ls -A fresh/scpp/targets) ]]
echo "Installing prebuilt ARM64 Wide into fresh x86-64 Core on native $(uname -m)"
bash "$lane/target-wide-check.sh" install "$work/fresh"
cd fresh/products
sha256sum service-debug service-release | tee wide-checksums
echo "wide_digest=$(sha256sum wide-checksums | cut -d' ' -f1)" >> "${GITHUB_OUTPUT:?}"

# A second native host consumes the exact same detached directories.
cd "$work"
mkdir -p wide-host/{image,products}
docker build --platform linux/amd64 -t scpp-wide-x64 -f "$lane/target-wide-producer.Dockerfile" "$lane"
docker run --rm --platform linux/amd64 --user "$(id -u):$(id -g)" \
    -v "$source_root:/source:ro" -v "$work/wide-host:/work" -w /work scpp-wide-x64 \
    bash /source/runtime_2/platform/linux/tools/package.sh --wide /work/package /source
cd wide-host
(cd package && sha256sum --check SHA256SUMS)
tar -xzf package/scpp-linux-x86_64-wide.tar.gz
cp package/packages.txt "$lane/target-consume.sh" image/
docker build --platform linux/amd64 -t scpp-wide-consumer -f "$lane/target-consumer.Dockerfile" image
docker run --rm --platform linux/amd64 --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges \
    --user "$(id -u):$(id -g)" --tmpfs /tmp:exec,mode=1777 \
    --mount "type=bind,src=$PWD/scpp,dst=/opt/SDK trial,readonly" \
    --mount "type=bind,src=$PWD/scpp/targets,dst=/opt/SDK trial/targets" \
    -v "$work/fresh/incomplete:/incomplete:ro" -v "$work/fresh/linux-arm64:/core:ro" \
    -v "$work/fresh/transfer/wide:/wide:ro" -v "$PWD/products:/products" \
    -v "$lane/target-wide:/project:ro" -v "$lane/target-host-check.php:/check.php:ro" \
    -v "$lane/target-wide-consume.sh:/consume.sh:ro" --entrypoint /bin/bash scpp-wide-consumer \
    -ec '"/opt/SDK trial/host-tools/bin/php" -n /check.php "/opt/SDK trial" /core /wide
         bash /consume.sh wide'
(cd products && sha256sum --check "$work/fresh/products/wide-checksums")
