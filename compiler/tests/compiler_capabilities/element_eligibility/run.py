"""On-demand G2E gate. Run from the checkout root on dev002.

    python3 -B compiler/tests/compiler_capabilities/element_eligibility/run.py OUT --sanitize

Supply --reuse to share the publications from standard_collections/run.py.
Use --group identity at the physical qualification checkpoint.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import runpy
import shutil
import tempfile

HERE = Path(__file__).resolve().parent
SDK = runpy.run_path(HERE.parent / 'standard_collections/run.py')
ABSENT_TEXT = ('$b buffer<?string,128>; $none ?string=null; $b->construct_next($none); '
               '$s string=$b->read_initialized(0); echo $s; return 0;')
GROUPS = ('identity', 'nullable', 'nested', 'managed', 'deep', 'siblings', 'documents', 'retirement', 'callable', 'enums', 'exceptions', 'budget', 'fixed')


def identity_edits(client, source):
    label = 'identity'
    _, report, _ = client.check(label, source, label)
    assert not report['rebuilt'] and not report['native'].get('linked'), report
    fields = 'public int $id; public string $text;'
    assert source.count(fields) == 1
    reordered = source.replace(fields, 'public string $text; public int $id;')
    client.check(label, reordered, label)
    client.check('clean', reordered, label)
    authored = source.replace(fields, fields + ' public function __destruct() {}')
    client.check(label, authored, label)
    client.check('clean-authored', authored, label)
    invalid = authored.replace('public function __destruct', 'private function __destruct')
    for output in (label, 'clean-invalid'):
        client.build(output, invalid, error='must satisfy Element|Inaccessible destructor')
    client.check(label, source, label)
    client.check('recovered-clean', source, label)
    for container in ('buffer<unique<Token>>', 'vector<unique<Token>>', 'hash<unique<Token>,int>'):
        client.build('denied', 'struct Token {public int $id;} $v ' + container + ';',
                     error='must satisfy Element')
    client.build('denied', '$b buffer<int>; $b->construct_repeated(3, 1);',
                 error='Unknown buffer method construct_repeated')
    client.build('denied', 'function no<T>(T $x):void where T:Copyable { $slots buffer<T>; }',
                 error='must satisfy Element')
    client.build('denied', 'function misuse<T>(T $x):int {return $x+1;}',
                 error='Unsupported binary operands')
    client.build('denied', 'class Ticket {public int $id;} $b buffer<value<Ticket>>; '
                 '$s=new Ticket(); $b->construct_next($s);', error='construct_next requires')
    print(client.name, 'layout change, invalidation, recovery and semantic denials passed', flush=True)


def retirement_edits(client):
    """Compare clean and incremental observers of a destructor in another unit."""
    source = '$v vector<Entry> = []; $e Entry; $e->id = 7; $v[]=$e; echo "|"; $v->clear(); return 0;'
    for i, marker in enumerate(('', 'A', 'B', '')):
        body = 'public function __destruct(){echo "' + marker + '", $this->id;}' if marker else ''
        helpers = [('entry.phs', 'struct Entry { public int $id; ' + body + '}')]
        drop = marker + '7' if marker else ''
        for label in ('edit', f'clean-{i}'):
            out, _, _ = client.build(label, source, helpers=helpers)
            SDK['execute'](out / 'bin/program', drop + '|' + drop * 2)
        _, report, _ = client.build('edit', source, helpers=helpers)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
    (client.app / 'entry.phs').unlink()
    standalone = 'echo "removed"; return 0;'
    for label in ('edit', 'clean-removed'):
        client.check(label, standalone, 'removed')
    out, _, _ = client.build('edit', source, helpers=helpers)
    SDK['execute'](out / 'bin/program', '|')
    print(client.name, 'cross-unit retirement edits passed', flush=True)


def budget_denials(client, source, problem_capacity=128):
    for element in ('mixed,86', 'dynamic,86,64', 'BoxedRow,86', f'Problem,{problem_capacity}', 'Padded,86',
                    'SharedSlots,64', 'buffer<byte,23,64>,86', 'byte,2044', 'byte,2040,64'):
        case = source.split('$m buffer<')[0] + '$bad buffer<' + element + '>;'
        client.build('over-budget', case, error='exceeds local storage budget')


def budget_edits(client, source, text):
    # Check physical owner bytes, independently of the size admission query.
    expected = [2048, 2048, 2048, 2040, 2048, 2024, 1032, 128, 144, 2048]
    if client.target == 'llvm':
        sizes = [8 * int(n) for n in re.findall(r'alloca \[(\d+) x i64\]', text)]
    else:
        sizes = [int(n) for n in re.findall(r'inline_owner<uint(?:32|64)_t,\d+,(\d+),[^\n]*> s\d+;', text)]
    for size in set(expected):
        assert sizes.count(size) >= expected.count(size), (size, sizes)

    budget_denials(client, source)
    # The same client must reconsider layout when a child changes in another unit.
    main = '$rows buffer<Row,85>; $v vector<int> = []; $v[]=4; echo $rows->capacity(),$v[0]; return 0;'
    for i, extra in enumerate(('', 'public int $more;', '')):
        fields = [('row.phs', 'struct Row {public mixed $data; ' + extra + '}')]
        for label in ('budget-edit', f'budget-clean-{i}'):
            if extra:
                client.build(label, main, helpers=fields, error='exceeds local storage budget')
            else:
                out, _, _ = client.build(label, main, helpers=fields)
                SDK['execute'](out / 'bin/program', '854')


def no_bindings(out):
    gen = out / 'gen'
    data = json.loads((gen / 'llvm-manifest.json').read_text())
    assert data['bindings'] is None and not any(data['adapters'].values()), data['adapters']
    assert not data['native_sources'] and not list(gen.rglob('*.cpp')), out


def fixed_edits(client):
    main = '$v vector<int> = []; $v[]=4; echo make_text($v[0]); return 0;'
    for i, prefix in enumerate(('X', 'X', 'Y', 'X')):
        body = ('function make_text(int $i):string { $b=text_builder_create(); '
                'text_builder_append_string($b,"' + prefix + '"); text_builder_append_int($b,$i); '
                'return text_builder_to_string($b); }')
        for label in ('fixed-edit', f'fixed-clean-{i}'):
            out, report, _ = client.build(label, main, helpers=[('make.phs', body)])
            SDK['execute'](out / 'bin/program', prefix + '4')
            if i == 1 and label == 'fixed-edit':
                assert not report['rebuilt'] and not report['native'].get('linked'), report
            if client.target == 'llvm':
                no_bindings(out)


def reject_invalid_provider(pkg):
    api = json.loads((pkg / 'interface.json').read_bytes())
    del api['fixed']['provider.a']['g_buffer_exception']
    data = json.dumps(api, separators=(',', ':')).encode()
    pin = hashlib.sha256(data).hexdigest()
    with tempfile.TemporaryDirectory(dir=pkg.parent) as tmp:
        root = Path(tmp)
        shutil.copytree(pkg, root / pin)
        (root / pin / 'interface.json').write_bytes(data)
        (root / 'current').write_text(pin)
        def reject(message):
            failed = SDK['run']('php', SDK['RUNTIME'] / 'package.php', 'check', root, status=255)
            assert message in failed.stderr, failed.stderr

        reject('Incompatible SDK fixed operations')
        (root / pin / 'libscpp_llvm_support.a').unlink()
        reject('Incompatible string SDK artifact libscpp_llvm_support.a')
        (root / pin / 'interface.json').write_bytes(data + b' ')
        reject('SDK pin mismatch')


def declaration_denials(client, group):
    if group == 'enums':
        client.build('nominal', 'enum Left:int {case Z=0;} enum Right:int {case Z=0;} '
                     '$v buffer<?Left>; $r ?Right=Right::Z; $v->construct_next($r);',
                     error='construct_next requires')
    if group == 'callable':
        client.build('borrowed', '$b buffer<callback_view<void>>;',
                     error='Type does not accept arguments: callback_view')
        client.build('escape', '$b buffer<function<int()>>; $n=1; '
                     '$b->construct_next(function() use (&$n):int {return $n;});',
                     error='construct_next requires')
        client.build('erasure', '$b buffer<function<int()>>; $n=1; '
                     '$op function<int()> = function() use (&$n):int {return $n;}; $b->construct_next($op);',
                     error='Owned callable cannot erase a borrowed environment')
        client.build('origin', '$b buffer<function<int&()>>;',
                     error='Reference return requires exactly one writable parameter')
        client.build('signature', '$b buffer<function<int()>>; $op function<int(int)> = fn($x)=>$x; '
                     '$b->construct_next($op);', error='construct_next requires')
    if group == 'managed':
        client.build('budget', '$b buffer<buffer<int,128>,3>;', error='exceeds local storage budget')
        client.build('policy', 'function invalid(buffer<int,2,64> &$x):void { '
                     '$y buffer<buffer<int,2,32>>; $y->construct_next($x); }',
                     error='construct_next requires')


def exercise(client, groups, symbols, sanitized):
    for group in groups:
        source = (HERE / (group + '.phs')).read_text()
        expected = {'enums': '[D]enums', 'siblings': 'D2P2D1P1|D2P2D1P1!', 'retirement': '12|12|12|21|[3]4432',
                    'exceptions': '[D][D!', 'callable': '[D12]'}.get(group, group)
        out, _, paths = client.check(group, source, expected)
        SDK['counts'](out, symbols)
        if sanitized:
            client.sanitize(out, paths, sanitized, expected)
        if client.target == 'llvm' and group in ('fixed', 'exceptions', 'documents', 'enums', 'callable'):
            no_bindings(out)
        if group == 'fixed':
            fixed_edits(client)
        if group == 'enums':
            declaration_denials(client, group)
        counts = {'budget': 1, 'documents': 5, 'exceptions': 3, 'callable': 1, 'enums': 1}
        if group in counts:
            text = '\n'.join(file.read_text() for file in (out / 'gen').rglob('*')
                             if file.suffix in ('.cpp', '.ll'))
            names = re.findall(r'^(?:define void @|extern "C" .*?void )(scpp_g_\w+)\([^;\n]*\{', text, re.M)
            assert len(set(names)) == len(names) == counts[group], (group, names)
            assert 'fn_Q_0__internal_7_generic_internal_' not in text, group
        if group == 'budget':
            budget_edits(client, source, text)
            failed, _, links = client.check('missing-string', ABSENT_TEXT, 'carrier_no_value', failure=True)
            if sanitized:
                client.sanitize(failed, links, sanitized, 'carrier_no_value', failure=True)
        if group == 'exceptions':
            calls = re.findall(r'^[ \t]*(?:(?:invoke|call) void @)?scpp_g_first\(', text, re.M)
            assert len(calls) == 3, calls
            client.build('budget', '$b buffer<?Exception,128>;', error='exceeds local storage budget')
        if group == 'retirement':
            retirement_edits(client)
        if group == 'identity':
            identity_edits(client, source)
        if group != 'enums':
            declaration_denials(client, group)
        print(client.name, group, 'passed', flush=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('out', type=Path)
    parser.add_argument('--reuse', action='store_true')
    parser.add_argument('--sanitize', action='store_true')
    parser.add_argument('--group', choices=GROUPS, action='append')
    parser.add_argument('--provider', choices=SDK['TARGETS'])
    parser.add_argument('--client', choices=SDK['TARGETS'])
    args = parser.parse_args()
    work = args.out.resolve()
    work.mkdir(parents=True, exist_ok=args.reuse)
    trial = Path(tempfile.mkdtemp(dir=work))
    print('G2E client', trial, flush=True)
    consumer = trial / 'consumer'
    shutil.copytree('compiler', consumer / 'compiler', ignore=shutil.ignore_patterns('tests', 'examples', 'docs'))
    for src in ('tools/layout_probe', 'tools/api_generator/php'):
        shutil.copytree(src, consumer / src)
    (consumer / 'app').mkdir()
    for mode in ([args.provider] if args.provider else SDK['TARGETS']):
        published = SDK['package'](work, mode, False, args.reuse)
        pkg = trial / 'installed' / published.name
        shutil.copytree(published, pkg)
        assert not list(pkg.rglob('*.phs'))
        symbols = SDK['archive_symbols'](pkg)
        sanitized = SDK['package'](work, mode, True, args.reuse) if args.sanitize else None
        if not args.group or 'fixed' in args.group:
            reject_invalid_provider(pkg)
        base = trial / mode
        base.mkdir()
        for target in ([args.client] if args.client else SDK['TARGETS']):
            client = SDK['Client'](base, consumer, pkg, target)
            exercise(client, args.group or GROUPS, symbols, sanitized)


if __name__ == '__main__':
    main()
