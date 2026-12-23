"""Isolated visibility experiment. Run after tests/run.sh, with scpp_llvm_executor built."""
import hashlib, json, os, re, statistics, subprocess, sys, tempfile, time
from pathlib import Path

sdk = Path('runtime_next/string')
root = Path(sys.argv[1]).resolve()
executor = 'build/clang/scpp_llvm_executor'
flags = ['clang++','-std=c++23','-stdlib=libc++','-O2','-Wno-override-module',
         '-Wno-unused-command-line-argument','-idirafter','runtime/generated/public']
os.environ['SCPP_COMPACT_BUFFER'] = '1'

def run(*cmd, data=None):
    p = subprocess.run(cmd, input=data, text=True, stdout=subprocess.PIPE)
    if p.returncode:
        raise RuntimeError((cmd,p.stdout))
    return p.stdout.strip()

def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()

def compile_ir(src, dest, *opts):
    run(*flags,*opts,'-S','-emit-llvm',src,'-o',dest)

def bundle(mode, work):
    # Rebuild from this checkout. Never attach a sidecar to an earlier generation.
    pkg = Path(run('bash',sdk/'build.sh',mode,work/'archive'))
    assert pkg.name == Path(run('php',sdk/'package.php','check',root/mode)).name
    run('php',sdk/'publish.php',mode,work,sdk/'src',sdk/'provider.json')
    assert all(digest(work/n)==digest(pkg/n) for n in ('string.hpp','scpp/string.hpp'))
    sources = [work/'provider.cpp',sdk/'llvm_client.cpp']
    if mode=='llvm':
        sources.append(work/'storage.ll')
    modules = []
    for src in sources:
        ir = work/(src.stem+'.ir.ll')
        compile_ir(src,ir,'-I'+str(work),'-I'+str(sdk),'-Icompiler/05_backend/native')
        modules.append(ir)
    run('llvm-link-18',*modules,'-o',work/'joined.bc')
    bc = work/'bundle.bc'
    run('clang','-O2','-emit-llvm','-c',work/'joined.bc','-o',bc)
    return pkg, bc

def execute(ir,obj,bc,selected):
    request = dict(version=1,lanes=1,level=2,functions=False,data=False,pie=True,
                   units=[[str(ir),str(obj)]])
    if selected:
        request.update(version=2,bundle=dict(path=str(bc),digest=digest(bc)))
        request['units'][0].append(dict.fromkeys(selected,False))
    obj.write_bytes(b'')
    report = json.loads(run(executor,data=json.dumps(request)))[0]
    assert report['imported']==len(selected)

def experiment(provider,mode,pkg,bc):
    stem = provider+'-'+mode
    work = bc.parent
    unit = root/('use-'+mode)/'consumer'
    ir = work/(mode+'.ll')
    if mode=='cpp':
        compile_ir(unit/'use.cpp',ir,'-I'+str(pkg))
    else:
        ir.write_bytes((unit/'use.ll').read_bytes())
    symbols = set(re.findall(r'^ .*?(?:call|invoke) .*?@((?:sdk_text|scpp_string)_\w+)\(',ir.read_text(),re.M))
    leaves = {s for s in symbols if s.endswith(('_size','_compare','_at','_read'))}
    assert symbols and leaves
    for name,selected in [('base',set()),('small',leaves),('all',symbols)]:
        key = stem+'-'+name
        obj = work/(key+'.o')
        build = []
        for _ in range(4):
            start = time.perf_counter_ns()
            execute(ir,obj,bc,selected)
            build.append((time.perf_counter_ns()-start)/1e6)
        exe = work/key
        link = [obj,pkg/'provider.a','-o',exe]
        run(*flags,'-I'+str(pkg),sdk/'tests/client.cpp',root/('check-'+mode+'.o'),*link)
        run(exe)
        run(*flags,'-DAUTHORED','-DCOUNT',sdk/'tests/consumer_bench.cpp',*link)
        assert float(run(exe))==3
        run(*flags,'-DAUTHORED',sdk/'tests/consumer_bench.cpp',*link)
        bins[key] = exe
        asm = run('objdump','-dr',obj)
        sites = len(re.findall(r'R_X86_64_\w+\s+(?:sdk_text|scpp_string)_',asm))
        print(key,len(selected),'imports',sites,'references',obj.stat().st_size,exe.stat().st_size,
              'bytes',round(statistics.median(build[1:]),2),'ms')

bins = {}
for provider in ('cpp','llvm'):
    work = Path(tempfile.mkdtemp(dir=root,prefix='visibility-'+provider+'-'))
    pkg,bc = bundle(provider,work)
    print(provider,work,bc.stat().st_size,'bundle bytes')
    for mode in ('cpp','llvm'):
        src = root/('check-'+mode)/'text'/('ops.cpp' if mode=='cpp' else 'ops.ll')
        run(*flags,'-I'+str(pkg),'-c',src,'-o',root/('check-'+mode+'.o'))
        experiment(provider,mode,pkg,bc)
samples = {key:[] for key in bins}
for i in range(10):
    names = list(bins)
    for k in names[i:]+names[:i]:
        samples[k].append(float(run(bins[k])))
for k,row in samples.items():
    print(k,'ns',statistics.quantiles(row[1:],n=4))
