"""Run installed timer and worker clients against a relocated guest.py trial."""

import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

from link_inputs import trial_environment, verified_trial
from process import CASES


def clients(sdk, work, env, manifest):
    timers = work / 'timers'
    timers.mkdir()
    for name in ('main.phs', 'module.json'):
        shutil.copyfile(CASES / 'authored_scheduler/timers' / name, timers / name)
    workers = work / 'workers'
    workers.mkdir()
    shutil.copyfile(CASES.parents[1] / 'compiler/tests/compiler_capabilities/release/workers.phs',
                    workers / 'main.phs')
    (workers / 'module.json').write_text('{"name":"consumer","entry":"main.phs","sources":["main.phs"]}')
    cooperative = sdk / 'compiler/generated/private-cooperative'
    worker = sdk / 'runtime_2/worker-probe'

    def build(app, mode, flags, provider, folder, pin):
        command = [sdk / 'scpp.cmd', 'build', app, *flags]
        result = subprocess.run(command, cwd=work, env=env, stdout=subprocess.PIPE, check=True, timeout=90)
        program = Path(os.fsdecode(result.stdout.strip()))
        data = json.loads((app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json').read_bytes())
        archive, = (folder / pin.strip()).glob('*.a')
        if (not program.is_file() or not program.is_relative_to(app / 'build' / mode)
                or data.get(f'private_{provider}_pin') != pin
                or archive.relative_to(sdk).as_posix() not in manifest['native']
                or archive not in map(Path, data['link_inputs'])):
            raise ValueError(f'Unexpected {mode} application or {provider} archive for {app}')
        return program

    def execute(command, expected, **settings):
        result = subprocess.run(command, cwd=work, env=dict(env, **settings), capture_output=True, timeout=15)
        if (result.returncode, result.stdout, result.stderr) != (0, expected, b''):
            raise RuntimeError(settings, result)

    for mode, flags in [('debug', []), ('release', ['--release'])]:
        timer = build(timers, mode, flags, 'cooperative', cooperative, (cooperative / 'active').read_text())
        execute([timer, 'short'], b'OIJMP2')
        publication = json.loads((worker / 'module.json').read_bytes())['publication']
        program = build(workers, mode, flags, 'worker', worker, publication)
        for wait in ('active', 'sleep'):
            execute([program], b'48|95|59|3', SCPP_MT_WAIT=wait)
        print(manifest['profile'], mode, 'verified nested timers and active/sleep workers', flush=True)


def check(trial):
    inputs, _, manifest = verified_trial(trial)
    with tempfile.TemporaryDirectory(prefix='worker audit ') as scratch:
        work = Path(scratch)
        clients(inputs / 'SDK', work, trial_environment(inputs, work), manifest)


if __name__ == '__main__':
    if sys.platform != 'win32' or len(sys.argv) != 2:
        raise SystemExit('Usage: python concurrency.py PRIVATE_TRIAL (native Windows)')
    check(Path(sys.argv[1]).resolve())
