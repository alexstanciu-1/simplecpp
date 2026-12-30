#!/usr/bin/env bash
# All binary payloads stay on this runner. Only evidence leaves the job.
set -euo pipefail
source_root=$(realpath "${1:?expected publisher checkout}")
work=$(realpath -m "${2:?expected fresh result directory}")
lane=$(realpath "$(dirname "$0")")
mkdir "$work"
cd "$work"
bash "$lane/../../../platform/linux/tools/package.sh" "$work/package" "$source_root"
mkdir evidence context
git -C "$source_root" rev-parse HEAD > evidence/publisher.txt
cp package/{manifest.json,SHA256SUMS,packages.txt} evidence/
(cd package && sha256sum --check SHA256SUMS)
tar -xzf package/scpp-*-core.tar.gz
mv scpp "$work/Relocated tools"
sdk="$work/Relocated tools"
cp "$sdk/host-tools/SHA256SUMS" evidence/tool-checksums.txt
cmp package/manifest.json "$sdk/host-tools/manifest.json"
cmp package/packages.txt "$sdk/host-tools/packages.txt"
# Preserve JSON validity while invalidating the manifest checksum.
printf '\n' >> "$sdk/host-tools/manifest.json"
if env -i PATH= "$sdk/scpp" doctor 2>manifest-error.txt; then exit 1; fi
grep -F 'Expected a matching Linux host tools manifest' manifest-error.txt
cp package/manifest.json "$sdk/host-tools/manifest.json"
cp package/packages.txt context/
cp "$lane/tool-test.sh" context/
cp -r "$source_root/compiler/tests/fixtures/lowered_ir/runtime_module" context/core_fixture
cp "$source_root/compiler/tests/compiler_capabilities/release/workers.phs" context/
docker build --pull -t scpp-host-test -f "$lane/tool.Dockerfile" context
docker run --rm --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges \
    --user 1000:1000 --tmpfs /tmp:exec,mode=1777 \
    --mount "type=bind,src=$sdk,dst=/opt/SDK trial,readonly" \
    scpp-host-test | tee evidence/replay.txt
