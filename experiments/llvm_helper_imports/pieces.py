"""Measure independent object builds. Run after benchmark.py emit."""
from benchmark import *
import hashlib

def generate(change=0):
    d=P('units')
    d.mkdir(exist_ok=True)
    names=[]
    for i in range(8):
        name=f'part{i}'
        names.append(name)
        body=f'return $x + {i+(change if i==0 else 0)};'
        decl=''
        if i%2==0:
            decl=f'struct Item{i} {{ public int $n = 0; }}\n'
            body=f'$a shared<Item{i}> = new Item{i}(); $a->n = $x; $w = weak($a); $b = lock($w); '+body.replace('$x','$b->n')
        (d/(name+'.phs')).write_text(decl+'function '+name+'(int $x): int { '+body+' }\n')
    (d/'main.phs').write_text('return '+' + '.join(n+'(2)' for n in names)+';')
    manifest=d/'module.json'
    manifest.write_text(json.dumps(dict(entry='main.phs',sources=[n+'.phs' for n in names+['main']])))
    for m in ['llvm','cpp']:
        run('php',root/'compiler/tools/lowered_ir.php',m,manifest,'multi-'+m)

def units(m):
    return sorted(P('multi-'+m).rglob('*.ll' if m=='llvm' else '*.cpp'))

def frontend_template():
    src=units('cpp')[0]
    info=sp.run([*cc,'-###','-c',src,'-o','sample.o'],capture_output=True,text=True,check=True)
    args=next(shlex.split(line)[2:] for line in info.stderr.splitlines() if '"-cc1"' in line)
    return lambda s,o:[{str(src):str(s),src.name:s.name,'sample.o':o}.get(a,a) for a in args]

def launch(m):
    return Worker('./frontend',None) if m=='cpp' else Worker()

def verify(m,objs,change=0):
    extra=['entry.o',*[s+'.o' for s in support]] if m=='llvm' else []
    run(*link,*objs,*extra,archive,'-o','multi.exe')
    assert sp.run(['./multi.exe']).returncode==44+change

def pieces(m):
    srcs=units(m)
    print(m,[p.name for p in srcs])
    args=frontend_template() if m=='cpp' else None
    tests=['driver','cold','warm']+(['plain','native','each'] if m=='llvm' else ['cc1'])
    data={t:[] for t in tests}
    resident=launch(m)
    objs=[f'piece{i}.o' for i in range(len(srcs))]
    for i in range(-1,6):
        for t in order(tests,i):
            start=now()
            w=launch(m) if t=='cold' else resident
            for src,obj in zip(srcs,objs):
                if t=='driver':
                    opts=cc if m=='cpp' else ['clang-18','-O3','-ffunction-sections','-fdata-sections','-Wno-override-module']
                    run(*opts,'-c',src,'-o',obj)
                elif m=='cpp':
                    fields=args(src,obj)
                    if t=='cc1':run('clang-18','-cc1',*fields)
                    else:assert w.send('\n'.join([str(len(fields)),*fields]))=='ok'
                else:
                    if t=='each':w=launch(m)
                    w.compile(t if t in ['native','plain'] else 'selected',src,obj)
                    if t=='each':w.close()
            if t=='cold':w.close()
            elapsed=(now()-start)/1e6
            verify(m,objs)
            if i>=0:data[t].append(elapsed)
    resident.close()
    for t,row in data.items():print(m,t,round(statistics.median(row),2),[round(v) for v in row])

def digest(b):
    return hashlib.sha256(b).hexdigest()

def cache():
    store={}
    def build(bundle,expected,change):
        current=digest(P(bundle).read_bytes())
        worker=Worker(helpers=bundle)
        rebuilt=[]
        objs=[]
        for src in units('llvm'):
            key=(digest(src.read_bytes()),digest(P('worker').read_bytes()),'selected')
            if key not in store or store[key][0] not in (None,current):
                obj='cached-'+key[0]+'-'+current+'.o'
                count,*_=worker.compile('selected',src,obj+'.tmp')
                P(obj+'.tmp').replace(obj)
                store[key]=(current if count else None,obj)
                rebuilt.append(src.name)
            objs.append(store[key][1])
        worker.close()
        verify('llvm',objs,change)
        print('rebuilt',rebuilt)
        assert len(rebuilt)==expected
    build('owners.bc',9,0)
    build('owners.bc',0,0)
    generate(1)
    build('owners.bc',1,1)
    ir=run('llvm-dis-18','owners.bc','-o','-')
    def assemble(name,txt):
        sp.run(['llvm-as-18','-o',name],input=txt,text=True,check=True)
    assemble('revision.bc',ir.replace('source_filename = "','source_filename = "revision-'))
    build('revision.bc',4,1)
    assemble('wrong.bc',ir.replace('x86_64-pc-linux-gnu','x86_64-unknown-linux-gnu'))
    P('bad.ll').write_text('declare i64 @scpp_owner_value(i64)\ndefine i64 @bad() { %v = call i64 @scpp_owner_value(i64 1) ret i64 %v }')
    for bundle,src in [('wrong.bc','multi-llvm/units/part0.ll'),('owners.bc','bad.ll')]:
        assert P(src).exists()
        assert sp.run(['./worker',bundle],input=f'selected "{src}" "bad.o"\n',text=True).returncode==3
        assert not P('bad.o').exists()
    print('negative checks passed')

if __name__=='__main__':
    generate()
    run(*cc,'-c',native/'entry.cpp','-o','entry.o')
    for action in sys.argv[1:]:
        if action=='cache':
            cache()
            generate()
        else:pieces(action)
