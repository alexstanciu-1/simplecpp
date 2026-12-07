"""Verify collection fixtures on three backends; optionally time traversal alone on dev002."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import os
from pathlib import Path
import random
from statistics import median
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--case', choices=['vector_prices', 'fixed_bytes'], default='vector_prices')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
parser.add_argument('--benchmark', action='store_true')
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
args = parser.parse_args()
env = dict(os.environ, XDEBUG_MODE='off')
clang = [args.clang, '-O2', '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public']
archive = args.archive
modes = ['current-cpp', 'cpp', 'llvm']
fixture = root / 'compiler/tests/fixtures/lowered_ir' / args.case
if args.benchmark and args.case != 'vector_prices':
    parser.error('The traversal benchmark uses vector_prices')
native = root / 'compiler/05_backend/emit_llvm/native'


def run(cmd):
    return subprocess.run(cmd, check=True, stdout=subprocess.PIPE, env=env, cwd=root).stdout


def verify(work, mode):
    out = work / mode
    run([args.php, 'compiler/tools/lowered_ir.php', mode, fixture, out])
    units = sorted(out.rglob('*.ll' if mode == 'llvm' else '*.cpp'))
    helpers = []
    if mode == 'llvm':
        for unit in units:
            run(['opt-18', '-passes=verify', '-disable-output', unit])
        helpers = [native / name for name in ('entry.cpp', 'packs.cpp', 'cleanup.cpp')]
    exe = out / 'app'
    run([*clang, *units, *helpers, archive, '-o', exe])
    expected = b'20:9:0:489:4:7' if args.case == 'vector_prices' else b'3:8:255:2:0:090:193:72:3:'
    for argv, result, error in [([], 0, b''), (['bounds'], 1, b'sequence_index_out_of_range\n')]:
        p = subprocess.run([exe, *argv], capture_output=True)
        assert (p.returncode, p.stdout, p.stderr) == (result, expected, error), (mode, p)
    if not args.benchmark:
        return
    provider = None
    for i, unit in enumerate(units):
        obj = out / f'unit-{i}.o'
        run([*clang, '-c', unit, '-o', obj])
        for line in run(['nm', '--defined-only', obj]).decode().splitlines():
            if ' T ' in line and 'sum_prices' in line:
                provider = obj, line.split()[-1]
    assert provider is not None, mode
    obj, symbol = provider
    run([*clang, '-DSUM_SYMBOL="' + symbol + '"', fixture.parent / 'vector_prices_bench.cpp', obj,
         *([native / 'packs.cpp'] if mode == 'llvm' else []), archive, '-o', out / 'traverse'])


with tempfile.TemporaryDirectory() as temp, ThreadPoolExecutor(max_workers=3) as pool:
    work = Path(temp)
    list(pool.map(lambda mode: verify(work, mode), modes))
    if args.benchmark:
        samples = {mode: [] for mode in modes}
        order = modes[:]
        rng = random.Random(801)
        for i in range(16):
            rng.shuffle(order)
            for mode in order:
                elapsed = int(run([work / mode / 'traverse', '1000000']))
                if i:
                    samples[mode].append(elapsed / 1e6)
        for mode, times in samples.items():
            print(f'{mode}: {median(times):.3f} ms per million-element traversal')
