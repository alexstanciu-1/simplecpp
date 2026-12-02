"""Measure production-generated application vectors and a checked std::vector control."""
import argparse
import json
import os
from pathlib import Path
import random
import shutil
import statistics
import subprocess
import tempfile
import time

ROOT = Path(__file__).resolve().parents[2]
TEST = ROOT / 'tests/vector_storage'
CXX = ['clang++', '-std=c++23', '-O2', '-ffunction-sections', '-fdata-sections']


def run(args, **kw):
    return subprocess.run(args, check=True, **kw)


def native_modes():
    return ('concrete_buffer', 'shared_buffer') if os.getenv('SCPP_VECTOR_BASELINE') else ('shared_buffer',)


def publish(work, storage):
    path = work / storage
    root = Path(os.environ['SCPP_VECTOR_BASELINE']).resolve() if storage == 'concrete_buffer' else ROOT
    compiler = path / 'compiler'
    compiler.mkdir(parents=True)
    shutil.copy(root / 'compiler/boot.php', compiler)
    for child in (root / 'compiler').iterdir():
        if child.name[:2].isdigit() or child.name in ('types', 'host', 'compiler'):
            (compiler / child.name).symlink_to(child)
    (path / 'tools').symlink_to(root / 'tools')
    meta = json.loads((root / 'runtime/metadata/runtime.json').read_text())
    if meta['vector']['storage'] != storage:
        raise ValueError(f'{root} does not provide {storage}')
    profile = path / 'meta.json'
    profile.write_text(json.dumps(meta))
    layout = ROOT / 'build/clang/native-layout'
    for mode, output in [('compiler', compiler / 'generated'), ('runtime', path / 'runtime')]:
        run(['php', root / 'tools/api_generator/generate.php', 'emit-' + mode, profile,
             root / 'runtime/metadata/publication.json', layout / 'facts.json', layout / 'context.json', output])
    return path


def sources(count, steps, reserve):
    phs = []
    cpp = ['#include <vector>\n#include <cstdint>\n']
    phs_reserve = f'$rows->reserve({steps+2});' if reserve else ''
    cpp_reserve = f'v.reserve({steps+2});' if reserve else ''
    for i in range(count):
        seed = 1 + i % 23
        phs.append(f"""data struct Row{i} {{ public int $id; public int $amount; }}
function run{i}(): int {{
    $rows vector<Row{i}> = [];
    {phs_reserve}
    $rows[] = {{id: 1, amount: 0}};
    $rows[] = {{id: 2, amount: {seed}}};
    $i = 0;
    while ($i < {steps}) {{
        $rows[] = $rows[$i];
        $i++;
    }}
    return $rows[{steps+1}]->amount;
}}
""")
        cpp.append(f"""struct Row{i} {{ std::int64_t id, amount; }};
std::int64_t run{i}() {{
    std::vector<Row{i}> v;
    {cpp_reserve}
    v.push_back({{1,0}});
    v.push_back({{2,{seed}}});
    for (std::int64_t i=0; i<{steps}; ++i) v.push_back(v.at(i));
    return v.at({steps+1}).amount;
}}
""")
    calls = '\n'.join(f'$sum += run{i}();' for i in range(count))
    phs.append('$sum = 0;\n' + calls + '\nreturn $sum;\n')
    cpp.append('namespace App { int scpp_entry_body() { int sum=0;\n' +
               calls.replace('$sum', 'sum') + '\nreturn sum; } }\n')
    return ''.join(phs), ''.join(cpp)


def benchmark(work, paths, count, steps, reserve):
    phs, std = sources(count, steps, reserve)
    fixture = work / 'rows.phs'
    fixture.write_text(phs)
    expected = sum(1 + i % 23 for i in range(count))
    repeats = max(4, 8000000 // (count * steps))
    driver = work / 'driver.cpp'
    driver.write_text(f"""#include <chrono>
#include <cstdio>
#include <sys/resource.h>
namespace App {{ int scpp_entry_body(); }}
int main() {{
    rusage before, after;
    getrusage(RUSAGE_SELF, &before);
    auto start = std::chrono::steady_clock::now();
    for (int i=0;i<{repeats};++i) if (App::scpp_entry_body() != {expected}) return 1;
    auto elapsed = std::chrono::steady_clock::now() - start;
    getrusage(RUSAGE_SELF, &after);
    std::printf("%.6f %.6f\\n", std::chrono::duration<double,std::nano>(elapsed).count()/{repeats*count*steps}.0, (after.ru_minflt-before.ru_minflt)/{repeats*count}.0);
}}
""")
    driver_o = work / 'driver.o'
    run([*CXX, '-c', driver, '-o', driver_o])
    stats = {}
    apps = {}
    for mode, path in paths.items():
        dest = path / f'{count}-{steps}-{int(reserve)}'
        dest.mkdir()
        unit = dest / 'rows.cpp'
        flags = list(CXX)
        objects = []
        if mode == 'std':
            unit.write_text(std)
        else:
            pub = path / 'runtime'
            for folder in (pub / 'public', pub / 'private', ROOT / 'runtime/src/sequence',
                           ROOT / 'runtime/src/numeric', ROOT / 'runtime/src/hash'):
                flags += ['-I', folder]
            with unit.open('w') as stream:
                start = time.perf_counter()
                timing = run(['php', '-d', 'memory_limit=-1', TEST / 'emit.php', path / 'compiler', fixture, '--timings'],
                             stdout=stream, stderr=subprocess.PIPE, text=True)
                emit = time.perf_counter() - start
            if unit.read_text().count('vector_cursor_access::borrow(') != (count if mode == 'shared_buffer' else 0):
                raise RuntimeError(f'{mode}: unexpected prepared cursor count')
            for source in [ROOT / 'runtime/src/entry/entry.cpp', ROOT / 'runtime/src/sequence/shared_vector_storage.cpp']:
                obj = path / (source.stem + '.o')
                if not obj.exists():
                    run([*flags, '-c', source, '-o', obj])
                objects.append(obj)
        obj = dest / 'rows.o'
        rss = dest / 'rss'
        start = time.perf_counter()
        run(['/usr/bin/time', '-f', '%M', '-o', rss, *flags, '-ftime-trace', '-Dmain=source_main',
             '-c', unit, '-o', obj])
        compile_time = time.perf_counter() - start
        start = time.perf_counter()
        app = dest / 'app'
        run([*CXX, '-fuse-ld=mold', '-Wl,--gc-sections', driver_o, obj, *objects, '-o', app])
        link = time.perf_counter() - start
        trace = json.loads(obj.with_suffix('.json').read_text())
        totals = {e['name']: e['dur']/1e6 for e in trace['traceEvents'] if e['name'].startswith('Total ')}
        text = subprocess.check_output(['size', '-A', app], text=True)
        stats[mode] = dict(models=count, appends=steps, reserved=reserve, cpp_bytes=unit.stat().st_size, application_compile_s=round(compile_time,3),
                           front_s=totals['Total Frontend'], backend_s=totals['Total Backend'],
                           link_s=round(link,3), compile_peak_kib=int(rss.read_text()), exe_bytes=app.stat().st_size,
                           text_bytes=int(next(row.split()[1] for row in text.splitlines() if row.startswith('.text '))))
        if mode != 'std':
            stats[mode]['php_emit_process_s'] = round(emit,3)
            stats[mode].update(json.loads(timing.stderr))
        apps[mode] = app
    rng = random.Random(971)
    samples = {mode: [] for mode in apps}
    faults = {mode: [] for mode in apps}
    for iteration in range(8):
        order = list(apps)
        rng.shuffle(order)
        for mode in order:
            value, pages = map(float, subprocess.check_output([apps[mode]], text=True).split())
            if iteration:
                samples[mode].append(value)
                faults[mode].append(pages)
    for mode, times in samples.items():
        print(mode, json.dumps(stats[mode] | dict(ns_per_append=statistics.median(times),
              min_ns=min(times), max_ns=max(times), minor_faults_per_vector=statistics.median(faults[mode]))), flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--models', nargs='+', type=int, default=[1, 320])
    parser.add_argument('--steps', nargs='+', type=int, default=[2048])
    parser.add_argument('--reserve', action='store_true')
    parser.add_argument('--libcxx', action='store_true')
    args = parser.parse_args()
    if args.libcxx:
        CXX.append('-stdlib=libc++')
    if any(n <= 0 or n % 2 for n in args.steps):
        parser.error('steps must be positive and even')
    with tempfile.TemporaryDirectory(prefix='scpp-production-vectors-') as tmp:
        work = Path(tmp)
        paths = {mode: publish(work, mode) for mode in native_modes()}
        paths['std'] = work / 'std'
        paths['std'].mkdir()
        for count in args.models:
            for steps in args.steps:
                benchmark(work, paths, count, steps, args.reserve)
