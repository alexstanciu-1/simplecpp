import sys, csv, subprocess, statistics, random
rng=random.Random(43788)
arms=[a+'-'+b for a in ('llvm','cpp') for b in ('base','s','a','e','sa','se','ae','sae')]+['hand','typed','swiss']
if '--dispatch' in sys.argv:
    arms=[a+'-'+b for a in ('llvm','cpp') for b in ('base','e','entry','pair','inline','dual','split','splitpair')]+['hand','typed','swiss']
samples={}
checks={}
ops=['hit','home','displaced','miss','clean','collision']
with open('candidate-raw.csv','w') as f:
    w=csv.writer(f)
    for i in range(32):
        for size in (4096,7168):
            rng.shuffle(arms)
            for arm in arms:
                rows=subprocess.check_output(['./'+arm+'-bench',str(size)],text=True).splitlines()
                assert len(rows)==12
                for row in rows:
                    t,n,op,ns,count,total=row.split(',')
                    assert int(n)==size and checks.setdefault((t,n,op),(count,total))==(count,total)
                    if i:
                        w.writerow([i,arm,*row.split(',')])
                        samples.setdefault((size,t,arm,op),[]).append(float(ns))
with open('candidate.csv','w') as f:
    w=csv.writer(f,lineterminator='\n')
    w.writerow(['size','profile','arm',*ops])
    for k in sorted(set(k[:3] for k in samples)):
        w.writerow([*k,*[round(statistics.median(samples[k+(op,)]),3) for op in ops]])
