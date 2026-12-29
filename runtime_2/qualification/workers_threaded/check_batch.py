"""Qualify the installed Runtime 2 compiler path for fixed worker batches."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import tempfile

from check import installed_worker_links, run


WORKERS = """function increment(segment<int> $a): int {$a[0]=$a[0]+1; return $a[0];}
function fail_index(read_segment<int> $a): int {return $a[1];}
"""

START = """$items vector<int> = [4,8];
$alias=&$items;
$out vector<int> = [99];
try {$out = """

END = """;}
finally {echo $items[0],$items[1],"|",$out[0];}
"""



def check_batch_reuse(launch, product, source, work):
    observer = work / 'reuse-observer.so'
    observer_source = Path(__file__).with_name('reuse_observer.c')
    run(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared',
         observer_source, '-o', observer])
    batch = """parallel (workers: 3) {
        increment(segment($items, 0, 1));
        increment(segment($alias, 1, 1));
        increment(segment($items, 2, 1));
    }"""
    source.write_text(f"""$items vector<int> = [4,8,2];
$alias = &$items;
$out vector<int> = [99];
$completed = false;
try {{
    $out = {batch};
    $completed = true;
}} finally {{
    echo $items[0],$items[1],$items[2],"|",$out[0],"|";
    $out = {batch};
    echo $items[0],$items[1],$items[2],"|",$out[0],$out[1],$out[2];
    if (!$completed) {{ echo "|retried"; }}
}}
""")
    # Build and run through the installation before observing that same binary.
    # The compiler driver deliberately rejects LD_PRELOAD.
    baseline = run(launch, env={'SCPP_MT_WAIT': 'sleep'})
    assert baseline.stdout == b'593|5|6104|6104' and not baseline.stderr, baseline
    observed_product = product.resolve(strict=True)
    runs = []
    for policy in ('sleep', 'active'):
        for denied in (False, True):
            env = {'LD_PRELOAD': str(observer), 'SCPP_MT_WAIT': policy}
            if denied:
                env['SCPP_POOL_DENY_SECOND_START'] = '1'
            if policy == 'sleep':
                env['SCPP_POOL_EXPECT_PARK'] = '1'
            result = run([observed_product], check=False, env=env)
            output = b'482|99|593|593|retried' if denied else b'593|5|6104|6104'
            assert (result.returncode, result.stdout) == (int(denied), output), result
            started = re.findall(rb'^started (\d+)$', result.stderr, re.MULTILINE)
            joined = re.findall(rb'^joined (\d+)$', result.stderr, re.MULTILINE)
            assert len(started) == len(set(started)) == 2 and joined == started, result
            assert (b'denied 2\n' in result.stderr) == denied, result
            assert (b'parked\n' in result.stderr) == (policy == 'sleep'), result
            assert (b'thread constructor failed: Resource temporarily unavailable\n'
                    in result.stderr) == denied, result
            runs.append(dict(policy=policy, denied=denied, status=result.returncode, stdout_hex=result.stdout.hex(),
                             stderr_hex=result.stderr.hex(), started=[int(t) for t in started], joined=[int(t) for t in joined]))
        print(f'{policy}: three-job batch preserves staged grants on partial startup, '
              'reuses idle workers and joins each thread once', flush=True)
    return dict(executable_path=str(observed_product), executable=hashlib.sha256(observed_product.read_bytes()).hexdigest(),
                observer=hashlib.sha256(observer.read_bytes()).hexdigest(),
                observer_source=hashlib.sha256(observer_source.read_bytes()).hexdigest(), runs=runs)


def check(stage, work, installed=False, mode='debug'):
    stage = Path(shutil.copytree(stage, work / 'installation', symlinks=not installed))
    app = work / 'consumer'
    app.mkdir()
    source = app / 'main.phs'
    (app / 'jobs.phs').write_text(WORKERS)
    (app / 'module.json').write_text(json.dumps(
        dict(name='consumer', entry='main.phs', sources=['main.phs', 'jobs.phs'])))
    launch = ['php8.5', stage / 'scpp', 'run', app, *(['--release'] if mode == 'release' else [])]
    success = 'mt_join(increment(segment($items,1,1)),increment(segment($alias,0,1)))'
    source.write_text(START + success + END + 'echo "|",$out[1];\n')
    root = stage / 'runtime_2/worker-probe'
    if installed:
        catalog = json.loads((stage / 'runtime_2/module.json').read_text())
        assert catalog['modules'].get('worker-probe') == 'worker-probe' and 'worker-probe' in catalog['defaults'], catalog
        generation = json.loads((root / 'module.json').read_bytes())['publication']
    else:
        denied = run(launch, check=False)
        assert denied.returncode and b'requires one job with one read-only vector segment' in denied.stderr, denied
        generation = run(['php8.5', stage / 'publish_worker_probe.php', '--activate']).stdout.decode().strip()
    assert re.fullmatch(r'[0-9a-f]{64}', generation), generation
    package = root / generation
    receipt = (package / 'interface.json').read_bytes()
    assert hashlib.sha256(receipt).hexdigest() == generation, package
    interface = json.loads(receipt)
    assert 'worker-batch-dispatch' in interface['services'] and len(interface['archives']) == 1
    assert list(interface['functions']) == ['runtime_workers\\worker_word_probe']
    [archive_hash] = interface['archives']
    assert re.fullmatch(r'[0-9a-f]{64}', archive_hash), archive_hash
    archive = package / (archive_hash + '.a')
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive_hash, archive
    if (stage / 'workers').exists():
        (stage / 'workers').rename(work / 'removed-sources')

    for policy in ('sleep', 'active'):
        cases = [
            (success, 0, b'59|9|5', b''),
            ('parallel (workers: 2) {increment(segment($items,1,1));increment(segment($alias,0,1));}',
             0, b'59|9|5', b''),
            ('mt_join(fail_index(segment($items,0,1)),increment(segment($alias,1,1)))',
             1, b'49|99', b'Segment index\n'),
            ('mt_join(increment(segment($items,0,1)),fail_index(segment($alias,0,1)))',
             1, b'48|99', b'Overlapping read and write segments\n'),
            ('mt_join(increment(segment($items,0,1)),fail_index(segment($alias,2,1)))',
             1, b'48|99', b'Segment bounds\n'),
        ]
        for body, code, out, error in cases:
            source.write_text(START + body + END + ('echo "|",$out[1];\n' if not code else ''))
            result = run(launch, check=False, env={'SCPP_MT_WAIT': policy})
            assert (result.returncode, result.stdout, result.stderr) == (code, out, error), result
        print(f'{policy}: both entry points, sibling write before failed delivery, overlap and bounds', flush=True)

    capped = '''function get_cap(int &$calls, int $value): int {$calls += 1; return $value;}
$calls = 0;
$cap = VALUE;
'''
    body = 'parallel (workers: get_cap($calls,$cap)) {increment(segment($items,1,1));increment(segment($alias,0,1));}'
    for value, wait, code, out, error in [
        (1, 'invalid', 0, b'59|9|1|5', b''),
        (2, 'active', 0, b'59|9|1|5', b''),
        (8, 'sleep', 0, b'59|9|1|5', b''),
        (0, 'active', 1, b'48|99|1', b'Group workers must be positive\n'),
        (-1, 'sleep', 1, b'48|99|1', b'Group workers must be positive\n'),
    ]:
        source.write_text(capped.replace('VALUE', str(value)) + START + body
                          + END.replace('$out[0];', '$out[0],"|",$calls;')
                          + ('echo "|",$out[1];\n' if not code else ''))
        result = run(launch, check=False, env={'SCPP_MT_WAIT': wait})
        assert (result.returncode, result.stdout, result.stderr) == (code, out, error), result
    print('runtime cap evaluated once, serial cap ignores wait policy, invalid cap preserves destination', flush=True)

    source.write_text(START + success + END + 'echo "|",$out[1];\n')
    invalid = run(launch, check=False, env={'SCPP_MT_WAIT': 'invalid'})
    assert (invalid.returncode, invalid.stdout, invalid.stderr) == (1, b'48|99', b'SCPP_MT_WAIT must be sleep or active\n'), invalid
    compiler = app / '.scpp' / mode / 'compiler'
    generated = compiler / 'generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    worker, *_ = installed_worker_links(stage, manifest)
    assert worker == archive
    consumer = (generated / manifest['sources']['consumer/main.phs']).read_text()
    assert consumer.count('define internal void @submit.segment.batch.') == 2
    assert consumer.count('store { i64, i64 } %result, ptr %context') == 2
    product = compiler / 'native/program'
    symbols = run(['readelf', '--dyn-syms', '--wide', product]).stdout
    assert all(symbol in symbols for symbol in (b'pthread_create@GLIBC_2.34', b'pthread_join@GLIBC_2.34'))
    libraries = run(['readelf', '-d', product]).stdout
    assert libraries.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in libraries

    source.write_text('runtime_workers\\run_jobs(0, 0, 0, false);\n')
    private = run(launch, check=False)
    assert private.returncode and not private.stdout and b'Unknown function: runtime_workers' in private.stderr, private
    source.write_text(START + success + END + 'echo "|",$out[1];\n')

    previous = tuple(hashlib.sha256(path.read_bytes()).hexdigest() for path in (product, generated / 'llvm-manifest.json'))
    saved = archive.rename(work / 'detached-archive.a')
    missing = run(launch, check=False)
    assert missing.returncode and not missing.stdout and b'Missing or stale archive' in missing.stderr, missing
    preserved = previous == tuple(hashlib.sha256(path.read_bytes()).hexdigest()
                                  for path in (product, generated / 'llvm-manifest.json'))
    assert preserved, 'Prior worker executable or manifest changed on archive denial'
    saved.rename(archive)
    recovered = run(launch, env={'SCPP_MT_WAIT': 'sleep'})
    assert recovered.stdout == b'59|9|5' and not recovered.stderr, recovered
    print('invalid wait mode, no native fallback, missing archive rejection and warm recovery', flush=True)
    evidence = check_batch_reuse(launch, product, source, work)
    if installed:
        manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
        assert manifest['private_worker_pin'] == generation and installed_worker_links(stage, manifest)[0] == archive
        evidence.update(mode=mode, publication=generation, archive=archive_hash, preserved_on_archive_denial=preserved,
                        archive_denial=dict(status=missing.returncode, stdout_hex=missing.stdout.hex(), stderr_hex=missing.stderr.hex()))
        (work / 'report.json').write_text(json.dumps(evidence, indent=2, sort_keys=True) + '\n')
        print(f'Used installed worker publication {generation} and archive {archive_hash}.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('--installed-sdk', action='store_true', help='Use the already-selected worker archive')
    parser.add_argument('--mode', choices=('debug', 'release'), default='debug')
    parser.add_argument('--work', type=Path)
    args = parser.parse_args()
    stage = args.stage.resolve()
    if args.work:
        work = args.work.resolve()
        if work.is_relative_to(stage) or stage.is_relative_to(work):
            parser.error('SDK and work must be separate trees')
        work.mkdir()
        check(stage, work, args.installed_sdk, args.mode)
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-installed-worker-batch-') as name:
            check(stage, Path(name), args.installed_sdk, args.mode)
