"""Checked end-to-end map workloads in a staged Runtime 2 installation."""
import json
import os
from pathlib import Path
import re
import statistics
import subprocess
import sys
import time

root=Path.cwd()
output=Path(sys.argv[1]).resolve()
output.mkdir()
target=root/'compiler/metadata/linux-x86_64.json'
programs={}
def compile_one(label,source,operations,expected):
    path=output/label
    app=path/'app'
    app.mkdir(parents=True)
    (app/'module.json').write_text(json.dumps(dict(name='app',sources=['main.phs'],general_api=True)))
    (app/'main.phs').write_text(source)
    (path/'config.json').write_text(json.dumps(dict(runtime_provider='runtime_2',runtime_sources=['collections'],
        cxx='clang',flags=['-O1'],cache=str(path/'cache'))))
    wall=[]
    for attempt in range(2):
        start=time.monotonic()
        result=subprocess.check_output([os.getenv('PHP','php'),root/'compiler/main.php','build',app,target,
            path/'gen',path/'bin',path/'config.json','--ir-llvm'])
        wall.append(round(1000*(time.monotonic()-start),1))
        report=json.loads(result)['native']
        assert not report['cpp_objects']
        if not attempt:
            phases=[round(report[k+'_ms'],1) for k in ('qualification','objects','link_and_publish','native')]
        else:
            assert not report['linked'] and not report['compiled']
    exe=Path(report['executable'])
    ir=''.join(p.read_text() for p in (path/'gen').glob('llvm-*.ll'))
    shared=re.findall(r'^define i64 @fn_g\.([^ (]+)',ir,re.M)
    assert shared and len(shared)==len(set(shared))
    assert not re.findall(r'^define [^@\n]+@fn_(?!g\.|runtime_hash_next_index\()',ir,re.M)
    print(label,'phases',phases,'cold/warm',wall,'exe',exe.stat().st_size,'IR',len(ir),
          'shared',len(shared),'visible',ir.count('define available_externally'),flush=True)
    programs[label]=(exe,operations,str(expected).encode(),[])

n=50000
for reserve in (True,False):
    compile_one('reserved' if reserve else 'grow','$h hash<int,int>;'+('$h->reserve(50000);' if reserve else '')+
                'for($i=0;$i<50000;$i++){$h->put($i,$i+1);}echo $h->size(),$h->at(49999);',n,'5000050000')
setup='$h hash<int,int>;$h->reserve(4096);for($i=0;$i<4096;$i++){$h->put($i,$i+1);}'
for label,body,expected in [
    ('hit','$sum+=$h->at($i & 4095);',64*4096*4097//2),
    ('miss','if($h->has(($i & 4095)+4096)){$sum++;}',0),
    ('replace','$h->put($i & 4095,$i);',262143),
]:
    source=setup+'$sum=0;for($i=0;$i<262144;$i++){'+body+'}echo '+('$h->at(4095);' if label=='replace' else '$sum;')
    compile_one(label,source,262144,expected)
for length in (4,26):
    compile_one('text'+str(length),'$h hash<int,string>;$s="'+'a'*length+'";$h->put($s,7);'+
                '$sum=0;for($i=0;$i<100000;$i++){$sum+=$h->at($s);}echo $sum;',100000,700000)
compile_one('erase',setup+'for($i=0;$i<2048;$i++){$h->remove($i);$h->put($i,7);}echo $h->size(),$h->key_at(0);',
            2048,'40962048')
# Include startup, setup, checked output and teardown. Alternate order each round.
for i in range(12):
    for exe,count,expected,samples in list(programs.values())[::1 if i%2 else -1]:
        start=time.monotonic_ns()
        result=subprocess.check_output([exe],timeout=20)
        elapsed=time.monotonic_ns()-start
        assert result==expected,(exe,result,expected)
        if i:
            samples.append(elapsed/count)
for name,(_,_,_,samples) in programs.items():
    print(name,'ns/op',*[round(f(samples),2) for f in (min,statistics.median,max)])
