"""Check receiver and branch effects on reference C++ and a separately published Runtime 2 stage."""

import json
import os
import re
from pathlib import Path
import subprocess
import sys
import tempfile

from app_namespace_native import artifacts, invoke, service
from exceptions_native import fresh_build
from extends_native import source_edit

ROOT = Path(__file__).resolve().parents[2]
SOURCE = Path(__file__).with_suffix('.phs').read_text()
EXPECTED = (b'M3M4M3M3|M3.5ML4.5M3.5M3.5|MxMSx!MxMx|FstopFstop|'
            b'KA3.5KB3.5KA3KB2.5KA3.5|K3KA3.5')


def revisions(work):
    app, output = work / 'edits', work / 'resident'
    app.mkdir()
    owner, main = SOURCE.split('function make()', 1)
    (app / 'module.json').write_text('{"entry":"main.phs","sources":["main.phs","owner.phs"]}')
    main = 'function make()' + main
    process = service(app, output)
    try:
        # Keep the qualified reads unchanged while removing and restoring their declaration.
        for index, (declaration, body, error) in enumerate([
            (owner, main, None),
            (owner.replace('FRACTION', 'OTHER'), main, 'Unknown constant:'),
            (owner, main, None),
            (owner, main.replace('default => fallback()', '1 => fallback()', 1), 'Duplicate match label'),
            (owner, main, None),
        ]):
            source_edit(app / 'owner.phs', declaration)
            source_edit(app / 'main.phs', body)
            resident = invoke(process)
            fresh_dir = work / f'fresh-{index}'
            fresh = fresh_build(app, fresh_dir)
            current = artifacts(output)
            if error:
                assert error in resident.get('error', '') and resident['error'] == fresh.get('error'), (resident, fresh)
                assert current == original
                continue
            assert 'error' not in resident and 'error' not in fresh, (resident, fresh)
            assert current and current == artifacts(fresh_dir)
            if index == 0:
                original = current
            else:
                assert current == original
            assert invoke(process)['preparation']['prepared'] == 0
    finally:
        process.stdin.close()
        assert process.wait() == 0


def observe(program):
    run = subprocess.run([program], capture_output=True, timeout=5)
    assert (run.returncode, run.stdout, run.stderr) == (0, EXPECTED, b''), run
    return run.stdout


def verify(work, stage=None, archive=None):
    revisions(work)
    app = work / 'app'
    app.mkdir()
    (app / 'main.phs').write_text(SOURCE)
    manifest = app / 'module.json'
    manifest.write_text(json.dumps(dict(name='app', entry='main.phs', general_api=True, sources=['main.phs'],
                                        dependencies={'runtime': {'modules': ['numeric']}})))
    env = dict(os.environ, XDEBUG_MODE='off')
    # Compiling and linking the single combined fixture at -O0 took 3.6 s and 4.3 s in isolation.
    # The default check verifies each required evaluation before the on-demand native run.
    if stage is None:
        llvm = work / 'llvm'
        subprocess.run(['php', ROOT / 'compiler/tools/lowered_ir.php', 'llvm', manifest, llvm],
                       check=True, env=env, stdout=subprocess.DEVNULL)
        ir = '\n'.join(path.read_text() for path in llvm.rglob('*.ll'))
        for name, count in [('make', 12), ('fail', 2), ('key', 7)]:
            calls = re.findall(rf'\b(?:call|invoke) [^\n]*@fn_{name}\(', ir)
            assert len(calls) == count, (name, calls)
        print('Qualified receiver and match subject evaluations and incremental recovery passed')
        return
    cpp = work / 'cpp'
    subprocess.run(['php', ROOT / 'compiler/tools/lowered_ir.php', 'cpp', manifest, cpp],
                   check=True, env=env, stdout=subprocess.DEVNULL)
    subprocess.run(['clang++', '-std=c++23', '-stdlib=libc++', '-O0', '-I', ROOT / 'runtime/generated/public',
                    '-I', ROOT / 'runtime/include', *cpp.rglob('*.cpp'), archive, '-o', work / 'reference'], check=True)
    reference = observe(work / 'reference')
    config = work / 'config.json'
    config.write_text(json.dumps(dict(runtime_provider='runtime_2', cxx='clang', flags=['-O0'])))
    report = json.loads(subprocess.check_output([
        'php', stage / 'compiler/main.php', 'build', app, stage / 'compiler/metadata/linux-x86_64.json',
        work / 'gen', work / 'bin', config, '--ir-llvm'], cwd=work, env=env))
    assert not report['native']['cpp_objects']
    assert observe(report['native']['executable']) == reference
    print('Qualified constants and float match passed on C++ and LLVM2, including incremental recovery')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='qualified-match-') as directory:
        if sys.argv[1:] == ['--quick']:
            verify(Path(directory))
        else:
            verify(Path(directory), Path(sys.argv[1]).resolve(), Path(sys.argv[2]).resolve())
