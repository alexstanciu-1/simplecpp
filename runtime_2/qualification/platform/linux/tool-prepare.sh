#!/usr/bin/env bash
# All binary payloads stay on this runner. Only evidence leaves the job.
set -euo pipefail
source_root=$(realpath "${1:?expected publisher checkout}")
work=$(realpath -m "${2:?expected fresh result directory}")
lane=$(realpath "$(dirname "$0")")
options=()
case ${3:-core} in
    core) ;;
    wide) options+=(--wide) ;;
    *) exit 2 ;;
esac
mkdir "$work"
cd "$work"
strace -f -qq -s 4096 -e trace=execve -e status=successful -o publisher.trace \
    bash "$lane/../../../platform/linux/tools/package.sh" "${options[@]}" "$work/package" "$source_root"
mkdir evidence context
git -C "$source_root" rev-parse HEAD > evidence/publisher.txt
cp package/{manifest.json,SHA256SUMS,packages.txt} evidence/
(cd package && sha256sum --check SHA256SUMS)
tar -xzf package/scpp-*-"${3:-core}".tar.gz
mv scpp "$work/Relocated tools"
sdk="$work/Relocated tools"
python3 -B "$lane/tool-cpu.py" "$sdk" publisher.trace | tee evidence/cpu.txt
cp "$sdk/host-tools/SHA256SUMS" evidence/tool-checksums.txt
cmp package/manifest.json "$sdk/host-tools/manifest.json"
cmp package/packages.txt "$sdk/host-tools/packages.txt"
# Preserve JSON validity while invalidating the manifest checksum.
printf '\n' >> "$sdk/host-tools/manifest.json"
if env -i PATH= "$sdk/scpp" doctor 2>manifest-error.txt; then exit 1; fi
grep -F 'Expected a matching Linux host tools manifest' manifest-error.txt
cp package/manifest.json "$sdk/host-tools/manifest.json"
cp package/packages.txt context/
mkdir context/wide
if [[ ${3:-core} == wide ]]; then
    cp "$source_root"/runtime_2/qualification/wide_selection/{main.phs,module.json} context/wide/
    # Prepare the ordinary source inputs on the producer. No Python is needed offline.
    python3 -B - "$source_root" "$work/context/wide/invoice" <<'PYTHON'
from pathlib import Path
import sys
sys.path.insert(0, str(Path(sys.argv[1]) / 'runtime_2/qualification/selector_customer'))
from installed_selector_check import provider
provider(Path(sys.argv[2]))
PYTHON
    cp "$lane/tool-selector.sh" context/wide/
    # Virtual display services are test infrastructure, not SDK prerequisites.
    echo 'dbus-daemon at-spi2-core xvfb xauth libgl1-mesa-dri' >> context/packages.txt
fi
cp "$lane/tool-test.sh" context/
cp -r "$source_root/compiler/tests/fixtures/lowered_ir/runtime_module" context/core_fixture
cp "$source_root/compiler/tests/compiler_capabilities/release/workers.phs" context/
docker build --pull -t scpp-host-test -f "$lane/tool.Dockerfile" context
docker run --rm --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges \
    --user 1000:1000 --tmpfs /tmp:exec,mode=1777 \
    --mount "type=bind,src=$sdk,dst=/opt/SDK trial,readonly" \
    scpp-host-test | tee evidence/replay.txt
