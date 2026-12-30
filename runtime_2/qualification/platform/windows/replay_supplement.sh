#!/usr/bin/env bash
# Keep the SDK and its application fixtures at the candidate pin. Overlay only
# the committed Windows qualification drivers and record both source identities.
set -euo pipefail
cd "$(dirname "$0")/../../../.."
pin=${1:-}
if [[ ! $pin =~ ^[0-9a-f]{40}$ ]] || [[ $(git rev-parse --verify "$pin^{commit}") != "$pin" ]]; then
    echo 'Expected a full local Git commit SHA-1 followed by the private input options.' >&2
    exit 2
fi
shift
lane=runtime_2/qualification/platform/windows
drivers=$(git rev-parse HEAD)
git show "$drivers:$lane/replay_supplement.sh" | cmp - "$lane/replay_supplement.sh"
git merge-base --is-ancestor "$pin" "$drivers"
# The offline Mac consumer is a qualification script beside the producer.
# Neither it nor the platform instructions enter the Windows driver overlay.
git diff --exit-code --stat "$pin" "$drivers" -- compiler tools runtime runtime_next runtime_2 \
    ':!runtime_2/qualification' ':!runtime_2/platform/windows/parity.md' \
    ':!runtime_2/platform/apple/tools/README.md' ':!runtime_2/platform/apple/tools/consume.sh'
source_root=$(mktemp -d)
trap 'rm -rf -- "$source_root"' EXIT
git archive "$pin" -- compiler tools runtime runtime_next runtime_2 | tar -xf - -C "$source_root"
git archive "$drivers" -- "$lane"/{android,concurrency,link_inputs,live_database,replay_candidate,wsl_launch}.py | tar -xf - -C "$source_root"
echo "Windows MP-08 source $pin"
echo "Windows supplemental qualification drivers $drivers"
python3 -B -u "$source_root/$lane/replay_candidate.py" "$@"
