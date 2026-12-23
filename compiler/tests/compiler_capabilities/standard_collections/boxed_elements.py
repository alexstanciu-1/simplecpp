"""K-A on-demand gate from the checkout root after the publications in fields.py.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/boxed_elements.py WORK --sanitize

The checkout can use generic values without the installed collection records.
The collection SDK exercises both range and value providers, including typed
list/map instances that have no legacy specialization.
"""
from pathlib import Path
import re
import sys
import tempfile

from census import census
from fields import clients
from run import archive_symbols, run, FLAGS, CHECK, execute, TARGETS, TESTS


GROUPS = {
    'boxed_elements': '121212',
    'boxed_elements_buffer': 'buffers',
    'boxed_elements_collections': 'collections',
    'boxed_elements_records': 'caughtrecords',
}

# Python creates real immutable tuples. Rebind the originals after the PHS
# generic function has destroyed the buffer that held their copies.
TUPLES = '''
m: mixed = (1, "kept")
d: dynamic = (2, "kept")
x: mixed = pass_mixed(m)
y: dynamic = pass_dynamic(d)
m = 0
d = 0
seq: mixed = [1, "kept"]
if x[-1] != "kept" or y[0] != 2 or x == seq:
    return 1
'''
PEER = '''
function roundtrip<T>(T $x): T {
    $b buffer<T>;
    $b->grow_to(1);
    $b->construct_next($x);
    $b->grow_to(13);
    return $b->read_initialized(0);
}
function pass_mixed(mixed $v): mixed { return roundtrip<mixed>($v); }
function pass_dynamic(dynamic $v): dynamic { return roundtrip<dynamic>($v); }
'''


DIRECT = """
$x mixed = ["key" => 1];
$b buffer<mixed>;
$b->grow_to(1);
$b->construct_next($x);
$b->grow_to(8);
$b->replace_initialized(0, $b->read_initialized(0));
$a = $b->read_initialized(0);
$b->clear();
$a["key"] = 7;
echo (int)$x["key"], (int)$a["key"];
return 0;
"""


EDIT = """function id<T>(T $x): T { return $x; }
data struct Entry {public mixed $data; public string $label;}
$v mixed = ["key" => 1];
$entry Entry = {data:$v, label:"mark"};
$values vector<Entry> = [$entry];
$copy = id($values[0]);
$part = $copy->data;
$part["key"] = 7;
echo (int)$v["key"], (int)$part["key"];
return 0;
"""


def check_edit(client):
    client.check('edit', EDIT, '17')
    changed = EDIT.replace('mixed', 'dynamic')
    client.check('edit', changed, '77')
    client.check('fresh', changed, '77')
    invalid = changed.replace('return 0;', 'denied($v); return 0;')
    client.build('edit', 'function denied<T>(T $x):void where T: HashKey {}\n' + invalid,
                 error='must satisfy HashKey')
    client.check('edit', EDIT, '17')
    client.check('recovered', EDIT, '17')


def implementations(out, case):
    text = '\n'.join(f.read_text() for f in (out / 'gen').rglob('*') if f.suffix in ('.ll', '.cpp'))
    names = re.findall(r'^(?:define void @|extern "C" .*?void )(scpp_g_\w+)\([^;\n]*\{', text, re.M)
    expected = dict(boxed_elements=7, boxed_elements_buffer=2, boxed_elements_records=1, boxed_delivery=2)
    assert len(set(names)) == len(names) == expected.get(case, 0), (case, names)
    assert 'fn_Q_0__internal_7_generic_internal_' not in text, case


def main():
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix='boxed-elements-', dir=root))
    print('Trial', work, flush=True)
    if '--sanitize' in sys.argv:
        libraries = [Path('build/clang/libscpp_' + lib + '.a') for lib in ('llvm_support', 'json', 'runtime')]
        run('clang++', *FLAGS, *CHECK, '-Iruntime/generated/public', TESTS / 'boxed_ranges.cpp',
            *libraries, '-o', work / 'ranges')
        run(work / 'ranges')
    cases = {name: (TESTS / (name + '.phs')).read_text() for name in GROUPS}
    for target in TARGETS:
        case = 'boxed_elements'
        programs = {case: cases[case], 'buffer': cases['boxed_elements_buffer'], 'mixed': DIRECT, 'dynamic': DIRECT.replace('mixed', 'dynamic')}
        label, rows = census(work, programs, 'production', target, None)
        assert rows['buffer'] == ['run', 0, b'buffers'.hex(), ''], rows
        assert rows['mixed'] == ['run', 0, '3137', ''], rows
        assert rows['dynamic'] == ['run', 0, '3737', ''], rows
        assert rows[case] == ['run', 0, GROUPS[case].encode().hex(), ''], (label, rows)
        print(label, 'boxed generic values passed', flush=True)
    for client, sanitized in clients(root, work):
        archive_symbols(client.pkg)
        check_edit(client)
        for case, source in cases.items():
            out, _, paths = client.check(case, source, GROUPS[case])
            implementations(out, case)
            if sanitized:
                client.sanitize(out, paths, sanitized, GROUPS[case])
            _, report, _ = client.check(case, source, GROUPS[case])
            assert not report['rebuilt'] and not report['native'].get('linked'), report
        for binding in ('', 'x', 'y'):
            write = binding + '[0] = 9\n' if binding else ''
            out, _, paths = client.build('tuple-' + (binding or 'read'), TUPLES + write + 'return 0\n',
                                         suffix='py', helpers=[('tuple_peer.phs', PEER)])
            execute(out / 'bin/program', 'TypeError' if binding else '', failure=bool(binding))
            if sanitized and not binding:
                client.sanitize(out, paths, sanitized, '')
        print(client.name, 'boxed values, ranges, collections, records and tuples passed', flush=True)


if __name__ == '__main__':
    main()
