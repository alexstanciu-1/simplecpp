from collections import Counter
import csv
def h(i):
 x=100003+17*i
 x=((x^(x>>16))*0x85ebca6b)&(2**64-1)
 x=((x^(x>>13))*0xc2b2ae35)&(2**64-1)
 return (x^(x>>16))&(2**63-1)
with open('distribution.csv','w') as f:
 w=csv.writer(f)
 w.writerow('n threshold groups load full_groups entries_in_full_groups displaced avg_miss_groups false_candidates7 false_candidates8'.split())
 for n in (256,2560,3072,3584,4096):
  for lim in (20,24,28):
   g=1
   while lim*g<n:g*=2
   rows=[[] for _ in range(g)]
   displaced=0
   for i in range(n):
    x=h(i);j=x%g
    if len(rows[j])==32:displaced+=1
    while len(rows[j])==32:j=(j+1)%g
    rows[j].append(x)
   a=b=visits=0
   for i in range(n,2*n):
    x=h(i);j=x%g
    while True:
     visits+=1
     for y in rows[j]:
      a+=((x^y)>>48)&127==0
      b+=max(1,(x>>48)&255)==max(1,(y>>48)&255)
     if len(rows[j])<32:break
     j=(j+1)%g
   full=sum(len(row)==32 for row in rows)
   w.writerow([n,lim,g,n/(32*g),full,full*32,displaced,round(visits/n,4),a,b])
