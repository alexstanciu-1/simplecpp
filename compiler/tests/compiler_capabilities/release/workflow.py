"""Qualify the relocated public command on dev002.

Run from the checkout root. By default use the configured standard SDK.
Pass --runtime2-stage with a freshly published Runtime 2 installation to test LLVM 2.
Keep the installation, products and timings for inspection.
"""
import argparse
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


def qualify(work, runtime2_stage=None):
    consumer = work / 'installed tools'
    if runtime2_stage is None:
        package = install(consumer)
        modules = json.loads((package / 'interface.json').read_text())['modules']
        shutil.rmtree(consumer / 'compiler/05_backend/emit_cpp')
        shutil.copy2(ROOT / 'scpp-preview', consumer / 'scpp')
        (consumer / 'build/clang/standard-sdk').rename(consumer / 'sdk')
        (consumer / 'build/clang/native-layout').rename(work / 'unused-layout')
        selection = consumer / 'sdk/selection.json'
        selection_error = 'sdk'
        driver = 'clang++'
    else:
        shutil.copytree(runtime2_stage, consumer)
        assert not (consumer / 'compiler/05_backend/emit_cpp').exists()
        assert not (consumer / 'compiler/05_backend/emit_llvm/unit.php').exists()
        modules = json.loads((consumer / 'runtime_2/module.json').read_text())['modules']
        selection = consumer / 'compiler/generated/text.json'
        selection_error = 'canonical-string provider'
        driver = 'clang'
    caller = work / 'outside checkout'
    caller.mkdir()
    temp = work / 'temporary files'
    temp.mkdir()
    paths = [str(consumer)]
    interpreter = shutil.which('php' if runtime2_stage is None else os.getenv('PHP', 'php'))
    if interpreter is None:
        raise RuntimeError('The selected PHP interpreter was not found')
    if runtime2_stage is not None:
        tools = work / 'selected PHP'
        tools.mkdir()
        (tools / 'php').symlink_to(interpreter)
        paths.append(str(tools))
    env = dict(ENV, PATH=os.pathsep.join([*paths, ENV['PATH']]), TMPDIR=str(temp),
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
    (only / 'php').symlink_to(interpreter)
    path = env['PATH']
    env['PATH'] = str(consumer) + os.pathsep + str(only)
    failure = cli('run', app, '--diagnostics=json', status=1)
    assert driver in json.loads(failure.stderr)['diagnostics'][0]['message'] and not failure.stdout
    env['PATH'] = path

    selection.rename(work / 'saved-selection.json')
    assert 'scpp' in cli('--help').stdout.lower()
    version = cli('--version').stdout
    assert ('Backend LLVM 2' if runtime2_stage is not None else 'Backend LLVM') in version.splitlines()
    cli('build', '--unknown', status=2)
    rejected = cli('run', app, *ARGS, status=1)
    assert not rejected.stdout and selection_error in rejected.stderr.lower(), rejected
    (work / 'saved-selection.json').rename(selection)
    assert cli('run', app, *ARGS, status=17).stdout == EXPECTED

    if runtime2_stage is not None:
        registry = consumer / 'compiler/generated/types/registry.php'
        saved_registry = work / 'saved-registry.php'
        registry.rename(saved_registry)
        try:
            assert cli('--version').stdout == version
            assert 'scpp' in cli('--help').stdout.lower()
            cli('build', '--unknown', status=2)
            failed = cli('run', app, '--diagnostics=json', *ARGS, status=1)
            assert not failed.stdout
            assert 'republish' in json.loads(failed.stderr)['diagnostics'][0]['message'].lower()
        finally:
            saved_registry.rename(registry)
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
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--runtime2-stage', type=Path)
    options = parser.parse_args()
    if not __debug__ or not options.work.is_absolute():
        parser.error('Use an absolute work directory and keep Python assertions enabled')
    scratch = options.work.resolve()
    stage = options.runtime2_stage.resolve() if options.runtime2_stage is not None else None
    if scratch.is_relative_to(ROOT) or (stage is not None and scratch.is_relative_to(stage)):
        parser.error('Use a fresh work directory outside the checkout and stage')
    scratch.mkdir(parents=True)
    qualify(scratch, stage)
