"""Measure four PHP-flavor translation units sharing sixteen model types through a retained build."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import time
from production import ROOT, native_modes, publish, run, sources

COUNT, UNITS = 16, 4


def measure(work, mode):
    path = publish(work, mode)
    app, output, native = [path / name for name in ('app', 'output', 'native')]
    for folder in (app, native):
        folder.mkdir()
    tests = path / 'compiler/tests'
    tests.mkdir()
    shutil.copy(ROOT / 'compiler/tests/incremental_executable.php', tests)
    (app / 'module.json').write_text('{"entry":"main.phs"}')
    definitions = []
    calls = []
    for i in range(COUNT):
        definitions.append(f'data struct Row{i} {{ public int $id; public int $amount; }}')
    types = app / 'types.phs'
    types.write_text('\n'.join(definitions))
    for unit in range(UNITS):
        functions = []
        for i in range(COUNT):
            template, _ = sources(1, 2048, False)
            body = template[template.index('function run0'):template.index('$sum = 0;')]
            name = f'run{unit}_{i}'
            functions.append(body.replace('run0', name).replace('Row0', f'Row{i}'))
            calls.append(name + '()')
        (app / f'part{unit}.phs').write_text('\n'.join(functions))
    (app / 'main.phs').write_text('return ' + '+'.join(calls) + ';')
    libflags = ['clang++','-stdlib=libc++','-std=c++23','-O2','-ffunction-sections','-fdata-sections',
                '-I', path / 'runtime/public', '-I', path / 'runtime/private']
    for group in ('numeric','sequence','hash'):
        libflags += ['-I', ROOT / 'runtime/src' / group]
    runtime = []
    for source in (path / 'runtime/src/runtime.cpp', ROOT / 'runtime/src/entry/entry.cpp'):
        obj = native / (source.stem + '.o')
        run([*libflags,'-c',source,'-o',obj])
        runtime.append(obj.name)
    proc = subprocess.Popen(['php', tests / 'incremental_executable.php', app, output],
                            stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
    try:
        for phase in ('clean','unchanged','element_edit'):
            if phase == 'element_edit':
                types.write_text(types.read_text().replace('public int $id;', 'public int $pad; public int $id;', 1))
                stamp = int(time.time()) + 2
                os.utime(types, (stamp, stamp))
            proc.stdin.write('"run"\n')
            proc.stdin.flush()
            report = json.loads(proc.stdout.readline())
            if 'error' in report: raise RuntimeError(report['error'])
            manifest = json.loads((output / 'manifest.json').read_text())
            objects = []
            lines = ['rule compile', '  command = ' + ' '.join(map(str,libflags)) +
                     ' -ftime-trace -MD -MF $out.d -c $in -o $out',
                     '  deps = gcc', '  depfile = $out.d', 'rule link',
                     '  command = clang++ -stdlib=libc++ -fuse-ld=mold -Wl,--gc-sections $in -o $out']
            for unit in manifest['translation_units']:
                obj = hashlib.sha256(unit.encode()).hexdigest()[:16] + '.o'
                objects.append(obj)
                lines.append(f'build {obj}: compile {output / unit}')
            lines += ['build app: link ' + ' '.join(objects + runtime),'default app']
            graph = native / 'build.ninja'
            content = '\n'.join(lines)+'\n'
            if not graph.exists() or graph.read_text()!=content: graph.write_text(content)
            before = {o:(native/o).stat().st_mtime_ns for o in objects if (native/o).exists()}
            start = time.perf_counter()
            run(['ninja','-j4'],cwd=native,stdout=subprocess.DEVNULL)
            wall = time.perf_counter()-start
            changed = [o for o in objects if (native/o).stat().st_mtime_ns != before.get(o)]
            assert bool(changed) == (phase != 'unchanged')
            result = subprocess.run([native/'app'])
            assert result.returncode == UNITS*COUNT, result.returncode
            totals = {'Total Frontend':0, 'Total Backend':0}
            for obj in changed:
                trace = json.loads((native/obj).with_suffix('.json').read_text())
                for e in trace['traceEvents']:
                    if e['name'] in totals: totals[e['name']] += e['dur']/1e6
            print(mode, phase, json.dumps(dict(prepared=report['preparation'], php_ms=report['php_ms'],
                  emitted=len(report['emitted_sources']), native_jobs=len(changed), wall_s=round(wall,4),
                  exe_bytes=(native/'app').stat().st_size, stages_s=totals)),flush=True)
    finally:
        proc.stdin.close()
        proc.wait(timeout=10)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='scpp-vector-multi-') as tmp:
        for mode in native_modes():
            measure(Path(tmp),mode)
