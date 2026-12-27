"""Run inside the staged compiler root on an isolated CPU after check.py."""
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
function firstGENERIC(const buffer<SLOT,2> &$b):SLOT {return $b->read_initialized(0);}
function measure(int $n):int {
    $b buffer<TYPE,2>; $b->construct_next(INPUT); $sum=0;
    for($i=0;$i<$n;$i++) {
        $x=firstARG($b); $sum+=OBSERVE;
    }
    return $sum;
}
echo measure(REPEAT);
'''
for label,typ,value,observe,expected in [
        ('word','int','529','$x',529),
        ('inline','string','"abcdefghijklmnopqrstuv"','strlen($x)',22),
        ('heap','string','"abcdefghijklmnopqrstuvw"','strlen($x)',23)]:
    binaries=[]
    repeat=1000000 if typ=='int' else 300000
    for shared in (False,True):
        path=output/(label+('-shared' if shared else '-static'))
        app=path/'app'
        app.mkdir(parents=True)
        (app/'module.json').write_text(json.dumps(dict(name='app',sources=['main.phs'],general_api=True)))
        program=source.replace('GENERIC','<T>' if shared else '').replace('SLOT','T' if shared else typ)
        program=program.replace('ARG',f'<{typ}>' if shared else '').replace('INPUT',value).replace('TYPE',typ)
        (app/'main.phs').write_text(program.replace('OBSERVE',observe).replace('REPEAT',str(repeat)))
        config=dict(runtime_provider='runtime_2',cxx='clang',flags=['-O1'],cache=str(path/'cache'))
        (path/'config.json').write_text(json.dumps(config))
        timing=[]
        for attempt in range(2):
            start=time.monotonic()
            report=json.loads(subprocess.check_output(['/usr/bin/time','-f','%M','-o',path/f'rss{attempt}',
                os.getenv('PHP','php'),root/'compiler/main.php','build',app,target,path/'gen',path/'bin',
                path/'config.json','--ir-llvm'],cwd=path))['native']
            timing.append((round(1000*(time.monotonic()-start),1),int((path/f'rss{attempt}').read_text())))
            assert not report['cpp_objects']
            if attempt:
                assert not report['linked'] and not report['compiled']
        exe=Path(report['executable'])
        ir,=[p for p in (path/'gen').glob('llvm-*.ll') if 'define i32 @main(' in p.read_text()]
        for suffix,flags in [('ll',['-emit-llvm']),('s',[])]:
            subprocess.run(['clang','-O1','-S',*flags,ir,'-o',path/f'opt.{suffix}'],check=True)
        body=(path/'opt.ll').read_text()
        calls=re.findall(r'call [^\n]*?([%@][\w.]+)\(',body)
        print(path.name,timing,exe.stat().st_size,ir.stat().st_size,len(body),(path/'opt.s').stat().st_size,
              'indirect sites',sum(c.startswith('%') for c in calls),'first calls',sum(c.endswith('first') for c in calls))
        binaries.append((exe,[]))
    for sample in range(12):
        for exe,results in binaries[::1 if sample%2 else -1]:
            start=time.monotonic_ns()
            answer=subprocess.check_output([exe])
            elapsed=time.monotonic_ns()-start
            assert answer==str(repeat*expected).encode(),answer
            if sample:
                results.append(elapsed/repeat)
    for exe,results in binaries:
        print(exe.parent.parent.name,'ns/loop',*(round(f(results),2) for f in (min,statistics.median,max)))
