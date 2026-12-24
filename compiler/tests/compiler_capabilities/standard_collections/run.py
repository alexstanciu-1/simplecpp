"""On-demand G1/G2 gate. Run from the repository root with a fresh scratch path.

    python3 compiler/tests/compiler_capabilities/standard_collections/run.py OUT --sanitize

The application compiler sees an isolated copy of the compiler and pinned SDK.
Use --reuse to retest the compiler against unchanged provider publications.
"""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile

ROOT = Path.cwd()
TESTS = Path(__file__).resolve().parent
RUNTIME = ROOT / 'runtime_next/string'
FLAGS = ['-std=c++23', '-stdlib=libc++', '-O1']
CHECK = ['-fsanitize=address,undefined', '-fno-sanitize-recover=all']
TARGETS = ('cpp', 'llvm')
ENV = {key: value for key, value in os.environ.items()
       if not key.startswith('SCPP_') and key != 'SANITIZE'}
ENV.update(XDEBUG_MODE='off', ASAN_OPTIONS='detect_leaks=1')
OPERATIONS = {
    'RuntimeVector': 'size capacity compact has reserve append at replace clear resize remove',
    'RuntimeHash': 'size key_at value_at position has at reserve replace insert_initial put remove clear',
}


def run(*cmd, cwd=ROOT, status=0, env=ENV):
    proc = subprocess.run(cmd, cwd=cwd, env=env, capture_output=True, text=True)
    if proc.returncode != status:
        raise RuntimeError((cmd, proc.returncode, proc.stdout[-2000:], proc.stderr[-2000:]))
    return proc


def execute(program, expected, failure=False):
    result = run(program, cwd=program.parent, status=1 if failure else 0)
    actual = (result.stdout, result.stderr)
    wanted = ('', expected + '\n') if failure else (expected, '')
    if actual != wanted:
        raise AssertionError((program, actual, wanted))


def package(work, mode, sanitize, reuse):
    out = work / (mode + ('-san' if sanitize else '-release'))
    if reuse and (out / "current").is_file():
        return out / (out / 'current').read_text().strip()
    env = dict(ENV, SANITIZE='1') if sanitize else ENV
    proc = run('php', RUNTIME / 'package.php', 'publish-collections', out, mode,
               RUNTIME / 'src', RUNTIME / 'provider.json', env=env)
    return Path(proc.stdout.strip())


def archive_symbols(pkg):
    path = pkg / 'collections'
    folder = path / json.loads((path / 'module.json').read_text())['publication']
    records = json.loads((folder / 'interface.json').read_text())['records']
    expected = {}
    for family, members in OPERATIONS.items():
        methods = records[family]['methods']
        assert set(methods) == set(members.split()), methods
        expected.update({method['symbol']: f'{family}::{name}' for name, method in methods.items()})
    symbols = run('nm', '-g', '--defined-only', *folder.glob('*.a')).stdout
    defined = re.findall(r'\bT (scpp_g_\w+)$', symbols, re.M)
    assert len(expected) == 23 and all(defined.count(name) == 1 for name in expected)
    assert len(defined) == 26 and len(set(defined)) == 26, defined
    return expected


def counts(out, expected, scale=None):
    text = '\n'.join(file.read_text() for file in (out / 'gen').rglob('*')
                     if file.suffix in ('.cpp', '.ll'))
    sites = re.findall(r'^[ \t]*(?:(?:invoke|call) void @)?(scpp_g_\w+)\(', text, re.M)
    calls = [expected[name] for name in sites if name in expected]
    assert calls, f'No shared provider call in {out}'
    # A C++ parameter can name a concrete applied record. Inspect function
    # identities rather than matching the entire demangled signature.
    nm = run('nm', '-C', '--defined-only', out / 'bin/program').stdout
    concrete = re.findall(r'\b[TtW] [^()\n]*fn_Q_\w*(?:RuntimeVector|RuntimeHash)\w*', nm)
    assert not concrete, concrete
    if out.name.endswith('-main'):
        required = {'RuntimeVector::at': 13, 'RuntimeVector::append': 8, 'RuntimeVector::replace': 4,
                    'RuntimeHash::at': 10, 'RuntimeHash::put': 8, 'RuntimeHash::clear': 1}
        assert Counter(calls) == required, Counter(calls)
        assert {'scpp_g_copy_value', 'scpp_g_forward'} <= set(sites), sites
    if out.name.endswith('-surface'):
        # Eight presence-only observations must never acquire a payload.
        expected_sites = {'RuntimeHash::position': 18, 'RuntimeHash::value_at': 10,
                          'RuntimeHash::has': 4, 'RuntimeVector::compact': 3, 'RuntimeVector::append': 14}
        assert all(calls.count(name) == n for name, n in expected_sites.items()), Counter(calls)
    if out.name.endswith('-forward'):
        # These are user-authored free functions. Their specialization is a
        # separate observation from specialization of the provider methods.
        local = set(re.findall(r'\bfn_Q_0__internal_7_generic_internal_\d+_\w+', text))
        shared = set(sites) - set(expected)
        print(out.name, 'provider sites', len(calls), 'local generic bodies',
              len(shared), 'shared,', len(local), 'concrete', flush=True)
    if scale is not None:
        layouts = re.findall(r'^@g_buffer_r_Scale\d+ = private constant|'
                             r'^static constexpr scpp_generic::range_value g_element_r_Scale\d+', text, re.M)
        hooks = re.findall(r'^(?:static void (?:acquire|release|copy|drop)_r_Scale|'
                           r'define internal void @g\.(?:copy|drop)\.r_Scale)', text, re.M)
        assert len(layouts) == scale and not hooks, (layouts, hooks)
        assert len(set(calls)) == 4 and len(calls) == 4 * scale, calls
        print(out.name, 'layouts', len(layouts), 'typed hooks', len(hooks), 'sites', len(calls))


class Client:
    def __init__(self, base, consumer, pkg, target):
        self.target = target
        self.consumer = consumer
        self.app = consumer / 'app'
        self.pkg = pkg
        self.name = f'{base.name}-{target}'
        self.config = base / 'toolchain.json'
        self.config.write_text(json.dumps(dict(cxx='clang++', flags=FLAGS, cache=str(base / 'cache'),
                                                sdk=dict(root=str(pkg.parent), sha256=pkg.name))))
        self.base = base

    def build(self, label, source, alias=False, error=None, suffix='phs', modules=(), helpers=()):
        out = self.base / f'{self.name}-{label}'
        entry = 'main.' + suffix
        manifest = dict(name='app', general_api=True, sources=[entry, *[name for name, _ in helpers]])
        if alias:
            manifest['dependencies'] = dict(collections=dict(path=os.path.relpath(self.pkg / 'collections', self.app)))
        if modules:
            manifest.setdefault('dependencies', {})['runtime'] = dict(modules=modules)
        for name, text in [('module.json', json.dumps(manifest)), (entry, source), *helpers]:
            file = self.app / name
            if not file.exists() or file.read_text() != text:
                file.write_text(text)
        result = run('php', 'compiler/main.php', 'build', self.app, self.pkg / 'native-layout/facts.json',
                     out / 'gen', out / 'bin', self.config, '--ir-' + self.target,
                     cwd=self.consumer, status=1 if error else 0)
        if error:
            if not re.search(error, result.stderr, re.I) or 'Fatal error' in result.stderr:
                raise AssertionError((label, result.stderr))
            return
        report = json.loads(result.stdout)
        bundle = json.loads(Path(report['manifest']).read_text())
        paths = [Path(p).resolve() for p in bundle['link_inputs']]
        assert paths and all(p.is_relative_to(self.pkg) for p in paths), paths
        assert any(p.is_relative_to(self.pkg / 'collections') for p in paths), paths
        assert len(paths) == len(set(paths)), paths
        return out, report, paths

    def check(self, label, source, expected, *, alias=False, failure=False):
        out, report, paths = self.build(label, source, alias)
        execute(out / 'bin/program', expected, failure)
        return out, report, paths

    def incremental(self, source, expected):
        out, _, paths = self.check('main', source, expected)

        def stamps():
            objects = list((out / 'bin').rglob('*.o'))
            assert objects
            return {p: p.stat().st_mtime_ns for p in objects + [out / 'bin/program']}

        prior = stamps()
        _, report, _ = self.check('main', source, expected)
        assert not report['rebuilt'] and not report['native'].get('linked') and prior == stamps(), report
        changed = source.replace('public int $id; public string $text;', 'public string $text; public int $id;')
        assert changed != source
        self.check('main', changed, expected)
        self.check('clean', changed, expected)
        self.check('main', source, expected)
        return out, paths

    def sanitize(self, out, paths, sanitized, expected, *, failure=False):
        execute(self.instrument(out, paths, sanitized), expected, failure=failure)
        print(self.name, 'sanitized', flush=True)

    def instrument(self, out, paths, sanitized, *, extra_units=(), extra_sources=()):
        staging = out / 'instrument'
        staging.mkdir()
        sources = list((out / 'gen').rglob('*.cpp'))
        units = list((out / 'gen').glob('*.ll'))
        sources.extend(extra_sources)
        units.extend(extra_units)
        provider = json.loads((sanitized / 'interface.json').read_text())['backend']
        if provider == 'llvm':
            # Instrument the actual provider definition units as well. Linking
            # them first prevents the archive from supplying unchecked copies.
            provider_ir = list((sanitized.parent / 'work/collections/library-llvm').glob('*.ll'))
            if (sanitized / 'runtime-fields').exists():
                field_ir = list((sanitized.parent / 'work/fields/library-llvm').glob('*.ll'))
                assert field_ir
                provider_ir.extend(field_ir)
            assert provider_ir
            units.extend(provider_ir)
        if self.target == 'llvm':
            assert list((out / 'gen').glob('*.ll'))
        for i, unit in enumerate(units):
            patched = staging / f'{i}.ll'
            patched.write_text(re.sub(r'^define (.*?)( personality| \{)', r'define \1 sanitize_address\2',
                                      unit.read_text(), flags=re.M))
            sources.append(patched)
        libraries = []
        for path in paths:
            package = path.relative_to(self.pkg).parts[0]
            if package in ('collections', 'runtime-fields'):
                if not any(p.is_relative_to(sanitized / package) for p in libraries):
                    pin = json.loads((sanitized / package / 'module.json').read_text())['publication']
                    libraries.extend(sorted((sanitized / package / pin).glob('*.a')))
            else:
                libraries.append(sanitized / path.relative_to(self.pkg))
        if self.target == 'llvm':
            libraries.append(sanitized / 'libscpp_llvm_support.a')
            if (sanitized / 'independent.a').is_file():
                libraries.append(sanitized / 'independent.a')
        run('clang++', *FLAGS, *CHECK, '-Wno-override-module', '-I', sanitized, '-I', out / 'gen',
            *sources, '-Wl,--start-group', *dict.fromkeys(libraries), '-Wl,--end-group',
            '-o', staging / 'program', cwd=self.consumer)
        return staging / 'program'


def observation_edits(client, symbols):
    """Check that changing the body withdraws the projection and recovery restores it."""
    at = next(symbol for symbol, method in symbols.items() if method == 'RuntimeVector::at')
    for flavor, prefix, mutation in [
        ('cpp', 'vector<string> v=["a"]; int n=0;', 'v->clear();'),
        ('js', 'let v:vector<string> = ["a"]; let n:int=0;', 'v.clear();'),
        ('py', 'v: vector<string> = ["a"]\nn: int = 0\n', 'v.clear()\n    '),
    ]:
        body = ('for word in v:\n    @if word == "a":\n        n += 1\nif n != 1:\n    return 1\nreturn 0\n' if flavor == 'py'
                else 'foreach(v as word){@if(word=="a"){n+=1;}} echo n;return 0;')
        label = 'observation-' + flavor
        read = prefix + body.replace('@', '')
        changed = prefix + body.replace('@', mutation)
        for case, source in [(label, read), (label, changed), (label+'-clean', changed),
                             (label, None), (label, read), (label+'-fresh', read)]:
            if source is None:
                client.build(case, read.replace('word ==', 'missing ==').replace('word==', 'missing=='),
                             error='missing', suffix=flavor)
                continue
            out, _, _ = client.build(case, source, suffix=flavor)
            execute(out / 'bin/program', '' if flavor == 'py' else '1')
            text = '\n'.join(p.read_text() for p in (out / 'gen').rglob('*') if p.suffix in ('.cpp', '.ll'))
            access = re.search(r'^[ \t]*(?:(?:invoke|call) void @)?' + re.escape(at) + r'\(', text, re.M)
            assert bool(access) == (source == changed), (case, source)
        print(client.name, flavor, 'observation edit and recovery passed', flush=True)


def fresh_edits(client):
    """Compare prepared delivery against clean builds before and after a receiver-dependent edit."""
    package = json.loads((client.pkg / 'interface.json').read_text())
    projection = package['collections']['requirements']['vector']['projection']
    fresh = (TESTS / 'fresh.phs').read_text()
    changed = fresh.replace('($text, 25, 1)', '($fields[0], 25, 1)')
    for label, code in [('fresh', changed), ('fresh-clean', changed), ('fresh', fresh)]:
        out, _, _ = client.check(label, code, 'ok')
        text = '\n'.join(p.read_text() for p in (out / 'gen').rglob('*') if p.suffix in ('.cpp', '.ll'))
        # Count one fallback block per eligible site. The indexed source always stays owned.
        blocks = re.findall(r'^[ \t]*(?:\[\[maybe_unused\]\] )?ordinary_append[0-9]+:', text, re.M)
        expected = (4 if code == fresh else 3) if projection.get('fresh_append') else 0
        assert len(blocks) == expected, (label, blocks)


def check_unwinding(case, program):
    bounds = 'sequence_index_out_of_range'
    modes = {
        'capture': [('first', bounds), ('okanother long string requiring heap allocation'
                                         'long string requiring heap allocation', bounds)],
        'destructure': [('12:2:3', 'hash_missing_key')],
        'suspended_destructure': [('1', bounds)],
    }
    for count, (trace, diagnostic) in enumerate(modes.get(case, ()), 1):
        p = run(program, *(['x'] * count), status=1)
        assert (p.stdout, p.stderr) == (trace, diagnostic + '\n'), (case, count, p)


def exercise(client, symbols, sanitized):
    source = (TESTS / 'main.phs').read_text()
    out, paths = client.incremental(source, '101ok')
    counts(out, symbols)
    print(client.name, 'standard names, six shapes, no-op and layout edit passed', flush=True)
    if sanitized:
        client.sanitize(out, paths, sanitized, '101ok')
    for case in ('carriers', 'capture', 'frames', 'destructure', 'suspended_destructure', 'suspended_iteration', 'task_snapshots', 'callable_collections'):
        carrier, _, links = client.check(case, (TESTS / f'{case}.phs').read_text(), 'ok')
        check_unwinding(case, carrier/'bin/program')
        if sanitized:
            checked = client.instrument(carrier, links, sanitized)
            execute(checked, 'ok')
            check_unwinding(case, checked)
    client.build('record-callback', 'struct R {public int $x;} $op function<int(R)>=fn($r)=>$r->x;',
                 error='Unsupported callback signature component')
    for denied in [
        '$v ?vector<bool> = null;',
        '$h ?hash<string,int> = null;',
        'function f():result<vector<int>> { $v vector<int> = []; return $v; }',
        'function f():result<hash<int,string>> { $h hash<int,string> = []; return $h; }',
        'function f():result<?vector<string>> { return null; }',
    ]:
        client.build('unpublished-carrier', denied + ' return 0;', error='Unavailable runtime specialization')
    for denied, message in [
        ('async function task(vector<int> &$v):int {return 1;}', 'owned by-value'),
        ('async function task(?vector<int> &$v):int {return 1;}', 'by-value parameter'),
        ('async function task(buffer<int> $v):int {return 1;}', 'owned by-value'),
        ('struct R {public int $x;} async function task(?R $r):int {return 1;}', 'owned by-value'),
    ]:
        client.build('task-denial', denied + ' return 0;', error=message)
    surface = (TESTS / 'surface.phs').read_text()
    output = '050fallback19missabc1falseok'
    bundle, _, links = client.check('surface', surface, output)
    counts(bundle, symbols)
    if sanitized:
        client.sanitize(bundle, links, sanitized, output)
    for label, code, expected, failure in [
        ('grouped-growth', (TESTS / 'grouped_growth.phs').read_text(), 'ok', False),
        ('reference-snapshots', (TESTS / 'reference_snapshots.phs').read_text(), 'LLLLLLMMR', False),
        ('results', (TESTS / 'results.phs').read_text(), '0', False),
        ('fresh', (TESTS / 'fresh.phs').read_text(), 'ok', False),
        ('foreach', (TESTS / 'foreach.phs').read_text(), 'ok', False),
        ('foreach-bounds', '$v vector<string> = ["abcdefghijklmnopqrstuvwxyz"]; '
         'foreach ($v as $word) {$bad = (int)$word[strlen($word)];}', 'sequence_index_out_of_range', True),
    ]:
        bundle, _, links = client.check(label, code, expected, failure=failure)
        if sanitized:
            client.sanitize(bundle, links, sanitized, expected, failure=failure)
    if client.name in ('cpp-cpp', 'llvm-llvm'):
        for bad, diagnostic in [
            ('$v vector<int>=[2]; ["k"=>$x]=$v;', 'Vector index requires int64'),
            ('$v vector<int>=[2]; [$x,0=>$y]=$v;', 'Cannot mix keyed and positional'),
            ('$h hash<int,string>=["z"=>2]; [$x]=$h;', 'Hash key requires string'),
            ("$h hash<int,int>=[1=>2]; echo \"{$h['k']}\";", 'Hash key requires int64'),
            ('[$x,$y]="abc";', 'requires an indexed collection'),
        ]:
            client.build('destructure-error', bad + ' return 0;', error=diagnostic)
        # A standard collection has emptiness and count, even when its physical provider is a record.
        for denied in [
            '$v vector<int>=[]; if ($v) {echo 1;}',
            '$h hash<int,string>=["key"=>0]; echo !$h;',
            '$v ?vector<string>=["x"]; echo $v ? 1 : 0;',
            '$h ?hash<string,string>=[]; echo false && $h;',
            *[f'function make():{kind}<vector<string>>{{ $v vector<string>=[]; return $v; }} if(make()){{echo 1;}}'
              for kind in ('result', 'result_or_false', 'result_or_bool')],
        ]:
            client.build('collection-truth', denied + ' return 0;', error='Unsupported condition type: (vector|hash)')
        client.check('record-truth', 'struct Row {public int $x;} $r Row; $v vector<int>=[]; '
                     'if ($r && empty($v)) {echo "ok";}', 'ok')
        fresh_edits(client)
        observation_edits(client, symbols)
        read = ('$v vector<string> = ["abcdefghijklmnopqrstuvwxyz"]; $n=0; '
                'foreach ($v as $word) { $n+=strlen($word); } echo $n;')
        changed = read.replace('$n+=', '$v->clear(); $n+=')
        client.check('observe', read, '26')
        client.check('observe', changed, '26')
        client.check('observe-clean', changed, '26')
        client.build('observe', read.replace('strlen($word)', 'missing($word)'), error='missing')
        client.check('observe', read, '26')
        client.check('observe-clean-read', read, '26')
        client.build('consume-loop', read.replace('$n+=strlen($word)', '$tmp=move($word)'),
                     error='Move requires an unborrowed')
    for flavor, code in [
        ('cpp', 'vector<int> v=[1,2];v->compact();hash<int,int> h=[1=>2];h[]=v[1];echo h[2];return 0;'),
        ('js', 'let v:vector<int> = [1,2];v.compact();let h:hash<int,int> = [1=>2];h[]=v[1];echo h[2];return 0;'),
    ]:
        app, _, _ = client.build('flavor-' + flavor, code, suffix=flavor)
        execute(app / 'bin/program', '2')
    client.check('names', (TESTS / 'names.phs').read_text(), '4')
    # Optional copied lookup for this nested payload is published with regex.
    nested = ('$groups hash<vector<string>,string> = ["k"=>["a"]]; $group=hash_find($groups,"k"); '
              '$groups->clear(); if (!isset($group)) {return 1;} echo $group[0];')
    published = (client.consumer / 'compiler/generated/types/hashes.php').read_text()
    if 'class type_hash_vector_string_string ' in published:
        client.check('nested-find', nested, 'a')
    else:
        client.build('nested-find', nested, error='published optional lookup')
    client.check('indices', '$i ?int = 1; $v vector<int> = [2,3]; $v[$i]=5; echo $v[$i]; '
                 '$h hash<int,int> = [$i=>8]; echo $h[$i] ?? 2; $h[$i]=10; echo $h[(int)1.0];', '5810')
    client.check('hidden', (TESTS / 'hidden.phs').read_text(), '1923')
    client.check('alias', (TESTS / 'aliases.phs').read_text(), '98', alias=True)
    # Private spellings must disappear when the dependency is removed,
    # even with the previous successful build's caches still present.
    for name in ('RuntimeVector<int>', 'RuntimeHash<int,string>'):
        client.build('alias', f'$x {name};', error='unknown|unresolved|unavailable|not found|does not accept arguments')
    client.check('alias', (TESTS / 'aliases.phs').read_text(), '98', alias=True)
    for code, error in [
        ("namespace Client { use RuntimeVector as Leaked; echo 3; }", "unknown .*import"),
        ('$v vector<int> = []; $v->append(1);', 'Unknown method vector'),
        ('$h hash<int,int> = []; echo $h->position(0);', 'Unknown method hash'),
        ('$h hash<int,int> = []; $h->insert_initial(1,2);', 'Unknown method hash'),
        ('$h hash<int,string> = []; $h[]=1;', 'appendable'),
        ('$v vector<int> = [1=>2];', 'Invalid initializer'),
        ('$h hash<int,int> = []; $bad=hash_find($h,1.5);', 'requires int64'),
        ('$h hash<int,int> = []; $h[1.5]=7;', 'Hash key requires int64'),
        ('$h hash<int,int> = []; echo $h[1.5];', 'Hash key requires int64'),
        ('$h hash<int,int> = []; echo $h[1.5] ?? 2;', 'Hash key requires int64'),
        ('$h hash<int,int> = []; echo isset($h[1.5]);', 'Hash key requires int64'),
        ('$v vector<int> = []; echo $v[1.5];', 'Vector index requires int64'),
        ('$v vector<int> = []; $v[1.5]=2;', 'Vector index requires int64'),
        ('struct P {public int $x;} $h hash<P,int> = []; $bad=hash_find($h,1);', 'published optional lookup'),
        ('$bad hash<int,float> = [];', 'HashKey'),
        ('struct Token {public int $id;} $bad vector<unique<Token>> = [];', 'Element|move-only'),
        ('function deny(const vector<int> &$x):void {$x[]=1;}', 'read-only|writable'),
        ('function deny(const hash<int,string> &$x):void {$x["k"]=1;}', 'read-only|writable'),
        ('$v vector<int> = []; $v->items->clear();', 'private|visibility|inaccessible'),
    ]:
        client.build('denied', code, error=error)
    for code, error in [
        ('$h hash<int,string> = []; echo $h["absent"];', 'hash_missing_key'),
        ('$v vector<int> = []; echo $v[-1];', 'sequence_index_out_of_range'),
        ('$i ?int = null; $v vector<int> = [2,3]; echo $v[$i];', 'carrier_no_value'),
        ('$v vector<int> = []; $v->compact(-1);', 'negative_vector_capacity'),
        ('$v vector<int> = []; $v->resize(-1,4);', 'negative_vector_size'),
        ('$h hash<int,int> = []; $h->reserve(-1);', 'hash_reserve_size_limit'),
        ('$h hash<int,int> = [9223372036854775807=>1]; $h[]=2;', 'hash_append_key_overflow'),
    ]:
        failed, _, links = client.check('failure', code, error, failure=True)
        if sanitized and error == 'carrier_no_value':
            client.sanitize(failed, links, sanitized, error, failure=True)
    print(client.name, 'aliases, checked failures and diagnostics passed', flush=True)
    # Reuse the E/F independent layouts and expected outcomes verbatim. Change
    # only type spellings, leaving all operations and assertions untouched.
    for level in ('depth', '1', '4', '8'):
        run('php', TESTS.parent / 'runtime_collections/model.php', client.app, level)
        src = (client.app / 'main.phs').read_text().replace('RuntimeVector', 'vector').replace('RuntimeHash', 'hash')
        expected = (client.app / 'expected').read_text()
        scaled, _, _ = client.check(level, src, expected)
        counts(scaled, symbols, None if level == 'depth' else int(level))
    forward, _, _ = client.check('forward', (TESTS / 'forward.phs').read_text(), '123')
    counts(forward, symbols)
    print(client.name, 'depth, scaling and generic body forwarding passed', flush=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('out', type=Path)
    parser.add_argument('--reuse', action='store_true')
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    work = args.out.resolve()
    work.mkdir(parents=True, exist_ok=args.reuse)
    trial = Path(tempfile.mkdtemp(dir=work))
    print('Isolated client', trial, flush=True)
    consumer = trial / 'consumer'
    shutil.copytree(ROOT / 'compiler', consumer / 'compiler', ignore=shutil.ignore_patterns('tests', 'examples', 'docs'))
    for src in ('tools/layout_probe', 'tools/api_generator/php'):
        shutil.copytree(ROOT / src, consumer / src)
    (consumer / 'app').mkdir()
    for mode in TARGETS:
        published = package(work, mode, False, args.reuse)
        run('php', TESTS / 'observation.php', published.parent, trial / ('proof-' + mode))
        pkg = trial / 'installed' / published.name
        shutil.copytree(published, pkg)
        assert not list(pkg.rglob('*.phs'))
        symbols = archive_symbols(pkg)
        print(mode, '23 provider methods, 3 private helpers', flush=True)
        sanitized = package(work, mode, True, args.reuse) if args.sanitize else None
        base = trial / mode
        base.mkdir()
        for target in TARGETS:
            exercise(Client(base, consumer, pkg, target), symbols, sanitized)


if __name__ == '__main__':
    main()
