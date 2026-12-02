"""Measure four vector fields per model with identical owning string elements."""
from pathlib import Path
import random
import statistics
import subprocess
import tempfile
from production import ROOT, native_modes, publish, run, CXX

with tempfile.TemporaryDirectory(prefix='scpp-vector-memory-') as tmp:
    work = Path(tmp)
    owners = {}
    for mode in (*native_modes(), 'std'):
        if mode != 'std':
            path = publish(work, mode)
            pub = path / 'runtime'
            flags = [*CXX, '-stdlib=libc++', '-I', pub / 'public', '-I', pub / 'private']
            for name in ('numeric', 'sequence', 'hash'):
                flags += ['-I', ROOT / 'runtime/src' / name]
            obj = path / 'runtime.o'
            run([*flags, '-c', pub / 'src/runtime.cpp', '-o', obj])
        control = ['-DSTD_VECTOR_CONTROL'] if mode == 'std' else []
        exe = work / mode / 'memory' if mode != 'std' else work / 'std-memory'
        run([*flags, *control, Path(__file__).with_name('model_memory.cpp'), obj,
             '-Wl,--gc-sections', '-o', exe])
        for every in (0, 8, 1):
            print(mode, flush=True, end=' ')
            run([exe, str(every)])
        owners[mode] = work / ('owned-' + mode)
        run([*flags, *control, Path(__file__).with_name('owned_values.cpp'), obj,
             '-Wl,--gc-sections', '-o', owners[mode]])
    samples = {mode: [] for mode in owners}
    rng = random.Random(675)
    for rep in range(8):
        order = list(owners)
        rng.shuffle(order)
        for mode in order:
            value = float(subprocess.check_output([owners[mode]], text=True))
            if rep:
                samples[mode].append(value)
    for mode, times in samples.items():
        print(mode, 'owned lifecycle ns/element', statistics.median(times), min(times), max(times))
