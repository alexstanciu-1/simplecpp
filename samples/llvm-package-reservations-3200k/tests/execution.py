"""Measure full Stage 4 process execution separately from compilation and validate every result."""
import argparse
import json
import os
from pathlib import Path
import random
import shutil
import statistics
import subprocess
import sys
import time

sample = Path(__file__).resolve().parents[1]
repo = sample.parents[1]
sys.path.insert(0, str(repo / 'samples/tests'))
from native_revision import compile_native


def build(project, work, backend, php, jobs, *, label=None, selection=None):
    output = work / (label or backend)
    build_dir = repo / 'build/clang'
    command = [php, '-d', 'memory_limit=-1', repo / 'compiler/main.php']
    if backend == 'llvm':
        command.append('llvm')
    start = time.perf_counter_ns()
    subprocess.run([*command, 'project', project, build_dir / 'native-layout/facts.json', output],
                   check=True, stdout=subprocess.DEVNULL, env={**os.environ, **(selection or {})})
    emitted = time.perf_counter_ns()
    program, objects, linked, compile_ms, link_ms = compile_native(output, backend, repo, build_dir / 'libscpp_runtime.a', jobs, ['-O2'])
    finished = time.perf_counter_ns()
    assert linked and objects, output
    (output / 'cold-build-ms.json').write_text(json.dumps({
        'jobs': jobs, 'optimization': '-O2', 'objects': len(objects),
        'source_to_generated': (emitted - start) / 1e6,
        'native_driver': (finished - emitted) / 1e6,
        'object_compile': compile_ms, 'link': link_ms,
        'source_to_executable': (finished - start) / 1e6,
    }, indent=2) + '\n')
    return program


def measure(programs, repeats):
    booking = 2553 + 2 * 8200
    expected = {'startup': b'', 'cycles': f'{30000 * (2 * booking + 1 + 2 * 2553)} 1 1\n'.encode()}
    lines = []
    for operator in range(937):
        annual = sum(2500 + (137 * operator + 53 * month + 211 * product) % 3200 + 300 * product
                     for month in range(1, 13) for product in range(4))
        lines.append(f'{operator} {annual}\n')
    expected['audit'] = ''.join(lines).encode()
    rng = random.Random(72)
    observations = {}
    for arg, output in expected.items():
        times = {name: [] for name in programs}
        for iteration in range(1 + repeats):
            order = list(programs)
            rng.shuffle(order)
            for name in order:
                start = time.perf_counter_ns()
                result = subprocess.run([programs[name], arg], capture_output=True, check=True)
                elapsed = (time.perf_counter_ns() - start) / 1e6
                assert (result.stdout, result.stderr) == (output, b''), (name, arg)
                if iteration:
                    times[name].append(elapsed)
        observations[arg] = times
    return observations


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path, help='New directory for the isolated project and outputs')
    parser.add_argument('--php', default='php8.5')
    parser.add_argument('--jobs', type=int, default=8)
    parser.add_argument('--repeats', type=int, default=9)
    parser.add_argument('--middleware', action='store_true', help='Compare current C++, middleware C++ and fresh LLVM on the same input')
    args = parser.parse_args()
    work = args.work.resolve()
    work.mkdir(parents=True)
    project = work / 'app'
    shutil.copytree(sample / 'app', project)
    entry = project / 'main.phs'
    before, after = entry.read_text().split('if (count', 1)
    entry.write_text(before + (sample / 'tests/execution.phs').read_text() + 'if (count' + after)
    if args.middleware:
        programs = {
            'cpp': build(project, work, 'cpp', args.php, args.jobs, selection={'SCPP_CPP_BACKEND':'cpp'}),
            'cpp_via_middleware': build(project, work, 'cpp', args.php, args.jobs, label='cpp_via_middleware',
                                        selection={'SCPP_CPP_BACKEND':'cpp_via_middleware'}),
            'fresh': build(project, work, 'llvm', args.php, args.jobs, label='fresh', selection={'SCPP_LLVM_BACKEND':'fresh'}),
        }
    else:
        programs = {backend: build(project, work, backend, args.php, args.jobs) for backend in ('llvm', 'cpp')}
    results = measure(programs, args.repeats)
    (work / 'execution-ms.json').write_text(json.dumps(results, indent=2) + '\n')
    for case, times in results.items():
        print(case, {name: round(statistics.median(values), 3) for name, values in times.items()})
