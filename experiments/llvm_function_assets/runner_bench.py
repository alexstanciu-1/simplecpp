"""Activate alternating real Stage 3 O2 object generations in a persistent ORC runner."""
import argparse
from hashlib import sha256
import json
import os
from pathlib import Path
import re
import subprocess as sp
import shutil
from fixture import worker_limit
from time import perf_counter

parser=argparse.ArgumentParser(description=__doc__)
parser.add_argument('repository',type=Path)
parser.add_argument('work',type=Path,help='directory containing the worker and observed Stage 3 experiment')
args=parser.parse_args()
w=args.work.resolve()
repo=args.repository.resolve()
import tempfile
work=Path(tempfile.mkdtemp(prefix='runner-verified-',dir=w))
print(work,flush=True)
runtime=repo/'build/clang/libscpp_runtime.a'
unit=w/'observed/build-0-unit'
irs=list((unit/'published').glob('*.ll'))
# Pull the same C ABI providers out of the pinned runtime archive as the real CLI.
# Export them to ORC. The C++ worker itself must use the system LLVM SDK ABI.
symbols=set()
for ir in irs:
    symbols.update(re.findall(r'^declare .*?@(scpp_llvm_\w+)\(',ir.read_text(),re.M))
flags=sp.check_output(['llvm-config-18','--cxxflags','--ldflags','--libs','all','--system-libs'],text=True).split()
exe=work/'invoice_runner'
# LLVM in this distribution uses libgcc's ELF frame registration convention.
# Resolve it before the invoice runtime's libc++ dependencies bring in libunwind.
probe=work/'unwind.cpp'
probe.write_text('''
#include <stdexcept>
extern "C" void invoice_probe_throw(){ throw std::runtime_error("probe"); }
extern "C" int invoice_probe_catch(void (*callback)()){
    try { callback(); }
    catch (const std::runtime_error&) { return 9; }
    return 70;
}
''')
sp.run(['clang++-18',w/'invoice_runner.cpp',probe,'-Wl,--no-as-needed','-lgcc_s','-Wl,--as-needed',*flags,'-fexceptions','-std=c++20','-O2','-Wl,--export-dynamic',
        *['-Wl,-u,'+s for s in sorted(symbols)],runtime,'-lc++','-lc++abi','-o',exe],check=True)
probe_ir=work/'unwind.ll'
probe_ir.write_text('''declare void @invoice_probe_throw()
declare i32 @invoice_probe_catch(ptr)
define void @through_jit() noinline uwtable {
  call void @invoice_probe_throw()
  fence seq_cst
  ret void
}
define i32 @main(i32 %argc, ptr %argv) {
  %code = call i32 @invoice_probe_catch(ptr @through_jit)
  ret i32 %code
}
''')
probe_obj=probe_ir.with_suffix('.o')
sp.run(['clang-18','-w','-c','-O2',probe_ir,'-o',probe_obj],check=True)
probe_rsp=work/'probe.rsp'
probe_rsp.write_text(str(probe_obj)+'\n')
p=sp.run([exe],input=f'load {probe_rsp}\nrun {work}/probe.out\n',text=True,capture_output=True,check=True)
assert p.stdout.splitlines()==['ready','loaded','9'] and not p.stderr,(p.stdout,p.stderr)
rows=[]
def ms(t):return (perf_counter()-t)*1000
for gran in ['unit','function','packed']:
    d=unit if gran=='unit' else w/('packed' if gran=='packed' else 'observed')/'build-0-function'
    cache=json.loads((d/'assets.json').read_bytes())
    label='nightly-inventory/contracts/airport_retreat.phs'
    files=cache['units'][label]
    ir,=[Path(f) for f in files.values() if '8796' in Path(f).read_text()]
    old=ir.with_suffix('.o') if gran=='unit' else d/(ir.stem+'.o')
    if gran=='unit':old=d/(ir.stem+'.o')
    changed=work/(gran+'.ll')
    changed.write_text(ir.read_text().replace('8796','8896'))
    replacement=work/(gran+'.o')
    sp.run(['clang-18','-O2','-w','-fPIC','-c',changed,'-o',replacement],check=True)
    inputs=(d/'objects.rsp').read_text().splitlines()
    if gran=='packed':
        cluster='unit-'+sha256(label.encode()).hexdigest()+'.o'
        packed=work/'changed-supplier.o'
        sp.run(['ld','-r','-o',packed,*[replacement if a==ir.stem else d/(a+'.o') for a in sorted(files)]],check=True)
        old=d/cluster;replacement=packed
    assert inputs.count(str(old))==1
    versions=[]
    for v in range(2):
        paths=[str(replacement) if v and p==str(old) else p for p in inputs]
        rsp=work/f'{gran}-{v}.rsp';rsp.write_text('\n'.join(paths)+'\n')
        native=work/f'{gran}-{v}'
        sp.run(['clang++','-stdlib=libc++','@'+str(rsp),runtime,'-o',native],check=True)
        versions.append((rsp,native))
    def run_native(native,argv):
        return sp.check_output([native,*argv])
    cmd=['quote','airport_retreat']
    a,b=[run_native(native,cmd) for _,native in versions]
    assert int(b.split()[-1])-int(a.split()[-1])==600
    lld_ms=[]
    for repeat in range(3):
        rsp,native=versions[repeat%2]
        linked=work/'lld-program';t=perf_counter()
        sp.run(['clang++','--ld-path='+shutil.which('ld.lld-18'),'-Wl,--threads='+str(worker_limit()),'-stdlib=libc++','@'+str(rsp),runtime,'-o',linked],check=True)
        lld_ms.append(ms(t))
        assert run_native(linked,cmd)==run_native(native,cmd)
        t=perf_counter()
        host=sp.Popen([exe],stdin=sp.PIPE,stdout=sp.PIPE,text=True)
        assert host.stdout.readline().strip()=='ready'
        boot=ms(t)
        def send(command):
            host.stdin.write(command+'\n');host.stdin.flush()
            return host.stdout.readline().strip()
        for v in [0,1,0]:
            rsp,native=versions[v]
            t=perf_counter();assert send('load '+str(rsp))=='loaded';load=ms(t)
            for argv in [cmd,[],['batch']]:
                t=perf_counter();expected=run_native(native,argv);native_ms=ms(t)
                out=work/'stdout'
                t=perf_counter();assert send('run '+str(out)+' '+' '.join(argv))=='0';run_ms=ms(t)
                assert out.read_bytes()==expected
                rows.append(dict(mode=gran,rep=repeat,v=v,command=argv,objects=len(inputs),
                                 boot=boot,load=load,run=run_ms,exec=native_ms,lld_link=lld_ms[-1]))
        host.stdin.close();assert host.wait()==0
    print(gran,'real CLI generations verified',flush=True)
(work/'results.json').write_text(json.dumps(rows,indent=2))
