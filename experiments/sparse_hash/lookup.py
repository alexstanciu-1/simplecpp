import sys, csv, subprocess, statistics, random
rng=random.Random(80155)
arms=[a+'-'+b for a in ('llvm','cpp') for b in ('opaque','word','visible','both','growth')]+['hand','typed','swiss']
if '--read' in sys.argv:
    arms=[f'{backend}-{variant}-{vis}' for backend in ('cpp','llvm')
          for variant in ('shared','local','read') for vis in ('opaque','visible')]
    arms += [a+'-'+b for a in ('hand','typed') for b in ('shared','read')]+['swiss']
if '--dispatch' in sys.argv:
    arms=[f'{backend}-{variant}' for backend in ('cpp','llvm')
          for variant in ('base','e','split','splitpair')]+['typed','swiss']
samples={}
seen={}
ops=['hit','miss','insert','grow','replace','walk','churn']
with open('lookup-raw.csv','w') as f:
    w=csv.writer(f)
    for i in range(32):
        for size in (256,4096):
            rng.shuffle(arms)
            for arm in arms:
                rows=subprocess.check_output(['./'+arm+'-bench',str(size)],text=True).splitlines()
                assert len(rows)==35
                for row in rows:
                    t,n,op,ns,check=row.split(',')
                    assert seen.setdefault((t,n,op),check)==check
                    if i:
                        w.writerow([i,arm,*row.split(',')])
                        samples.setdefault((size,t,arm,op),[]).append(float(ns))
with open('lookup.csv','w') as f:
    w=csv.writer(f,lineterminator='\n')
    w.writerow(['size','profile','arm',*ops])
    for k in sorted(set(k[:3] for k in samples)):
        w.writerow([*k,*[round(statistics.median(samples[k+(op,)]),2) for op in ops]])
