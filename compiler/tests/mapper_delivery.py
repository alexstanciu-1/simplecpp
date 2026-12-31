"""Test delivery of a saved lexical capture to an owned callable parameter."""

import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile

from app_namespace_native import artifacts, invoke, service
from exceptions_native import fresh_build
from extends_native import source_edit

ROOT = Path(__file__).resolve().parents[2]
SOURCE = Path(__file__).with_suffix('.phs').read_text()
EXPECTED = b'10|10|10|10|5|11|12|25'
ENV = dict(os.environ, XDEBUG_MODE='off')


def revisions(work, app):
    output = work / 'resident'
    saved = None
    process = service(app, output)
    try:
        # Keep call sites intact while changing how the environment is captured and stored.
        typed = SOURCE.replace('$copy =', '$copy function<int(int)> =').replace('$unused =', '$unused function<int(int)> =')
        borrowed = SOURCE.replace('$copy = fn(int $x):int => $x + $offset;',
                                  '$copy = function(int $x) use (&$offset):int { return $x + $offset; };')
        defaulted = SOURCE.replace('$copy = fn(int $x)', '$copy = fn(int $x = 0)')
        for index, (source, error) in enumerate([
            (typed, None),
            (SOURCE, None),
            (borrowed, 'Owned callable cannot erase a borrowed environment'),
            (defaulted, 'Owned callable cannot erase parameter defaults'),
            (SOURCE, None),
        ]):
            source_edit(app / 'main.phs', source)
            current = invoke(process)
            fresh_dir = work / f'fresh-{index}'
            fresh = fresh_build(app, fresh_dir)
            emitted = artifacts(output)
            if error:
                assert error in current.get('error', '') and current['error'] == fresh.get('error'), (current, fresh)
                assert emitted == saved
                continue
            assert 'error' not in current and 'error' not in fresh, (current, fresh)
            assert emitted and emitted == artifacts(fresh_dir)
            if source == SOURCE:
                if saved is not None:
                    assert emitted == saved
                saved = emitted
            assert invoke(process)['preparation']['prepared'] == 0
    finally:
        process.stdin.close()
        assert process.wait() == 0
    return output


def observe(program):
    run = subprocess.run([program], capture_output=True, timeout=5)
    assert (run.returncode, run.stdout, run.stderr) == (0, EXPECTED, b''), run
    return run.stdout


def verify(work, stage=None, archive=None):
    app = work / 'app'
    app.mkdir()
    manifest = dict(name='app', entry='main.phs', general_api=True, sources=['main.phs'],
                    dependencies={'runtime': {'modules': ['numeric']}})
    (app / 'module.json').write_text(json.dumps(manifest))
    output = revisions(work, app)
    # Reusing the restored C++ units at -O0 still took 5.01 s and 5.11 s in isolation
    # with both native builds and service checks. Keep the 1.57 s edit proof in the default suite.
    if stage is None:
        print('Mapper delivery edits and recovery passed')
        return
    units = json.loads((output / 'manifest.json').read_text())['translation_units']
    subprocess.run(['clang++', '-std=c++23', '-stdlib=libc++', '-O0', '-I', ROOT / 'runtime/generated/public',
                    '-I', ROOT / 'runtime/include', *(output / unit for unit in units), archive,
                    '-o', work / 'reference'], check=True)
    reference = observe(work / 'reference')
    config = work / 'config.json'
    config.write_text(json.dumps(dict(runtime_provider='runtime_2', cxx='clang', flags=['-O0'])))
    command = ['php', stage / 'compiler/main.php', 'build', app, stage / 'compiler/metadata/linux-x86_64.json',
               work / 'gen', work / 'bin', config, '--ir-llvm']
    report = json.loads(subprocess.check_output(command, cwd=work, env=ENV))
    assert not report['native']['cpp_objects']
    actual = observe(report['native']['executable'])
    assert actual == reference

    # Narrow captures have no synchronous owned mapper service in this Runtime 2 publication.
    for scalar in ('byte', 'uint16'):
        source_edit(app / 'main.phs', f'''
            function apply(function<{scalar}({scalar})> $f, {scalar} $x):{scalar} {{return $f($x);}}
            $offset = ({scalar})5;
            $copy = fn({scalar} $x):{scalar} => $offset;
            $offset = ({scalar})8;
            echo apply($copy, ({scalar})5);
            return 0;
        ''')
        denied = subprocess.run(command, cwd=work, env=ENV, capture_output=True, timeout=15)
        assert denied.returncode and b'Unavailable runtime service: closures' in denied.stderr, denied
    print('Saved mapper delivery passed on C++ and LLVM2')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='mapper-delivery-') as directory:
        if sys.argv[1:] == ['--quick']:
            verify(Path(directory))
        else:
            verify(Path(directory), Path(sys.argv[1]).resolve(), Path(sys.argv[2]).resolve())
