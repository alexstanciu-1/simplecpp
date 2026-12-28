"""Freeze independent source oracles and replay against either standalone installation."""
import argparse
from collections import Counter
import hashlib
import json
import os
from pathlib import Path
import re
import runpy
import subprocess
import sys
import tempfile

HERE = Path(__file__).resolve().parent
FIXTURES = HERE.parents[1]/'compiler/tests/compiler_capabilities'


def release_cases():
    """Preserve each grouped fixture's sources, dependencies and successful exit oracle."""
    reference = runpy.run_path(str(FIXTURES/'run.py'))
    for name in reference['FIXTURE_NAMES']:
        with tempfile.TemporaryDirectory() as work:
            manifest = reference['stage_fixture'](name, Path(work))
            module = json.loads(manifest.read_text())
            files = {f:(Path(work)/f).read_text() for f in module['sources']}
        yield dict(id='release.'+name, module=module, files=files,
                   out=reference['SUCCESS_OUTPUT'].get(name,b'').decode(), requires='full SDK')
    release = FIXTURES/'release'
    yield dict(id='release.arity', module=dict(name='app', entry='main.phs',sources=['records.phs','main.phs']),
               files={'main.phs': (release/'arity.phs').read_text(), 'records.phs':(release/'arity_records.phs').read_text()},
               out='last|payload|false|7|fifth|last', requires='generic-storage')


def ordinary_clients():
    """Unchanged success fixtures and exact outputs from standard_collections/{run,defaults,independent}.py."""
    from cases import example
    expected = dict(main='101ok',surface='050fallback19missabc1falseok',aliases='98',
                    names='4',hidden='1923',reference_snapshots='LLLLLLMMR',results='0',
                    defaults='ACCCNok',nested_defaults='message1ok',ref_defaults='SRok')
    for name in ('carriers','capture','frames','destructure','suspended_destructure',
                 'suspended_iteration','task_snapshots','callable_collections',
                 'grouped_growth','fresh','foreach','enum_cases'):
        expected[name]='ok'
    for name,out in expected.items():
        client = FIXTURES/'standard_collections'/(name+'.phs')
        yield example('sdk.'+name,'standard collections',client.read_text(),out,collections=True)


def generic_clients():
    """Keep entire generic modules and original manifests, including unavailable dependencies."""
    for name in ('composed_generics','generic_collections','shared_generics','shared_vectors',
                 'unified_collections','unified_generics','unified_records','unified_composition'):
        folder = FIXTURES/name
        module = json.loads((folder/'module.json').read_text())
        files = {path:(folder/path).read_text() for path in module['sources']}
        expected = 'ra18|4bee|x2|hello7hello|8world' if name == 'unified_records' else ''
        yield dict(id='module.'+name, module=module, files=files, collections=True,
                   out=expected, requires='generics and collections')


def freeze(path, standard=False, generics=False):
    from cases import cases
    rows = list(generic_clients()) if generics else list(ordinary_clients()) if standard else list(cases()) + list(release_cases())
    assert len({r['id'] for r in rows}) == len(rows)
    with path.open('x') as out:
        for row in rows:
            print(json.dumps(row, sort_keys=True), file=out)
    print(len(rows), 'cases', hashlib.sha256(path.read_bytes()).hexdigest())


def diagnostic(row, code, reason):
    """Report the first failing boundary. A later message must not mask a crash."""
    if code < 0 or re.search('Fatal error|Uncaught |Stack trace:|PHP Warning|PHP Notice', reason):
        return 'compiler-crash'
    if re.search('Clang failed|linker command failed|undefined reference to|LLVM ERROR:',reason,re.I):
        return 'native-build'
    first = reason.strip().partition('\n')[0]
    if row.get('reject') and row['reject'] in first:
        return 'expected-rejection'
    if re.search('Unavailable runtime service|Unavailable in the scalar bootstrap|unavailable in runtime_2',first,re.I):
        return 'service-denied'
    if re.search('Unavailable runtime specialization|Type does not accept arguments|Unknown or unsupported type:|'
                 'Unknown function:|requires module|dependency|provider|SDK|catalog',first,re.I):
        return 'publication'
    if re.search(r'Missing binary64 operation|unsupported (?:instruction|operation|composed \w+|.*lowering)|'
                 'lowering|runtime_2|LLVM',first,re.I):
        return 'implementation-gap'
    return 'source-diagnostic'


def build_command(row, site, directory, app, fields, launcher):
    php = os.getenv('PHP', 'php')
    if launcher:
        return [php, site/'scpp', 'build', app]
    config = directory/'config.json'
    options = dict(runtime_provider='runtime_2', cxx='clang', flags=['-O1'], cache=str(directory/'cache'))
    if row.get('collections', False):
        options['runtime_sources'] = ['collections','fields'] if fields else ['collections']
    config.write_text(json.dumps(options))
    return [php, site/'compiler/main.php', 'build', app, site/'compiler/metadata/linux-x86_64.json',
            directory/'gen', directory/'bin', config, '--ir-llvm']


def launcher_product(app, output):
    """Verify the public launcher selected only generated Runtime 2 IR."""
    products = output.decode(errors='replace').splitlines()
    if len(products) != 1:
        return None, 'The launcher did not report one executable'
    executable = Path(products[0])
    compiler_work = app/'.scpp/debug/compiler'
    generated = compiler_work/'generated'
    try:
        if not executable.is_file() or not executable.resolve().is_relative_to(compiler_work/'native/llvm-generations'):
            return None, 'The launcher executable is outside the LLVM build generations'
        manifest = json.loads((generated/'llvm-manifest.json').read_text())
        if manifest['format'] != 'scpp-llvm-text-v1':
            return None, 'Unexpected launcher LLVM manifest format'
        for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'):
            if manifest[key]:
                return None, f'The launcher selected {key}'
        if not manifest['sources']:
            return None, 'The launcher reported no LLVM sources'
        for filename in manifest['sources'].values():
            if Path(filename).name != filename or not filename.endswith('.ll'):
                return None, f'Unexpected generated source: {filename}'
            if hashlib.sha256((generated/filename).read_bytes()).hexdigest() != manifest['artifacts'][filename]:
                return None, f'Generated LLVM digest mismatch: {filename}'
    except (OSError, ValueError, KeyError, TypeError) as error:
        return None, f'Invalid launcher LLVM manifest: {error}'
    return executable, ''


def outcome(row, site, directory, fields=False, launcher=False):
    app = directory/'app'
    app.mkdir(parents=True)
    for name, source in row['files'].items():
        (app/name).write_text(source)
    (app/'module.json').write_text(json.dumps(row['module']))
    cmd = build_command(row, site, directory, app, fields, launcher)
    run = subprocess.run(cmd, cwd=site, capture_output=True, timeout=60)
    if run.returncode:
        reason = run.stderr.decode(errors='replace').replace(str(directory),'<case>').replace(str(site),'<site>')
        return diagnostic(row, run.returncode, reason), reason
    if row.get('reject'):
        return 'unexpected-admission',''
    if launcher:
        exe, reason = launcher_product(app, run.stdout)
        if exe is None:
            return 'native-dependency', reason.replace(str(directory), '<case>')
    else:
        report = json.loads(run.stdout)['native']
        if report['cpp_objects']:
            return 'native-dependency',str(report['cpp_objects'])
        exe = Path(report['executable'])
    deps = subprocess.check_output(['readelf','-d',exe],text=True)
    needed = re.findall(r'\(NEEDED\).*?\[(.*?)\]',deps)
    if needed != ['libc.so.6']:
        return 'native-dependency',str(needed)
    result = subprocess.run([exe], cwd=app, capture_output=True, timeout=5)
    got = result.returncode, result.stdout, result.stderr
    expected = row.get('code',0), row['out'].encode(), row.get('err','').encode()
    if got != expected:
        return 'runtime-crash' if result.returncode < 0 else 'wrong-result',repr((got,expected))
    return 'passed',''


def replay(args):
    site = args.site.resolve()
    rows = [json.loads(line) for line in args.matrix.read_text().splitlines()]
    selected = [r for r in rows if re.search(args.select,r['id'])]
    if not selected:
        sys.exit('No matching case')
    root = args.dest.resolve()
    root.mkdir(parents=True)
    counts = Counter()
    (root/'profile').write_text('launcher' if args.launcher else ('fields' if args.fields else 'default'))
    (root/'matrix.sha256').write_text(hashlib.sha256(args.matrix.read_bytes()).hexdigest())
    (root/'selected.json').write_text(json.dumps([row['id'] for row in selected]))
    with (root/'report.jsonl').open('x') as out:
        for row in selected:
            name = row['id']
            try:
                status,reason = outcome(row, site, root/name, args.fields, args.launcher)
            except subprocess.TimeoutExpired as e:
                status,reason = 'timeout',str(e)
            counts[status] += 1
            print(json.dumps(dict(id=name,status=status,reason=reason,requires=row['requires'])),file=out,flush=True)
            print(name,status,reason[:180].strip(),flush=True)
    print(counts)


def compare(paths):
    assert len({(p.parent/'matrix.sha256').read_text() for p in paths}) == 1, 'Different expectations'
    assert len({(p.parent/'profile').read_text() for p in paths}) == 1, 'Different runtime source selections'
    reports = []
    for path in paths:
        ids = json.loads((path.parent/'selected.json').read_text())
        rows = list(map(json.loads,path.read_text().splitlines()))
        if not ids or len(ids) != len(set(ids)) or ids != [r['id'] for r in rows]:
            sys.exit(f'Incomplete or duplicated observations in {path}')
        reports.append({r['id']:r['status'] for r in rows})
    before, after = reports
    assert before.keys() == after.keys()
    good = {'passed','expected-rejection'}
    for key in before:
        if before[key] != after[key]:
            print(key,before[key],'->',after[key])
    print('Baseline', Counter(before.values()), 'candidate',Counter(after.values()))
    if any((before[k] in good and after[k] != before[k]) or after[k] in
           {'compiler-crash','native-build','unexpected-admission','native-dependency','runtime-crash','wrong-result','timeout'}
           for k in after):
        sys.exit('Review required')


if __name__ == '__main__':
    if not __debug__:
        sys.exit('Qualification requires enabled assertions')
    parser = argparse.ArgumentParser(description=__doc__)
    modes = parser.add_subparsers(dest='mode',required=True)
    capture = modes.add_parser('freeze')
    capture.add_argument('matrix',type=Path)
    profiles = capture.add_mutually_exclusive_group()
    profiles.add_argument('--generics',action='store_true',help='Whole generic modules with original manifests')
    profiles.add_argument('--standard',action='store_true',help='Separate unchanged standard collection clients')
    run = modes.add_parser('run')
    for argument in ('matrix','site','dest'):
        run.add_argument(argument,type=Path)
    run.add_argument('--select',default='.')
    delivery = run.add_mutually_exclusive_group()
    delivery.add_argument('--fields', action='store_true', help='Separate supplemental profile for collection text functions')
    delivery.add_argument('--launcher', action='store_true', help='Use the stage’s public launcher and selected catalog')
    modes.add_parser('compare').add_argument('paths',nargs=2,type=Path)
    args = parser.parse_args()
    if args.mode == 'freeze':
        freeze(args.matrix,args.standard,args.generics)
    elif args.mode == 'run':
        replay(args)
    else:
        compare(args.paths)
