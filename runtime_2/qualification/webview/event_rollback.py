"""Inject owner-thread allocation failures in an ordinary detached Webview client."""

import json
import os
import re
import shutil
import subprocess as sp


def verify(here, work, build, run):
    probe = work / 'event-fault.so'
    run('clang', '-std=gnu17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared',
        '-pthread', here / 'event_fault.c', '-ldl', '-o', probe)
    project = work / 'event-rollback'
    project.mkdir()
    shutil.copyfile(here / 'event_rollback.phs', project / 'main.phs')
    (project / 'module.json').write_text(json.dumps({
        'name': 'webview_event_failure', 'general_api': True, 'sources': ['main.phs'],
        'dependencies': {'runtime': {'modules': ['webview']}},
    }))

    for mode in ('debug', 'release'):
        executable = build(project, mode).resolve()
        for operation, views in (('next', 2), ('close', 3)):
            total = observe(work, executable, probe, operation, views, 0)
            assert total > 0, (mode, operation, total)
            for ordinal in range(1, total + 1):
                observe(work, executable, probe, operation, views, ordinal)
            print(f'{mode} {operation} verified {total} denials and {views} view retirements', flush=True)


def observe(work, executable, probe, operation, views, ordinal):
    env = dict(os.environ, LD_PRELOAD=str(probe), PROBE_EXECUTABLE=str(executable),
               PROBE_FAIL_AT=str(ordinal))
    seen = sp.run([executable, operation], cwd=work, env=env, capture_output=True, timeout=20)
    assert seen.returncode == int(ordinal > 0), (operation, ordinal, seen)
    trace = b'PUMP|ARM|STOP|prior:'
    if operation == 'close':
        trace += b'window_close|closed|ready:webview_ready:true|replacement|'
    elif ordinal:
        trace += b'window_close|ready:webview_ready:true|'
    else:
        trace += b'webview_ready|ready:webview_ready:true|'
    assert seen.stdout == trace, (operation, ordinal, seen)

    lines = [line for line in seen.stderr.splitlines() if not line.startswith(b'libEGL warning:')]
    counts = re.fullmatch(
        rb'attempts=(\d+) denied=(\d+) attached=(\d+) destroyed=(\d+) finalized=(\d+) live=(\d+)',
        lines[-1] if lines else b'',
    )
    assert counts is not None, (operation, ordinal, seen)
    attempts, denied, attached, destroyed, finalized, live = map(int, counts.groups())
    assert attempts >= ordinal and denied == int(ordinal > 0), (operation, ordinal, seen)
    assert (attached, destroyed, finalized, live) == (views, views, views, 0), (operation, ordinal, seen)
    assert lines[:-1] == ([b'allocation_failed'] if ordinal else []), (operation, ordinal, seen)
    return attempts
