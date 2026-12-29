"""Pin native empty-record strides and the installed Runtime 2 admission boundary."""

import argparse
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
$prior = parallel { inspect(segment($rows, 0, 1)); write_count(segment($alias, 1, 1)); };
echo $prior[0], ":", $prior[1];
'''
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
$out = parallel { copy_row(segment($rows, 0, 2)); };
echo $out[0];
'''
WORKER_DENIAL = b'Caller job requires a supported vector or hash segment'
NATIVE_FLAGS = {'debug': ('-O0', '-g'), 'release': ('-O2', '-DNDEBUG')}


def native_program(checkout, archive, clang, project, gen, mode):
    program = project / ('native-' + mode)
    run([clang, *NATIVE_FLAGS[mode], '-std=c++23', '-stdlib=libc++', '-pthread',
         '-I', checkout / 'runtime/generated/public', *sorted(gen.rglob('*.cpp')),
         checkout / 'compiler/05_backend/emit_llvm/native/parallel.cpp', archive, '-o', program])
    return program


def qualify(stage, work, checkout, archive, clang):
    work.mkdir(parents=True)
    sdk = Path(shutil.copytree(stage, work / 'sdk', symlinks=True))
    run(['php8.5', sdk / 'publish_text.php'])
    pin = run(['php8.5', sdk / 'publish_worker_probe.php', '--activate']).stdout.decode().strip()
    (sdk / 'workers').rename(work / 'detached workers')
    observe = {'empty_vector': (VECTOR, VECTOR_OUTCOMES), 'empty_hash': (HASH, ((0, b'1:11', b''),)),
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
    write = write_fixture(work / 'whole_empty_write', {'main.phs': WRITE})
    native_denied = run([*emit, write, work / 'write-native'], check=False)
    assert native_denied.returncode == 1 and b'Unsupported scalar lowering: scpp\\compiler\\ast_index_assignment' in native_denied.stderr, native_denied

    for mode, flags in PROFILES:
        for name, (_, outcomes) in observe.items():
            path = work / name
            native = native_program(checkout, archive, clang, path, path / 'native-source', mode)
            for wait in ('active', 'sleep'):
                for count, desired in enumerate(outcomes):
                    result = transcript(native, ['arg'] * count, wait)
                    assert result == desired, (name, mode, wait, count, result)
        for name, reason in (('empty_vector', WORKER_DENIAL), ('empty_hash', WORKER_DENIAL),
                             ('whole_empty_write', WORKER_DENIAL), ('empty_dense', b'Unavailable experimental buffer layout: Row')):
            result = run([sdk / 'scpp', 'build', work / name, *flags], check=False)
            assert result.returncode == 1 and reason in result.stderr, (name, mode, result)
        for name, expected in (('empty_geometry', b'0:1|0:0:0'), ('unit_geometry', b'1:1|0:7|1')):
            path = work / name
            if name == 'unit_geometry':
                product = installed_build(sdk, path, pin, mode, flags)
            else:
                product = Path(run([sdk / 'scpp', 'build', path, *flags]).stdout.decode().strip())
            assert transcript(product, [], 'sleep') == (0, expected, b'')
            generated = path / '.scpp' / mode / 'compiler' / 'generated'
            ir = '\n'.join(unit.read_text() for unit in generated.glob('llvm-*.ll'))
            if name == 'unit_geometry':
                assert '%r_ByteRow = type { i8 }' in ir and '@physical.r_ByteRow = private constant %physical {i64 1, i64 1,' in ir
                assert 'getelementptr %r_ByteRow, ptr %data, i64 %offset' in ir
            else:
                assert '%r_Empty = type {  }' in ir and '%r_Pair = type { %r_Empty, %r_Empty }' in ir
                assert '@physical.r_Empty' not in ir
        probe = work / ('slots-' + mode)
        run([clang, *NATIVE_FLAGS[mode], '-std=c++23', '-stdlib=libc++', '-pthread',
             '-I', checkout / 'runtime/generated/public', Path(__file__).with_name('empty_stride_probe.cpp'), archive, '-o', probe])
        assert transcript(probe, [], 'sleep') == (0, b'1:1|1|Segment index\n', b'')
        print(f'{mode} native grants and indexed copy, installed denials and byte-record descriptor verified')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native-checkout', type=Path, required=True)
    parser.add_argument('--native-archive', type=Path, required=True)
    parser.add_argument('--clang', default='clang++')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native_checkout.resolve(), args.native_archive.resolve(), args.clang)
