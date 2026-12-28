"""Publish the trusted worker probe and exercise its standalone installed archive."""

import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import tempfile

from check import run


SOURCE = """if (runtime_workers\\worker_word_probe(5, false) !== 0) { return 1; }
if (runtime_workers\\worker_word_probe(7, true) !== 0) { return 2; }
if (runtime_workers\\worker_word_probe(1, false) !== 0) { return 3; }
echo "relocated worker archive";
"""


def check(stage, work):
    stage = Path(shutil.copytree(stage, work / 'installation', symlinks=True))
    output = work / 'fresh_archive'
    publish = ['php8.5', stage / 'publish_worker_probe.php', output]
    generation = run(publish).stdout.decode().strip()
    assert run(publish).stdout.decode().strip() == generation

    interface_path = output / generation / 'interface.json'
    interface = json.loads(interface_path.read_text())
    assert hashlib.sha256(interface_path.read_bytes()).hexdigest() == generation
    assert list(interface['functions']) == ['runtime_workers\\worker_word_probe']
    assert len(interface['archives']) == 1
    assert interface['functions']['runtime_workers\\worker_word_probe']['abi'] == 'ordinary-v2'
    archive_name = interface['archives'][0] + '.a'

    detached = work / 'relocated worker archive'
    output.rename(detached)
    publisher = work / 'removed publisher sources'
    (stage / 'workers').rename(publisher)
    archive = detached / generation / archive_name
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == interface['archives'][0]

    app = work / 'consumer'
    app.mkdir()
    module = {'name': 'consumer', 'entry': 'main.phs', 'sources': ['main.phs']}
    runtime = {'runtime-worker-probe': {'path': '../relocated worker archive'}}
    module_path = app / 'module.json'
    source = app / 'main.phs'
    source.write_text(SOURCE)
    module_path.write_text(json.dumps({**module, 'dependencies': runtime}))
    launch = ['php8.5', stage / 'scpp', 'run', app]
    for phase in ('cold', 'warm'):
        result = run(launch)
        assert result.stdout == b'relocated worker archive' and not result.stderr, result
        print(phase, generation)
    manifest_path = app / '.scpp/debug/compiler/generated/llvm-manifest.json'
    manifest = json.loads(manifest_path.read_text())
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    assert manifest['link_inputs'] == [str(archive)]
    product = app / 'build/debug/consumer'
    assert re.findall(rb'NEEDED.*?\[(.*?)\]', run(['readelf', '-d', product]).stdout) == [b'libc.so.6']
    symbols = run(['readelf', '--dyn-syms', '--wide', product]).stdout
    assert b'pthread_create@GLIBC_2.34' in symbols and b'pthread_join@GLIBC_2.34' in symbols
    assert b'r2.worker.' not in symbols and b'host_start' not in symbols
    good = hashlib.sha256(product.read_bytes()).digest()

    unavailable = work / 'removed archive'
    archive.rename(unavailable)
    damaged = run(launch, check=False)
    assert damaged.returncode != 0 and not damaged.stdout and b'Missing or stale archive' in damaged.stderr
    assert hashlib.sha256(product.read_bytes()).digest() == good
    unavailable.rename(archive)
    assert run(launch).stdout == b'relocated worker archive'
    print('missing archive denied and recovered')

    source.write_text('runtime_workers\\host_pause();\n')
    denied = run(launch, check=False)
    assert denied.returncode != 0 and not denied.stdout and b'Unknown function: runtime_workers' in denied.stderr
    assert hashlib.sha256(product.read_bytes()).digest() == good
    source.write_text(SOURCE)
    assert run(launch).stdout == b'relocated worker archive'
    print('private host call denied to the ordinary archive consumer')

    # A same-name source package compiled by the ordinary launcher retains the inert host unit.
    (publisher / 'pool.module.json').rename(publisher / 'module.json')
    config = publisher / 'module.json'
    original = json.loads(config.read_text())
    numeric = Path('../installation/runtime_2/numeric.module.json')
    original['dependencies']['runtime-numeric']['path'] = str(numeric)
    config.write_text(json.dumps(original))
    module_path.write_text(json.dumps({**module, 'dependencies':
        {'runtime-worker-probe': {'path': '../removed publisher sources'}}}))
    source.write_text('echo runtime_workers\\worker_word_probe(1, false);\n')
    denied_package = run(launch)
    assert denied_package.stdout == b'127' and not denied_package.stderr, denied_package
    denied_symbols = run(['readelf', '--dyn-syms', '--wide', product]).stdout
    assert b'pthread_create' not in denied_symbols
    print('same-name ordinary source package has no host binding')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-installed-worker-probe-') as name:
        check(args.stage.resolve(), Path(name))
