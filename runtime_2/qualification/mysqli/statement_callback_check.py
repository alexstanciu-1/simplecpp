"""Replay the published captured-statement getter through installed LLVM 2."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile

from fixture import database


HERE = Path(__file__).resolve().parent
PUBLISHED = HERE.parents[2] / 'compiler/tests/fixtures/lowered_ir/mysqli_module/cursor_calls.phs'
ENTRY = '''
$db = new mysqli("localhost", "root", "", "test", 0, "./live.sock");
if (!check_captured_statement($db)) { return 61; }
echo "statement survived";
'''
EXPECTED = b'statement survived'


def run(*args, **options):
    return subprocess.run(args, capture_output=True, timeout=15, **options)


def qualify(stage, work, preview):
    work.mkdir()
    project = work / 'consumer'
    project.mkdir()
    sources = PUBLISHED.read_text()
    owned = sources[sources.index('class CapturedStatement'):sources.index('function check_cached_statement')]
    (project / 'main.phs').write_text(ENTRY)
    (project / 'calls.phs').write_text(owned)
    module = dict(name='captured_statement', general_api=True, sources=['main.phs', 'calls.phs'],
                  dependencies={'runtime': {'modules': ['mysqli']}})
    (project / 'module.json').write_text(json.dumps(module))

    package = stage / 'runtime_2/mysqli'
    pin = json.loads((package / 'module.json').read_text())['publication']
    generation = package / pin
    serialized = (generation / 'interface.json').read_bytes()
    assert hashlib.sha256(serialized).hexdigest() == pin
    meta = json.loads(serialized)
    archives = {generation / (digest + '.a') for digest in meta['archives']}
    for archive in archives:
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem

    with tempfile.TemporaryDirectory(prefix='scpp-mq-') as tmp:
        db = Path(tmp)
        env = os.environ | {'XDEBUG_MODE': 'off', 'LC_ALL': 'C'}
        with database(db, env) as socket:
            (db / 'live.sock').symlink_to(socket)

            def observe(executable):
                seen = run(executable, cwd=db, env=env)
                assert (seen.returncode, seen.stdout, seen.stderr) == (0, EXPECTED, b''), (executable, seen)

            for profile, flags in [('debug', ()), ('release', ('--release',))]:
                built = run(stage / 'scpp', 'build', project, *flags, env=env)
                assert (built.returncode, built.stderr) == (0, b''), built
                executable = Path(os.fsdecode(built.stdout.strip()))
                observe(executable)
                generated = project / f'.scpp/{profile}/compiler/generated'
                manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
                assert manifest['format'] == 'scpp-llvm-text-v1', manifest
                assert archives <= set(map(Path, manifest['link_inputs'])), manifest
                assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
                assert not any(manifest['adapters'].values()) and not list(generated.glob('*.cpp')), manifest
                dependencies = run('readelf', '-d', executable).stdout
                assert set(re.findall(rb'\(NEEDED\).*\[(.*?)\]', dependencies)) == {b'libc.so.6', b'libmariadb.so.3'}

                prior = executable.read_bytes()
                calls = project / 'calls.phs'
                try:
                    calls.write_text(owned.replace('function<mysqli_stmt()>', 'function<mysqli_stmt(mysqli_stmt&)>'))
                    denied = run(stage / 'scpp', 'build', project, *flags, env=env)
                    assert denied.returncode == 1 and not denied.stdout, denied
                    assert b'Unsupported callback signature component: mysqli_stmt' in denied.stderr, denied
                    assert executable.read_bytes() == prior
                finally:
                    calls.write_text(owned)
                recovered = run(stage / 'scpp', 'build', project, *flags, env=env)
                assert (recovered.returncode, recovered.stdout, recovered.stderr) == (0, built.stdout, b''), recovered
                observe(executable)
            for executable in preview:
                observe(executable)
    print(f'Published captured statement passed in Debug and Release on {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('preview', nargs='*', type=Path)
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), [path.resolve() for path in args.preview])
