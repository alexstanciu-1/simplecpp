"""Run from a disposable directory with worker and frontend built there. See README."""
from pathlib import Path as P
import json, os, random, shlex, statistics, subprocess as sp, sys, time

root = P(os.environ['root']).resolve()
native = root / 'compiler/05_backend/emit_llvm/native'
archive = root / 'build/clang/libscpp_runtime.a'
fixture = root / 'experiments/descriptor_carriers'
cc = ['clang++-18', '-O3', '-std=c++23', '-stdlib=libc++', '-ffunction-sections', '-fdata-sections',
      '-I'+str(root/'runtime/generated/public'), '-I'+str(native.parent.parent/'native')]
link = ['clang++-18', '-O3', '-stdlib=libc++', '-fuse-ld=lld', '-Wl,--gc-sections', '-Wl,--thinlto-jobs=2']
support = ['owners', 'errors', 'cleanup', 'boxed']
arms = ['clang', 'plain', 'selected', 'native', 'thin', 'full']
now = time.perf_counter_ns

def run(*cmd):
    return sp.check_output(cmd, text=True)

def timed(*cmd):
    t = now()
    data = run(*cmd)
    return (now()-t)/1e6, data

def order(items, i):
    rows = list(items)
    random.Random(101+i//2).shuffle(rows)
    return rows[::-1] if i%2 else rows

class Worker:
    def __init__(self, tool='./worker', helpers='owners.bc'):
        self.p = sp.Popen([tool]+([helpers] if helpers else []), text=True, stdin=sp.PIPE, stdout=sp.PIPE)

    def send(self, line):
        self.p.stdin.write(line+'\n')
        self.p.stdin.flush()
        result = self.p.stdout.readline().strip()
        if not result:
            raise RuntimeError((line, self.p.wait()))
        return result

    def compile(self, mode, src, dest):
        return list(map(float, self.send(f'{mode} "{src}" "{dest}"').split()))

    def close(self):
        self.p.stdin.close()
        assert self.p.wait() == 0

def emit():
    d = P('input')
    d.mkdir(exist_ok=True)
    (d/'current.phs').write_bytes((fixture/'current.phs').read_bytes())
    (d/'main.phs').write_text('echo strong(3); return 0;')
    (d/'module.json').write_text('{"entry":"main.phs","sources":["current.phs","main.phs"]}')
    for mode in ('cpp','llvm'):
        print('emit', mode, timed('php', root/'compiler/tools/lowered_ir.php', mode, 'input/module.json', mode))
    for name in support:
        for ext, opts in [('o',[]), ('bc',['-emit-llvm']), ('thin.o',['-flto=thin'])]:
            ms,_ = timed(*cc, *opts, '-c', native/(name+'.cpp'), '-o', name+'.'+ext)
            print('publish',name,ext,ms)
    for m in ['cpp','llvm']:
        run(*cc,*(['-DOUT_CPP'] if m=='cpp' else []),'-c',fixture/'driver.cpp','-o',m+'.o')
    run(*cc,'-c','cpp/input/current.cpp','-o','kernel.o')
    run(*link,'cpp.o','kernel.o',archive,'-o','cpp.exe')
    run('llvm-link-18',*[k+'.bc' for k in support],'-o','full.bc')
    run('opt-18','-passes=verify','-disable-output','full.bc')

def build(w,mode,src,tag,check=True):
    obj=tag+'.o'
    t=now()
    stages=[]
    if mode in ('clang','thin'):
        run('clang-18','-O3','-ffunction-sections','-fdata-sections','-Wno-override-module',
            *(['-flto=thin'] if mode=='thin' else []),'-c',src,'-o',obj)
    else:
        if mode=='full':
            run('llvm-link-18',src,'full.bc','-o',tag+'.linked.bc')
            src=tag+'.linked.bc'
        stages=w.compile('plain' if mode=='full' else mode,src,obj)
    compiled=now()
    deps=[] if mode=='full' else [n+('.thin.o' if mode=='thin' else '.o') for n in support]
    run(*link,*(['-flto=thin'] if mode=='thin' else []),'llvm.o',obj,*deps,archive,'-o',tag+'.exe')
    end=now()
    if check:run('./'+tag+'.exe','1')
    return [(compiled-t)/1e6,(end-compiled)/1e6,(end-t)/1e6,*stages]

def builds():
    w=Worker()
    with open('builds.jsonl','w') as f:
        for i in range(-1,10):
            for m in order(arms,i):
                r=build(w,m,'llvm/input/current.ll',m)
                if i>=0:print(json.dumps([m,*r]),file=f,flush=True)
    w.close()
    for m in ['cpp',*arms]:
        run('llvm-strip-18','-o',m+'.small',m+'.exe')
        P(m+'.asm').write_text(run('llvm-objdump-18','-dC','--no-show-raw-insn',m+'.exe'))
        rows=[json.loads(l)[1:] for l in open('builds.jsonl') if json.loads(l)[0]==m]
        print('build',m,P(m+'.small').stat().st_size,*[round(statistics.median(col),3) for col in zip(*rows)])

def bench():
    vals={}
    with open('runs.csv','w') as f:
        for i in range(20):
            for m in order(['cpp',*arms],i):
                for line in run('./'+m+'.exe','192').splitlines():
                    k,v=line.split(',')
                    vals.setdefault(k,{}).setdefault(m,[]).append(float(v))
                    print(i,m,k,v,sep=',',file=f,flush=True)
    print('op','cpp',*arms)
    for k,row in vals.items():
        print(k,*[round(statistics.median(row[m]),3) for m in ['cpp',*arms]])

if __name__=='__main__':
    for action in sys.argv[1:]:
        globals()[action]()
