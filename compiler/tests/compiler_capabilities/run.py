"""Compile grouped capability fixtures on the C++ and LLVM backends."""

import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile


ROOT = Path(__file__).resolve().parents[3]
FIXTURES = Path(__file__).resolve().parent
NATIVE = ROOT / 'compiler/05_backend/emit_llvm/native'
ENV = {**os.environ, 'XDEBUG_MODE': 'off'}
RUNTIME_FAILURES = {
    'floating_boolean': [(1, b'integer_cast_out_of_range\n'), (2, b'division_by_zero\n')],
}
REJECTED_SOURCE = {
    'integer_control': [
        ('case UNSIGNED_ZERO:', 'case 0:', 'Switch label type must equal subject type'),
        ('SIGNED_ZERO =>', '0 =>', 'Match label type must equal subject type'),
    ],
    'floating_boolean': [
        ('$value += $delta;', '$value %= $delta;', 'Unsupported compound operands'),
        ('++$calls;\n    return $value;', '++$calls;\n    return $value + true;', 'Unsupported binary operands'),
    ],
}


def run(command, **options):
    return subprocess.run(command, cwd=ROOT, env=ENV, timeout=30, **options)


def lower(php, mode, manifest, output, **options):
    return run([php, 'compiler/tools/lowered_ir.php', mode, manifest, output], **options)


def verify(args, work):
    source = work / 'main.phs'
    shutil.copyfile(FIXTURES / f'{args.fixture}.phs', source)
    manifest = work / 'module.json'
    manifest.write_text(json.dumps({
        'entry': source.name,
        'sources': [source.name],
        'dependencies': {'runtime': {'modules': ['numeric']}},
    }))
    clang = [args.clang, '-O0', '-std=c++23', '-stdlib=libc++',
             '-I', ROOT / 'runtime/generated/public']
    for mode in ('cpp', 'llvm'):
        output = work / mode
        lower(args.php, mode, manifest, output, check=True, stdout=subprocess.PIPE)
        if mode == 'cpp':
            units = sorted(output.rglob('*.cpp'))
        else:
            units = sorted(output.rglob('*.ll'))
            for unit in units:
                run([args.opt, '-passes=verify', '-disable-output', unit], check=True)
            units += sorted(output.rglob('*.cpp')) + [NATIVE / 'entry.cpp', NATIVE / 'cleanup.cpp']
            if args.fixture == 'floating_boolean':
                units.append(NATIVE / 'owners.cpp')
        executable = output / 'app'
        run([*clang, *units, args.archive, '-o', executable], check=True)
        result = run([executable], capture_output=True)
        assert (result.returncode, result.stdout, result.stderr) == (0, b'', b''), (mode, result)
        for argc, message in RUNTIME_FAILURES.get(args.fixture, ()):
            failure = run([executable, *(['arg'] * argc)], capture_output=True)
            assert (failure.returncode, failure.stdout, failure.stderr) == (1, b'', message), (mode, failure)
    if cases := REJECTED_SOURCE.get(args.fixture):
        edited = source.read_text()
        for old, new, _ in cases:
            assert old in edited, old
            edited = edited.replace(old, new)
        source.write_text(edited)
        rejected = lower(args.php, 'cpp', manifest, work / 'invalid', capture_output=True, text=True)
        assert rejected.returncode == 1, rejected
        for _, _, message in cases:
            assert message in rejected.stderr, rejected.stderr


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('fixture', choices=['integer_control', 'floating_boolean'])
    parser.add_argument('--php', default='php')
    parser.add_argument('--clang', default='clang++-18')
    parser.add_argument('--opt', default='opt-18')
    parser.add_argument('--archive', type=Path, default=ROOT / 'build/clang/libscpp_runtime.a')
    with tempfile.TemporaryDirectory(prefix='scpp-capabilities-') as tmp:
        verify(parser.parse_args(), Path(tmp))
