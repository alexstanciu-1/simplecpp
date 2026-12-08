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
parser.add_argument('--case', choices=['vector_prices', 'fixed_bytes', 'record_vectors', 'record_vector_drop_order', 'hash_prices', 'owner_hash', 'value_hash', 'hash_literals', 'hash_nested_fields', 'hash_authored_cleanup', 'hash_record_string', 'hash_record_vector', 'hash_record_shared', 'hash_record_shared_drop', 'hash_record_two_shared', 'hash_record_mixed', 'hash_record_embedded', 'hash_record_siblings', 'lowering_audit', 'traverse_records', 'hash_record_values', 'hash_record_cleanup', 'writable_records', 'writable_vector', 'await_vector', 'yield_vector'], default='vector_prices')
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
        if args.case == 'lowering_audit':
            helpers.append(native / 'errors.cpp')
        if args.case in ('hash_record_string', 'hash_record_vector', 'hash_record_shared', 'hash_record_shared_drop', 'hash_record_two_shared', 'hash_record_mixed', 'hash_record_embedded', 'hash_record_siblings'):
            helpers.append(out / 'runtime_bindings.cpp')
        if args.case in ('hash_nested_fields', 'hash_authored_cleanup', 'hash_record_string', 'hash_record_vector', 'hash_record_shared', 'hash_record_shared_drop', 'hash_record_two_shared', 'hash_record_mixed', 'hash_record_embedded', 'hash_record_siblings'):
            helpers.extend([native / 'errors.cpp', native / 'owners.cpp', native / 'hashes.cpp'])
        if args.case == 'await_vector':
            helpers.append(native / 'tasks.cpp')
        if args.case in ('owner_hash', 'yield_vector'):
            helpers.append(native / 'owners.cpp')
        if args.case in ('hash_prices', 'owner_hash', 'value_hash', 'hash_literals', 'writable_records', 'hash_record_values', 'hash_record_cleanup'):
            helpers.append(native / 'hashes.cpp')
    exe = out / 'app'
    run([*clang, *units, *helpers, archive, '-o', exe])
    expected = b'20:9:0:489:4:7' if args.case == 'vector_prices' else b'3:8:255:2:0:090:193:72:3:'
    if args.case == 'lowering_audit':
        for argv, result in [
            ([], (0, b'17/0/8/0|M7M227|AI3E8L3E8L3|E8L3', b'')),
            (['throw'], (1, b'17/0/8/0|M7M227|AE8L3E8L3E8L3', b'later\n')),
            (['plain'] * 2, (0, b'AI4L4L4|L4', b'')),
            (['plain'] * 3, (1, b'AL4L4L4', b'later\n')),
        ]:
            p = subprocess.run([exe, *argv], capture_output=True, timeout=5)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case == 'hash_record_values':
        for argv, result in [([], (0, b'D7D4|rD3D3|D4|D3D3D4D7|D7D4', b'')),
                             (['duplicate'], (1, b'D4D7D4D7D4', b'duplicate_initializer_key\n'))]:
            p = subprocess.run([exe, *argv], capture_output=True)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case == 'writable_records':
        for argv, result in [([], (0, b'0=4/12;1=4/12;4/19/27/31', b'')), (['throw'], (1, b'0=4/12;', b'iteration failed\n'))]:
            p = subprocess.run([exe, *argv], capture_output=True)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case in ('traverse_records', 'hash_record_cleanup'):
        cases = [(0, b'D4D7|0=41=7D9|D7D4D7', b''), (0, b'D4D7|0=4D9|D7D4D7', b''),
                 (1, b'D4D7|0=4D9D7D4D7', b'iteration failed\n')]
        if args.case == 'hash_record_cleanup':
            cases = [(0, b'D4D4D7D7|1=42=7D9|D4D7D7', b''), (0, b'D4D4D7D7|1=4D9|D4D7D7', b''),
                     (1, b'D4D4D7D7|1=4D9D4D7D7', b'iteration failed\n'), (0, b'D4D4D7D7|D4D7||D7', b'')]
        for count, result in enumerate(cases):
            p = subprocess.run([exe, *(['arg'] * count)], capture_output=True)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case == 'hash_record_siblings':
        label = b'invoice-0123456789-abcdefghijklmno'
        original, edited = b'E1D3D1', b'E2D4D2'
        before = original * 3 + b'|4right/6|2' + label + b'/7|' + original * 2
        written = edited * 2 + b'4right/6right?|2' + label + b'/7|9' + label + b'!/'
        last_original = b'E1D3P6D1P7'
        local = b'E9D3P6D1P7'
        cases = [
            (0, before + written + b'8|' + edited + original + edited + b'RE1D3D1P7|E2D4P6D2P8|', b''),
            (1, before + written + b'7|' + edited + original + edited * 2 + last_original, b'after write\n'),
            (1, before + edited * 2 + original + last_original, b'key failed\n'),
            (1, before + edited * 4 + original + last_original, b'duplicate_initializer_key\n'),
            (0, local, b''),
            (1, local, b'siblings live\n'),
        ]
        for count, expected in enumerate(cases):
            result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case in ('hash_record_mixed', 'hash_record_embedded'):
        label = b'invoice-0123456789-abcdefghijklmno'
        prefix = b'D1D1D1|2' + label + b'/7|D1D1'
        written = b'D2D22' + label + b'/7|9' + label + b'!/'
        cases = [
            (0, prefix + written + b'8|D2D1D2RD1P7|D2P8|', b''),
            (1, prefix + written + b'7|D2D1D2D2D1P7', b'after write\n'),
            (1, prefix + b'D2D2D1D1P7', b'key failed\n'),
            (1, prefix + b'D2D2D2D2D1D1P7', b'duplicate_initializer_key\n'),
        ]
        if args.case == 'hash_record_embedded':
            # Each logical Row destruction is preceded by its enclosing Envelope.
            cases = [(code, out.replace(b'D1', b'E1D1').replace(b'D2', b'E2D2'), err)
                     for code, out, err in cases]
        for count, expected in enumerate(cases):
            result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case == 'hash_record_two_shared':
        prefix = b'D1D1D1|alias7'
        cases = [
            (0, prefix + b'D2D2D2|77/87|D2D1RD1|D2P7P8|', b''),
            (0, prefix + b'D2D2D2|77/78|D2D1RD1|D2P8P7|', b''),
            (1, prefix + b'D2D2D2|77/87|D2D1D2P8D1P7', b'after replacement\n'),
            (0, prefix + b'D2D2D2|77/77|D2D1RD1|D2P7|', b''),
            (1, prefix + b'D2D2D2D2D1D1P7', b'duplicate_initializer_key\n'),
            (0, prefix + b'D2D2D2|77/88|D2D1RD1P7|D2P8|', b''),
        ]
        for count, expected in enumerate(cases):
            result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case in ('hash_record_shared', 'hash_record_shared_drop'):
        # The final scenario removes the last two table references separately.
        authored = args.case == 'hash_record_shared_drop'
        cases = [
            (0, b'D2D1|7D9D911/7/8|D9|D9D1D1D9P8D2D1D2D2P5D1P7' if authored else b'|711/7/8||P8P5P7', b''),
            (1, b'D1D2P5D1P4' if authored else b'P5P4', b'key failed\n'),
            (1, b'D1D2D1D2P5D1P4' if authored else b'P5P4', b'duplicate_initializer_key\n'),
            (1, b'D2D1|7D9D911/7/8|D9D1D1D9D9P8D2D1D2D2P5D1P7' if authored else b'|711/7/8|P8P5P7', b'after write\n'),
            (0, b'D3D3D3|D3|D3P6|' if authored else b'||P6|', b''),
        ]
        for count, expected in enumerate(cases):
            result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case in ('hash_record_string', 'hash_record_vector'):
        original = b'alpha-0123456789-0123456789-0123456789' if args.case == 'hash_record_string' else b'1'
        changed = original + b'!' if args.case == 'hash_record_string' else b'9'
        phases = b'D2D1|' + original + b'/D9D9' + original + b'/' + changed + b'|'
        for count, expected in enumerate([
            (0, phases + b'D9|D9D1D1D9D2D1D2D2D1', b''),
            (1, b'D1D2D1', b'key failed\n'),
            (1, b'D1D2D1D2D1', b'duplicate_initializer_key\n'),
            (1, phases + b'D9D1D1D9D9D2D1D2D2D1', b'after write\n'),
        ]):
            result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case == 'hash_authored_cleanup':
        phases = b'KD2D1|12D2|D9D912D2|92D2|'
        for count, expected in enumerate([
            (0, phases + b'D9|D9D2D1D2D2D1', b''),
            (1, b'KD1D2D1', b'key failed\n'),
            (1, b'KD1D2D1D2D1', b'duplicate_initializer_key\n'),
            (1, phases + b'D9D9D2D1D2D2D1', b'after write\n'),
        ]):
            result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case == 'hash_nested_fields':
        # Read copy, source, written field, throwing key, surviving field, nested write, replacement.
        complete = b'227!782'
        for count in range(4):
            argv = ['duplicate'] * count
            result = subprocess.run([exe, *argv], capture_output=True, timeout=5)
            expected = (0, b'|'.join([complete] * 3), b'') if count == 0 else (
                1, b'|'.join([complete] * (count - 1) + [b'227!7']), b'duplicate_initializer_key\n')
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, argv, result)
        return
    if args.case == 'hash_literals':
        cases = [(0, b'142536|5/7/5', b''), (1, b'141536', b'duplicate_initializer_key\n'),
                 (1, b'141', b'price failed\n')]
        for count, result in enumerate(cases):
            p = subprocess.run([exe, *(['arg'] * count)], capture_output=True)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case == 'yield_vector':
        for argc, (status, output, error) in enumerate([(0, b'4|D7D', b''), (0, b'4|D', b''),
                                                       (1, b'4|D', b'consumer failed\n'), (0, b'', b'')]):
            argv = ['arg'] * argc
            p = subprocess.run([exe, *argv], capture_output=True, timeout=5)
            assert (p.returncode, p.stdout, p.stderr) == (status, output, error), (mode, p)
        return
    if args.case in ('writable_vector', 'await_vector'):
        cases = ([(0, b'0=12D1=13/8D|12/8/4/10/0', b''), (1, b'0=12D1=13/8D', b'iteration\n')]
                 if args.case == 'writable_vector' else [(17, b'4/D9/D', b''), (1, b'4/D', b'after await\n')])
        for argv, result in zip([[], ['fail']], cases):
            p = subprocess.run([exe, *argv], capture_output=True, timeout=5)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case in ('owner_hash', 'value_hash'):
        expected = b'2:19/23|held|4=19;7=23;19;23;19|D4|expired|8|D7' if args.case == 'owner_hash' else b'4/7:2|2/9|15/26|11233822:7|'
        failure = b'owners live\n' if args.case == 'owner_hash' else b'hash_missing_key\n'
        for argv, status, error in [([], 0, b''), (['fail'], 1, failure)]:
            p = subprocess.run([exe, *argv], capture_output=True)
            assert (p.returncode, p.stdout, p.stderr) == (status, expected, error), (mode, p)
        if args.case == 'owner_hash':
            # Partial table, pending initializer, then the original field at scope exit.
            for argv in (['duplicate', 'integer'], ['duplicate', 'string', 'key']):
                p = subprocess.run([exe, *argv], capture_output=True, timeout=5)
                assert (p.returncode, p.stdout, p.stderr) == (1, b'D3D4D2', b'duplicate_initializer_key\n'), (mode, p)
        return
    if args.case == 'hash_prices':
        for argv, status, error in [([], 0, b''), (['missing'], 1, b'hash_missing_key\n')]:
            p = subprocess.run([exe, *argv], capture_output=True)
            assert (p.returncode, p.stdout, p.stderr) == (status, b'9:A\0B=9;A=7;22:13:7/31:', error), (mode, p)
        return
    if args.case in ('record_vectors', 'record_vector_drop_order'):
        prefix, drops = (b'P|4:P4:P9|', b'P' * 10) if args.case == 'record_vectors' else (b'4|4:94:9449|', b'9494449494944')
        for argv, code, tail, error in [([], 0, b'okS|', b''), (['throw'], 1, b'S', b'stop\n')]:
            p = subprocess.run([exe, *argv], capture_output=True)
            assert (p.returncode, p.stdout, p.stderr) == (code, prefix + tail + drops, error), (mode, p)
        return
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
