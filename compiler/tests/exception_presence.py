"""Run with a published Runtime 2 stage and the reference C++ runtime archive."""

import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

from app_namespace_native import artifacts, invoke, service
from exceptions_native import fresh_build
from extends_native import source_edit

ROOT = Path(__file__).resolve().parents[2]


def observe(program):
    absent = b'absentabsentabsent'
    failure = b'ownership_empty_access\n'
    expected = [
        (0, b'presentpresentpresentCcallLlocalRreturnFpresentSpresentabsentend', b''),
        (1, absent + b'C', failure),
        (1, absent + b'L', failure),
        (1, absent + b'R', failure),
        (0, absent + b'end', b''),
        (1, absent + b'E', failure),
        (1, absent + b'B', failure),
        (1, absent + b'F', failure),
    ]
    for count, wanted in enumerate(expected):
        run = subprocess.run([program, *(['arg'] * count)], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == wanted, (program, count, run, wanted)


def revisions(work):
    # Keep the caller syntax unchanged while the callee changes its presence contract.
    app, output = work / 'edits', work / 'resident'
    app.mkdir()
    (app / 'module.json').write_text('{"entry":"main.phs","sources":["main.phs","callee.phs"]}')
    source_edit(app / 'main.phs', 'class Special extends Exception {} $x ?Special=null; '
                'if (cli_argc() > 1) {$x=new Special();} accept_error($x); return 0;')
    process = service(app, output)
    try:
        for index, target in enumerate(['Exception', '?Exception', 'int', 'Exception']):
            source_edit(app / 'callee.phs', f'function accept_error({target} $error):void {{echo "called";}}')
            resident = invoke(process)
            fresh_dir = work / f'fresh-{index}'
            fresh = fresh_build(app, fresh_dir)
            current = artifacts(output)
            if target == 'int':
                assert 'from ?Special to int64' in resident.get('error', ''), resident
                assert resident['error'] == fresh.get('error'), (resident, fresh)
                assert invoke(process).get('error') == resident['error']
                assert current == artifacts(output) == previous
                continue
            assert 'error' not in resident and 'error' not in fresh, (resident, fresh)
            assert current and current == artifacts(fresh_dir)
            caller, = (text for path, text in current.items() if path.name == 'main.cpp')
            assert (b'ownership_empty_access' in caller) == (target == 'Exception')
            assert invoke(process)['preparation']['prepared'] == 0
            previous = current
    finally:
        process.stdin.close()
        assert process.wait() == 0


def verify(work, stage, archive):
    revisions(work)
    app = work / 'app'
    app.mkdir()
    shutil.copyfile(Path(__file__).with_suffix('.phs'), app / 'main.phs')
    manifest = app / 'module.json'
    manifest.write_text(json.dumps(dict(name='app', entry='main.phs', general_api=True, sources=['main.phs'])))
    env = dict(os.environ, XDEBUG_MODE='off')
    cpp = work / 'cpp'
    subprocess.run(['php', ROOT / 'compiler/tools/lowered_ir.php', 'cpp', manifest, cpp],
                   check=True, env=env, stdout=subprocess.DEVNULL)
    subprocess.run(['clang++', '-std=c++23', '-stdlib=libc++', '-O0', '-I', ROOT / 'runtime/generated/public',
                    '-I', ROOT / 'runtime/include', *cpp.rglob('*.cpp'), archive, '-o', work / 'reference'], check=True)
    observe(work / 'reference')
    config = work / 'config.json'
    config.write_text(json.dumps(dict(runtime_provider='runtime_2', cxx='clang', flags=['-O0'])))
    report = json.loads(subprocess.check_output([
        'php', stage / 'compiler/main.php', 'build', app, stage / 'compiler/metadata/linux-x86_64.json',
        work / 'gen', work / 'bin', config, '--ir-llvm'], cwd=work, env=env))
    assert not report['native']['cpp_objects']
    observe(report['native']['executable'])
    print('Exception presence passed on C++ and LLVM2')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='exception-presence-') as directory:
        verify(Path(directory), Path(sys.argv[1]).resolve(), Path(sys.argv[2]).resolve())
