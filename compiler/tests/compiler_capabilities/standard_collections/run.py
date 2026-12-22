"""On-demand G1 gate. Run from the repository root with a fresh scratch path.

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
    'RuntimeVector': 'size capacity has reserve append at replace clear resize remove',
    'RuntimeHash': 'size key_at value_at has at reserve put remove clear',
}


def run(*cmd, cwd=ROOT, status=0, env=ENV):
    proc = subprocess.run(cmd, cwd=cwd, env=env, capture_output=True, text=True)
    if proc.returncode != status:
        raise RuntimeError((cmd, proc.returncode, proc.stdout[-2000:], proc.stderr[-2000:]))
    return proc


def execute(program, expected, failure=False):
    result = run(program, cwd=program.parent, status=1 if failure else 0)
    actual = (result.stdout, result.stderr)
    wanted = ('', expected) if failure else (expected, '')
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
    assert len(expected) == 19 and all(defined.count(name) == 1 for name in expected)
    assert len(defined) == 22 and len(set(defined)) == 22, defined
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

    def build(self, label, source, alias=False, error=None):
        out = self.base / f'{self.name}-{label}'
        manifest = dict(name='app', general_api=True, sources=['main.phs'])
        if alias:
            manifest['dependencies'] = dict(collections=dict(path=os.path.relpath(self.pkg / 'collections', self.app)))
        for name, text in [('module.json', json.dumps(manifest)), ('main.phs', source)]:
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

    def sanitize(self, out, paths, sanitized, expected):
        staging = out / 'instrument'
        staging.mkdir()
        sources = list((out / 'gen').rglob('*.cpp'))
        units = list((out / 'gen').glob('*.ll'))
        provider = json.loads((sanitized / 'interface.json').read_text())['backend']
        if provider == 'llvm':
            # Instrument the actual provider definition units as well. Linking
            # them first prevents the archive from supplying unchecked copies.
            provider_ir = list((sanitized.parent / 'work/collections/library-llvm').glob('*.ll'))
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
            if path.is_relative_to(self.pkg / 'collections'):
                if not any(p.is_relative_to(sanitized / 'collections') for p in libraries):
                    libraries.extend(sorted((sanitized / 'collections').glob('*/*.a')))
            else:
                libraries.append(sanitized / path.relative_to(self.pkg))
        if self.target == 'llvm':
            libraries.append(sanitized / 'libscpp_llvm_support.a')
        run('clang++', *FLAGS, *CHECK, '-Wno-override-module', '-I', sanitized, '-I', out / 'gen',
            *sources, '-Wl,--start-group', *dict.fromkeys(libraries), '-Wl,--end-group',
            '-o', staging / 'program', cwd=self.consumer)
        execute(staging / 'program', expected)
        print(self.name, 'sanitized', flush=True)


def exercise(client, symbols, sanitized):
    source = (TESTS / 'main.phs').read_text()
    out, paths = client.incremental(source, '101ok')
    counts(out, symbols)
    print(client.name, 'standard names, six shapes, no-op and layout edit passed', flush=True)
    if sanitized:
        client.sanitize(out, paths, sanitized, '101ok')
    client.check('names', (TESTS / 'names.phs').read_text(), '4')
    client.check('hidden', (TESTS / 'hidden.phs').read_text(), '1923')
    client.check('alias', (TESTS / 'aliases.phs').read_text(), '98', alias=True)
    # Private spellings must disappear when the dependency is removed,
    # even with the previous successful build's caches still present.
    for name in ('RuntimeVector<int>', 'RuntimeHash<int,string>'):
        client.build('alias', f'$x {name};', error='unknown|unresolved|unavailable|not found|does not accept arguments')
    client.check('alias', (TESTS / 'aliases.phs').read_text(), '98', alias=True)
    for code, error in [
        ("namespace Client { use RuntimeVector as Leaked; echo 3; }", "unknown .*import"),
        ('$bad hash<int,float> = [];', 'HashKey'),
        ('struct Token {public int $id;} $bad vector<unique<Token>> = [];', 'Element|move-only'),
        ('function deny(const vector<int> &$x):void {$x[]=1;}', 'read-only|writable'),
        ('function deny(const hash<int,string> &$x):void {$x["k"]=1;}', 'read-only|writable'),
        ('$v vector<int> = []; $v->items->clear();', 'private|visibility|inaccessible'),
    ]:
        client.build('denied', code, error=error)
    for name, code in [('missing', '$h hash<int,string> = []; echo $h["absent"];'),
                       ('bounds', '$v vector<int> = []; echo $v[-1];')]:
        client.check(name, code, 'buffer_index_out_of_range', failure=True)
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
        pkg = trial / 'installed' / published.name
        shutil.copytree(published, pkg)
        assert not list(pkg.rglob('*.phs'))
        symbols = archive_symbols(pkg)
        print(mode, '19 public methods, 3 private helpers', flush=True)
        sanitized = package(work, mode, True, args.reuse) if args.sanitize else None
        base = trial / mode
        base.mkdir()
        for target in TARGETS:
            exercise(Client(base, consumer, pkg, target), symbols, sanitized)


if __name__ == '__main__':
    main()
