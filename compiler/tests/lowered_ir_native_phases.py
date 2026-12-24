"""Measure the existing multi-unit flow batch with a cold native build and a separate split-phase replay."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import json
import os
import statistics
import subprocess
import time


def measure(project, work, modes, emit, clang, archive, root, helpers, expected_exits=(90, 63, 3)):
    library = '-stdlib=' + os.environ.get('SCPP_BENCH_STDLIB', 'libc++')
    common = [clang, '-O2', '-g0', '-std=c++23', library, '-I', root / 'runtime/generated/public']

    def timed(action):
        start = time.perf_counter_ns()
        action()
        return (time.perf_counter_ns() - start) / 1e6

    def parallel(commands):
        with ThreadPoolExecutor(max_workers=4) as pool:
            list(pool.map(lambda cmd: subprocess.run(cmd, check=True, capture_output=True), commands))

    for mode in modes:
        out = work / ('native-' + mode)
        start = time.perf_counter_ns()
        receipt = emit(mode, project, out)
        cpp = sorted(out.rglob('*.cpp')) if mode != 'llvm' else [*helpers, *out.glob('runtime_bindings.cpp')]
        ir = sorted(out.glob('*.ll'))
        inputs = cpp + ir
        objects = [out / f'{i}.o' for i in range(len(inputs))]
        compile_ms = timed(lambda: parallel([common + ['-c', p, '-o', o] for p, o in zip(inputs, objects)]))
        exe = out / 'app'
        link_ms = timed(lambda: subprocess.run([clang, '-fuse-ld=lld', library, *objects, archive, '-o', exe], check=True))
        total_ms = (time.perf_counter_ns() - start) / 1e6

        def execute():
            for n, expected in enumerate(expected_exits):
                r = subprocess.run([exe, *['arg'] * n], capture_output=True)
                assert (r.returncode, r.stdout, r.stderr) == (expected, b'', b''), (mode, r)

        execution_ms = statistics.median(timed(execute) for _ in range(9)) / len(expected_exits)
        bc = [out / f'{i}.bc' for i in range(len(cpp))]
        frontend = timed(lambda: parallel([common + ['-emit-llvm', '-Xclang', '-disable-llvm-passes', '-c', p, '-o', b]
                                           for p, b in zip(cpp, bc)]))
        codegen = timed(lambda: parallel([[clang, '-O2', '-c', b, '-o', o] for b, o in zip(bc + ir, objects)]))
        print(mode, json.dumps(dict(objects=len(objects), compile_ms=compile_ms, link_ms=link_ms, end_to_end_ms=total_ms,
                                    process_ms=execution_ms, replay_frontend_ms=frontend, replay_codegen_ms=codegen,
                                    php=receipt)), flush=True)
