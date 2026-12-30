"""Publish the trusted worker probe and exercise its standalone installed archive."""

import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import tempfile

from check import run


SOURCE = r"""$active = cli_argc() > 1;
$status = runtime_workers\worker_word_probe(5, $active);
if ($status === 11) { echo "retry|"; }
elseif ($status !== 0) { return 1; }
if (runtime_workers\worker_word_probe(7, $active) !== 0) { return 2; }
if (runtime_workers\worker_word_probe(1, $active) !== 0) { return 3; }
echo "relocated worker archive";
"""


def check_reuse(product, work):
    observer = work / 'reuse-observer.so'
    run(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared',
         Path(__file__).with_name('reuse_observer.c'), '-o', observer])
    for active in (False, True):
        for denied in (False, True):
            environment = {'LD_PRELOAD': str(observer)}
            if denied:
                environment['SCPP_POOL_DENY_SECOND_START'] = '1'
            if not active:
                environment['SCPP_POOL_EXPECT_PARK'] = '1'
            result = run([product, *(['active'] if active else [])], env=environment)
            output = (b'retry|' if denied else b'') + b'relocated worker archive'
            assert result.stdout == output, result
            started = re.findall(rb'^started (\d+)$', result.stderr, re.MULTILINE)
            joined = re.findall(rb'^joined (\d+)$', result.stderr, re.MULTILINE)
            assert len(started) == len(set(started)) == 7 and joined == started, result
            assert (b'denied 2\n' in result.stderr) == denied, result
            assert (b'parked\n' in result.stderr) == (not active), result
            print('active' if active else 'sleep', 'startup denial' if denied else 'startup success',
                  'reused seven worker lifetimes across three calls')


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
    check_reuse(product, work)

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

    # An ordinary package cannot declare the trusted private pool slot.
    (publisher / 'pool.module.json').rename(publisher / 'module.json')
    config = publisher / 'module.json'
    original = json.loads(config.read_text())
    numeric = Path('../installation/runtime_2/numeric.module.json')
    original['dependencies']['runtime-numeric']['path'] = str(numeric)
    config.write_text(json.dumps(original))
    module_path.write_text(json.dumps({**module, 'dependencies':
        {'runtime-worker-probe': {'path': '../removed publisher sources'}}}))
    source.write_text('echo runtime_workers\\worker_word_probe(1, false);\n')
    denied_package = run(launch, check=False)
    assert denied_package.returncode == 1 and not denied_package.stdout, denied_package
    assert b'Unsupported library initialization' in denied_package.stderr, denied_package
    assert hashlib.sha256(product.read_bytes()).digest() == good
    print('same-name ordinary source package cannot publish the private pool slot')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-installed-worker-probe-') as name:
        check(args.stage.resolve(), Path(name))
