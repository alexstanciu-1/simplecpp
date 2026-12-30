#!/usr/bin/env bash
set -euo pipefail
lane=$(realpath "$(dirname "$0")")
root=$(realpath "$lane/../../../..")
work=$(realpath -m "${1:?expected new test directory}")
ndk=$(realpath "${ANDROID_NDK_HOME:?expected Android NDK}")
bash "$lane/target-check.sh" "$root" "$work"
cd "$work"
python3 -B "$root/runtime_2/platform/linux/tools/android_package.py" "$ndk" scpp published
mkdir packages
for profile in baseline expanded; do
    tar -C published -czf "$profile.tar.gz" "$profile"
    sha256sum "$profile.tar.gz" > "$profile.sha256"
    sha256sum --check "$profile.sha256"
    tar -C packages -xzf "$profile.tar.gz"
done
cp -r packages/expanded packages/mismatch
jq '.targets["android-x86_64-api35"] = .targets["android-x86_64-api33"]' packages/expanded/target.json > packages/mismatch/target.json
docker run --rm --platform linux/amd64 --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges \
    --user "$(id -u):$(id -g)" --tmpfs /tmp:exec,mode=1777 \
    --mount "type=bind,src=$work/scpp,dst=/opt/SDK trial,readonly" \
    --mount "type=bind,src=$work/scpp/targets,dst=/opt/SDK trial/targets" \
    -v "$work/linux-arm64:/core:ro" -v "$work/packages:/packages:ro" -v "$work/products:/products" \
    -v "$ndk:/ndk:ro" -v "$lane/android-consume.sh:/consume.sh:ro" \
    --entrypoint /bin/bash scpp-consumer /consume.sh
python3 -B - <<'PY'
import hashlib, json, os
from pathlib import Path
for sdk in sorted(Path('products').glob('android-*')):
    archive = sdk / 'libscpp_embedded_smoke_v1.a'
    digest = hashlib.sha256(archive.read_bytes()).hexdigest()
    reference = json.loads((Path('published/expanded') / sdk.name / 'manifest.json').read_bytes())
    if reference['sha256'] != digest:
        raise SystemExit('Installed archive differs from producer')
    receipt = dict(host='linux', revision=os.environ['GITHUB_SHA'], target=sdk.name, archive_sha256=digest,
                   library_sha256=hashlib.sha256((sdk / 'libscpp_mobile_smoke.so').read_bytes()).hexdigest())
    (sdk / 'linked.json').write_text(json.dumps(receipt, indent=2))
    print(receipt)
PY
