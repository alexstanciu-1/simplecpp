"""Compare prebuilt generations on dev002. Pass the tests/run.sh output roots."""
import statistics, subprocess, sys
from pathlib import Path

sdk = Path('runtime_next/string')
bins = {}
for root in map(Path, sys.argv[1:]):
    checker = root/'sdk/package.php' if (root/'sdk/package.php').exists() else sdk/'package.php'
    for mode in ('native','cpp','llvm'):
        if mode == 'native' and mode in bins:
            continue
        flags = []
        if mode != 'native':
            pkg = Path(subprocess.check_output(['php',checker,'check',root/mode],text=True).strip())
            flags = ['-DAUTHORED','-I'+str(pkg),pkg/'provider.a']
        exe = root.resolve()/('prefix-'+mode)
        subprocess.run(['clang++','-std=c++23','-stdlib=libc++','-O2',sdk/'tests/prefix.cpp',*flags,'-o',exe],check=True)
        bins[mode if not flags else str(root)+'-'+mode] = exe
samples = {}
for i in range(10):
    names = list(bins)
    j = i % len(names)
    for k in names[j:] + names[:j]:
        for row in subprocess.check_output([bins[k]],text=True).splitlines():
            prefix, ns = row.split()
            samples.setdefault((k,prefix),[]).append(float(ns))
for key, values in samples.items():
    print(*key, *(round(x,3) for x in statistics.quantiles(values[1:], n=4)))
