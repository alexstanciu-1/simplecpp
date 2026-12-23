"""Run on dev002, pinned to one CPU, after tests/run.sh. Time clean builds separately."""
from pathlib import Path
import statistics, subprocess, sys, time
sdk = Path('runtime_next/string')
out = Path(sys.argv[1]).resolve()
arms = ['native', 'cpp', 'llvm']
def run(*args):
    return subprocess.check_output(args, text=True)
def timed(*args):
    t = time.perf_counter_ns()
    run(*args)
    return (time.perf_counter_ns() - t) / 1e6
def median(row):
    return round(statistics.median(row), 2)
for arm in arms:
    opts = []
    if arm != 'native':
        package = run('php',sdk/'package.php','check',out/arm).strip()
        opts = ['-DAUTHORED','-I'+package,Path(package)/'provider.a']
        times = [timed('bash',sdk/'build.sh',arm,out/f'build-{arm}-{i}') for i in range(4)]
        print(arm,'SDK build ms',median(times[1:]),'archive bytes',Path(package,'provider.a').stat().st_size)
    exe = out/f'bench-{arm}'
    cmd = ['clang++','-std=c++23','-stdlib=libc++','-O2',sdk/'tests/bench.cpp',*opts]
    times = [timed(*cmd,'-o',exe) for _ in range(5)]
    print(arm,'client build ms',median(times[1:]),'exe bytes',exe.stat().st_size)
    run(*cmd,'-DCOUNT','-o',str(exe)+'-count')
for suffix, rounds in [('-count',2),('',10)]:
    rows = {}
    for i in range(rounds):
        for arm in arms[i%3:] + arms[:i%3]:
            for line in run(out/f'bench-{arm}{suffix}').splitlines():
                op,n,num=line.split()
                rows.setdefault((op,n),{}).setdefault(arm,[]).append(float(num))
    print('allocations' if suffix else 'ns', *arms)
    for (op,n), values in rows.items():
        print(op,n,*(median(values[a][1:]) for a in arms))
# The same PHS consumer is compiled once per backend, then linked with either archive.
binaries = {}
flags = ['clang++','-std=c++23','-stdlib=libc++','-O2']
driver = sdk/'tests/consumer_bench.cpp'
for arm in arms:
    if arm == 'native':
        exe = out/'loop-native'
        run(*flags,driver,'-o',exe)
        run(*flags,'-DCOUNT',driver,'-o',str(exe)+'-count')
        binaries[arm] = exe
        continue
    package = Path(run('php',sdk/'package.php','check',out/arm).strip())
    for backend in arms[1:]:
        ext = 'll' if backend == 'llvm' else 'cpp'
        unit = out/f'use-{backend}'/'consumer'/f'use.{ext}'
        exe = out/f'loop-{arm}-{backend}'
        run(*flags,'-Wno-override-module','-Wno-unused-command-line-argument','-DAUTHORED','-I'+str(package),
            '-Iruntime/generated/public',driver,unit,package/'provider.a','-o',exe)
        run(*flags,'-DCOUNT','-Wno-override-module','-Wno-unused-command-line-argument','-DAUTHORED','-I'+str(package),
            '-Iruntime/generated/public',driver,unit,package/'provider.a','-o',str(exe)+'-count')
        binaries[arm+'-'+backend] = exe
samples = {k:[] for k in binaries}
for i in range(10):
    names = list(binaries)
    j = i%len(names)
    for k in names[j:]+names[:j]:
        samples[k].append(float(run(binaries[k])))
for k,v in samples.items():
    print('short-source',k,median(v[1:]),'ns',binaries[k].stat().st_size,'bytes',float(run(str(binaries[k])+'-count')),'allocations')
