#!/usr/bin/env bash
set -euo pipefail
lane=$(realpath "$(dirname "$0")")
root=$(realpath "$lane/../../../..")
work=$(realpath -m "${1:?expected new test directory}")
ndk=$(realpath "${ANDROID_NDK_HOME:?expected Android NDK}")
case ${2:-core} in
    core)
        bash "$lane/target-check.sh" "$root" "$work"
        desktop=(-v "$work/linux-arm64:/core:ro")
        image=scpp-consumer
        sdk="$work/scpp"
        ;;
    wide)
        bash "$lane/tool-prepare.sh" "$root" "$work" wide
        desktop=()
        image=scpp-host-test
        sdk="$work/Relocated tools"
        mkdir "$work/products"
        ;;
    *) exit 2 ;;
esac
cd "$work"
python3 -B "$root/runtime_2/platform/linux/tools/android_package.py" "$ndk" "$sdk" published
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
    --mount "type=bind,src=$sdk,dst=/opt/SDK trial,readonly" \
    --mount "type=bind,src=$sdk/targets,dst=/opt/SDK trial/targets" \
    "${desktop[@]}" -v "$work/packages:/packages:ro" -v "$work/products:/products" \
    -v "$ndk:/ndk:ro" -v "$lane/android-consume.sh:/consume.sh:ro" \
    --entrypoint /bin/bash "$image" /consume.sh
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
