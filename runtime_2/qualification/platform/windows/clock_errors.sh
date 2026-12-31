#!/usr/bin/env bash
# From WSL, run bash runtime_2/qualification/platform/windows/clock_errors.sh [SOURCE_PIN].
# Requires the Windows staging tools plus native PHP, Python, Clang and MSVC/Kit libraries.
set -euo pipefail
cd "$(dirname "$0")/../../../.."
if (( $# > 1 )); then echo 'Expected at most one local Git commit' >&2; exit 2; fi
pin=$(git rev-parse --verify --end-of-options "${1:-HEAD}^{commit}")
lane=runtime_2/qualification/platform/windows
git show "$pin:$lane/clock_errors.sh" | cmp - "$lane/clock_errors.sh"
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
echo "Windows clock failure probe on $pin"
git archive "$pin" -- compiler tools runtime runtime_next runtime_2 | tar -xf - -C "$work"
python3 - "$work/runtime_2/platform/windows/clock.c" <<'PY'
from pathlib import Path
import sys

source = Path(sys.argv[1])
data = source.read_text()
marker = 'int scpp_windows_clock_gettime('
if data.count(marker) != 1 or data.count('!QueryPerformanceCounter(&count)') != 1:
    raise RuntimeError('Unexpected Windows clock provider')
# The first four calls exercise the EINTR collision, unsigned DWORD, no code, and EINVAL mapping.
hook = '''
static int injected_counter(LARGE_INTEGER *counter)
{
    static unsigned calls;
    const DWORD errors[] = {4, 0x80000007u, 0, ERROR_INVALID_PARAMETER};
    if (calls == sizeof errors / sizeof *errors) return QueryPerformanceCounter(counter);
    SetLastError(errors[calls++]);
    return 0;
}

'''
source.write_text(data.replace(marker, hook + marker).replace('!QueryPerformanceCounter(&count)', '!injected_counter(&count)'))
PY
bash "$work/runtime_2/stage.sh" "$work/sdk" --target=windows-x86_64
cp "$work/runtime_2/qualification/authored_scheduler/retirement/worker.phs" "$work/sdk/worker.phs"
tar -C "$work/sdk" -cf "$work/stage.tar" .
powershell=/mnt/c/Windows/System32/WindowsPowerShell/v1.0/powershell.exe
python_path=$("$powershell" -NoProfile -NonInteractive -Command '(Get-Command python.exe -ErrorAction Stop).Source' | tr -d '\r')
"$(wslpath -u "$python_path")" -B "$(wslpath -w "$work/$lane/clock_errors.py")" "$(wslpath -w "$work/stage.tar")"
