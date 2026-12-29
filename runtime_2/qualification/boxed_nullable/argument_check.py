"""Compare checked PHP boxed arguments to nullable scalar parameters."""
import argparse
import json
from pathlib import Path
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent/'boxed_json'))
from removal_check import native_program
from static_check import PROFILES, ROOT, app, build, check, transcript


SUCCESS = (b'MLCabsent|MLC[]:8|DCabsent|DC[dynamic]:1|'
           b'RC[a heap-backed nullable argument\0with counted tail]:7|after|M-1:0:0')
FAULT = '''function copy_text(?string $value): string { return $value ?? "absent"; }
$boxed mixed = "heap-backed argument copied through a checked parameter";
$output = "prior";
try { $output = copy_text($boxed); }
finally { echo $output; }
'''
COPIED = b'heap-backed argument copied through a checked parameter'


def verify_llvm(project, mode):
    output = project/'.scpp'/mode/'compiler/generated'
    receipt = json.loads((output/'llvm-manifest.json').read_text())
    assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    return output


def verify_rollback(directory, audit, sanitize):
    audit.mkdir()
    (audit/'gen').symlink_to(directory)
    test = check.rollback.compile_probe(audit, audit, sanitize)
    total, output = check.rollback.run(test, 0)
    assert output == COPIED
    results = [check.rollback.run(test, ordinal)[1] for ordinal in range(1, total+1)]
    assert b'prior' in results and all(output in (b'', b'prior') for output in results), results
    print(f'{total} denials, zero live allocations. Prior text preserved in {results.count(b"prior")} reached failures.', flush=True)


def qualify(sdk, preview, work, sanitize):
    work.mkdir()
    project = work/'arguments'
    app(project, {'main.phs': (HERE/'arguments.phs').read_text(),
                  'producer.phs': (HERE/'argument_producer.phs').read_text()})
    reference = native_program(preview, project, project)
    rollback = work/'rollback'
    app(rollback, {'main.phs': FAULT})
    published = work/'scalar-carrier-calls'
    fixture = ROOT/'compiler/tests/fixtures/lowered_ir/scalar_carrier_calls'
    app(published, {name: (fixture/name).read_text() for name in ('main.phs', 'provider.phs')})
    published_reference = native_program(preview, published, published)
    modes = [['arg']*count for count in range(9)]
    expected_modes = [transcript(published_reference, args) for args in modes]
    assert [status for status, _, _ in expected_modes] == [0] + [1]*8, expected_modes
    for mode, flags in PROFILES:
        installed = build(sdk, project, flags)
        verify_llvm(project, mode)
        for args, expected in (([], (0, SUCCESS, b'')), (['wrong'], (1, b'Mprior', b'boxed_scalar_kind\n'))):
            assert transcript(installed, args) == transcript(reference, args) == expected
        assert transcript(build(sdk, rollback, flags)) == (0, COPIED, b'')
        verify_rollback(verify_llvm(rollback, mode), work/f'allocations-{mode}', sanitize)
        installed = build(sdk, published, flags)
        generated = verify_llvm(published, mode)
        assert any('define { i64, i64 } @fn_boolean_reply(i64 %p0, ptr %p1)' in unit.read_text()
                   for unit in generated.glob('llvm-*.ll'))
        assert [transcript(installed, args) for args in modes] == expected_modes, mode
        print(f'{mode}: all nine published scalar carrier call modes match native.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('preview', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.preview.resolve(), args.work.resolve(), args.sanitize)
