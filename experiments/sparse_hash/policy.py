import random,csv,statistics,subprocess,sys
rng=random.Random(43788)
arms=['typed-bench','swiss-bench']
for lang in ['cpp','llvm']:
    if '--storage' in sys.argv:
        arms += [lang+'-'+v+'-'+suffix for v in ['v4','n8'] for suffix in ['bench','general']]
    elif '--visibility' in sys.argv:
        arms += [lang+'-'+v+'-'+suffix for v in ['opaque','visible'] for suffix in ['bench','general']]
        arms += ['scan-'+lang+'-'+v for v in ['opaque','visible']]
    else:
        arms += [lang+'-'+v+'-bench' for v in ['base','e','splitpair','policy','base-opaque','policy-opaque']]
        arms += ['scan-'+lang+'-'+v for v in ['base','policy']]
        arms += [lang+'-control',lang+'-general']
data={}
checks={}
with open('raw.csv','w') as f:
    w=csv.writer(f)
    for i in range(32):
        rng.shuffle(arms)
        for arm in arms:
            scan=arm.startswith('scan-')
            candidate=arm.endswith('-bench')
            for size in ([20] if scan else [4096,7168] if candidate else [4096]):
                rows=subprocess.check_output(['./'+arm,str(size)],text=True).splitlines()
                assert len(rows)==(3 if scan else 12 if candidate else 35)
                for row in rows:
                    if scan:
                        t,ns,check=row.split(',')
                        op='last'
                    elif candidate:
                        t,n,op,ns,count,total=row.split(',')
                        check=(n,count,total)
                    else:
                        t,n,op,ns,total=row.split(',')
                        check=(n,total)
                    kind='scan' if scan else 'candidate' if candidate else 'general'
                    key=(kind,size,t,op)
                    assert checks.setdefault(key,check)==check
                    if i:
                        w.writerow([i,*key,arm,ns])
                        data.setdefault((*key,arm),[]).append(float(ns))
with open('policy.csv','w') as f:
    w=csv.writer(f,lineterminator='\n')
    w.writerow(['test','argument','profile','operation','arm','ns'])
    for k,v in sorted(data.items()):
        w.writerow([*k,round(statistics.median(v),3)])
