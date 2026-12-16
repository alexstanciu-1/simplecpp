"""Compare the Category 9 outcomes and optionally benchmark generated providers in paired rounds."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import json
import os
from pathlib import Path
import random
from statistics import median
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
native = root / 'compiler/05_backend/emit_llvm/native'
modes = ['cpp', 'llvm']
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
parser.add_argument('--benchmark', action='store_true')
records = parser.add_mutually_exclusive_group()
records.add_argument('--inline-records', action='store_true', help='Verify inline record truth and cleanup')
records.add_argument('--nullable-string-conditions', action='store_true', help='Compare nullable string conditions with PHP')
records.add_argument('--optional-records', action='store_true', help='Verify local optional record storage and cleanup')
records.add_argument('--optional-record-returns', action='store_true', help='Verify cross-file optional record returns')
records.add_argument('--optional-record-parameters', action='store_true', help='Verify cross-file optional record parameters')
records.add_argument('--optional-record-fields', action='store_true', help='Verify inline and shared optional record fields')
parser.add_argument('--check-leaks', action='store_true')
options = parser.parse_args()
if options.benchmark and any((options.inline_records, options.nullable_string_conditions, options.optional_records,
                              options.optional_record_returns, options.optional_record_parameters, options.optional_record_fields)):
    parser.error('--benchmark requires the conditional values fixture')
if options.optional_record_fields:
    fixture_name = 'optional_record_fields'
elif options.optional_record_parameters:
    fixture_name = 'optional_record_parameters'
elif options.optional_record_returns:
    fixture_name = 'optional_record_returns'
elif options.optional_records:
    fixture_name = 'local_optional_records'
elif options.inline_records:
    fixture_name = 'inline_record_conditions'
elif options.nullable_string_conditions:
    fixture_name = 'nullable_string_conditions'
else:
    fixture_name = 'conditional_values'
fixture = root / 'compiler/tests/fixtures/lowered_ir' / fixture_name
clang = [options.clang, '-O2', '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public']
archive = options.archive


def run(cmd):
    return subprocess.check_output(cmd, cwd=root, env={**os.environ, 'XDEBUG_MODE': 'off'})


def verify(work, mode):
    out = work / mode
    stats = json.loads(run([options.php, 'compiler/tools/lowered_ir.php', mode, fixture, out]))
    providers = {}
    helpers = []
    units = sorted(out.rglob('*.ll' if mode == 'llvm' else '*.cpp'))
    if mode == 'llvm':
        for unit in units:
            run(['opt-18', '-passes=verify', '-disable-output', unit])
        helper_names = ['entry.cpp', 'cleanup.cpp']
        if options.optional_record_fields:
            helper_names.append('owners.cpp')
        if fixture_name != 'conditional_values':
            helper_names.append('errors.cpp')
        if not (options.inline_records or options.nullable_string_conditions):
            helper_names.append('boxed.cpp')
        helpers = [native / name for name in helper_names]
        if options.nullable_string_conditions:
            helpers.append(out / 'runtime_bindings.cpp')
    def compile_unit(item):
        i, unit = item
        obj = out / f'unit{i}.o'
        run([*clang, '-c', unit, '-o', obj])
        return obj

    inputs = list(enumerate(units + helpers))
    if options.optional_record_fields:
        with ThreadPoolExecutor(max_workers=3) as pool:
            objects = list(pool.map(compile_unit, inputs))
    else:
        objects = list(map(compile_unit, inputs))
    for unit, obj in zip(units, objects):
        if options.benchmark:
            for line in run(['nm', '--defined-only', obj]).decode().splitlines():
                for workload in ('category_cycles', 'nullable_cycles'):
                    if ' T ' in line and workload in line:
                        providers[workload] = obj, line.split()[-1]
    exe = out / 'app'
    run([*clang, *objects, archive, *(['-fsanitize=leak'] if options.check_leaks else []), '-o', exe])
    if options.nullable_string_conditions:
        oracle = out / 'oracle.php'
        oracle.write_bytes(b'<?php\n' + (fixture / 'main.phs').read_bytes())
        expected = run([options.php, oracle])
        result = subprocess.run([exe], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), (mode, expected, result)
        return stats
    if options.optional_record_fields:
        result = subprocess.run([exe], capture_output=True, timeout=5)
        def drop(sample_id):
            return f'D{sample_id}:heap-backed reading payload;'.encode()

        expected = (b'rhs;replacement failed;' + drop(1) + drop(2) + b'inline done;'
                    + b'reading present;' + drop(1) + b'reading empty;alias alive;owner present;'
                    + drop(4) + drop(3) + b'released;' + drop(3) + b'construction failed;')
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), (mode, result)
        return stats
    if options.optional_record_parameters:
        result = subprocess.run([exe], capture_output=True, timeout=5)
        drop = b'drop:heap-backed record passed to a by-value optional parameter;'
        expected = (b'origin;callee;' + drop + b'reset;later;' + drop + b'later argument threw;'
                    + b'callee;' + drop + b'callee threw;caller;' + drop)
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), (mode, result)
        return stats
    if options.optional_record_returns:
        result = subprocess.run([exe], capture_output=True, timeout=5)
        payload = b':heap-backed text in the returned inline record\n'
        expected = (b'0,0\nfallback ran\n9,0\nheld\nlookup failed\nD1' + payload
                    + b'replaced\nD3' + payload + b'discarded\nD2' + payload
                    + b'D4' + payload + b'condition present\npoint reset\nsaved 0,0\npoint reset\nabsent\n'
                    + b'inner finally\nouter finally\nreceived\nD5' + payload
                    + b'inner finally\nouter finally\nD6' + payload + b'return cancelled\n'
                    + b'inner finally\nouter finally\nlookup failed\nD7' + payload
                    + b'outer after cancellation\ninner cancelled\ndone\n')
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), (mode, result)
        return stats
    if options.optional_records:
        result = subprocess.run([exe], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (
            0, b'fallback;P;D1a;F;failed;D1ab;D1a;end;D1ab;D2x;D2x;unwind;C;construction failed;', b''), (mode, result)
        result = subprocess.run([exe, 'absent'], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (
            1, b'fallback;', b'carrier_no_value\n'), (mode, result)
        return stats
    if options.inline_records:
        result = subprocess.run([exe], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (
            0, b'INT|M1D1IM2D2NM3D3T7|FDxproducer failed|D', b''), (mode, result)
        return stats
    prefix = b'0:0;17:1;7:1;10:31:3899:42:1:2610:8:A\0B:17:0'
    for argv, status, error in [([], 0, b''), (['key'], 1, b'boxed_scalar_kind\n'),
                                (['false', 'sentinel'], 0, b''),
                                (['binary'] * 3, 1, b'boxed_scalar_kind\n'),
                                (['null'] * 4, 1, b'boxed_scalar_kind\n')]:
        p = subprocess.run([exe, *argv], capture_output=True, timeout=5)
        assert (p.returncode, p.stdout, p.stderr) == (status, prefix + (b'0' if len(argv) == 2 else b''), error), (mode, p)
    if options.benchmark:
        for workload in ('category_cycles', 'nullable_cycles'):
            obj, symbol = providers[workload]
            run([*clang, '-DCYCLES="' + symbol + '"', '-DNULLABLE=' + str(int(workload == 'nullable_cycles')),
                 fixture.parent / 'conditional_bench.cpp', obj, *(objects[-2:] if mode == 'llvm' else []),
                 archive, '-o', out / workload])
    return stats


with tempfile.TemporaryDirectory() as temp, ThreadPoolExecutor(max_workers=3) as pool:
    work = Path(temp)
    for mode, stats in zip(modes, pool.map(lambda m: verify(work, m), modes)):
        print(mode, 'verified', json.dumps(stats))
    if options.benchmark:
        for workload in ('category_cycles', 'nullable_cycles'):
            samples = {mode: [] for mode in modes}
            order = modes[:]
            rng = random.Random(901)
            for i in range(16):
                rng.shuffle(order)
                for mode in order:
                    ns = int(run([work / mode / workload, '100000']))
                    if i:
                        samples[mode].append(ns / 1e6)
            for mode, values in samples.items():
                print(f'{workload} {mode}: {median(values):.3f} ms per 100,000 iterations')

        # Isolate PHP emission from native compilation and the parallel verification phase.
        stages = ['publication_ns', 'body_ns', 'emit_ns', 'total_ns', 'process_peak_bytes']
        results = {m: {stage: [] for stage in stages} for m in modes}
        for i in range(12):
            rng.shuffle(order)
            for mode in order:
                obs = json.loads(run([options.php, 'compiler/tools/lowered_ir.php', mode, fixture, work / mode]))
                if i:
                    for stage in stages:
                        results[mode][stage].append(obs[stage])
        for mode, series in results.items():
            print(mode, 'paired PHP medians', {s: median(v) for s, v in series.items()})
