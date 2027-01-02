"""Check unsigned result widths through the ordinary installed launcher."""

import argparse
import json
from pathlib import Path

from check import build, make_project, run


HERE = Path(__file__).parent
RANGE = b'integer_cast_out_of_range\n'
ABSENT = b'carrier_no_value\n'
CASES = (
    (0, b'BWbw|255|4294967295|255|4294967295W|word failed|bw|false|false|bw|0|0', b''),
    (1, b'B|31', RANGE),
    (1, b'b|31', RANGE),
    (1, b'B|31', ABSENT),
    (1, b'W|4294967294', RANGE),
    (1, b'w|4294967294', RANGE),
    (1, b'w|4294967294', ABSENT),
)


def observe(executable):
    for count, expected in enumerate(CASES):
        result = run(executable, *['arg'] * count)
        assert (result.returncode, result.stdout, result.stderr) == expected, (count, result)


def verify_ir(project, mode):
    generated = project / '.scpp' / mode / 'compiler' / 'generated'
    ir = '\n'.join(path.read_text() for path in generated.glob('llvm-*.ll'))
    for layout, name, maximum in (('uint8', 'byte', 255), ('uint32', 'word', 4294967295)):
        assert f'%ir_false_{layout} = type {{ i64, i64 }}' in ir
        for geometry, fun in (('{ i64, i64 }', f'checked_{name}'), (f'{{ %ir_false_{layout}, i64 }}', f'maybe_{name}')):
            signature = f'{geometry} @fn_{fun}('
            assert f'call {signature}' in ir and f'declare {signature}' in ir
            producer = ir.split(f'define {signature}', 1)[1].split('\n}', 1)[0]
            assert f', {maximum}\n' in producer and 'icmp sle i64' in producer


def verify(stage, work, native):
    work.mkdir()
    launcher = stage / 'scpp'
    project = make_project(work, 'unsigned-results', (HERE / 'unsigned_results.phs').read_text(), ['numeric'])
    producer = project / 'producer.phs'
    producer.write_text((HERE / 'unsigned_result_producer.phs').read_text())
    module = project / 'module.json'
    module.write_text(json.dumps(json.loads(module.read_text()) | {'entry': 'main.phs', 'sources': ['main.phs', producer.name]}))
    core_byte = make_project(work, 'core-byte', '''
$checked result<byte> = (byte)255;
$maybe result_or_false<byte> = (byte)0;
echo (string)$checked, "|", (string)$maybe;
''', [])
    if native is not None:
        observe(native)
    for mode in ('debug', 'release'):
        observe(build(launcher, project, mode))
        verify_ir(project, mode)
        result = run(build(launcher, core_byte, mode))
        assert (result.returncode, result.stdout, result.stderr) == (0, b'255|0', b''), result
        print(f'{mode} unsigned result widths, presence, errors and prior destinations verified', flush=True)
    for name, source, modules, diagnostic in (
        ('no-numeric', '$v result<uint32> = (uint32)0;', [], b'requires module runtime-numeric'),
        ('no-boolean-byte', '$v result_or_bool<byte> = false_sentinel;', [], b'Unavailable runtime specialization'),
        ('no-boolean-word', '$v result_or_bool<uint32> = false_sentinel;', ['numeric'], b'Unavailable runtime specialization'),
        ('no-compatibility-word', '$v result<uint64> = 0;', ['numeric'], b'Unavailable runtime specialization'),
        ('no-other-sentinel-width', '$v result_or_false<uint16> = false_sentinel;', ['numeric'], b'Unavailable runtime specialization'),
    ):
        result = run(launcher, 'check', make_project(work, name, source, modules))
        assert result.returncode == 1 and diagnostic in result.stderr, result


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, help='Native preview executable from the same two source units')
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve(), args.native.resolve() if args.native else None)
