"""Small fixed pool comparison. One worker per lane, independent objects."""
from pieces import *
from concurrent.futures import ThreadPoolExecutor

def compare(m):
    args=frontend_template() if m=='cpp' else None
    srcs=units(m)
    objs=[f'pool{i}.o' for i in range(len(srcs))]
    jobs=list(zip(srcs,objs))
    def lane(t,n):
        w=launch(m) if t=='batch' else workers[n]
        for src,obj in jobs[n::4]:
            if t=='driver':
                opts=cc if m=='cpp' else ['clang-18','-O3','-ffunction-sections','-fdata-sections','-Wno-override-module']
                run(*opts,'-c',src,'-o',obj)
            elif m=='cpp':
                fields=args(src,obj)
                assert w.send('\n'.join([str(len(fields)),*fields]))=='ok'
            else:w.compile('selected',src,obj)
        if t=='batch':w.close()
    with ThreadPoolExecutor(max_workers=4) as executor:
        workers=[launch(m) for _ in range(4)]
        data={t:[] for t in ['driver','batch','warm']}
        for i in range(-1,6):
            for t in order(data,i):
                start=now()
                list(executor.map(lambda n:lane(t,n),range(4)))
                elapsed=(now()-start)/1e6
                verify(m,objs)
                if i>=0:data[t].append(elapsed)
        for w in workers:w.close()
        for t,row in data.items():print(m,t,round(statistics.median(row),2),[round(x,1) for x in row])

if __name__=='__main__':
    generate()
    for m in ['cpp','llvm']:compare(m)
