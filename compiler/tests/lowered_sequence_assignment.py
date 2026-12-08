"""Feed two populated native sequences through both emitted assignment operations."""
import argparse
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
backend = root / 'compiler/05_backend'
fixture = root / 'compiler/tests/fixtures/lowered_ir/sequence_assignment'
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
args = parser.parse_args()


def verify(out, mode):
    unit = out / ('assign.ll' if mode == 'llvm' else 'assign.cpp')
    inputs = [unit, fixture / 'observer.cpp']
    if mode == 'llvm':
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
        inputs.extend(['-DLLVM_OBSERVER', backend / 'emit_llvm/native/packs.cpp'])
    exe = out / mode
    subprocess.run(['clang++-18', '-std=c++23', '-stdlib=libc++', '-O2', '-UNDEBUG',
                    '-I', root / 'runtime/generated/public', '-I', backend / 'native',
                    *inputs, args.archive, '-o', exe], check=True)
    subprocess.run([exe], check=True)

    # Also exercise production lowering, where last-use and return proofs choose the mode.
    batch = out / ('batch.ll' if mode == 'llvm' else 'batch.cpp')
    subprocess.run(['php', root / 'compiler/tools/lowered_ir.php', mode, fixture / 'batch.phs', batch],
                   check=True, stdout=subprocess.DEVNULL)
    helpers = []
    if mode == 'llvm':
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', batch], check=True)
        helpers = [backend / 'emit_llvm/native' / name for name in ('entry.cpp', 'packs.cpp', 'cleanup.cpp')]
    subprocess.run(['clang++-18', '-std=c++23', '-stdlib=libc++', '-O1', '-I', root / 'runtime/generated/public',
                    batch, *helpers, args.archive, '-o', exe], check=True)
    assert subprocess.check_output([exe]) == b'11'



with tempfile.TemporaryDirectory() as scratch:
    out = Path(scratch)
    batch_dump = out / 'batch.ir'
    subprocess.run(['php', root / 'compiler/tools/lowered_ir.php', 'dump', fixture / 'batch.phs', batch_dump],
                   check=True, stdout=subprocess.DEVNULL)
    duplicate, assemble = batch_dump.read_text().split('symbol func:duplicate\n')[1].split('symbol func:assemble\n')
    assert duplicate.count('copy_assign.sequence<r_Row>') == 1 and 'move_assign.' not in duplicate
    assert assemble.count('move_assign.sequence<r_Row>') == 2 and 'copy_assign.' not in assemble
    dump = subprocess.check_output(['php', fixture / 'emit.php', out], text=True)
    for action in ('copy_assign', 'move_assign'):
        assert f'{action}.sequence<Tracked> destination=p0 source=p1' in dump, dump
    with ThreadPoolExecutor(max_workers=2) as pool:
        list(pool.map(lambda mode: verify(out, mode), ('cpp', 'llvm')))
