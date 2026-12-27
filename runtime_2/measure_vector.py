"""Run in the staged installation after check.py. Use a fresh output directory."""
import json
import os
from pathlib import Path
import re
import statistics
import subprocess
import sys
import time

root = Path.cwd()
output = Path(sys.argv[1]).resolve()
output.mkdir()
target = root/'compiler/metadata/linux-x86_64.json'
source = '''
function measure(int $n):int {
    $v OWNER<TYPE>; $v->RESERVE($n); INIT
    for($i=0;$i<$n;$i++) {$v->APPEND(INPUT);}
    $sum=0;
    for($i=0;$i<$n;$i++) {$x=$v->READ($i);$sum+=OBSERVE;}
    return $sum;
}
echo measure(COUNT);
'''

factories='--factories' in sys.argv
factory_source='''
function wrap<T>(T $x):vector<T> {
    $items vector<T>;$items[]=$x;return $items;
}
function measure(int $n):int {
    INIT
    $sum=0; PREPARE
    for($i=0;$i<$n;$i++) {
        $items=wrap<TYPE>(INPUT);
        $x=$items[0];$sum+=OBSERVE;
    }
    return $sum;
}
echo measure(COUNT);
'''

def compile_one(label,length,vector,count):
    suffix=('-assign' if vector else '-fresh') if factories else ('-vector' if vector else '-buffer')
    path=output/(label+suffix)
    app=path/'app'
    app.mkdir(parents=True)
    (app/'module.json').write_text(json.dumps(dict(name='app',sources=['main.phs'],general_api=True)))
    nested=label=='nested'
    element='vector<int>' if nested else 'string' if length else 'int'
    body=factory_source.replace('PREPARE','$items vector<TYPE>;' if vector else '') if factories else source
    program=body.replace('OWNER','vector' if vector else 'buffer').replace('TYPE',element)
    program=program.replace('RESERVE','reserve' if vector else 'grow_to').replace('APPEND','append' if vector else 'construct_next')
    program=program.replace('READ','at' if vector else 'read_initialized').replace('COUNT',str(count))
    init='$s vector<int> = [1,2,3];' if nested else '$s="'+'a'*length+'";' if length else ''
    observe='$x[2]' if nested else 'strlen($x)' if length else '$x'
    program=program.replace('INIT',init).replace('INPUT','$s' if length else '$i')
    (app/'main.phs').write_text(program.replace('OBSERVE',observe))
    config=dict(runtime_provider='runtime_2',cxx='clang',flags=['-O1'],cache=str(path/'cache'))
    if vector or nested or factories:
        config['runtime_sources']=['collections']
    (path/'config.json').write_text(json.dumps(config))
    timing=[]
    for attempt in range(2):
        start=time.monotonic()
        report=json.loads(subprocess.check_output(['/usr/bin/time','-f','%M','-o',path/f'rss{attempt}',
            os.getenv('PHP','php'),root/'compiler/main.php','build',app,target,path/'gen',path/'bin',
            path/'config.json','--ir-llvm'],cwd=path))['native']
        timing.append((round(1000*(time.monotonic()-start),1),int((path/f'rss{attempt}').read_text())))
        assert not report['cpp_objects']
        if not attempt:
            print(path.name,'cold ms qualification, IR objects, link+publish, total native',
                  [round(report[k+'_ms'],1) for k in ('qualification','objects','link_and_publish','native')])
        if attempt:
            assert not report['linked'] and not report['compiled']
    exe=Path(report['executable'])
    units=list((path/'gen').glob('llvm-*.ll'))
    ir,=[p for p in units if 'define i32 @main(' in p.read_text()]
    for suffix,flags in [('ll',['-emit-llvm']),('s',[])]:
        subprocess.run(['clang','-O1','-S',*flags,ir,'-o',path/f'opt.{suffix}'],check=True)
    asm=(path/'opt.s').read_text().split('fn_measure:',1)[1].split('.Lfunc_end',1)[0]
    calls=re.findall(r'callq?\s+(\S+)',asm)
    print(path.name,timing,exe.stat().st_size,sum(p.stat().st_size for p in units),len(units),
          'indirect',sum(c.startswith('*') for c in calls),'shared',[c for c in calls if 'fn_g.' in c])
    return exe

for label,length,count in [('word',0,1000000),('inline',22,150000),('heap',23,150000),('nested',3,100000)]:
    if factories: count=min(count,100000)
    binaries=[(compile_one(label,length,vector,count),[]) for vector in (False,True)]
    for sample in range(12):
        for exe,results in binaries[::1 if sample%2 else -1]:
            start=time.monotonic_ns()
            answer=subprocess.check_output([exe])
            elapsed=time.monotonic_ns()-start
            assert answer==str(count*length if length else count*(count-1)//2).encode(),answer
            if sample:
                results.append(elapsed/count)
    for exe,results in binaries:
        print(exe.parent.parent.name,'ns/element',*(round(f(results),2) for f in (min,statistics.median,max)))

# Separate untimed runs, relinking unchanged objects. Count application malloc
# calls, excluding allocations inside the dynamically linked C library.
wrapper=output/'count.ll'
wrapper.write_text(r'''
@count = internal global i64 0
@fmt = internal constant [5 x i8] c"%ld\0A\00"
@llvm.global_dtors = appending global [1 x {i32,ptr,ptr}] [{i32,ptr,ptr} {i32 65535,ptr @report, ptr null}]
declare ptr @__real_malloc(i64)
declare i32 @dprintf(i32,ptr,...)
define ptr @__wrap_malloc(i64 %n) {
  %old = load i64, ptr @count
  %new = add i64 %old, 1
  store i64 %new, ptr @count
  %p = call ptr @__real_malloc(i64 %n)
  ret ptr %p
}
define internal void @report() {
  %v = load i64, ptr @count
  call i32(i32,ptr,...) @dprintf(i32 2,ptr @fmt,i64 %v)
  ret void
}
''')
for path in sorted(p for p in output.iterdir() if p.is_dir()):
    subprocess.run(['clang','-Wno-override-module','-O1','-Wl,--wrap=malloc',wrapper,
                    *(path/'bin/llvm-objects').glob('*.o'),'-o',path/'count'],check=True)
    result=subprocess.run([path/'count'],check=True,capture_output=True)
    assert result.stdout == subprocess.check_output([path/'bin/program'])
    print(path.name,'malloc',int(result.stderr))
