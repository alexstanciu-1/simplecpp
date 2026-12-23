"""On-demand G2E gate. Run from the checkout root on dev002.

    python3 -B compiler/tests/compiler_capabilities/element_eligibility/run.py OUT --sanitize

Supply --reuse to share the publications from standard_collections/run.py.
Use --group identity at the physical qualification checkpoint.
"""
import argparse
from pathlib import Path
import re
import runpy
import shutil
import tempfile

HERE = Path(__file__).resolve().parent
SDK = runpy.run_path(HERE.parent / 'standard_collections/run.py')
GROUPS = ('identity', 'nullable', 'nested', 'managed', 'deep', 'siblings', 'documents', 'retirement', 'callable', 'enums', 'exceptions')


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


def exercise(client, groups, symbols, sanitized):
    for group in groups:
        source = (HERE / (group + '.phs')).read_text()
        expected = {'enums': '[D]enums', 'siblings': 'D2P2D1P1|D2P2D1P1!', 'retirement': '12|12|12|21|[3]4432',
                    'exceptions': '[D][D!', 'callable': '[D12]'}.get(group, group)
        out, _, paths = client.check(group, source, expected)
        SDK['counts'](out, symbols)
        if sanitized:
            client.sanitize(out, paths, sanitized, expected)
        if group == 'enums':
            client.build('nominal', 'enum Left:int {case Z=0;} enum Right:int {case Z=0;} '
                         '$v buffer<?Left>; $r ?Right=Right::Z; $v->construct_next($r);',
                         error='construct_next requires')
        counts = {'documents': 5, 'exceptions': 3, 'callable': 1, 'enums': 1}
        if group in counts:
            text = '\n'.join(file.read_text() for file in (out / 'gen').rglob('*')
                             if file.suffix in ('.cpp', '.ll'))
            names = re.findall(r'^(?:define void @|extern "C" .*?void )(scpp_g_\w+)\([^;\n]*\{', text, re.M)
            assert len(set(names)) == len(names) == counts[group], (group, names)
            assert 'fn_Q_0__internal_7_generic_internal_' not in text, group
        if group == 'exceptions':
            calls = re.findall(r'^[ \t]*(?:(?:invoke|call) void @)?scpp_g_first\(', text, re.M)
            assert len(calls) == 3, calls
            client.build('budget', '$b buffer<?Exception,128>;', error='exceeds local storage budget')
        if group == 'retirement':
            retirement_edits(client)
        if group == 'identity':
            identity_edits(client, source)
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
        base = trial / mode
        base.mkdir()
        for target in ([args.client] if args.client else SDK['TARGETS']):
            client = SDK['Client'](base, consumer, pkg, target)
            exercise(client, args.group or GROUPS, symbols, sanitized)


if __name__ == '__main__':
    main()
