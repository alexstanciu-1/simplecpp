import subprocess,random,statistics
arms=['cpp-owned','llvm-owned','cpp-borrowed','llvm-borrowed']
rng=random.Random(44)
data={}
for r in range(16):
    rng.shuffle(arms)
    for arm in arms:
        rows=subprocess.check_output(['./'+arm],text=True).splitlines()
        assert len(rows)==24
        for line in rows:
            t,h,x,time=line.split(',')
            if r:data.setdefault((t,h,arm.split('-')[0],['authored-'+arm.split('-')[1],'external','hand-'+arm.split('-')[1]][int(x)]),[]).append(float(time))
for key,times in sorted(data.items()):print(*key,round(statistics.median(times),2))
