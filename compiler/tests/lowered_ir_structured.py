"""Verify the structured prototype's three native paths and generated examples on WSL."""
import argparse
from pathlib import Path
import os
import resource
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
fixture = root / 'compiler/tests/fixtures/lowered_ir/structured'
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
parser.add_argument('--stress', action='store_true', help='repeat the nested transfer with a small process stack')
args = parser.parse_args()
env = {**os.environ, 'XDEBUG_MODE': 'off'}


def emit(mode, source, target, check=True):
    return subprocess.run([args.php, root / 'compiler/tools/lowered_ir.php', mode, source, target],
                          capture_output=True, env=env, check=check)


def small_stack():
    resource.setrlimit(resource.RLIMIT_STACK, (256 * 1024, resource.getrlimit(resource.RLIMIT_STACK)[1]))


with tempfile.TemporaryDirectory(prefix='scpp-structured-') as tmp:
    work = Path(tmp)
    source = fixture / 'loops.phs'
    if args.stress:
        input_text = source.read_text().split('$key=cli_argc()')[0]
        source = work / 'stress.phs'
        source.write_text(input_text + 'return nested(120000)===720000 ? 17 : 1;')
    for mode, ext in [('structured-dump', 'ir'), ('structured-cpp', 'cpp'), ('structured-llvm', 'll')]:
        target = work / f'{mode}.{ext}'
        emit(mode, source, target)
        if not args.stress and mode.startswith('structured-'):
            assert target.read_bytes() == (fixture / f'loops.{ext}').read_bytes(), mode
        if ext == 'ir':
            continue
        helpers = []
        if ext == 'll':
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', target], check=True)
            native = root / 'compiler/05_backend/emit_llvm/native'
            helpers = [native / 'entry.cpp', native / 'packs.cpp']
        exe = work / mode
        subprocess.run([args.clang, '-O0' if args.stress else '-O2', '-std=c++23', '-stdlib=libc++',
                        '-I', root / 'runtime/generated/public', target, *helpers, args.archive, '-o', exe], check=True)
        for i, expected in enumerate((17,) if args.stress else (2, 8, 15, 23)):
            r = subprocess.run([exe, *['arg'] * i], capture_output=True, timeout=10,
                               preexec_fn=small_stack if args.stress else None)
            assert (r.returncode, r.stdout, r.stderr) == (expected, b'', b''), (mode, r)
    if not args.stress:
        unsupported = work / 'outside.phs'
        floating = work / 'float.phs'
        floating.write_text('function f(float $n): float { return $n; } return f(1.5) === 1.5 ? 7 : 9;')
        for mode, ext in [('structured-cpp', 'cpp'), ('structured-llvm', 'll')]:
            target = work / f'float.{ext}'
            emit(mode, floating, target)
            if ext == 'll':
                assert 'fcmp oeq double' in target.read_text() and not (work / 'float.ll.bindings.cpp').exists()
            entry = root / 'compiler/05_backend/emit_llvm/native/entry.cpp'
            exe = work / 'float'
            subprocess.run([args.clang, '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public',
                            target, *([entry] if ext == 'll' else []), args.archive, '-o', exe], check=True)
            result = subprocess.run([exe], capture_output=True)
            assert (result.returncode, result.stdout, result.stderr) == (7, b'', b''), mode
        unsupported.write_text('function optional(?int $v): Iterator<?int> { yield $v; } return 0;')
        for mode in ('structured-dump', 'structured-cpp', 'structured-llvm'):
            target = work / 'rejected'
            r = emit(mode, unsupported, target, check=False)
            assert r.returncode and b'Unsupported scalar lowering' in r.stderr and not target.exists(), mode
