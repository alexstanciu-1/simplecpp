"""Fresh builds only. Run in scratch as described in README.md."""
from benchmark import P, sp, sys, os, root, native, support, cc, link, archive, run, now, json, statistics
from concurrent.futures import ThreadPoolExecutor
from queue import SimpleQueue, Empty
from itertools import permutations
import hashlib, tempfile, time

sizes = (1, 4, 16, 64, 256)
arms = ('clang', 'process', 'thread')
shapes = ('even', 'mixed')
width = 8

def generate(shape, edit=False):
    d = P(shape)
    d.mkdir(exist_ok=True)
    names = []
    for i in range(256):
        name = f'part{i}.phs'
        names.append(name)
        offset = i + int(edit and i == 7)
        code = f'function part{i}(int $x): int {{ return $x * 3 + {offset}; }}\n'
        if shape == 'mixed' and i % 8 == 0:
            code = f'struct Cell{i} {{ public int $n = 0; }}\n'
            for j in range(8):
                fn = f'part{i}' if j == 0 else f'more{i}x{j}'
                code += (f'function {fn}(int $x): int {{ $a shared<Cell{i}> = new Cell{i}(); '
                         f'$a->n = $x * 3 + {offset+j}; $w = weak($a); $b = lock($w); return $b->n; }}\n')
        (d/name).write_text(code)
    (d/'main.phs').write_text('return part0(0);')
    manifest = d/'module.json'
    manifest.write_text(json.dumps(dict(entry='main.phs',sources=names+['main.phs'])))
    run('php',root/'compiler/tools/lowered_ir.php','llvm',manifest,shape+'-out')

def sources(shape,n):
    return [P(shape+'-out')/shape/f'part{i}.ll' for i in range(n)]

def setup():
    for name in support:
        run(*cc,'-c',native/(name+'.cpp'),'-o',name+'.o')
    for shape in shapes:
        generate(shape)
        print(shape,sorted(set(p.stat().st_size for p in sources(shape,256)))[:12])
    for n in sizes:
        code = ''.join(f'extern "C" long part{i}(long) asm("fn_part{i}");\n' for i in range(n))
        code += 'int main(int argc,char**) {\n'
        for i in range(n):
            extra = ' + (argc-1)' if i == 7 else ''
            code += f'if (part{i}(-4) != -12 + {i}{extra} || part{i}(17) != 51 + {i}{extra}) return 1;\n'
        P('check.cpp').write_text(code+'}\n')
        run(*cc,'-c','check.cpp','-o',f'check{n}.o')

def verify(objs, edit=False):
    run(*link,f'check{len(objs)}.o',*objs,*[k+'.o' for k in support],archive,'-o','check.exe')
    run('./check.exe',*(['edited'] if edit else []))

def compile_batch(arm,jobs,lanes=width):
    if not jobs:return
    lanes = min(lanes,len(jobs))
    if arm == 'thread':
        manifest = ''.join(f'"{src}" "{obj}"\n' for src,obj in jobs)
        sp.run(['./worker','--batch',str(lanes)],input=manifest,text=True,check=True)
        return
    q = SimpleQueue()
    for job in jobs:q.put(job)
    def lane():
        p = None
        if arm == 'process':
            p = sp.Popen(['./worker'],stdin=sp.PIPE,stdout=sp.PIPE,text=True)
        try:
            while True:
                try:src,obj = q.get_nowait()
                except Empty:break
                if arm == 'clang':
                    run('clang-18','-O3','-ffunction-sections','-fdata-sections','-Wno-override-module',
                        '-c',src,'-o',obj)
                else:
                    p.stdin.write(f'plain "{src}" "{obj}"\n')
                    p.stdin.flush()
                    response = p.stdout.readline().split()
                    if not response or response[0] != '0':raise RuntimeError(str(src))
        finally:
            if p:
                p.stdin.close()
                if p.wait():raise RuntimeError('worker failed')
    with ThreadPoolExecutor(max_workers=lanes) as pool:
        futures = [pool.submit(lane) for _ in range(lanes)]
        for f in futures:f.result()

def build(arm,srcs,objs,lanes=width):
    with tempfile.TemporaryDirectory(dir='.') as tmp:
        jobs = [(s,P(tmp)/o.name) for s,o in zip(srcs,objs,strict=True)]
        start = now()
        compile_batch(arm,jobs,lanes)
        for (_,out),dest in zip(jobs,objs):out.replace(dest)
        return (now()-start)/1e6

def objects(n):
    return [P(f'part{i}.o') for i in range(n)]

def timings():
    with open('timings.jsonl','w') as f:
        for shape in shapes:
            for n in sizes:
                rows = {a:[] for a in arms}
                srcs,objs = sources(shape,n),objects(n)
                for i,order in enumerate([arms,*permutations(arms)]):
                    for arm in order:
                        ms = build(arm,srcs,objs)
                        verify(objs)
                        if i:
                            rows[arm].append(ms)
                            print(json.dumps([shape,n,i,arm,ms]),file=f,flush=True)
                print(shape,n,*[round(statistics.median(r),2) for r in rows.values()],flush=True)

if __name__ == '__main__':
    for action in sys.argv[1:]:globals()[action]()
