#!/usr/bin/env bash
# Copy a WSL-staged SDK into fresh native storage. Publication never mutates the stage.
set -euo pipefail
if [[ $# -lt 1 || $# -gt 2 || ( $# == 2 && "${2:-}" != --lexical && "${2:-}" != --datetime && "${2:-}" != --process ) || ! -f "$1/compiler/metadata/installed-target.json" ]]; then
    echo "Usage: bash replay_sdk.sh STAGED_WINDOWS_SDK [--lexical|--datetime|--process]" >&2
    exit 2
fi
here=$(cd "$(dirname "$0")" && pwd)
powershell=/mnt/c/Windows/System32/WindowsPowerShell/v1.0/powershell.exe
php_path=$("$powershell" -NoProfile -NonInteractive -Command '(Get-Command php.exe -ErrorAction Stop).Source' | tr -d '\r')
archive=$(mktemp --suffix=.tar)
trap 'rm -f -- "$archive"' EXIT
tar -C "$1" -cf "$archive" .
"$(wslpath -u "$php_path")" -n "$(wslpath -w "$here/replay_sdk.php")" "$(wslpath -w "$archive")" "${@:2}"
