#!/usr/bin/env bash
# Run only code exported from the named commit, including the test harness.
set -euo pipefail
cd "$(dirname "$0")/../../../.."
pin=${1:-}
if [[ ! $pin =~ ^[0-9a-f]{40}$ ]] || [[ $(git rev-parse --verify "$pin^{commit}") != "$pin" ]]; then
    echo 'Expected a full local Git commit SHA-1 followed by the private input options.' >&2
    exit 2
fi
shift
lane=runtime_2/qualification/platform/windows
git show "$pin:$lane/replay_candidate.sh" | cmp - "$lane/replay_candidate.sh"
source_root=$(mktemp -d)
trap 'rm -rf -- "$source_root"' EXIT
git archive "$pin" -- compiler tools runtime runtime_next runtime_2 | tar -xf - -C "$source_root"
echo "Windows MP-08 source $pin"
python3 -B -u "$source_root/$lane/replay_candidate.py" "$@"
