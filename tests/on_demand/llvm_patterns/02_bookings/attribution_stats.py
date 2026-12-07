"""Paired median savings and percentile intervals, resampling seven-seed rounds."""
import json,random,statistics,sys
ns=json.load(open(sys.argv[1]))["ns"]
med=statistics.median
rng=random.Random(171)
samples=[rng.choices(range(10),k=10) for _ in range(2000)]
for life in ("reuse","cycle"):
    rows={k.split("-",1)[1]:v for k,v in ns.items() if k.startswith(life+"-")}
    assert all(len(v)==70 for v in rows.values())
    def change(a,b):
        ds=[x-y for x,y in zip(rows[a],rows[b])]
        draws=sorted(med([v for i in sample for v in ds[i*7:i*7+7]]) for sample in samples)
        return med(ds),draws[50],draws[1949]
    gap=change("base","clang")[0]
    print(life)
    pairs=[("base",k) for k in rows]+[("all","padded"),("padded","compact")]
    if "once" in rows:pairs += [("check","check_once"),("all","all_once"),("all_once","compact_once")]
    for a,b in pairs:
        delta,low,high=change(a,b)
        print(f"{a}/{b} {med(rows[b]):.2f} {delta:.2f} [{low:.2f},{high:.2f}] {delta/gap:.0%}")

    # Difference of means of placement medians telescopes along a sequence.
    groups={k:[med(v[i:i+7]) for i in range(0,70,7)] for k,v in rows.items()}
    avg=statistics.mean
    gap=avg(groups["base"])-avg(groups["clang"])
    for a,b in pairs+[("check","access_counts"),("access_counts","all")]:
        ds=[x-y for x,y in zip(groups[a],groups[b])]
        draws=sorted(sum(ds[i] for i in sample)/10 for sample in samples)
        print(f"placement {a}/{b} {avg(groups[b]):.2f} {avg(ds):.2f} [{draws[50]:.2f},{draws[1949]:.2f}] {avg(ds)/gap:.0%}")
