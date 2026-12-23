"""Qualify the relocated public command on dev002 with a configured standard SDK.

Run python3 -B compiler/tests/compiler_capabilities/release/workflow.py ABSOLUTE_FRESH_WORK
from the checkout root. Keep the installation, products and timings for inspection.
"""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import time

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'standard_collections'))
from r01 import install
from run import ENV, ROOT

PROBE = r'''
$args = cli_arguments();
if (count($args) !== 4) { return 61; }
$value string = "";
take($value, $found) = env_get("WORKFLOW_VALUE");
if (!$found) { return 62; }
echo $args[1], "|", $args[2], "|", $args[3], "|", $value;
return 17;
'''
ARGS = ['--', 'two words', '', '--release']
EXPECTED = 'two words||--release|from caller'


def qualify(work):
    consumer = work / 'installed tools'
    package = install(consumer)
    modules = json.loads((package / 'interface.json').read_text())['modules']
    shutil.rmtree(consumer / 'compiler/05_backend/emit_cpp')
    shutil.copy2(ROOT / 'scpp', consumer / 'scpp')
    (consumer / 'build/clang/standard-sdk').rename(consumer / 'sdk')
    (consumer / 'build/clang/native-layout').rename(work / 'unused-layout')
    caller = work / 'outside checkout'
    caller.mkdir()
    temp = work / 'temporary files'
    temp.mkdir()
    env = dict(ENV, PATH=str(consumer) + os.pathsep + ENV['PATH'], TMPDIR=str(temp),
               WORKFLOW_VALUE='from caller')

    def cli(*args, cwd=caller, status=0, stdin=''):
        start = time.monotonic()
        result = subprocess.run(['scpp', *args], cwd=cwd, env=env, text=True, input=stdin,
                                capture_output=True, timeout=120)
        elapsed = time.monotonic() - start
        row = dict(args=list(map(str, args)), cwd=str(cwd), status=result.returncode, seconds=elapsed)
        with (work / 'timings.jsonl').open('a') as log:
            print(json.dumps(row), file=log)
        print(f'{elapsed:.3f}s', *args, flush=True)
        assert result.returncode == status, result
        return result

    app = caller / 'hello'
    manifest = app / 'module.json'
    source = app / 'main.phs'
    tests = app / 'tests'
    debug = app / 'build/debug/hello'
    release = app / 'build/release/hello'
    cache = app / '.scpp/debug'
    cli('new', 'hello')
    assert (tests / 'module.json').is_file()
    initial = source.read_bytes() + b'\n// preserve local edits\n'
    source.write_bytes(initial)
    cli('new', 'hello', status=1)
    assert source.read_bytes() == initial
    nested = app / 'nested directory'
    nested.mkdir()
    cli('check', cwd=nested)
    assert not debug.exists() and not list(app.rglob('*.ll')) and not list(app.rglob('*.o'))
    built = cli('build', manifest)
    assert str(debug) in built.stdout and os.access(debug, os.X_OK), built
    assert list(cache.rglob('*.ll')) and not list(app.rglob('*.cpp'))
    previous = debug.stat().st_mtime_ns, debug.read_bytes()
    unchanged = {p: p.stat().st_mtime_ns for p in cache.rglob('*') if p.suffix in ('.ll', '.o')}
    cli('build', app)
    assert all(p.stat().st_mtime_ns == stamp for p, stamp in unchanged.items())
    assert (debug.stat().st_mtime_ns, debug.read_bytes()) == previous
    starter = cli('run', cwd=nested)
    assert starter.stdout == 'Hello, world!\n' and not starter.stderr, starter
    cli('test', app)
    assert (tests / '.scpp/debug').is_dir()
    cli('build', '--release', app)
    assert os.access(release, os.X_OK) and list((app / '.scpp/release').rglob('*.ll'))
    assert (debug.stat().st_mtime_ns, debug.read_bytes()) == previous

    assert cli('run', '--release', app).stdout == starter.stdout
    source.write_text('return $missing;')
    for operation in ('check', 'run'):
        failed = cli(operation, app, '--diagnostics=json', status=1)
        assert not failed.stdout, failed
        error = json.loads(failed.stderr)['diagnostics'][0]
        assert Path(error['path']).name == source.name and 'missing' in error['message'], error
        assert error['severity'] == 'error' and error['start'] < error['end'], error
        assert (debug.stat().st_mtime_ns, debug.read_bytes()) == previous
    source.write_text(PROBE)
    recovered = cli('run', manifest, *ARGS, status=17)
    assert (recovered.stdout, recovered.stderr) == (EXPECTED, ''), recovered

    standalone = caller / 'single file.phs'
    standalone.write_text(PROBE)
    existing = set(temp.iterdir())
    for args, stdin in [([standalone], ''), (['run', standalone], ''), (['-'], PROBE), (['run', '-'], PROBE)]:
        result = cli(*args, *ARGS, stdin=stdin, status=17)
        assert (result.stdout, result.stderr) == (EXPECTED, ''), result
        assert set(temp.iterdir()) == existing and set(caller.iterdir()) == {app, standalone}

    # All extensions still go through the public module loader and LLVM build.
    for flavor in ('phs', 'cpp', 'js', 'py'):
        file = caller / ('single.' + flavor)
        file.write_text('return 23' + ('\n' if flavor == 'py' else ';\n'))
        cli(file, status=23)
    cli('check', cwd=caller, status=1)
    cli('run', app, '--', 'a', 'b', 'c', status=17)

    # A real exported generic, installed once from source and again from its archive.
    from library_clients import LIBRARY, APPLICATION, EXPECTED as library_output
    provider = caller / 'support'
    provider.mkdir()
    (provider / 'module.json').write_text(json.dumps(dict(name='support', kind='library', sources=['ops.phs'])))
    (provider / 'ops.phs').write_text(LIBRARY)
    client = caller / 'client'
    client.mkdir()
    (client / 'main.phs').write_text(APPLICATION)

    def verify(dep):
        config = dict(name='client', general_api=True, sources=['main.phs'], dependencies={'support': dict(path=dep)})
        (client / 'module.json').write_text(json.dumps(config))
        cli('check', client)
        assert cli('run', client).stdout == library_output

    verify('../support')
    cli('check', provider)
    cli('build', provider)
    shutil.copytree(provider / 'build/debug/support', caller / 'package')
    provider.rename(caller / 'off-line')
    verify('../package')
    assert not list((client / '.scpp').rglob('*.cpp'))

    queue = caller / 'queue-report'
    shutil.copytree(ROOT / 'examples/queue-report', queue)
    if 'filesystem' in modules:
        result = cli('run', queue, '--', 'queue-report/snapshot.txt')
        assert result.stdout == (queue / 'expected.txt').read_text()
    else:
        assert 'filesystem' in cli('check', queue, status=1).stderr.lower()

    # Missing tools must not execute a previously published application.
    only = work / 'php only'
    only.mkdir()
    (only / 'php').symlink_to(shutil.which('php'))
    path = env['PATH']
    env['PATH'] = str(consumer) + os.pathsep + str(only)
    failure = cli('run', app, '--diagnostics=json', status=1)
    assert 'clang++' in json.loads(failure.stderr)['diagnostics'][0]['message'] and not failure.stdout
    env['PATH'] = path

    selection = consumer / 'sdk/selection.json'
    selection.rename(work / 'saved-selection.json')
    assert 'scpp' in cli('--help').stdout.lower()
    assert cli('--version').stdout.strip()
    cli('build', '--unknown', status=2)
    rejected = cli('run', app, *ARGS, status=1)
    assert not rejected.stdout and 'sdk' in rejected.stderr.lower(), rejected
    (work / 'saved-selection.json').rename(selection)
    assert cli('run', app, *ARGS, status=17).stdout == EXPECTED

    keep = [app / 'build/debug/user.txt', app / 'build/notes', app / 'unrelated']
    for path in keep:
        path.write_text('keep')
    cli('clean', app)
    assert not debug.exists() and not release.exists() and not list(app.rglob('*.ll'))
    assert not list(app.rglob('*.o'))
    assert all(path.read_text() == 'keep' for path in keep)
    assert source.read_text() == PROBE and manifest.is_file() and (tests / 'module.json').is_file()
    (tests / 'module.json').write_text(json.dumps(dict(entry='probe.phs', sources=['probe.phs'], general_api=True)))
    (tests / 'probe.phs').write_text(PROBE)
    tested = cli('test', app, *ARGS, status=17)
    assert (tested.stdout, tested.stderr) == (EXPECTED, ''), tested
    tests.rename(app / 'disabled')
    assert cli('test', app, status=1).stderr
    print('Relocated public workflow passed', flush=True)


if __name__ == '__main__':
    if not __debug__ or len(sys.argv) != 2 or not Path(sys.argv[1]).is_absolute():
        sys.exit(__doc__)
    scratch = Path(sys.argv[1]).resolve()
    if scratch.is_relative_to(ROOT):
        sys.exit('Use a fresh work directory outside the checkout')
    scratch.mkdir(parents=True)
    qualify(scratch)
