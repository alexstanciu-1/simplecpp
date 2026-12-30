"""Run r02.py WORK against the standard SDK. The consumer has no C++ emitter."""
import json
from pathlib import Path
import shutil
import sys
import tempfile

import library_clients
from independent import Independent, retained
from r01 import install, replay
from run import ROOT, run


def check(work):
    consumer = work / 'client'
    package = install(consumer)
    shutil.rmtree(consumer / 'compiler/05_backend/emit_cpp')
    (consumer / 'app').mkdir()
    client = Independent(work, consumer, package)
    config = json.loads(client.config.read_text())
    del config['sdk'], config['llvm_independent']
    # Audit cold qualification as well as native work. Clang still drives the linker.
    driver = work / 'driver'
    driver.write_text('''#!/bin/sh
for arg in "$@"; do
    case "$arg" in
        *.cc|*.cpp|*.cxx|*.hpp|c++|c++-header) echo "Unexpected C++ input $arg" >&2; exit 99 ;;
    esac
done
exec clang++ "$@"
''')
    driver.chmod(0o755)
    client.config.write_text(json.dumps(dict(config, cxx=str(driver))))
    app = work / 'queue-report'
    shutil.copytree(ROOT / 'examples/queue-report', app)
    replay(client, app)
    facts = package / 'native-layout/facts.json'
    project = ['php', 'compiler/main.php', 'project', app, facts, work / 'project']
    result = json.loads(run(*project, cwd=consumer).stdout)
    manifest = json.loads(Path(result['manifest']).read_text())
    assert manifest['format'] == 'scpp-llvm-text-v1' and not manifest['bindings']
    assert not manifest['support_sources'] and not manifest['native_sources']
    assert not any(manifest['adapters'].values())
    library_clients.check(client, ('llvm',), default=True)
    if (package / 'modules/json').is_dir():
        retained(client)
    for folder in ('queue', 'project', 'retained', client.name + '-libraries'):
        assert not list((work / folder).rglob('*.cpp'))
        assert not list((work / folder).rglob('*.hpp'))
    print('Default installed application, project and library passed without C++ emission')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(dir=sys.argv[1], prefix='r02-') as scratch:
        check(Path(scratch).resolve())
