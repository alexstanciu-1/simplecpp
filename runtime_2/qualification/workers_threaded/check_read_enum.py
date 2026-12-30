"""Compare enum read grants with native and check installed whole-cell replacement."""
import argparse
from functools import partial
import json
from pathlib import Path
import shutil

from check_record_parity import FIXTURE, PROFILES, ROOT, installed_build, native_build, run, transcript, write_fixture

EXPECTED = (
    (0, b'|9|9:2:1:', b''),
    (1, b'R0R1R2|2|91:92:93:94:', b'Segment bounds\n'),
    (0, b'R0R1R2|9|9:2:2:0:', b''),
    (0, b'|9|9:1:1:0:', b''),
    (1, b'|2|91:92:93:94:', b'Overlapping exclusive segments\n'),
    (1, b'R0R1R2|2|91:92:93:94:', b'Segment bounds\n'),
    (1, b'R0R1R2|2|91:92:93:94:', b'Overlapping exclusive segments\n'),
    (0, b'|2|17:1:', b''),
    (1, b'|2|91:92:93:94:', b'Overlapping read and write segments\n'),
    (1, b'|2|91:92:93:94:', b'Segment bounds\n'),
    (0, b'|2|1:1:', b''),
    (0, b'H0H1|9|9:1:1:', b''),
    (1, b'H0H1|2|91:92:93:94:', b'Segment bounds\n'),
    (0, b'|9|9:1:|4:4', b''),
    (1, b'|2|91:92:93:94:|4:1', b'Overlapping read and write segments\n'),
    (1, b'|2|91:92:93:94:|4:1', b'Segment bounds\n'),
)
NESTED = (
    (0, b'24:8:8|11:1|8:42|13:1|13:8', b''),
    (1, b'24:8:8|11:1|8:42|11:1|99', b'Overlapping read and write segments\n'),
    (1, b'24:8:8|11:1|8:42|11:1|99', b'Segment bounds\n'),
    (1, b'24:8:8|11:1|8:42|13:1|99', b'Segment index\n'),
    (0, b'1|13|13:8', b''),
)
REPLACEMENT = (
    (0, b'12|-1:-1:0|4:-1|3', b''),
    (1, b'1|4:-1:0|4:-1|99', b'Segment index\n'),
    (1, b'12|4:-1:0|4:-1|99', b'Segment index\n'),
    (0, b'12|4:-1:0|4:-1|3', b''),
    (1, b'0|4:-1:0|4:-1|99', b'Overlapping read and write segments\n'),
    (0, b'12|0:-1:0|4:-1|1', b''),
    (0, b'12|4:4:0|4:-1|3', b''),
)


def check_fixture(sdk, work, pin, fixture, expected, layout=(), *, build_reference=None, worker_operands=()):
    app = work / fixture
    sources = {source.name: source.read_text() for source in sorted((FIXTURE / fixture).glob('*.phs'))}
    manifest = write_fixture(app, sources)
    native = build_reference(manifest, work / ('native-' + fixture)) if build_reference is not None else None
    for mode, flags in PROFILES:
        program = installed_build(sdk, app, pin, mode, flags)
        generated = app / '.scpp' / mode / 'compiler/generated'
        files = generated.glob('*.ll')
        ir = b'\n'.join(filename.read_bytes() for filename in files)
        assert b'%r_Reading = type { i64, i64 }' in ir
        assert b'@physical.r_Reading = private constant %physical {i64 16, i64 8,' in ir
        assert all(fragment in ir for fragment in layout), (fixture, mode)
        if worker_operands:
            receipt = json.loads((generated / 'llvm-manifest.json').read_text())
            worker = (generated / receipt['sources'][f'{fixture}/worker.phs']).read_bytes()
            assert all(fragment in worker for fragment in worker_operands), (fixture, mode)
        for wait in ('active', 'sleep'):
            for argc, outcome in enumerate(expected):
                arguments = ['arg'] * argc
                actual = transcript(program, arguments, wait)
                assert actual == outcome, (fixture, mode, wait, argc, actual, outcome)
                if native is not None:
                    reference = transcript(native, arguments, wait)
                    assert actual == reference, (fixture, mode, wait, argc, actual, reference)


def qualify(stage, work, checkout, archive, clang):
    work.mkdir(parents=True)
    sdk = Path(shutil.copytree(stage, work / 'relocated worker SDK', symlinks=True))
    run(['php8.5', sdk / 'publish_text.php'])
    runtime = sdk / 'runtime_2'
    catalog = json.loads((runtime / 'module.json').read_text())
    if 'worker-probe' in catalog.get('defaults', []):
        pin = json.loads((runtime / 'worker-probe/module.json').read_text())['publication']
    else:
        pin = run(['php8.5', sdk / 'publish_worker_probe.php', '--activate']).stdout.decode().strip()
    (sdk / 'workers').rename(work / 'detached worker sources')
    build_reference = partial(native_build, checkout, archive, clang)
    check_fixture(sdk, work, pin, 'read_enum', EXPECTED, (
        b'getelementptr %r_Reading, ptr ', b'getelementptr [16 x i8], ptr %values.base',
    ), build_reference=build_reference)
    check_fixture(sdk, work, pin, 'read_enum_nested', NESTED, (
        b'%r_Row = type { i64, %r_Reading }',
        b'getelementptr %r_Row, ptr %data, i64 %offset',
        b'@physical.r_Row = private constant %physical {i64 24, i64 8,',
        b'%r_Row, ptr null, i32 0, i32 1) to i64), ptr @physical.r_Reading',
    ), build_reference=build_reference)

    # The frozen C++ and LLVM 1 compilers both reject this worker's enum-cell assignment.
    check_fixture(sdk, work, pin, 'read_enum_replacement', REPLACEMENT, worker_operands=(
        b'getelementptr %r_Reading, ptr ', b'load %r_Reading', b'store %r_Reading',
    ))

    blocked = (
        ('read_heap_enum', 'read_segment<Reading>', 'case Measured(string);',
         'return count($values);', b'Segment requires isolated inline elements'),
        ('write_heap_enum', 'segment<Reading>', 'case Measured(string);',
         'return count($values);', b'Segment requires isolated inline elements'),
        ('worker_match', 'read_segment<Reading>', 'case Measured(int);',
         'return match ($values[0]) { Reading::Missing => 0, Reading::Measured($n) => $n };',
         b'MT safety: unsupported operation scpp\\compiler\\ast_match_expression'),
        ('readonly_worker_replace', 'read_segment<Reading>', 'case Measured(int);',
         '$values[0] = $values[1]; return count($values);', b'Cannot write through a read-only segment'),
        ('nested_heap_enum', 'read_segment<Row>', 'case Measured(string);',
         'return count($values);', b'Segment requires isolated inline elements'),
    )
    for name, argument, case, body, diagnostic in blocked:
        denied = work / name
        record = 'data struct Row { public Reading $reading; }' if name == 'nested_heap_enum' else ''
        element = 'Row' if record else 'Reading'
        manifest = write_fixture(denied, {'main.phs': f'''
enum Reading {{ case Missing; {case} }}
{record}
function size({argument} $values): int {{ {body} }}
$rows vector<{element}> = [];
echo mt_join(size(segment($rows, 0, 0)))[0];
'''})
        result = run([sdk / 'scpp', 'build', denied], check=False)
        assert result.returncode == 1 and diagnostic in result.stderr, result
        native_denial = run(['php8.5', checkout / 'compiler/tools/lowered_ir.php', 'cpp',
                             manifest, work / ('native-' + name)], check=False)
        assert native_denial.returncode == 1 and diagnostic in native_denial.stderr, native_denial

    combinations = len(PROFILES) * 2
    print(f'Enum vector and hash grants matched native in {(len(EXPECTED) + len(NESTED)) * combinations} runs.')
    print(f'Enum cell replacement matched {len(REPLACEMENT) * combinations} installed traces with worker provider {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native-checkout', type=Path, default=ROOT)
    parser.add_argument('--native-archive', type=Path, required=True)
    parser.add_argument('--clang', default='clang++')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native_checkout.resolve(),
            args.native_archive.resolve(), args.clang)
