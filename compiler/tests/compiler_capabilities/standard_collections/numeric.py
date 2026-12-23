"""Run numeric.py WORK [--sanitize] against installed numeric SDKs as in fields.py.
Use --libcxxabi-workaround on dev002 for expected exception processes only.
"""
from pathlib import Path
import sys
import tempfile

from fields import clients
from run import ENV, ROOT, execute

sys.path.insert(0, str(ROOT / 'compiler/tests'))
from lowered_ir_numeric import verify_numeric


# Both values have the high bit set. Storage must preserve all bits independently
# of the source restrictions on arithmetic and literal conversion.
OPAQUE = '''
function identity_word<T>(T $x):T { return $x; }
$a uint64 = stable_hash_string_u64("abc");
$b uint64 = stable_hash_string_u64("");
$raw buffer<uint64>;
$raw->grow_to(2);
$raw->construct_next($a);
$list vector<uint64> = [$raw->read_initialized(0)];
$list[] = identity_word<uint64>($b);
$by_id hash<uint64,uint64> = [$a => $b];
$by_id[$b] = $list[1];
$by_id[$a] = $list[0];
$saved = $by_id;
$by_id->remove($a);
$by_id[$a] = $b;
foreach ($by_id as $k => $v) { echo $k, ":", $v, ";"; }
echo $saved[$a];
'''
A, B = '16654208175385433931', '14695981039346656037'


def arithmetic():
    source = ['function input(int $n):int {return $n;}']
    for i, width in enumerate(('int8', 'int16', 'int32', 'uint16', 'uint32')):
        source.append(f'''
$a{i} {width} = input(13);
$b{i} {width} = input(2);
if ((int)($a{i} / $b{i}) !== 6 || (int)($a{i} % $b{i}) !== 1 ||
    (int)($a{i} << $b{i}) !== 52 || (int)($a{i} >> $b{i}) !== 3) {{ return {i+1}; }}
''')
    return ''.join(source) + 'echo "widths"; return 0;'


def check(client, sanitized):
    fixture = ROOT / 'compiler/tests/fixtures/lowered_ir/numeric_module'
    sources = (fixture / 'main.phs').read_text()
    helpers = [('operators.phs', (fixture / 'operators.phs').read_text())]
    out, _, paths = client.build('numeric', sources, modules=['numeric'], helpers=helpers)
    assert client.pkg / 'modules/numeric/provider.a' in paths
    verify_numeric(out / 'bin/program', out, client.name)
    if sanitized:
        errors = ENV
        if '--libcxxabi-workaround' in sys.argv:
            errors = dict(ENV, ASAN_OPTIONS=ENV['ASAN_OPTIONS'] + ':alloc_dealloc_mismatch=0')
        verify_numeric(client.instrument(out, paths, sanitized), out, client.name, failure_env=errors)
    _, report, _ = client.build('numeric', sources, modules=['numeric'], helpers=helpers)
    assert not report['rebuilt'] and not report['native'].get('linked'), report

    source = arithmetic()
    client.build('widths', source, error='requires module runtime-numeric')
    out, _, paths = client.build('widths', source, modules=['numeric'])
    execute(out / 'bin/program', 'widths')
    if sanitized:
        client.sanitize(out, paths, sanitized, 'widths')
    out, _, paths = client.build('opaque', OPAQUE, modules=['numeric'])
    expected = f'{B}:{B};{A}:{B};{A}'
    execute(out / 'bin/program', expected)
    if sanitized:
        client.sanitize(out, paths, sanitized, expected)
    client.build('opaque-add', OPAQUE + 'echo $a + $b;', modules=['numeric'],
                 error='Unsupported binary operands or operator')
    print(client.name, 'numeric module, integer widths and opaque word storage passed', flush=True)


if __name__ == '__main__':
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix='widths-', dir=root))
    for client, sanitized in clients(root, work):
        check(client, sanitized)
