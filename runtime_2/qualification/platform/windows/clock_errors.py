"""Native half of clock_errors.sh. Only the disposable stage contains the injected counter."""

import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile


CASES = {
    'clock': ('datetime host clock read failed', '''
function probe(): int { return dt_monotonic_ms(); }
function recovered(): bool { return dt_monotonic_ms() >= 0 && dt_now() > 0 && strlen(microtime()) >= 12; }
'''),
    'sleep': ('datetime host sleep failed', '''
function probe(): int { dt_sleep_ms(1); return 0; }
function recovered(): bool { return probe() === 0; }
'''),
    'timer': ('runtime_2 cooperative wait failed', '''
function probe(): int { return async_wait(parent()); }
async function retry_timer(): int { await async_sleep_ms(1); return 42; }
function recovered(): bool { return async_wait(retry_timer()) === 42; }
'''),
}


def verify(work, archive):
    sdk = work/'sdk'
    sdk.mkdir()
    subprocess.run(['tar.exe', '-xf', archive], cwd=sdk, check=True, timeout=30)

    def php(script, *args):
        return subprocess.check_output(['php.exe', '-n', sdk/script, *args], cwd=sdk, timeout=90).decode().strip()

    php('compiler/metadata/publish.php', sdk/'compiler/generated',
        '--profile=private-boxed-packed-history-proof-v1', '--cooperative-async')
    php('publish_text.php')
    php('publish_text_archive.php', work/'text', '-O2')
    php('publish_cooperative.php', '--activate')
    php('publish_datetime_utc.php', '--activate')
    php('publish_datetime_clock.php', '--activate')

    main = Path(__file__).with_suffix('.phs').read_text()
    for name, (message, functions) in CASES.items():
        app = work/name
        app.mkdir()
        sources = ['main.phs']
        module = dict(name=name, sources=sources, general_api=True)
        if name == 'timer':
            # Only the scheduler grant is present. Both frames retire before each typed or ordinary catch.
            shutil.copyfile(sdk/'worker.phs', app/'worker.phs')
            sources.append('worker.phs')
        else:
            module['dependencies'] = {'runtime': {'modules': ['datetime']}}
        (app/'module.json').write_text(json.dumps(module))
        expected_message = 'function expected_message(): string { return "' + message + '"; }\n'
        (app/'main.phs').write_text(functions + expected_message + main)
        before = b'N1N2FD2D1' if name == 'timer' else b''
        expected = b''.join(before + code + b'|' for code in (b'4', b'2147483655', b'ordinary', b'87')) + b'ok'
        for profile, flags in [('Debug', []), ('Release', ['--release'])]:
            program = Path(php('scpp', 'build', app, *flags))
            result = subprocess.run([program], cwd=app, capture_output=True, timeout=10)
            if (result.returncode, result.stdout, result.stderr) != (0, expected, b''):
                raise RuntimeError((name, profile, result))
            print(name, profile, 'passed Win32 clock failures, ordinary fallback and recovery', flush=True)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='scpp-clock-') as scratch:
        verify(Path(scratch), Path(sys.argv[1]).resolve())
