"""On-demand R01 migration proof. Run from a filesystem-enabled checkout.

    cmake --build --preset default --target scpp_standard_sdk scpp_filesystem
    python3 -B compiler/tests/compiler_capabilities/standard_collections/r01.py WORK

Only a disposable copy sees publication damage and provider rotation. The
ordinary client has neither a checkout runtime nor a configured SDK pin.
"""
import json
from pathlib import Path
import shutil
import sys
import tempfile
from types import SimpleNamespace

import library_clients
from independent import Independent, retained
from modules import generated
from run import FLAGS, ROOT, archive_symbols, run


def install(consumer):
    for folder in ('compiler', 'tools/layout_probe', 'tools/api_generator/php'):
        shutil.copytree(ROOT / folder, consumer / folder, ignore=shutil.ignore_patterns('tests', 'examples', 'docs'))
    sdk = Path('build/clang/standard-sdk')
    selection = ROOT / sdk / 'selection.json'
    pin = json.loads(selection.read_text())['sha256']
    package = consumer / sdk / pin
    shutil.copytree(ROOT / sdk / pin, package)
    shutil.copytree(package / 'native-layout', consumer / 'build/clang/native-layout')
    shutil.copyfile(selection, package.parent / selection.name)
    print(pin, len(archive_symbols(package)), 'shared collection methods', flush=True)
    return package


def queue(program, app):
    with tempfile.TemporaryDirectory(dir=program.parent) as temp:
        empty = Path(temp) / 'empty snapshot'
        empty.touch()
        for args, code, expected in (
                ([], 2, 'usage: queue-report SNAPSHOT\n'),
                ([app / 'snapshot.txt'], 0, (app / 'expected.txt').read_text()),
                ([Path(temp) / 'missing'], 1, 'unable to read snapshot\n'),
                ([empty], 0, 'waiting 0 running 0 failed 0 invalid 0\n')):
            result = run(program, *args, cwd=temp, status=code)
            assert (result.stdout, result.stderr) == (expected, ''), result


def build(client, app, *, reference=False, reject=False):
    out = client.base / 'queue'
    program = out / 'bin/program'
    llvm = client.target == 'llvm'
    options = ['--ir-llvm'] if llvm else []  # The C++ default is part of this proof.
    result = run('php', 'compiler/main.php', 'build', app, client.consumer / 'build/clang/native-layout/facts.json',
                 out / 'gen', out / 'bin', client.config, *options, cwd=client.consumer, status=1 if reject else 0)
    if reject:
        assert 'sdk' in result.stderr.lower() and 'Fatal error' not in result.stderr, result
        return
    report = json.loads(result.stdout)
    links = [Path(p).resolve() for p in json.loads(Path(report['manifest']).read_text())['link_inputs']]
    if reference:
        assert not any(p.is_relative_to(client.pkg) for p in links), links
        assert client.consumer / 'build/clang/libscpp_runtime.a' in links, links
    else:
        assert any(p.is_relative_to(client.pkg / 'collections') for p in links), links
        assert all(p.is_relative_to(client.pkg) for p in links), links
    files = generated(out)
    assert any(p.suffix == '.ll' for p in files) == llvm, files.keys()
    assert any(p.suffix == '.cpp' for p in files) != llvm, files.keys()
    queue(program, app)
    return report


def replay(client, app, reference=False):
    build(client, app, reference=reference)
    program = client.base / 'queue/bin/program'
    before = program.stat().st_mtime_ns
    cached = build(client, app, reference=reference)
    assert not cached['rebuilt'] and not cached['native'].get('linked'), cached
    assert program.stat().st_mtime_ns == before
    print(client.target, 'reference' if reference else 'authored', 'queue and reuse passed', flush=True)


def check(work):
    consumer = work / 'relocated'
    package = install(consumer)
    app = work / 'queue-report'
    shutil.copytree(ROOT / 'examples/queue-report', app)
    clients = []
    for target in ('cpp', 'llvm'):
        base = work / target
        base.mkdir()
        config = base / 'toolchain.json'
        fields = dict(cxx='clang++', flags=FLAGS, cache=str(base / 'cache'))
        if target == 'llvm':
            fields['llvm_independent'] = True
        config.write_text(json.dumps(fields))
        client = SimpleNamespace(base=base, name=target, target=target, consumer=consumer, pkg=package, config=config)
        replay(client, app)
        library_clients.check(client, (target,))
        clients.append(client)

    # Retain a single frontend process while the SDK is unavailable, then recover.
    def frontend(status=0):
        return run('php', 'compiler/main.php', 'frontend', app, status=status, cwd=consumer)
    selection = package.parent / 'selection.json'
    original = selection.read_bytes()
    try:
        first = json.loads(frontend().stdout)
        second = json.loads(frontend().stdout)
        assert second['pid'] == first['pid'] and second['counts']['reused'] == first['sources']
        selection.unlink()
        assert 'SDK' in frontend(1).stderr
        selection.write_bytes(original)
        assert json.loads(frontend().stdout)['pid'] == first['pid']
    finally:
        selection.write_bytes(original)
        run('php', 'compiler/main.php', 'frontend', app, 'stop', cwd=consumer)

    if (package / 'modules/json').is_dir():
        (consumer / 'app').mkdir()
        base = work / 'implicit-retained'
        base.mkdir()
        client = Independent(base, consumer, package)
        fields = json.loads(client.config.read_text())
        del fields['sdk']
        client.config.write_text(json.dumps(fields))
        retained(client)
        print('Implicit SDK retained versus fresh IR, recovery and no-op passed', flush=True)

    # Put complete reference inputs within reach. A broken SDK must still fail
    # rather than silently acquire native collections or reuse a stale program.
    shutil.copytree(ROOT / 'runtime', consumer / 'runtime')
    for name in ('libscpp_runtime.a', 'libscpp_filesystem.a'):
        shutil.copyfile(ROOT / 'build/clang' / name, consumer / 'build/clang' / name)
    (package.parent / 'current').write_text(package.name)
    selection.unlink()
    for client in clients:
        build(client, app, reject=True)
    selection.write_text(json.dumps(dict(sha256='0' * 64)))
    for client in clients:
        build(client, app, reject=True)
    selection.write_bytes(original)
    interface = package / 'interface.json'
    saved = interface.read_bytes()
    interface.write_bytes(saved + b' ')
    for client in clients:
        build(client, app, reject=True)
    interface.write_bytes(saved)
    for client in clients:
        replay(client, app)

    cpp = clients[0]
    standard = cpp.config.read_bytes()
    reference = json.loads(standard)
    reference['runtime_provider'] = 'native-reference'
    reference['flags'].extend(['-I', str(consumer / 'runtime/generated/public')])
    cpp.config.write_text(json.dumps(reference))
    replay(cpp, app, reference=True)
    cpp.config.write_bytes(standard)
    replay(cpp, app)
    print('Selection recovery, explicit rollback and restoration passed', flush=True)


if __name__ == '__main__':
    root = Path(sys.argv[1]).resolve()
    root.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(dir=root, prefix='r01-') as scratch:
        check(Path(scratch))
