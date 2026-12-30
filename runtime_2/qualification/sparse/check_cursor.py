"""Qualify checked sparse cursors from an isolated Runtime 2 compiler stage."""
import json
from pathlib import Path
import re
import sys

from check import HERE, PROVIDER, invoke


EXPECTED = (
    (0, b'[0:10][0:10]MDI10[1:11]DI11[5:15]DI15O|DI10[1:88]DI88OH', b''),
    (0, b'[0:10][0:10]MDI10OHDI10O', b''),
    (0, b'[0:10][0:10]MDI10[1:11]DI11[5:15]DI15O|DI10OH', b''),
    (1, b'[10]DI10DI300OH|10', b'integer_cast_out_of_range\n'),
)


def function(text, name):
    match = re.search(r'^define [^\n]*' + name + r'\([^\n]*\{\n(.*?)^\}', text, re.M | re.S)
    assert match, name
    return match[1]


def verify_ir(producer, provider, kinds=('private_rows', 'borrowed_rows', 'narrow_rows')):
    for kind in kinds:
        resume = function(producer, '@fn_Q_cursor_next_' + kind)
        assert 'icmp slt i64' in resume and resume.count('icmp sle i64') == 2, kind
        assert '@cursor_drain_' + kind in resume and '@cursor_retire_' + kind in resume, kind
        assert ('%iteration.pin' in resume) == (kind != 'private_rows'), kind
        operations = re.findall(r'@fn_Q_cursor_operation_' + kind + r'_\d+', resume)
        operations = '\n'.join(function(producer, name) for name in set(operations))
        assert 'iteration_capacity(' in operations and 'next_live(' in operations and 'value_at(' in operations, kind
        assert ('key_at(' in operations) == (kind != 'narrow_rows'), kind
    for read in ('key_at', 'value_at'):
        body = function(provider, r'@[^ \n]*SparseProbe_member_\d+_' + read)
        bounds = body.index('icmp ult i64')
        live = body.index('icmp ult i8')
        address = body.index('getelementptr [2 x i64]')
        assert bounds < live < address, read


def verify(stage, work):
    app = work / 'app'
    app.mkdir(parents=True)
    sources = ['main.phs', 'producer.phs', 'table.phs']
    (app / 'module.json').write_text(json.dumps({
        'name': 'sparse_cursor', 'general_api': True, 'entry': 'main.phs', 'sources': sources,
    }))
    source = PROVIDER.read_text().replace('export data struct SparseProbe', 'data struct SparseProbe')
    (app / 'table.phs').write_text(source.replace(
        '    public function next_live(', (HERE / 'capacity.phs').read_text() + '    public function next_live(',
    ))
    (app / 'main.phs').write_text((HERE / 'cursor_client.phs').read_text())
    producer = (HERE / 'cursor_producer.phs').read_text()
    (app / 'producer.phs').write_text(producer)

    def build(mode, directory):
        destination = work / directory
        destination.mkdir()
        return invoke('php', HERE / 'emit.php', stage, app, destination, mode), destination

    def reject(mode, directory, diagnostic):
        result, ir = build(mode, directory)
        assert result.returncode == 1 and diagnostic in result.stderr, result
        assert not list(ir.glob('*.ll'))

    reject('cursor-denied', 'denied', b'Foreach requires an iterable collection')
    reject('cursor-no-storage', 'no-storage', b'Unavailable in runtime_2: sparse-storage')
    built, ir = build('cursor', 'generated')
    assert built.returncode == 0, built.stderr
    units = [ir / f'{source}.ll' for source in sources]
    verify_ir(units[1].read_text(), units[2].read_text())
    program = work / 'program'
    linked = invoke('clang', '-O1', *units, '-o', program)
    assert linked.returncode == 0, linked.stderr
    for count, expected in enumerate(EXPECTED):
        run = invoke(program, *(['mode'] * count))
        assert (run.returncode, run.stdout, run.stderr) == expected, run

    (app / 'producer.phs').write_text(producer.replace(
        'foreach ($table as $key => $value)', '$copy = $table; foreach ($copy as $key => $value)',
    ))
    reject('cursor', 'capture-denied', b'Sparse cursor traversal requires a by-value input or its pinned shared field')
    (app / 'producer.phs').write_text(producer + '''
function unqualified_rows(SparseProbe<bool,int> $table): Iterator<int> {
    foreach ($table as $value) {yield 0;}
}
''')
    reject('cursor', 'element-denied', b'table.phs:2:1: Sparse source provider does not publish this key and value layout')
    (app / 'producer.phs').write_text(producer.replace('finally {echo "O";}', 'finally {echo "E";}', 1))
    changed, edit = build('cursor', 'edited')
    assert changed.returncode == 0, changed.stderr
    assert (edit / 'producer.phs.ll').read_bytes() != units[1].read_bytes()
    (app / 'producer.phs').write_text(producer)
    restored, recovery = build('cursor', 'recovered')
    assert restored.returncode == 0, restored.stderr
    for unit in units:
        assert unit.read_bytes() == (recovery / unit.name).read_bytes(), unit
    print('Sparse cursors passed checked extraction, mutation, cleanup and failed delivery')


if __name__ == '__main__':
    verify(Path(sys.argv[1]).resolve(), Path(sys.argv[2]).resolve())
