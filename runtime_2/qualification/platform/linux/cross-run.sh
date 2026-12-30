#!/usr/bin/env bash
# This job receives executable bytes and recorded evidence only.
set -euo pipefail
[[ $(uname -m) == aarch64 ]]
cd "${1:?expected downloaded bundle}"
echo "${2:?expected build job checksum}  SHA256SUMS" | sha256sum --check
sha256sum --check SHA256SUMS
chmod u+x authored filesystem starter-debug starter-release
for profile in debug release; do
    env -i "./starter-$profile" | tee "starter-$profile.stdout"
    printf 'Hello, world!\n' | cmp - "starter-$profile.stdout"
done
env -i ./authored | tee reports.jsonl
jq -se 'length == 5 and all(.[]; .platform_info.os == "Linux" and .platform_info.architecture == "Arm64")
    and map(.webview_status) == ["NeedsHost","Available","NeedsHost","Unavailable","Unavailable"]' reports.jsonl
mkdir scratch
(cd scratch && env -i ../filesystem) | tee filesystem.json
jq -e '.stat_bytes == 128 and .mode_offset == 16 and .open_no_follow == 32768' filesystem.json
sha256sum --check SHA256SUMS
