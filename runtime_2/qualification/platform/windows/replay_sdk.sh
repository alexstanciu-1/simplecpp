#!/usr/bin/env bash
# Copy a WSL-staged SDK into fresh native storage. Publication never mutates the stage.
set -euo pipefail
usage() {
    echo "Usage: bash replay_sdk.sh STAGED_WINDOWS_SDK [--install-core|--lexical|--datetime|--process|--platform|--ui|--wide-input=PATH|--pcre2-input=PATH|--curl-input=PATH|--mariadb-input=PATH|--fcgi-input=PATH|--webview2-input=PATH] [--host-notices=DIR]" >&2
    exit 2
}
pack=()
if [[ $# == 3 && $3 == --host-notices=?* && ( $2 == --install-core || $2 == --wide-input=?* ) ]]; then
    notices=$(realpath -e "${3#*=}")
    pack=("--host-notices=$(wslpath -w "$notices")")
    set -- "$1" "$2"
fi
if [[ $# -lt 1 || $# -gt 2 || ! -f "$1/compiler/metadata/installed-target.json" ]]; then usage; fi
if [[ $# == 2 ]]; then
    case "$2" in
        --install-core|--lexical|--datetime|--process|--platform|--ui) ;;
        --wide-input=?*|--pcre2-input=?*|--curl-input=?*|--mariadb-input=?*|--fcgi-input=?*|--webview2-input=?*)
            receipt=$(realpath -e "${2#*=}")
            set -- "$1" "${2%%=*}=$(wslpath -w "$receipt")"
            ;;
        *) usage ;;
    esac
fi
here=$(cd "$(dirname "$0")" && pwd)
powershell=/mnt/c/Windows/System32/WindowsPowerShell/v1.0/powershell.exe
php_path=$("$powershell" -NoProfile -NonInteractive -Command '(Get-Command php.exe -ErrorAction Stop).Source' | tr -d '\r')
archive=$(mktemp --suffix=.tar)
trap 'rm -f -- "$archive"' EXIT
tar -C "$1" -cf "$archive" .
"$(wslpath -u "$php_path")" -n "$(wslpath -w "$here/replay_sdk.php")" "$(wslpath -w "$archive")" "${@:2}" "${pack[@]}"
