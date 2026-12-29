"""Qualify read-only grants over canonical scalar-payload enum vectors."""
import argparse
from pathlib import Path
import shutil

from check_record_parity import FIXTURE, PROFILES, ROOT, installed_build, native_build, run, transcript, write_fixture

EXPECTED = (
    (0, b'|9|9:2:1:', b''),
    (1, b'R0R1R2|2|91:92:93:94:', b'Segment bounds\n'),
    (0, b'R0R1R2|9|9:2:2:0:', b''),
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
        for wait in ('active', 'sleep'):
            for argc, expected in enumerate(EXPECTED):
                arguments = ['arg'] * argc
                reference = transcript(native, arguments, wait)
                actual = transcript(program, arguments, wait)
                assert actual == reference == expected, (mode, wait, argc, actual, reference, expected)

    blocked = (
        ('write_enum', 'segment<Reading>', 'case Measured(int);',
         b'Caller job requires a supported vector or hash segment'),
        ('read_heap_enum', 'read_segment<Reading>', 'case Measured(string);',
         b'Segment requires isolated inline elements'),
    )
    for name, argument, case, diagnostic in blocked:
        denied = work / name
        write_fixture(denied, {'main.phs': f'''
enum Reading {{ case Missing; {case} }}
function size({argument} $values): int {{ return count($values); }}
$rows vector<Reading> = [];
echo mt_join(size(segment($rows, 0, 0)))[0];
'''})
        result = run([sdk / 'scpp', 'check', denied], check=False)
        assert result.returncode == 1 and diagnostic in result.stderr, result

    print(f'Read-only enum grants matched native in 12 runs with worker provider {pin}.')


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
