"""Verify empty-record geometry and checked worker grants in the installed SDK."""

import argparse
import json
from pathlib import Path
import shutil

from check import run
from check_record_parity import PROFILES, installed_build, transcript, write_fixture


VECTOR_WORKER = '''
data struct Row {}
function inspect(read_segment<Row> $items): int { return count($items); }
function write_count(segment<Row> $items): int { return 10 + count($items); }
'''
VECTOR = '''
$one Row;
$rows vector<Row> = [$one, $one, $one, $one];
$empty vector<Row> = [];
$alias = &$rows;
$prior vector<int> = [99];
$mode = cli_argc();
try {
    if ($mode === 2) {
        $prior = parallel { write_count(segment($rows, 0, 1)); inspect(segment($alias, 0, 1)); };
    } elseif ($mode === 3) {
        $prior = parallel { write_count(segment($rows, 1, 1)); write_count(segment($alias, 1, 1)); };
    } elseif ($mode === 4) {
        $prior = parallel {
            job (write: $s = segment($alias, 4, 0)) { return 10 + count($s); }
            inspect(segment($empty, 0, 0));
            write_count(segment($rows, 3, 1));
        };
    } elseif ($mode === 5) {
        $prior = parallel { inspect(segment($empty, 1, 0)); };
    } else {
        $prior = parallel (workers: 3) {
            inspect(segment($rows, 0, 2));
            inspect(segment($alias, 1, 2));
            write_count(segment($rows, 3, 1));
        };
    }
} finally {
    echo layout_sizeof(Row), ":", layout_alignof(Row), "|", count($rows), ":", count($alias), ":", count($empty), "|", count($prior), ":", $prior[0];
    if (count($prior) > 2) { echo ":", $prior[1], ":", $prior[2]; }
}
'''
VECTOR_OUTCOMES = (
    (0, b'1:1|4:4:0|3:2:2:11', b''),
    (1, b'1:1|4:4:0|1:99', b'Overlapping read and write segments\n'),
    (1, b'1:1|4:4:0|1:99', b'Overlapping exclusive segments\n'),
    (0, b'1:1|4:4:0|3:10:0:11', b''),
    (1, b'1:1|4:4:0|1:99', b'Segment bounds\n'),
)
HASH = '''
data struct Row {}
function inspect(read_hash_segment<Row,string> $items): int { return count($items); }
function write_count(hash_segment<Row,string> $items): int { return 10 + count($items); }
$one Row;
$rows hash<Row,string> = ["one" => $one, "two" => $one];
$alias = &$rows;
$prior vector<int> = [99];
$mode = cli_argc();
try {
    if ($mode === 2) {
        $prior = parallel { inspect(segment($rows, 0, 1)); write_count(segment($alias, 0, 1)); };
    } elseif ($mode === 3) {
        $prior = parallel { write_count(segment($rows, 0, 1)); inspect(segment($alias, 2, 1)); };
    } else {
        $prior = parallel { inspect(segment($rows, 0, 1)); write_count(segment($alias, 1, 1)); };
    }
} finally {
    echo count($rows), "|", count($prior), ":", $prior[0];
    if (count($prior) > 1) { echo ":", $prior[1]; }
}
'''
HASH_OUTCOMES = (
    (0, b'2|2:1:11', b''),
    (1, b'2|1:99', b'Overlapping read and write segments\n'),
    (1, b'2|1:99', b'Segment bounds\n'),
)
DENSE = '''
data struct Row {}
$one Row;
$rows vector<Row> = [$one];
echo count($rows);
'''
GEOMETRY = '''
data struct Empty {}
data struct Pair { public Empty $first; public Empty $second; }
echo layout_sizeof(Empty), ":", layout_alignof(Empty), "|", layout_sizeof(Pair), ":",
     layout_offsetof(Pair, first), ":", layout_offsetof(Pair, second);
'''
UNIT = '''
data struct ByteRow { public byte $payload; }
function update(segment<ByteRow> $rows): int { $rows[0]->payload += 7; return count($rows); }
$one ByteRow;
$rows vector<ByteRow> = [$one, $one];
$result = parallel { update(segment($rows, 1, 1)); };
echo layout_sizeof(ByteRow), ":", layout_alignof(ByteRow), "|", (int)$rows[0]->payload, ":", (int)$rows[1]->payload, "|", $result[0];
'''
WRITE = '''
data struct Row {}
function copy_row(segment<Row> $items): int { $items[0] = $items[1]; return count($items); }
$one Row;
$rows vector<Row> = [$one, $one];
$prior vector<int> = [99];
$length = 3 - cli_argc();
try {
    $prior = parallel { copy_row(segment($rows, 0, $length)); };
} finally {
    echo $prior[0];
}
'''
WRITE_OUTCOMES = ((0, b'2', b''), (1, b'99', b'Segment index\n'))
PAIR_VECTOR = '''
data struct Empty {}
data struct Pair { public Empty $first; public Empty $second; }
function size(read_segment<Pair> $part): int { return count($part); }
$pair Pair;
$rows vector<Pair> = [$pair, $pair];
$out = parallel { size(segment($rows, 1, 1)); };
echo $out[0], "|", count($rows);
'''
EXACT_UNIQUE = '''
data struct Empty {}
$first unique<Empty> = new Empty();
$second unique<Empty> = new Empty();
echo isset($first), ":", isset($second);
'''

NATIVE_FLAGS = {'debug': ('-O0', '-g'), 'release': ('-O2', '-DNDEBUG')}


def native_program(checkout, archive, clang, project, gen, mode):
    program = project / ('native-' + mode)
    run([clang, *NATIVE_FLAGS[mode], '-std=c++23', '-stdlib=libc++', '-pthread',
         '-I', checkout / 'runtime/generated/public', *sorted(gen.rglob('*.cpp')),
         checkout / 'compiler/05_backend/emit_llvm/native/parallel.cpp', archive, '-o', program])
    return program


def library(work, name, source):
    path = work / name
    path.mkdir()
    (path / 'layout.phs').write_text(source)
    (path / 'module.json').write_text(json.dumps({
        'name': name, 'kind': 'library', 'sources': ['layout.phs'], 'general_api': True,
    }))
    return path


def verify_buffer_geometry(sdk, work):
    app = work / 'empty_buffer_geometry'
    write_fixture(app, {
        'record.phs': '''
data struct Empty {}
data struct Cell { public Empty $part; public byte $payload; }
data struct ByteRow { public byte $payload; }
''',
        'main.phs': '''
$inline buffer<Empty,1>;
$heap buffer<Empty>;
$nested buffer<Cell,20>;
$one_byte buffer<ByteRow,1>;
$empty Empty;
$cell Cell;
$inline->construct_next($empty);
$heap->grow_to(1);
$heap->construct_next($empty);
$cell->payload = (byte)7;
$nested->construct_next($cell);
$cell->payload = (byte)9;
$nested->construct_next($cell);
$first = $nested->read_initialized(0);
$second = $nested->read_initialized(1);
echo layout_sizeof(Empty), ":", layout_alignof(Empty), "|",
     layout_sizeof(Cell), ":", layout_alignof(Cell), ":", layout_offsetof(Cell, part), ":", layout_offsetof(Cell, payload), "|",
     $inline->capacity(), ":", $inline->initialized_count(), "|",
     $heap->capacity(), ":", $heap->initialized_count(), "|",
     $nested->capacity(), ":", $nested->initialized_count(), ":", (int)$first->payload, ":", (int)$second->payload, "|",
     $one_byte->capacity();
''',
    })
    for mode, flags in PROFILES:
        actual = run([sdk / 'scpp', 'run', app, *flags]).stdout
        assert actual == b'1:1|2:1:0:1|1:1|1:1|20:2:7:9|1', (mode, actual)


def verify_layout_dependencies(sdk, work, baseline):
    caller = work / 'layout_caller'
    declarations, uses = GEOMETRY.lstrip().split('echo ', 1)
    write_fixture(caller, {'main.phs': 'echo ' + uses, 'record.phs': declarations})
    member = caller / 'record.phs'
    edited = declarations.replace('struct Empty {}', 'struct Empty { public int $n; }')
    unique = work / 'exact_unique'
    write_fixture(unique, {'main.phs': EXACT_UNIQUE})
    denied = library(work, 'empty_nominal', """
data struct Empty {}
export function lend_empty(): Empty { $out Empty; return $out; }
""")
    if baseline:
        assert run([baseline / 'scpp', 'run', caller]).stdout == b'0:1|0:0:0'
        assert run([baseline / 'scpp', 'run', unique]).stdout == b'true:true'
        result = run([baseline / 'scpp', 'build', denied], check=False)
        assert result.returncode == 1 and b'Unsupported export: lend_empty' in result.stderr, result

    for source, expected in ((declarations, b'1:1|2:0:1'), (edited, b'8:8|16:0:8'), (declarations, b'1:1|2:0:1')):
        member.write_text(source)
        assert run([sdk / 'scpp', 'run', caller]).stdout == expected
    for mode, flags in PROFILES:
        assert run([sdk / 'scpp', 'run', unique, *flags]).stdout == b'true:true'
        ir = emitted_ir(unique, mode)
        assert ir.count('.bytes = select i1') == 2, ir
        result = run([sdk / 'scpp', 'build', denied, *flags], check=False)
        assert result.returncode == 1 and b'Unsupported export: lend_empty' in result.stderr, result
    if not baseline:
        return

    provider = library(work, 'layout_library', declarations + """
export function record_width(): int {
    return 100 * layout_sizeof(Pair) + 10 * layout_alignof(Empty) + layout_offsetof(Pair, second);
}
""")
    consumer = work / 'layout_client'
    manifest = write_fixture(consumer, {'main.phs': 'echo record_width();'})
    config = json.loads(manifest.read_text())
    config['dependencies']['layout_library'] = {'path': 'package'}
    manifest.write_text(json.dumps(config))
    package = consumer / 'package'
    pins = []
    for compiler, expected in ((baseline, b'10'), (sdk, b'211')):
        archive = Path(run([compiler / 'scpp', 'build', provider]).stdout.decode().strip())
        shutil.copytree(archive, package, dirs_exist_ok=True)
        stamp = (package / 'module.json').read_text()
        pins.append(stamp)
        generation = json.loads(stamp)['publication']
        interface = json.loads((package / generation / 'interface.json').read_text())
        assert not interface['records'] and interface['functions']['record_width']['result'] == 'int64', interface
        assert run([sdk / 'scpp', 'run', consumer]).stdout == expected
    assert pins[0] != pins[1], pins
    (package / 'module.json').write_text(pins[0])
    assert run([sdk / 'scpp', 'run', consumer]).stdout == b'10'

def emitted_ir(project, mode):
    generated = project / '.scpp' / mode / 'compiler' / 'generated'
    return '\n'.join(unit.read_text() for unit in generated.glob('llvm-*.ll'))


def qualify(stage, work, checkout, archive, clang, baseline):
    work.mkdir(parents=True)
    sdk = Path(shutil.copytree(stage, work / 'sdk', symlinks=True))
    run(['php8.5', sdk / 'publish_text.php'])
    pin = run(['php8.5', sdk / 'publish_worker_probe.php', '--activate']).stdout.decode().strip()
    (sdk / 'workers').rename(work / 'detached workers')
    verify_buffer_geometry(sdk, work)
    verify_layout_dependencies(sdk, work, baseline)
    observe = {'empty_vector': (VECTOR, VECTOR_OUTCOMES), 'empty_hash': (HASH, HASH_OUTCOMES),
               'empty_dense': (DENSE, ((0, b'1', b''),)), 'empty_geometry': (GEOMETRY, ((0, b'1:1|2:0:1', b''),)),
               'unit_geometry': (UNIT, ((0, b'1:1|0:7|1', b''),))}
    emit = ['php8.5', checkout / 'compiler/tools/lowered_ir.php', 'cpp']
    for name, (source, _) in observe.items():
        sources = {'main.phs': source}
        if name == 'empty_vector':
            sources['worker.phs'] = VECTOR_WORKER
        project = work / name
        manifest = write_fixture(project, sources)
        run([*emit, manifest, project / 'native-source'])
    pair = write_fixture(work / 'pair_vector', {'main.phs': PAIR_VECTOR}).parent
    write = write_fixture(work / 'whole_empty_write', {'main.phs': WRITE})
    native_denied = run([*emit, write, work / 'write-native'], check=False)
    assert native_denied.returncode == 1 and b'Unsupported scalar lowering: scpp\\compiler\\ast_index_assignment' in native_denied.stderr, native_denied

    for mode, flags in PROFILES:
        for name, (_, outcomes) in observe.items():
            path = work / name
            native = native_program(checkout, archive, clang, path, path / 'native-source', mode)
            if name in ('empty_vector', 'empty_hash', 'unit_geometry'):
                product = installed_build(sdk, path, pin, mode, flags)
            else:
                product = Path(run([sdk / 'scpp', 'build', path, *flags]).stdout.decode().strip())
            for wait in ('active', 'sleep'):
                for count, desired in enumerate(outcomes):
                    arguments = ['arg'] * count
                    reference = transcript(native, arguments, wait)
                    actual = transcript(product, arguments, wait)
                    assert actual == reference == desired, (name, mode, wait, count, actual, reference)
            ir = emitted_ir(path, mode)
            if name == 'unit_geometry':
                assert '%r_ByteRow = type { i8 }' in ir
                assert '@physical.r_ByteRow = private constant %physical {i64 1, i64 1,' in ir
                assert 'getelementptr %r_ByteRow, ptr %data, i64 %offset' in ir
            elif name == 'empty_geometry':
                assert '%r_Empty = type { i8 }' in ir and '%r_Pair = type { %r_Empty, %r_Empty }' in ir
            else:
                assert '%r_Row = type { i8 }' in ir
                assert '@physical.r_Row = private constant %physical {i64 1, i64 1,' in ir
                if name == 'empty_vector':
                    assert 'getelementptr %r_Row, ptr %data, i64 %offset' in ir

        pair_program = installed_build(sdk, pair, pin, mode, flags)
        assert '@physical.r_Pair = private constant %physical {i64 2, i64 1,' in emitted_ir(pair, mode)
        product = installed_build(sdk, write.parent, pin, mode, flags)
        for wait in ('active', 'sleep'):
            assert transcript(pair_program, [], wait) == (0, b'1|2', b'')
            for argc, expected in enumerate(WRITE_OUTCOMES):
                actual = transcript(product, ['arg'] * argc, wait)
                assert actual == expected, (mode, wait, argc, actual)
        probe = work / ('slots-' + mode)
        run([clang, *NATIVE_FLAGS[mode], '-std=c++23', '-stdlib=libc++', '-pthread',
             '-I', checkout / 'runtime/generated/public', Path(__file__).with_name('empty_stride_probe.cpp'), archive, '-o', probe])
        assert transcript(probe, [], 'sleep') == (0, b'1:1|1|Segment index\n', b'')
        print(f'{mode} geometry, native grant parity and checked installed indexed copy verified')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native-checkout', type=Path, required=True)
    parser.add_argument('--native-archive', type=Path, required=True)
    parser.add_argument('--clang', default='clang++')
    parser.add_argument('--baseline-stage', type=Path, help='Also verify a prechange caller and detached archive pin')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native_checkout.resolve(), args.native_archive.resolve(), args.clang,
            args.baseline_stage.resolve() if args.baseline_stage else None)
