"""BQ06 Release monitoring on dev002. Each JSON line records one clean project."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import re
import statistics
import subprocess
from tempfile import TemporaryDirectory
import time

MODES = ('visible', 'hidden', 'explicit', 'concrete')
CASES = [kind + '-' + mode for kind in ('twice', 'many', '2048', '2056') for mode in MODES]
CASES += ['twice-local', 'twice-method', 'twice-method_local']
TRACE = r"""
#include <stdio.h>
#include <stdlib.h>
static size_t allocs, releases, total;
void *scratch_malloc(size_t n) { ++allocs; total += n; return malloc(n); }
void scratch_free(void *owner) { ++releases; free(owner); }
__attribute__((destructor)) static void report(void) {
    fprintf(stderr,"%zu %zu %zu\n", allocs, releases, total);
}
"""


def frame(size, mode, count):
    extent = (size - 16) // 8 - 128
    helper = f"""data struct Box<X> {{ public buffer<X,128> $big; public buffer<X,{extent}> $small; }}
function leaf<U>(Box<U> $x): int where U: Integer {{
    return 10*$x->big->initialized_count()+$x->small->initialized_count();
}}
function probe<T>(Box<T> $a): int where T: Integer {{ return leaf<T>($a); }}
"""
    main = f"""$v buffer<int,128>; $v->construct_next(cli_argc());
$w buffer<int,{extent}>; $w->construct_next(3); $w->construct_next(4);
$a Box<int> = {{big:$v, small:$w}};
$i=0; $r=0; $n={count}+cli_argc();
while ($i<$n) {{ $r+=probe<int>($a); ++$i; }}
echo $r;
"""
    if mode == 'explicit':
        helper = helper.replace('function ', '#[Specialize]\nfunction ')
    if mode == 'concrete':
        helper = re.sub(r' where [UT]: Integer|<[UTX]>', '', helper).replace('buffer<X,', 'buffer<int,')
        main = main.replace('Box<int>', 'Box').replace('probe<int>', 'probe')
    return helper, main, lambda argc: str(12 * (count + argc))


def scalar(kind, mode, count):
    width = 100 if kind == 'many' else 1
    generic = 'function twice<T>(T $x): T where T: Integer'
    concrete = 'function twice(uint32 $x): uint32'
    header = {'concrete': concrete, 'local': concrete, 'explicit': '#[Specialize]\n' + generic}.get(mode, generic)
    helper = header + ' {return $x+$x;}\n'
    target = 'twice' if header == concrete else 'twice<uint32>'
    main = ''
    if mode.startswith('method'):
        helper = ('data struct Arithmetic { public uint32 $base; '
                  'public function twice(uint32 $x):uint32 {return $x+$x+$this->base;} }\n')
        main = '$m Arithmetic={base:(uint32)0};\n'
        target = '$m->twice'
    if mode.endswith('local'):
        main = helper + main
        helper = '// definition colocated with caller\n'
    calls = [target]
    if width > 1:
        calls = [f'caller_{i}' for i in range(width)]
        for name in calls:
            main += f'function {name}(uint32 $x):uint32 {{return {target}($x);}}\n'
    batches = max(1, count // width)
    main += f'$seed=(uint32)cli_argc(); $x=$seed; $i=0; $j=0; $n={batches}+cli_argc();\nwhile ($j<$n) {{\n'
    for name in calls:
        main += f'    $x={name}($x)+(uint32)$i+$seed; ++$i;\n'
    main += '    ++$j;\n}\necho (int)$x;\n'

    def expected(argc):
        steps = (batches + argc) * width
        # The 32-bit recurrence discards all bits contributed before the final 32 steps.
        x = argc
        for i in range(max(0, steps - 32), steps):
            x = (2 * x + i + argc) & 0xffffffff
        return str(x)
    return helper, main, expected


def instrument(paths, folder, expected):
    folder.mkdir()
    files = []
    for i, unit in enumerate(paths):
        app = unit.read_text().replace('declare ptr @malloc(i64)', 'declare ptr @malloc(i64)\n'
                                       'declare ptr @scratch_malloc(i64)\ndeclare void @scratch_free(ptr)')
        for site in ('%heap = call ptr ', '%frame.fixed = call ptr '):
            app = app.replace(site + '@malloc(', site + '@scratch_malloc(')
        for site in ('%frame.final', '%frame.fixed'):
            app = app.replace('call void @free(ptr ' + site + ')', 'call void @scratch_free(ptr ' + site + ')')
        path = folder / f'unit-{i}.ll'
        path.write_text(app)
        files.append(path)
    (folder / 'trace.c').write_text(TRACE)
    subprocess.run(['clang-18', '-O2', *files, 'trace.c', '-o', 'trace'], cwd=folder, check=True, timeout=90)
    result = subprocess.run([folder / 'trace', 'seed'], text=True, capture_output=True, check=True, timeout=30)
    a, f, b = map(int, result.stderr.split())
    if result.stdout != expected or a != f:
        raise AssertionError(result)
    return dict(frame_allocs=a, frame_frees=f, frame_bytes=b)


def inspect(root, binary, frame_size, expected):
    generated = root / '.scpp/release/compiler/generated'
    sources = json.loads((generated / 'llvm-manifest.json').read_text())['sources']
    units = [generated / filename for filename in dict.fromkeys(sources.values())]
    for unit in units:
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True, timeout=30)
    app = ''.join((generated / f).read_text() for name, f in sources.items() if name.startswith('app/'))
    asm = subprocess.check_output(['llvm-objdump-18', '-d', '--no-show-raw-insn', binary], text=True)
    (root.parent / 'disassembly.txt').write_text(asm)
    sizes = subprocess.check_output(['llvm-size-18', binary], text=True).splitlines()[1].split()
    out = dict(executable_bytes=binary.stat().st_size, text_bytes=int(sizes[0]), app_ir_bytes=len(app.encode()),
               definitions=len(re.findall(r'^define ', app, re.M)),
               visible_copies=len(re.findall(r'^define available_externally ', app, re.M)))
    for name, body in re.findall(r'^[0-9a-f]+ <([^>]+)>:\n((?:[ \t].*\n)+)', asm, re.M):
        if name != 'main' and not ('probe' in name or 'twice' in name):
            continue
        instructions = re.findall(r'^\s*[0-9a-f]+:\s+(\S+)[ \t]*(.*)$', body, re.M)
        calls = Counter()
        for op, args in instructions:
            if op.startswith('call'):
                calls[args.split('<')[-1].rstrip('>') if '<' in args else 'indirect'] += 1
        out[name] = dict(instructions=len(instructions), calls=dict(calls))
    if 'main' not in out:
        raise AssertionError('missing optimized main')
    if frame_size:
        out.update(instrument(units, root.parent / 'trace', expected))
    return out


def measure(args, case, root):
    kind, mode = case.split('-')
    env = dict(os.environ, XDEBUG_MODE='off')
    env.pop('SCPP_GENERIC_VISIBILITY', None)
    if mode == 'hidden':
        env['SCPP_GENERIC_VISIBILITY'] = 'shared'
    size = int(kind) if kind.isdecimal() else None
    helper, main, expected = frame(size, mode, args.frame_iterations) if size else scalar(kind, mode, args.iterations)
    root.mkdir(parents=True)
    (root / 'module.json').write_text('{"name":"app","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}')
    (root / 'helper.phs').write_text(helper)
    caller = root / 'main.phs'
    caller.write_text(main)
    binary = root / 'build/release' / root.name
    rss = root.parent / 'rss'

    def timed(cmd, memory=False):
        if memory:
            cmd = ['/usr/bin/time', '-f', '%M', '-o', rss, *cmd]
        start = time.perf_counter_ns()
        result = subprocess.run(cmd, env=env, text=True, stdout=subprocess.PIPE, timeout=180, check=True)
        return round((time.perf_counter_ns() - start) / 1e6, 4), result.stdout

    def execute(argc, memory=False):
        elapsed, stdout = timed([binary] + ['seed'] * (argc - 1), memory)
        if stdout != expected(argc):
            raise AssertionError((case, argc, expected(argc), stdout))
        return elapsed

    build = [args.sdk.resolve() / 'scpp', 'build', root, '--release']
    cold, _ = timed(build, True)
    peak = int(rss.read_text())
    execute(1)
    execute(2, True)
    run_peak = int(rss.read_text())
    runs = [execute(2) for _ in range(args.runs)]
    caller.write_text(main + '// caller edit\n')
    edit, _ = timed(build, True)
    execute(2)
    out = dict(case=case, build_ms=cold, edit_ms=edit, peak_kib=peak, edit_peak_kib=int(rss.read_text()),
               run_peak_kib=run_peak, process_ms=statistics.median(runs), samples_ms=runs, stdout=expected(2))
    out.update(inspect(root, binary, size, expected(2)))
    if size and mode == 'hidden' and out['frame_allocs'] != (args.frame_iterations + 2 if size > 2048 else 0):
        raise AssertionError(out)
    return out


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--out', type=Path, help='fresh directory for projects and disassembly')
    parser.add_argument('--only', nargs='+', choices=CASES, default=CASES)
    parser.add_argument('--iterations', type=int, default=1000000)
    parser.add_argument('--frame-iterations', type=int, default=50000)
    parser.add_argument('--runs', type=int, default=7)
    parser.add_argument('--samples', type=int, default=1, help='independent cold projects per profile')
    args = parser.parse_args()
    with TemporaryDirectory(prefix='bq06-') as tmp:
        base = args.out.resolve() if args.out else Path(tmp)
        for sample in range(args.samples):
            for case in args.only:
                project = base / f'{case}-{sample}' / 'app'
                print(json.dumps(dict(sample=sample, **measure(args, case, project))), flush=True)
