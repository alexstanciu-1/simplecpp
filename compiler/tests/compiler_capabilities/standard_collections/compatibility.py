"""On-demand, service-free integration checks of existing programs, using both emitters.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/compatibility.py WORK

Prepare WORK/sdk-{cpp,llvm} as in fields.py, with filesystem, IO, process,
JSON, regex, numeric and datetime enabled. Use --only NAME to narrow a replay.
The runner preserves its report and scratch trees in a new directory under WORK.
"""
import argparse
from concurrent.futures import ThreadPoolExecutor
import hashlib
import importlib.util
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

from run import ENV, FLAGS, ROOT, TARGETS

QOS = ROOT/'samples/php-developer-qos'
PILOTS = ROOT/'samples/single-file-pilots'
FIXTURES = ROOT/'compiler/tests/fixtures/lowered_ir'
# Explicit allowlist. The other walkthroughs require network or database services.
APPS = ('invoice-summary', 'link-report', 'form-preview', 'event-journal',
        'member-export', 'settings-patch', 'delivery-replay', 'catalog-view')
SOURCES = {'queue-report': ROOT/'examples/queue-report', 'python': ROOT/'compiler/examples/python'}
SOURCES['vector-recipe'] = ROOT/'compiler/examples/concrete_vector'
SOURCES.update((name, QOS/name) for name in APPS)
SOURCES.update((name, PILOTS/name) for name in ('stock-ledger', 'access-log', 'route-table'))
SOURCES.update((m + '_module', FIXTURES/(m + '_module'))
               for m in ('runtime', 'json', 'io', 'process', 'datetime', 'numeric', 'regex'))
spec = importlib.util.spec_from_file_location('qos_apps', QOS/'check_apps.py')
walkthroughs = importlib.util.module_from_spec(spec)
spec.loader.exec_module(walkthroughs)


def run_case(name, program, folder):
    folder.mkdir()
    if name in APPS:
        # Original drivers check status, binary output and on-disk effects.
        walkthroughs.apps[name](program, folder)
        return 'walkthrough'
    env = dict(ENV, TZ='UTC0', SCPP_CATEGORY11_EMPTY='', SCPP_CATEGORY11_VALUE='ok:é')
    env.pop('SCPP_CATEGORY11_ABSENT', None)

    def invoke(*args, status=0, stdin=b'', stderr=b'', expected=None):
        p = subprocess.run([program, *args], input=stdin, env=env, cwd=folder, capture_output=True, timeout=15)
        assert (p.returncode, p.stderr) == (status, stderr), (p.returncode, p.stdout[-250:], p.stderr[-250:])
        if expected is not None:
            assert p.stdout == expected, (p.stdout[-250:], expected[-250:])
        return p.stdout

    if name == 'vector-recipe':
        # Two independent publishers of the same type share one header.
        demand = ('Vector_Row', 'Row', 'row', 'row.hpp')
        output = invoke('Fixture', 'publish', 'request', 'left', *demand, 'request', 'right', *demand,
                        'publish', 'release', 'left', 'publish', 'release', 'right', 'publish')
        prefix = b'1\nunits/support/row.hpp\n'
        first, second = output[2:-2].split(prefix)[1:]
        length, body = first.split(b'\n', 1)
        assert output == b'0\n' + (prefix + first)*2 + b'0\n' and first == second
        assert int(length) == len(body) and b'Vector_Row' in body and b'#include <row.hpp>' in body
        return hashlib.sha256(output).hexdigest()
    if name == 'queue-report':
        invoke(status=2, expected=b'usage: queue-report SNAPSHOT\n')
        invoke('missing', status=1, expected=b'unable to read snapshot\n')
        return invoke(SOURCES[name]/'snapshot.txt', expected=(SOURCES[name]/'expected.txt').read_bytes()).hex()
    if SOURCES[name].parent == PILOTS:
        invoke(status=2)
        shutil.copyfile(SOURCES[name]/'input.txt', folder/'input.txt')
        return invoke(expected=(SOURCES[name]/'expected.txt').read_bytes()).hex()
    if name == 'runtime_module':
        invoke('cli', 'two words', '', 'é', expected='ok:é'.encode())
        (folder/'receipt.csv').write_bytes(b'A\0B')
        (folder/'receipt.link').symlink_to('receipt.csv')
        (folder/'large.bin').write_bytes(b'A\0B'*64)
        (folder/'listing').mkdir()
        for filename in ('z.txt', 'A.txt'):
            (folder/'listing'/filename).touch()
        (folder/'empty-listing').mkdir()
        output = invoke()
        assert (folder/'moved.bin').read_bytes() == b'A\0B'
        assert (folder/'new.csv').read_bytes() == b''
        assert all(not (folder/f).exists() for f in ('original.bin', 'duplicate.bin', 'other.bin', 'bookings'))
        return output.hex()
    if name == 'process_module':
        (folder/'fixture-php').symlink_to(shutil.which('php'))
        (folder/'worker.php').symlink_to(ROOT/'compiler/host/fragment_worker.php')
        return invoke(expected=b'A\0B|a b;*|problem|127').hex()
    if name == 'io_module':
        result = invoke(stdin=b'in', stderr=b'err', expected=b'in:A\0B')
        assert (folder/'receipt.bin').read_bytes() == b'A\0B\n"a,b",c\n'
        return result.hex()
    if name == 'json_module':
        return [invoke().hex(), invoke('publication', '{"id":[1,2],"empty":{}}').hex()]
    expected = {'datetime_module': b'86400:x:0:1:86400', 'python': b'',
                'regex_module': '🇷🇴|'.encode() + br'a\.b\/|2:3|ba' + b'\0ab|bX:2'}
    return invoke(expected=expected.get(name)).hex()


def prepare(name, source):
    if name == 'vector-recipe':
        # Same inputs as translated_vector_recipe.py. Generate before handing
        # the source tree to the isolated client, using the ordinary checkout.
        source.mkdir()
        (source/'module.json').write_text('{"general_api":true}')
        (source/'recipe.phs').write_bytes(subprocess.check_output(['php', SOURCES[name]/'publish.php'], env=ENV))
        shutil.copyfile(SOURCES[name]/'render.phs', source/'main.phs')
    else:
        shutil.copytree(SOURCES[name], source, ignore=shutil.ignore_patterns('module.sources.json'))


def inspect(base, name, cwd, sdk, target, stage_source, oracle, *, standard=False, independent=False):
    base.mkdir(parents=True)
    source = base/'app'
    stage_source(name, source)
    options = dict(cxx='clang++', flags=list(FLAGS), cache=str(base.parent/'cache'))
    if standard:
        if not independent and target == 'llvm':
            options['llvm_independent'] = False
    elif sdk:
        options['sdk'] = dict(root=str(sdk.parent), sha256=sdk.name)
    else:
        options['runtime_provider'] = 'native-reference'
        options['flags'] += ['-I', str(ROOT/'runtime/generated/public')]
    config = base/'toolchain.json'
    config.write_text(json.dumps(options))
    facts = (sdk or ROOT/'build/clang')/'native-layout/facts.json'
    command = ['php', 'compiler/main.php', 'build', source, facts, base/'gen', base/'bin', config]
    if not (standard and independent and target == 'llvm'):
        command.append('--ir-' + target)
    stage = 'build'
    try:
        proc = subprocess.run(command, cwd=cwd, env=ENV, capture_output=True, timeout=180)
        (base/'build.log').write_bytes(proc.stderr + proc.stdout)
        if proc.returncode:
            diagnostic = (proc.stderr or proc.stdout).decode(errors='replace')
            if not proc.stderr:
                try:
                    native = json.loads(proc.stdout).get('native', {})
                    diagnostic = native.get('stderr') or native.get('stdout') or diagnostic
                except json.JSONDecodeError:
                    pass
            errors = [line for line in diagnostic.splitlines() if 'undefined reference' in line or 'error:' in line]
            return ['build', ('\n'.join(errors) or diagnostic)[:1000]]
        report = json.loads(proc.stdout)
        manifest = json.loads(Path(report['manifest']).read_text())
        if standard and independent and target == 'llvm':
            assert manifest['format'] == 'scpp-llvm-text-v1' and not report['native']['cpp_objects']
            assert not manifest['bindings'] and not any(manifest['adapters'].values())
            assert not manifest['native_sources'] and not manifest['support_sources']
        if sdk:
            paths = [Path(p).resolve() for p in manifest['link_inputs']]
            assert paths and all(p.is_relative_to(sdk) for p in paths), paths
        stage = 'run'
        observation = oracle(name, base/'bin/program', base/'run')
        return ['pass', observation]
    except (AssertionError, OSError, ValueError, subprocess.TimeoutExpired) as exc:
        return [stage, str(exc)[:1000]]


def main(names=SOURCES, stage_source=prepare, oracle=run_case, description=__doc__):
    parser = argparse.ArgumentParser(description=description)
    parser.add_argument('work', type=Path)
    parser.add_argument('--only', action='append', choices=sorted(names))
    parser.add_argument('--provider', choices=TARGETS, action='append')
    parser.add_argument('--jobs', default=1, type=int, choices=range(1,5))
    args = parser.parse_args()
    if not __debug__:
        parser.error('Run with assertions enabled')
    trial = Path(tempfile.mkdtemp(prefix='compat-', dir=args.work)).resolve()
    print('Trial', trial, flush=True)
    consumer = trial/'isolated'
    for folder in ('compiler', 'tools/layout_probe', 'tools/api_generator/php'):
        shutil.copytree(ROOT/folder, consumer/folder, ignore=shutil.ignore_patterns('tests','examples','docs'))
    modes = [('production', ROOT, None)]
    for provider in args.provider or TARGETS:
        folder = args.work/('sdk-'+provider)
        pin = (folder/'current').read_text().strip()
        sdk = trial/'installed'/pin
        shutil.copytree(folder/pin, sdk)
        modes.append((provider, consumer, sdk))
    failures = 0
    with ThreadPoolExecutor(max_workers=args.jobs) as pool, (trial/'results.jsonl').open('w') as stream:
        for name in args.only or names:
            tasks = {mode+'-'+target: pool.submit(inspect, trial/(mode+'-'+target)/name, name, cwd, sdk, target,
                                                  stage_source, oracle)
                     for mode,cwd,sdk in modes for target in TARGETS}
            rows = {key: task.result() for key,task in tasks.items()}
            baseline = rows['production-cpp']
            passed = [key for key,row in rows.items() if baseline[0] == 'pass' and row == baseline]
            if len(passed) != len(rows):
                failures += 1
            print(json.dumps(dict(name=name, passed=passed, rows=rows)), file=stream, flush=True)
            print(name, len(passed), '/', len(rows), {k:v[0] for k,v in rows.items() if k not in passed}, flush=True)
    if failures:
        raise SystemExit(1)


if __name__ == '__main__':
    main()
