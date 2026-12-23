import csv, subprocess, statistics, random
rng=random.Random(530)
arms=[a+'-'+b for a in ('llvm','cpp') for b in ('base','dense','trivial','combined','bitmap')]
samples={}
with open('growth-raw.csv','w') as f:
    w=csv.writer(f)
    for i in range(32):
        rng.shuffle(arms)
        for arm in arms:
            rows=subprocess.check_output(['./'+arm],text=True).splitlines()
            assert len(rows)==9
            for row in rows:
                t,n,*v=row.split(',')
                if i:
                    w.writerow([i,arm,t,n,*v])
                    samples.setdefault((int(n),t,arm),[]).append(list(map(float,v)))
with open('growth.csv','w') as f:
    w=csv.writer(f,lineterminator='\n')
    w.writerow(['live','profile','arm','plan','validate','allocate','move','free','tail','total'])
    for k,rows in sorted(samples.items()):
        w.writerow([*k,*[round(statistics.median(col),2) for col in zip(*rows)]])
