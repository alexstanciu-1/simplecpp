"""Exercise read-only canonical text vector grants in a relocated Runtime 2 SDK."""

import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil

from check import FIXTURE, installed_worker_links, instrument, run


SUCCESS = b'97:0|3:3800:3842:125\n'
PRIOR = b'97:0|1:99\n'
WAIT_POLICIES = ('sleep', 'active')
GROW = re.compile(r'^  %segment\.batch\.\d+\.grown = call i1 .*$', re.MULTILINE)


def verify(product, wait, mode, expected, **environment):
    seen = run([product, *(['arg'] * mode)], env={**environment, 'SCPP_MT_WAIT': wait}, check=False)
    assert (seen.returncode, seen.stdout, seen.stderr) == expected, (wait, mode, seen)


def observed_binary(work, generated, receipt, archives, optimize):
    units = []
    for key, filename in receipt['sources'].items():
        ir = (generated / filename).read_bytes()
        assert hashlib.sha256(ir).hexdigest() == receipt['artifacts'][filename]
        dest = work / filename
        source = ir.decode()
        if key == receipt['entry']:
            source, enabled = GROW.subn(r'  call void @proof_text_result_growth()\n\g<0>', source, count=1)
            assert enabled == 1
            source += '\ndeclare void @proof_text_result_growth()\n'
        if key.endswith('/worker.phs'):
            borrow = re.search(r'define [^\n]* @fn_observed\(.*?\n\}', source, re.DOTALL)[0]
            copy = re.search(r'define [^\n]* @fn_independent\(.*?\n\}', source, re.DOTALL)[0]
            assert '[24 x i8]' in borrow and 'call i1 @bytes.wide_in23x24_u8.copy' not in borrow
            assert 'call i1 @bytes.wide_in23x24_u8.copy' in copy
        dest.write_text(source)
        units.append(instrument(dest, work, 'address'))
    product = work / 'observed'
    run(['clang', optimize, '-g', '-fno-omit-frame-pointer', '-fsanitize=address,undefined',
         '-Wno-override-module', '-pthread', '-Wall', '-Wextra', '-Werror',
         '-Wl,--wrap=main,--wrap=malloc,--wrap=free', FIXTURE / 'observe_text_grants.c',
         *units, *archives, '-o', product])
    return product


def check(stage, work, leaks):
    work.mkdir()
    sdk = Path(shutil.copytree(stage, work / 'relocated SDK', symlinks=True))
    worker_sources = sdk / 'workers'
    if not (sdk / 'runtime_2/worker-probe/module.json').is_file():
        run(['php8.5', sdk / 'publish_worker_probe.php', '--activate'])
    if worker_sources.exists():
        worker_sources.rename(work / 'retired worker sources')
    app = work / 'consumer'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps(dict(name='text_grants', general_api=True,
                                                    entry='main.phs', sources=['main.phs', 'worker.phs'])))
    source = app / 'main.phs'
    worker = app / 'worker.phs'
    source.write_bytes((FIXTURE / 'text_grants.phs').read_bytes())
    original = (FIXTURE / 'text_grants_worker.phs').read_text()
    worker.write_text(original)
    observer = work / 'startup.so'
    run(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared',
         FIXTURE / 'reuse_observer.c', '-o', observer])
    for mode, flags, optimize in [('debug', [], '-O0'), ('release', ['--release'], '-O2')]:
        launch = [sdk / 'scpp', 'build', *flags, app]
        product = Path(run(launch).stdout.decode().strip())
        digest = hashlib.sha256(product.read_bytes()).digest()
        generated = app / '.scpp' / mode / 'compiler/generated'
        receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
        assert receipt['format'] == 'scpp-llvm-text-v1', receipt
        assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
        assert not any(receipt['adapters'].values()), receipt
        archives = installed_worker_links(sdk, receipt)
        libraries = re.findall(rb'NEEDED.*?\[(.*?)\]', run(['readelf', '-d', product]).stdout)
        assert libraries == [b'libc.so.6'], libraries
        observed = work / mode
        observed.mkdir()
        proof = observed_binary(observed, generated, receipt, archives, optimize)
        for wait in WAIT_POLICIES:
            for i, expected in enumerate(((0, SUCCESS, b''), (1, PRIOR, b'Segment bounds\n'),
                                          (1, PRIOR, b'Segment index\n'), (0, SUCCESS, b''),
                                          (0, SUCCESS + b'1|107|3800:3842\n38:3:0\n', b''))):
                verify(product, wait, i, expected)
            options = {'LD_PRELOAD': str(observer), 'SCPP_POOL_DENY_SECOND_START': '1'}
            if wait == 'sleep':
                options['SCPP_POOL_EXPECT_PARK'] = '1'
            denied = run([product, 'arg'], env={**options, 'SCPP_MT_WAIT': wait}, check=False)
            assert (denied.returncode, denied.stdout, denied.stderr) == (1, PRIOR, b'Segment bounds\n'), denied
            retry = run([product, 'arg', 'arg', 'arg'], env={**options, 'SCPP_MT_WAIT': wait}, check=False)
            assert (retry.returncode, retry.stdout) == (1, b'97:0|1:99|retry:3800:3842\n'), retry
            started = re.findall(rb'^started (\d+)$', retry.stderr, re.MULTILINE)
            joined = re.findall(rb'^joined (\d+)$', retry.stderr, re.MULTILINE)
            assert len(started) == 1 and joined == started, retry
            assert b'denied 2\n' in retry.stderr and b'thread constructor failed: Resource temporarily unavailable\n' in retry.stderr, retry
            assert (b'parked\n' in retry.stderr) == (wait == 'sleep'), retry
            options = {'ASAN_OPTIONS': f'detect_leaks={int(leaks)}:halt_on_error=1'}
            verify(proof, wait, 0, (0, SUCCESS, b'worker text allocations=1 free=1 delivery=1 denied=0\n'), **options)
            verify(proof, wait, 2, (1, PRIOR, b'Segment index\nworker text allocations=1 free=1 delivery=0 denied=0\n'), **options)
            verify(proof, wait, 0, (1, PRIOR, b'allocation_failed\nworker text allocations=1 free=0 delivery=0 denied=0\n'),
                   **options, SCPP_TEXT_PROOF_FAILURE='copy')
            verify(proof, wait, 0, (1, PRIOR, b'allocation_failed\nworker text allocations=1 free=1 delivery=1 denied=1\n'),
                   **options, SCPP_TEXT_PROOF_FAILURE='delivery')
            print(f'{mode}/{wait}: checked borrows and independent copy, late bounds/rebind, '
                  'partial startup retry, worker-copy and after-join delivery rollback', flush=True)
        for edited, message in (
            (original.replace('read_segment<string>', 'segment<string>', 1), b'Segment requires isolated inline elements'),
            (original.replace('$text = $values[0];', '$values[0] = "write"; $text = $values[0];'), b'read-only segment'),
            (original.replace('$text = $values[0];', '$values[0][1] = 9; $text = $values[0];'), b'Nested indexed write'),
            (original.replace('$text = $values[0];', '$text = "unrelated";'), b'MT safety: worker locals must be scalar'),
        ):
            worker.write_text(edited)
            rejected = run(launch, check=False)
            assert rejected.returncode == 1 and not rejected.stdout and message in rejected.stderr, rejected
            assert hashlib.sha256(product.read_bytes()).digest() == digest
        worker.write_text(original)
        recovered = Path(run(launch).stdout.decode().strip())
        assert hashlib.sha256(recovered.read_bytes()).digest() == digest
        (app / '.scpp' / mode).rename(observed / 'recovered cache')
        recovered.parent.rename(observed / 'recovered executable')
        fresh = Path(run(launch).stdout.decode().strip())
        assert hashlib.sha256(fresh.read_bytes()).digest() == digest
        verify(fresh, 'sleep', 0, (0, SUCCESS, b''))
        print(mode, 'rejected writes and unrelated worker text, warm recovery matched fresh build',
              'worker archive', archives[0].parent.name, archives[0].stem, flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--leaks', action='store_true', help='enable leak sanitizer when ptrace is permitted')
    options = parser.parse_args()
    check(options.stage.resolve(), options.work.resolve(), options.leaks)
