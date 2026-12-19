"""Inspect a completed run.py output tree on dev002, outside the timing rounds."""
from pathlib import Path
import csv
import subprocess as sp
import sys

root = Path(sys.argv[1]).absolute()
src = Path(__file__).parent
flags = ['clang++','-std=c++23','-stdlib=libc++','-O2','-g0','-Icompiler/05_backend/native',
         '-Iruntime/src/sequence','-Iruntime/generated/public']
with (root/'inspection.csv').open('w') as stream:
    writer = csv.writer(stream, lineterminator='\n')
    writer.writerow(['backend','layout','mode','optimized_ir_bytes','main_bytes','max_rss_kib'])
    for exe in sorted(root.glob('*/run')):
        folder = exe.parent
        backend, layout, mode = folder.name.split('-')
        define = '-DSTORED=' + dict(stored24='1',explicit24='2',explicit16='0')[layout]
        if mode == 'thin':
            objects = [folder/(name+'.o') for name in ('storage','bench','ops')]
            sp.run([*flags,'-flto=thin','-fuse-ld=lld','-Wl,--threads=1','-Wl,--thinlto-jobs=1',
                    '-Wl,--save-temps',*objects,'build/clang/libscpp_runtime.a','-o',folder/'inspect'],check=True)
            ir = [sp.check_output(['llvm-dis-18',str(obj)+'.4.opt.bc','-o','-']) for obj in objects]
        else:
            ops = src/'ops.cpp' if backend == 'cpp' else folder/'ops.ll'
            ir = [sp.check_output([*flags,'-w',define,'-S','-emit-llvm',f,'-o','-'])
                  for f in (src/'storage.cpp',src/'bench.cpp',ops)]
        (folder/'caller.ll').write_bytes(ir[1])
        asm = sp.check_output(['objdump','-d','--disassemble=main',exe])
        (folder/'caller.asm').write_bytes(asm)
        symbols = sp.check_output(['nm','-S',exe],text=True).splitlines()
        size = next(int(line.split()[1],16) for line in symbols if line.endswith(' T main'))
        rss = []
        for i in range(3):
            sp.run(['/usr/bin/time','-f','%M','-o',folder/'memory',exe,str(i+1)],
                   stdout=sp.DEVNULL,check=True)
            rss.append(int((folder/'memory').read_text()))
        writer.writerow([backend,layout,mode,sum(map(len,ir)),size,sorted(rss)[1]])
