"""Measure emission through link with a published SDK, support and benchmark driver."""
from benchmark import *

def measure():
    tests=['cpp','clang','plain','selected','fresh','native','thin','full']
    w=Worker()
    samples={m:[] for m in tests}
    for i in range(-1,6):
        for m in order(tests,i):
            target='cpp' if m=='cpp' else 'llvm'
            start=now()
            run('php',root/'compiler/tools/lowered_ir.php',target,'input/module.json',target)
            if m=='cpp':
                run(*cc,'-c','cpp/input/current.cpp','-o','pipeline.o')
                run(*link,'cpp.o','pipeline.o',archive,'-o','pipeline.exe')
            elif m=='fresh':
                cold=Worker()
                build(cold,'selected','llvm/input/current.ll','pipeline',check=False)
                cold.close()
            else:
                build(w,m,'llvm/input/current.ll','pipeline',check=False)
            elapsed=(now()-start)/1e6
            run('./pipeline.exe','1')
            if i>=0:samples[m].append(elapsed)
    w.close()
    for m,row in samples.items():print(m,round(statistics.median(row),2),[round(x,1) for x in row])

if __name__=='__main__':measure()
