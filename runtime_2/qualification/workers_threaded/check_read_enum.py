"""Qualify worker grants over canonical scalar-payload enum vectors and hashes."""
import argparse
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


def qualify(stage, work, checkout, archive, clang):
    work.mkdir(parents=True)
    sdk = Path(shutil.copytree(stage, work / 'relocated worker SDK', symlinks=True))
    run(['php8.5', sdk / 'publish_text.php'])
    pin = run(['php8.5', sdk / 'publish_worker_probe.php', '--activate']).stdout.decode().strip()
    (sdk / 'workers').rename(work / 'detached worker sources')

    app = work / 'read_enum'
    sources = {source.name: source.read_text() for source in sorted((FIXTURE / 'read_enum').glob('*.phs'))}
    manifest = write_fixture(app, sources)
    native = native_build(checkout, archive, clang, manifest, work / 'native-read-enum')
    for mode, flags in PROFILES:
        program = installed_build(sdk, app, pin, mode, flags)
        files = (app / '.scpp' / mode / 'compiler/generated').glob('*.ll')
        ir = b'\n'.join(filename.read_bytes() for filename in files)
        assert b'%r_Reading = type { i64, i64 }' in ir
        assert b'getelementptr %r_Reading, ptr ' in ir
        assert b'getelementptr [16 x i8], ptr %values.base' in ir
        assert b'@physical.r_Reading = private constant %physical {i64 16, i64 8,' in ir
        for wait in ('active', 'sleep'):
            for argc, expected in enumerate(EXPECTED):
                arguments = ['arg'] * argc
                reference = transcript(native, arguments, wait)
                actual = transcript(program, arguments, wait)
                assert actual == reference == expected, (mode, wait, argc, actual, reference, expected)

    blocked = (
        ('read_heap_enum', 'read_segment<Reading>', 'case Measured(string);',
         'return count($values);', b'Segment requires isolated inline elements'),
        ('write_heap_enum', 'segment<Reading>', 'case Measured(string);',
         'return count($values);', b'Segment requires isolated inline elements'),
        ('worker_match', 'read_segment<Reading>', 'case Measured(int);',
         'return match ($values[0]) { Reading::Missing => 0, Reading::Measured($n) => $n };',
         b'MT safety: unsupported operation scpp\\compiler\\ast_match_expression'),
        ('worker_replace', 'segment<Reading>', 'case Measured(int);',
         '$values[0] = $values[1]; return count($values);',
         b'Unsupported scalar lowering: scpp\\compiler\\ast_index_assignment'),
    )
    for name, argument, case, body, diagnostic in blocked:
        denied = work / name
        manifest = write_fixture(denied, {'main.phs': f'''
enum Reading {{ case Missing; {case} }}
function size({argument} $values): int {{ {body} }}
$rows vector<Reading> = [];
echo mt_join(size(segment($rows, 0, 0)))[0];
'''})
        result = run([sdk / 'scpp', 'build', denied], check=False)
        assert result.returncode == 1 and diagnostic in result.stderr, result
        native_denial = run(['php8.5', checkout / 'compiler/tools/lowered_ir.php', 'cpp',
                             manifest, work / ('native-' + name)], check=False)
        assert native_denial.returncode == 1 and diagnostic in native_denial.stderr, native_denial

    print(f'Enum vector and hash grants matched native in {len(EXPECTED) * 4} runs with worker provider {pin}.')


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
