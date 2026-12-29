"""Run real workers through the isolated Runtime 2 authored pool qualifier."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile

FIXTURE = Path(__file__).resolve().parent
PROVIDER = FIXTURE.parents[1] / 'workers'
OUTPUT = b'0:10:20:30:40:|1:11:21:31:41:|2:12:22:32:42:|3:13:23:33:43:|reuse:99|stopped'


def run(args, *, check=True, **options):
    env = {**os.environ, "XDEBUG_MODE": "off", **options.pop("env", {})}
    result = subprocess.run(args, capture_output=True, timeout=15, env=env, **options)
    if check and result.returncode:
        raise RuntimeError(f'{args} failed with {result.returncode}: {result.stderr.decode()}')
    return result


def execution_trace(result):
    return dict(status=result.returncode, stdout=result.stdout.decode(), stderr=result.stderr.decode())


def installed_worker_links(stage, manifest):
    runtime = stage / 'runtime_2'
    catalog = json.loads((runtime / 'module.json').read_bytes())
    modules = ['worker-probe']
    if 'fields' in catalog.get('defaults', []):
        modules.append('fields')
    expected = []
    for name in modules:
        assert catalog['modules'][name] == name, catalog
        package = runtime / name
        publication = json.loads((package / 'module.json').read_bytes())['publication']
        generation = package / publication
        interface = (generation / 'interface.json').read_bytes()
        assert hashlib.sha256(interface).hexdigest() == publication
        archives = [generation / (digest + '.a') for digest in json.loads(interface)['archives']]
        assert archives and (name != 'worker-probe' or len(archives) == 1), archives
        for path in archives:
            assert hashlib.sha256(path.read_bytes()).hexdigest() == path.stem, path
        expected.extend(archives)
    assert list(map(Path, manifest['link_inputs'])) == expected, manifest
    return expected


def emit(stage, work):
    app = work / 'app'
    app.mkdir()
    module = json.loads((FIXTURE / 'module.json').read_text())
    for name in module['sources']:
        local = FIXTURE / name
        shutil.copyfile(local if local.exists() else PROVIDER / name, app / name)
    shutil.copyfile(FIXTURE / 'module.json', app / 'module.json')
    run(['php8.5', stage / 'scpp', 'build', app])
    generated = app / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    assert not any(manifest[k] for k in ('support_sources', 'native_sources', 'helper_calls', 'link_inputs', 'bindings'))
    files = {Path(key).name: generated / value for key, value in manifest['sources'].items()}
    assert len(files) == len(manifest['sources'])
    for filename in files.values():
        ir = filename.read_bytes()
        assert hashlib.sha256(ir).hexdigest() == manifest['artifacts'][filename.name]
        assert b'__cxa_' not in ir and b'landingpad' not in ir
    glue = work / 'bridge.ll'
    glue.write_bytes(run(['php8.5', FIXTURE / 'emit_bridge.php', stage,
                          files['main.phs'], files['pool_loop.phs'], files['pool_host.phs']]).stdout)
    symbols = re.findall(rb'define hidden [^\n]+ @__wrap_([^\(]+)\(', glue.read_bytes())
    assert len(symbols) == 15 and len(set(symbols)) == 15
    return [*files.values(), glue], [symbol.decode() for symbol in symbols]


def instrument(unit, work, sanitizer):
    attribute = b'sanitize_address' if sanitizer == 'address' else b'sanitize_thread'
    ir = unit.read_bytes()
    result, count = re.subn(rb'^(define [^\n]*?\)(?: [\w.]+)*) \{', rb'\1 ' + attribute + b' {', ir, flags=re.MULTILINE)
    assert count == len(re.findall(rb'^define ', ir, flags=re.MULTILINE))
    target = work / ('checked-' + unit.name)
    target.write_bytes(result)
    return target


COUNTS = re.compile(rb'attempts=(\d+) started=(\d+) joined=(\d+) parks=(\d+) '
                    rb'alloc_before_start=(\d+) alloc_before_growth=(\d+)\n')


def verify(exe, sanitizer):
    closure = re.findall(rb'NEEDED.*?\[(.*?)\]', run(['readelf', '-d', exe]).stdout)
    assert b'libc.so.6' in closure and not any(b'libstdc++' in d or b'libc++' in d for d in closure), closure
    if not sanitizer:
        assert closure == [b'libc.so.6'], closure
    initial_preparation = growth_preparation = 0
    for argc in range(8):
        result = run([exe, *['arg'] * argc], check=False)
        expected = (OUTPUT if argc < 2 else b'retry|' + OUTPUT if argc < 4
                    else b'partial' if argc < 6 else b'drained|stopped')
        assert (result.returncode, result.stdout) == (0, expected), (argc, result)
        counts = COUNTS.fullmatch(result.stderr)
        assert counts, result.stderr
        attempts, started, joined, parks, prepared_allocations, growth = map(int, counts.groups())
        assert (attempts, started, joined) == ((5, 5, 5) if argc < 2 or argc >= 6 else (6, 5, 5) if argc < 4 else (2, 1, 1))
        assert (parks == 0) == bool(argc % 2) and prepared_allocations >= 6
        if argc == 0:
            initial_preparation, growth_preparation = prepared_allocations, growth
            assert growth_preparation > initial_preparation
        print(f'mode={argc + 1} {result.stdout.decode()} {result.stderr.decode().strip()}')
    for fault in range(1, growth_preparation + 1):
        result = run([exe], check=False, env={'SCPP_WORKER_PROOF_FAIL_ALLOCATION': str(fault)})
        error, _, events = result.stderr.partition(b'\n')
        assert (result.returncode, result.stdout, error) == (1, b'', b'allocation_failed'), result
        counts = COUNTS.fullmatch(events)
        assert counts, result.stderr
        attempts, started, joined, parks, first, growth = map(int, counts.groups())
        expected_live = 0 if fault <= initial_preparation else 2
        assert (attempts, started, joined) == (expected_live,) * 3 and growth == 0, events
        assert (parks == 0) == (expected_live == 0)
        print(f'preparation allocation {fault}: {started} earlier workers joined, 0 new starts')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('--sanitize', choices=('address', 'thread'))
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-workers-threaded-') as name:
        work = Path(name)
        units, symbols = emit(args.stage.resolve(), work)
        flags = []
        if args.sanitize:
            units = [instrument(unit, work, args.sanitize) for unit in units]
            flags = [f'-fsanitize={args.sanitize}', '-g', '-fno-omit-frame-pointer']
        wrapped = [*symbols, 'main', 'malloc', 'pthread_create', 'pthread_join', 'pthread_cond_wait']
        wrappers = [f'-Wl,--wrap={symbol}' for symbol in wrapped]
        exe = work / 'worker-proof'
        run([os.environ.get('CLANG', 'clang'), '-O1' if flags else '-O2', '-Wno-override-module',
             *flags, *units, FIXTURE / 'observe.c', *wrappers, '-o', exe])
        verify(exe, args.sanitize)


if __name__ == '__main__':
    main()
