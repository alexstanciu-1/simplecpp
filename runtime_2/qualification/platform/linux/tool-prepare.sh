#!/usr/bin/env bash
# All binary payloads stay on this runner. Only evidence leaves the job.
set -euo pipefail
export SCPP_PHP_EXECUTABLE=php
export PATH="/usr/lib/llvm-18/bin:$PATH"
source_root=$(realpath "${1:?expected publisher checkout}")
work=$(realpath -m "${2:?expected fresh result directory}")
lane=$(realpath "$(dirname "$0")")
case $(uname -m) in
    x86_64) target=linux-x86_64 ;;
    aarch64) target=linux-arm64 ;;
    *) exit 2 ;;
esac
mkdir "$work"
cd "$work"
dpkg-query -S /usr/bin/php8.5 /usr/lib/php/*/ctype.so || true
ldd /usr/bin/php8.5
sdk="$work/producer"
bash "$source_root/runtime_2/stage.sh" "$sdk" "--target=$target"
php "$sdk/compiler/metadata/publish.php" "$sdk/compiler/generated"
php "$sdk/publish_text.php"
php "$sdk/publish_text_archive.php" "$work/text" -O2
python3 -B "$lane/../../../platform/linux/tools/bundle.py" "$sdk"
mkdir evidence context
git -C "$source_root" rev-parse HEAD > evidence/publisher.txt
cp "$sdk/host-tools/"{manifest.json,SHA256SUMS,packages.txt} evidence/
cp "$sdk/host-tools/packages.txt" context/
cp "$lane/tool-test.sh" context/
mv "$sdk" "$work/Relocated tools"
docker build --pull -t scpp-host-test -f "$lane/tool.Dockerfile" context
docker run --rm --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges \
    --user 1000:1000 --tmpfs /tmp:exec,mode=1777 \
    --mount "type=bind,src=$work/Relocated tools,dst=/opt/SDK trial,readonly" \
    scpp-host-test | tee evidence/replay.txt
