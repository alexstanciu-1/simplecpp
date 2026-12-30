"""Observe managed desktop release in an ordinary detached UI client."""

import os
import resource
import signal
import subprocess as sp


def verify(here, work, app, build, archive, run):
    probe = work / 'final-release.so'
    run('clang', '-std=gnu17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared',
        '-pthread', here / 'final_release.c', '-ldl', '-o', probe)
    project = app('ui-final-release', {'main.phs': (here / 'final_release.phs').read_bytes()})
    resource.setrlimit(resource.RLIMIT_CORE, (0, 0))

    for mode in ('debug', 'release'):
        executable = build(project, mode, archive).resolve()
        generated = project / '.scpp' / mode / 'compiler' / 'generated'
        ir = [file.read_text() for file in generated.glob('*.ll')]
        assert any('%control = type { i32, i32, i32, ptr }' in unit and
                   'define internal void @release(ptr %owner)' in unit for unit in ir)
        symbols = {}
        for line in run('nm', '-n', executable).decode().splitlines():
            fields = line.split()
            if len(fields) == 3 and fields[1] == 't':
                symbols.setdefault(fields[2], fields[0])

        for operation, owner in (('window', 'UiWindow'), ('event', 'UiEvent'), ('app', 'UiApp')):
            env = dict(os.environ, LD_PRELOAD=str(probe), PROBE_EXECUTABLE=str(executable),
                       PROBE_RELEASE=symbols['release'], PROBE_FINISH=symbols['finish.r_' + owner])
            marker = (b'' if operation == 'window' else b'retained|') + operation.upper().encode() + b'|'
            retirement = (b'one live owner\ndisconnect\ndestroy\nunref\n' if operation == 'window'
                          else b'destroy\none live owner\ndisconnect\nunref\n')
            positive = marker + (b'preserved|' if operation == 'app' else b'') + b'released|'
            observe(work, executable, operation, env, 0, positive, retirement)

            env['PROBE_WRONG_THREAD'] = '1'
            failed = (b'' if operation == 'window' else b'destroy\n') + (
                b'one live owner\nworker release\nguard before retirement\n')
            observe(work, executable, operation, env, -signal.SIGABRT, marker, failed)
            print(f'{mode} {owner} owner retirement and worker guard verified', flush=True)


def observe(work, executable, operation, env, status, stdout, stderr):
    seen = sp.run([executable, operation], cwd=work, env=env, capture_output=True, timeout=15)
    assert (seen.returncode, seen.stdout, seen.stderr) == (status, stdout, stderr), (operation, seen)
