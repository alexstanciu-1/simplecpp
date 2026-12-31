"""Run with Windows Python and a text-published SDK. Inject faults only in a private copy."""

import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile


HOOK = r'''
static int fired, channel;
static int child_fault(const char *operation, DWORD error)
{
    char selected[16];
    DWORD size = GetEnvironmentVariableA("SCPP_CHILD_FAILURE", selected, sizeof selected);
    if (fired || !size || size >= sizeof selected || strcmp(selected, operation)) return 0;
    fired = 1;
    channel = GetEnvironmentVariableA("SCPP_CHANNEL_CLEANUP", NULL, 0) != 0;
    SetLastError(error);
    return 1;
}

// Fail retirement once as well. A cleanup error must not mask a pending transfer failure.
static int failed_retirement(void)
{
    if (!channel) return 0;
    if (fired == 2) { fputs("retry", stderr); return 0; }
    fired = 2;
    fputs("retire|", stderr);
    SetLastError(ERROR_INVALID_PARAMETER);
    return 1;
}

#define TerminateJobObject(...) (!failed_retirement() && TerminateJobObject(__VA_ARGS__))
#define WaitForSingleObject(...) (child_fault("wait", 0x80000007u) ? WAIT_FAILED : WaitForSingleObject(__VA_ARGS__))
#define ReadFile(...) (!child_fault("read", ERROR_ACCESS_DENIED) && ReadFile(__VA_ARGS__))
'''


def verify(stage, work):
    sdk = work/'sdk'
    shutil.copytree(stage, sdk)
    provider = sdk/'process/child.c'
    source = provider.read_text()
    marker = 'enum { CAPTURE, CHANNEL, FRAGMENT };'
    if source.count(marker) != 1:
        raise RuntimeError('Expected Windows managed process adapter')
    provider.write_text(source.replace(marker, HOOK + marker))
    php = Path(shutil.which('php.exe'))
    subprocess.run([php, '-n', sdk/'publish_process_peak_rss.php', '--activate'], cwd=sdk, check=True, timeout=60)
    app = work/'app'
    app.mkdir()
    (app/'main.phs').write_bytes(Path(__file__).with_suffix('.phs').read_bytes())
    (app/'module.json').write_text(json.dumps({
        'name': 'child_errors', 'general_api': True, 'sources': ['main.phs'],
        'dependencies': {'runtime': {'modules': ['process']}},
    }))
    worker = work/'worker.php'
    worker.write_text('<?php echo "sample";')
    fragment = work/'fragment.php'
    fragment.write_text('<?php fwrite(STDERR, "tail"); echo "SCPP-FN/1\\n";')
    for profile, flags in [('Debug', []), ('Release', ['--release'])]:
        command = [php, '-n', sdk/'scpp', 'build', app, *flags]
        program = Path(os.fsdecode(subprocess.check_output(command, cwd=work, timeout=45).strip()))
        for mode, expected in {
            'wait': b'2147483655|process_poll/waitid: Input/output error',
            'capture': b'5|process_result/read: Input/output error',
            'channel': b'5|process_channel/read: Permission denied',
            'fragment': b'5|process_fragment: worker disconnected or timed out: tail',
        }.items():
            env = dict(os.environ, SCPP_CHILD_FAILURE='wait' if mode == 'wait' else 'read')
            env.pop('SCPP_CHANNEL_CLEANUP', None)
            if mode == 'channel':
                env['SCPP_CHANNEL_CLEANUP'] = 'fail'
            child = subprocess.run([program, mode, php, fragment if mode == 'fragment' else worker],
                                   cwd=work, env=env, capture_output=True, timeout=10)
            trace = b'retire|retry' if mode == 'channel' else b''
            if (child.returncode, child.stdout, child.stderr) != (0, expected, trace):
                raise RuntimeError((profile, mode, child))
        print(profile, 'passed installed wait, capture, channel, fragment native errors and retry')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    with tempfile.TemporaryDirectory(prefix='scpp-child-') as scratch:
        verify(parser.parse_args().stage.resolve(), Path(scratch))
