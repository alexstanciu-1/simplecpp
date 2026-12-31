"""Pass build/clang/runtime2-sdk/current or a standalone Runtime 2 stage with metadata and text published."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile


def build(sdk, work):
    app = work / 'app'
    app.mkdir()
    shutil.copyfile(Path(__file__).with_suffix('.phs'), app / 'main.phs')
    (app / 'module.json').write_text(json.dumps(dict(name='app', sources=['main.phs'], general_api=True)))
    config = work / 'config.json'
    config.write_text(json.dumps(dict(runtime_provider='runtime_2', runtime_sources=['collections'],
                                      cxx='clang', flags=['-O0'])))
    generated = work / 'gen'
    report = json.loads(subprocess.check_output([
        'php', sdk / 'compiler/main.php', 'build', app, sdk / 'compiler/metadata/linux-x86_64.json',
        generated, work / 'bin', config, '--ir-llvm'], cwd=work, env=dict(os.environ, XDEBUG_MODE='off')))
    assert not report['native']['cpp_objects']
    bundle = json.loads(Path(report['manifest']).read_text())
    entry = (generated / bundle['sources'][bundle['entry']]).read_text()
    provider = (generated / bundle['sources']['r2_collections/hash.phs']).read_text()
    for method in ('at', 'put', 'key_at', 'value_at'):
        symbol = f'i64 @fn_g.Q_11_RuntimeHash_member_{len(method)}_{method}('
        assert 'call ' + symbol in entry and 'define ' + symbol in provider, method
    return report['native']['executable']


def observe(program):
    success = (b'0716|1212|3:42:12|3|2|0|stop5|keep42|short5|tail47|'
               b'keep:a heap-backed original longer than inline|'
               b'tail:second heap-backed original longer than inline|41|D1S2D2F3D3KR7KR74D4D4D7D7')
    # Both failures must preserve the original row. Missing parents precede fallback evaluation.
    cases = [(0, success, b''), (1, b'1210', b'modulo_by_zero\n'), (1, b'1211', b'hash_missing_key\n')]
    for count, expected in enumerate(cases):
        run = subprocess.run([program, *(['arg'] * count)], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == expected, (count, run, expected)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as work:
        observe(build(Path(sys.argv[1]).resolve(), Path(work)))
    print('Shared collection updates, iteration and filters passed')
