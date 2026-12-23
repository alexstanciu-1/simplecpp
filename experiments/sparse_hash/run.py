import random,csv,subprocess as sp,statistics as st
arms=['cpp','llvm','hand','typed','swiss','copycpp','copyllvm']
rng=random.Random(69844)
seen={}
samples={}
with open('samples.csv','w') as f:
 w=csv.writer(f)
 w.writerow(['trial','arm','profile','size','op','ns','check'])
 for trial in range(32):
  for n in (256,4096):
   rng.shuffle(arms)
   for arm in arms:
    rows=sp.check_output(['./'+arm+'-bench',str(n)],text=True).splitlines()
    assert len(rows)==35
    for row in rows:
     t,size,op,ns,check=row.split(',')
     assert seen.setdefault((t,size,op),check)==check
     if trial:
      w.writerow([trial,arm,t,size,op,ns,check])
      samples.setdefault((int(size),t,arm,op),[]).append(float(ns))
  f.flush()
with open('median.csv','w') as f:
 w=csv.writer(f)
 ops=['hit','miss','insert','replace','grow','walk','churn']
 w.writerow(['size','type','arm',*ops])
 for n in [256,4096]:
  for t in ['ii','si','is','iv','sv']:
   for a in ['cpp','llvm','hand','typed','swiss','copycpp','copyllvm']:
    w.writerow([n,t,a,*[round(st.median(samples[n,t,a,o]),2) for o in ops]])
