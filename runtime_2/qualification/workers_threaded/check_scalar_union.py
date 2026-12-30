"""Compare scalar-union storage and joined worker grants with native preview."""
import argparse
from pathlib import Path

from check_record_parity import FIXTURE, PROFILES, ROOT, installed_build, native_build, run, transcript, write_fixture

ROW = 'union Row { public int $n; public bool $ok; }'
WORKER = '''
function inspect(read_segment<Row> $values, read_segment<int> $mode): int {
    if ($mode[0] === 1) { if ($values[0]->ok) return 1; return 0; }
    return $values[0]->n;
}
function change(segment<Row> $values): int {
    $values[0]->ok = true;
    if ($values[0]->ok) return 1;
    return 0;
}
function inspect_hash(read_hash_segment<Row,int> $values): int {
    foreach ($values as $key => $row) { return $key + $row->n; }
    return 0;
}
'''
CALLER = '''
$item = new Row();
$item->n = 7;
$rows vector<Row> = [$item, $item];
$hash hash<Row,int> = [13 => $item];
$mode vector<int> = [cli_argc() - 1];
$prior vector<int> = [99];
try {
    if ($mode[0] === 2) {
        $prior = parallel { change(segment($rows, 1, 1)); };
        $first = $rows[0];
        $changed = $rows[1];
        echo $first->n, ":", $changed->ok, "|";
    } else if ($mode[0] === 3) {
        $prior = parallel { inspect_hash(segment($hash, 0, 1)); };
    } else if ($mode[0] === 5) {
        $prior = parallel {
            change(segment($rows, 0, 1));
            inspect(segment($rows, 0, 1), segment($mode, 0, 1));
        };
    } else {
        $offset = 0;
        if ($mode[0] === 4) $offset = 2;
        $prior = parallel { inspect(segment($rows, $offset, 1), segment($mode, 0, 1)); };
    }
} finally {
    if ($mode[0] === 5) { $first = $rows[0]; echo $first->n, "|"; }
    echo $prior[0];
}
'''
EXPECTED = {
    'storage': (
        (0, b'11:2:11:2|true:true|7:7:7', b''),
        (1, b'11:2:11:2|7:7|7:7:7', b'replacement failed\n'),
        (1, b'11:2:11:2|', b'inactive_union_member\n'),
    ),
    'hash_grants': (
        (0, b'16:8|4:7:true|1:true', b''),
        (1, b'37:37|99', b'Overlapping read and write segments\n'),
        (1, b'37:37|99', b'Overlapping read and write segments\n'),
    ),
    'grants': (
        (0, b'7', b''),
        (1, b'99', b'inactive_union_member\n'),
        (0, b'7:true|1', b''),
        (0, b'20', b''),
        (1, b'99', b'Segment bounds\n'),
        (1, b'7|99', b'Overlapping read and write segments\n'),
    ),
    'multiword_union': (
        (0, b'24:8:8|20:45|45:27', b''),
        (1, b'24:8:8|20:40|99', b'inactive_union_member\n'),
        (1, b'24:8:8|20:40|99', b'Overlapping read and write segments\n'),
    ),
}
EXPECTED['mixed_width_union'] = EXPECTED['multiword_union']


def qualify(sdk, work, pin, checkout, archive, clang):
    work.mkdir(parents=True)
    cases = {'grants': {'main.phs': CALLER, 'row.phs': ROW, 'worker.phs': WORKER}}
    for name, directory in (('storage', 'scalar_union_storage'), ('hash_grants', 'scalar_union_hash'),
                            ('multiword_union', 'multiword_union')):
        cases[name] = {source.name: source.read_text() for source in sorted((FIXTURE / directory).glob('*.phs'))}
    mixed_width = cases['multiword_union'].copy()
    mixed_width['row.phs'] = mixed_width['row.phs'].replace('public int $left;', 'public int16 $left;')
    mixed_width['main.phs'] = mixed_width['main.phs'].replace('$pair->left = 7;', '$pair->left = (int16)7;')
    cases['mixed_width_union'] = mixed_width
    for name, sources in cases.items():
        app = work / name
        manifest = write_fixture(app, sources)
        native = native_build(checkout, archive, clang, manifest, work / ('native-' + name))
        for mode, flags in PROFILES:
            if name != 'storage':
                program = installed_build(sdk, app, pin, mode, flags)
            else:
                program = Path(run([sdk / 'scpp', 'build', app, *flags]).stdout.decode().strip())
            generated = app / '.scpp' / mode / 'compiler/generated'
            ir = b'\n'.join(filename.read_bytes() for filename in generated.glob('*.ll'))
            record = b'Reading' if name == 'hash_grants' else b'Row'
            multiword = name in ('multiword_union', 'mixed_width_union')
            overlay_words = 2 if multiword else 1
            stride = (overlay_words + 1) * 8
            assert b'%%r_%s = type { i64, [%d x i64] }' % (record, overlay_words) in ir
            assert b'@physical.trivial.%d.8 = private constant %%physical {i64 %d, i64 8,' % (stride, stride) in ir
            if multiword:
                assert b'%r_Pair = type { i64, i64 }' in ir
            if name == 'grants' or multiword:
                assert b'getelementptr %r_Row, ptr %data, i64 %offset' in ir
            for wait in ('active', 'sleep'):
                for argc, expected in enumerate(EXPECTED[name]):
                    arguments = ['arg'] * argc
                    reference = transcript(native, arguments, wait)
                    actual = transcript(program, arguments, wait)
                    assert actual == reference == expected, (name, mode, wait, argc, actual, reference, expected)
    print(f'Scalar-union storage and grants matched native in {sum(map(len, EXPECTED.values())) * 4} runs with worker provider {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path, help='Installed SDK with the worker provider active')
    parser.add_argument('work', type=Path)
    parser.add_argument('pin')
    parser.add_argument('--native-checkout', type=Path, default=ROOT)
    parser.add_argument('--native-archive', type=Path, required=True)
    parser.add_argument('--clang', default='clang++')
    args = parser.parse_args()
    qualify(args.sdk.resolve(), args.work.resolve(), args.pin, args.native_checkout.resolve(),
            args.native_archive.resolve(), args.clang)
