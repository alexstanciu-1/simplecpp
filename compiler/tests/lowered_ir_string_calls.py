"""Compile each source unit independently and check the binary string calling conventions."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import argparse
import os
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
source = root / 'compiler/tests/fixtures/lowered_ir/string_calls'
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
parser.add_argument('--unique', action='store_true')
parser.add_argument('--check-leaks', action='store_true')
args = parser.parse_args()
if args.unique:
    source = source.with_name('unique_calls')


def check(mode, work):
    out = work / mode
    subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, source, out], cwd=root,
                   env={**os.environ, 'XDEBUG_MODE': 'off'}, check=True, stdout=subprocess.DEVNULL)
    units = sorted(out.rglob('*.cpp'))
    if mode == 'llvm':
        units = sorted(out.glob('*.ll'))
        if args.unique:
            provider = (out / 'provider.ll').read_text()
            relay = provider.split('define ptr @fn_relay_product(', 1)[1].split('\n}', 1)[0]
            assert '@scpp_owner_take(' in relay
            assert '@scpp_owner_allocate' not in relay and '@scpp_owner_retain' not in relay
        for unit in units:
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
        native = root / 'compiler/05_backend/emit_llvm/native'
        units += [native / 'entry.cpp', native / 'cleanup.cpp', native / 'owners.cpp']
    objects = []
    for i, unit in enumerate(units):
        obj = out / f'unit{i}.o'
        subprocess.run([args.clang, '-O2', '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public',
                        '-c', unit, '-o', obj], check=True)
        objects.append(obj)
    exe = out / 'app'
    subprocess.run([args.clang, '-stdlib=libc++', *objects, args.archive,
                    *(['-fsanitize=leak'] if args.check_leaks else []), '-o', exe], check=True)
    message = b'A\0B' * 16
    prefix = message * 2 + b'!65:255:0:D'
    expected = prefix + message + b'copy' + message + (message + b'slot') * 2 + b'returned'
    expected += b"-17::1:[" + message + b"slot][-17][false](-17)"
    cases = [([], (17, expected + message + b'slotheld', b'')),
                         (['throw'], (1, expected, b'in provider\n')),
                         (['bad', 'index'], (1, prefix, b'sequence_index_out_of_range\n')),
                         (['bad', 'byte', 'first'], (1, prefix, b'integer_cast_out_of_range\n')),
                         (['throw', 'after', 'first', 'argument'], (1, b'FH', b'second argument\n')),
                         (['throw', 'during', 'owned', 'string', 'init'], (1, b'SD', b'in suffix\n')),
                         (['throw', 'during', 'second', 'echo', 'operand', 'lookup'],
                          (1, b'prior', b'ownership_empty_access\n')),
                         (['throw', 'during', 'replacement', 'of', 'returned', 'shared', 'owner'],
                          (1, b'HRFHH', b'in factory\n'))]
    if args.unique:
        cases = [([], (17, b'', b'')), (['moved'], (1, b'', b'ownership_empty_access\n')),
                 (['fail', 'later'], (1, b'DRFDG', b'later argument\n')),
                 (['enter', 'then', 'drop'], (19, b'DRCDG', b''))]
    for argv, result in cases:
        run = subprocess.run([exe, *argv], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == result, (mode, run)


with tempfile.TemporaryDirectory() as tmp, ThreadPoolExecutor(max_workers=3) as pool:
    jobs = [pool.submit(check, mode, Path(tmp)) for mode in ('current-cpp', 'cpp', 'llvm')]
    for job in jobs:
        job.result()
