import csv
import os
from pathlib import Path
import random
import re
from statistics import median
import subprocess as sp

assert len(os.sched_getaffinity(0)) == 1
arms = ['current-cpp','current-ir','current-thin','current-visible']
arms += ['desc-'+lang+'-'+mode for lang in ('cpp','ll') for mode in ('split','thin','visible')]
arms += ['current-cpp-runtime','current-ir-runtime','desc-cpp-runtime','desc-ll-runtime']
def run(*args):
    return sp.check_output(args,text=True)
samples = {}
rng = random.Random(9847)
with open('samples.csv','w') as stream:
    writer=csv.writer(stream,lineterminator='\n')
    writer.writerow(['sample','arm','work','ns'])
    for rep in range(13):
        for arm in rng.sample(arms+['control','pointer'],len(arms)+2):
            if arm in ('control','pointer'):
                rows=[('escaped',run('out/escape',str(int(arm=='pointer')),'300000').strip())]
            else:
                rows=list(csv.reader(run('out/'+arm,'256').splitlines()))
                assert len(rows)==16
            for name,ns in rows:
                samples.setdefault((arm,name),[]).append(float(ns))
                writer.writerow([rep,arm,name,ns])
        stream.flush()

with open('medians.csv','w') as stream,open('assembly.txt','w') as asm:
    writer=csv.writer(stream,lineterminator='\n')
    writer.writerow(['arm','work','ns','min','max','calls','indirect_calls','imul','targets'])
    for (arm,name),vals in sorted(samples.items()):
        assert len(vals)==13
        fn='fn_'+name
        src=arm
        if name=='escaped':
            fn=arm+'_case'
            src='escape'
        if arm.startswith('current-cpp'):
            fn='scpp_scalar::'+fn+'(long)'
        body=next(x for x in Path('out/'+src+'.asm').read_text().split('\n\n') if '<'+fn+'>:' in x)
        calls=re.findall(r'\bcallq?\s+([^\n]+)',body)
        targets=sorted(set(re.findall(r'(?:callq?|jmpq?)\s+[^\n]*? <(.*)>',body)))
        targets=[s for s in targets if not s.startswith(fn+'+')]
        writer.writerow([arm,name,median(vals),min(vals),max(vals),len(calls),sum('*' in s for s in calls),body.count('imul'),' | '.join(targets)])
        if not arm.endswith('-runtime') and name in ('consume','success','observe','escaped','text_len','sentinel','exclusive') and arm not in ('desc-cpp-thin','desc-ll-split'):
            print('===',arm,name,'===',file=asm)
            print(body,file=asm)
with open('sizes.csv','w') as stream:
    writer=csv.writer(stream,lineterminator='\n')
    writer.writerow(['arm','stripped','text','dynamic_cast','descriptor_vtables'])
    for arm in arms:
        p='out/'+arm
        text=next(x.split()[1] for x in run('llvm-size-18','-A',p).splitlines() if x.startswith('.text '))
        symbols=run('llvm-nm-18','-C',p)
        writer.writerow([arm,Path(p+'.small').stat().st_size,text,int('__dynamic_cast' in symbols),int('vtable for Descriptor' in symbols)])
