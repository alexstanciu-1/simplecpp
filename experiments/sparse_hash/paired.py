import csv,random,subprocess,statistics
arms=[lang+'-'+v for lang in ('cpp','llvm') for v in ('control','probe','direct','both')]
rng=random.Random(3107)
checks={}
data={}
with open('raw.csv','w') as f:
    for trial in range(22):
        rng.shuffle(arms)
        for arm in arms:
            rows=subprocess.check_output(['./'+arm,'4096'],text=True).splitlines()
            assert len(rows)==35
            for row in rows:
                t,n,op,ns,total=row.split(',')
                assert checks.setdefault((t,op),total)==total
                if trial:
                    csv.writer(f).writerow([trial,t,op,arm,ns])
                    data.setdefault((t,op,arm),[]).append(float(ns))
for key,times in sorted(data.items()):
    print(*key,round(statistics.median(times),3),sep=',')
