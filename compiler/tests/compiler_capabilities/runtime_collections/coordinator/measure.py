"""Serialized end-to-end comparison on dev002, from the checkout root."""
import json
import os
from pathlib import Path
import shutil
from statistics import median
import subprocess
import tempfile
import time

root = Path.cwd()
build = root / 'build/clang'
flags = ['-std=c++23', '-stdlib=libc++', '-O2', '-I', str(root / 'runtime/generated/public'),
         '-I', str(root / 'compiler/05_backend/native')]
os.environ.update(SCPP_COMPACT_BUFFER='1', SCPP_SHARED_GENERICS='unified', XDEBUG_MODE='off')
program = '''
$v RuntimeVector<int>; $m RuntimeHash<int,int>;
$i=0; while($i<100000){$v[]=$i; $m[$i]=$i; $i+=1;}
$sum=0; $i=0; while($i<100000){$sum+=$v[$i]; $sum+=$m[$i]; $i+=1;}
echo $sum;
'''


def timed(command):
    start = time.monotonic()
    p = subprocess.run(command, stdout=subprocess.PIPE)
    if p.returncode:
        print(p.stdout[-1500:])
        p.check_returncode()
    return (time.monotonic() - start) * 1000, p.stdout


def execute(binary):
    elapsed, output = timed([binary])
    assert output == b'9999900000', output
    return elapsed


def compile_module(src, dest, mode):
    elapsed, log = timed(['php', root / 'compiler/main.php', 'build', src,
                          build / 'native-layout/facts.json', dest / 'gen', dest / 'bin',
                          Path.cwd() / 'config.json', '--ir-' + mode])
    result = json.loads(log)
    return elapsed, result.get('native', {}).get('native_ms')


def replay(dest, mode, provider):
    gen = dest / 'gen'
    files = ([gen / 'entry.cpp', *gen.glob('units/app/*.cpp')] if mode == 'cpp'
             else [*gen.glob('*.ll'), *gen.glob('runtime_bindings.cpp')])
    objects = []
    totals = [0, 0]
    for i, unit in enumerate(files):
        obj = dest / f'trace{i}.o'
        timed(['clang++', *flags, '-ftime-trace', '-Wno-override-module', '-c', unit, '-o', obj])
        objects.append(obj)
        events = json.loads(obj.with_suffix('.json').read_text())['traceEvents']
        for j, phase in enumerate(('Total Frontend', 'Total Backend')):
            totals[j] += sum(t['dur'] for t in events if t['name'] == phase) / 1000
    archives = list(provider.glob('bin/*/*.a')) if provider else []
    link, _ = timed(['clang++', '-stdlib=libc++', *objects, *archives, '-Wl,--start-group',
                     build / 'libscpp_llvm_support.a', build / 'libscpp_runtime.a',
                     '-Wl,--end-group', '-o', dest / 'check'])
    execute(dest / 'check')
    return *totals, link


with tempfile.TemporaryDirectory() as work:
    os.chdir(work)
    Path('config.json').write_text(json.dumps(dict(cxx='clang++', flags=flags,
        cache=str(build / 'native-qualification'), jobs=2)))
    shutil.copytree(root / 'runtime_next/src/collections', 'lib')
    app = Path('app')
    app.mkdir()
    binaries = {}
    for mode in ('cpp', 'llvm'):
        provider = Path('provider-' + mode)
        print(provider, compile_module('lib', provider, mode))
        for authored in (False, True):
            spec = dict(name='app', general_api=True, sources=['main.phs'])
            source = program
            if authored:
                spec['dependencies'] = dict(collections=dict(path=f'../{provider}/bin'))
            else:
                source = source.replace('RuntimeVector<int>;', 'vector<int> = [];').replace(
                    'RuntimeHash<int,int>;', 'hash<int,int> = [];')
            (app / 'main.phs').write_text(source)
            (app / 'module.json').write_text(json.dumps(spec))
            label = mode + ('-authored' if authored else '-builtin')
            samples = []
            for n in range(3):
                dest = Path(label + str(n))
                samples.append(compile_module(app, dest, mode))
                execute(dest / 'bin/program')
            binary = dest / 'bin/program'
            binaries[label] = binary
            _, checked = timed(["/usr/bin/time", "-o", "rss", "-f", "%M", binary])
            assert checked == b"9999900000"
            print(label, "peak KiB", Path("rss").read_text().strip())
            print(label, 'overall/native', list(map(median, zip(*samples))), 'bytes', binary.stat().st_size,
                  'noop', compile_module(app, dest, mode))
            print(label, 'frontend/backend/link', replay(dest, mode, provider if authored else None))
    runs = {label: [] for label in binaries}
    for i in range(9):
        for label in list(binaries)[::1 if i % 2 else -1]:
            runs[label].append(execute(binaries[label]))
    for label, values in runs.items():
        print(label, 'elapsed ms', median(values), 'range', min(values), max(values))
