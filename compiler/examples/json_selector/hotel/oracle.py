"""Independent expected native JSON and db_save inputs from the release projection."""
from check import fields, root, short

def expected(paths):
    rows,cells,docs=[],[],[]
    def visit(cls,j,paths,root_id,parent,pos,rel):
        model=list(fields).index(cls)+1
        row=len(rows)
        rows.append(f'R {root_id} {parent} {pos} {model*10+j} {rel} {short(cls)}')
        obj={}
        for f,p in fields[cls].items():
            sub=[x[len(f)+1:] for x in paths if x.startswith(f+'.')]
            if not sub and f not in paths:
                continue
            t=p['type']
            n=model*200+int(p['ordinal'])
            def cell(pos,v):
                text='null' if v is None else str(int(v)) if isinstance(v,bool) else str(v)
                cells.append(f'C {row} {f} {pos} {text}')
            if p['collection']=='1':
                items=[] if j==1 else [0,1,0] if sub else [0,n]
                cell(-2,len(items))
                obj[f]=[]
                for i,v in enumerate(items):
                    if sub:
                        v=visit(t,v,sub,root_id,row,i,f)
                    else:
                        cell(i,v)
                    obj[f].append(v)
            elif sub:
                if j==1:
                    cell(-1,None)
                    obj[f]=None
                else:
                    obj[f]=visit(t,0,sub,root_id,row,-1,f)
            else:
                obj[f]={'boolean':bool((n+j)%2),'float':n*j+0.5,'integer':n*j,'int':n*j}.get(t,'v'+str(n))
                if cls==root and f=='Stars' and j==1:
                    obj[f]=None
                cell(-1,obj[f])
        return obj
    for j,key in enumerate([317,83,901]):
        docs.append(visit(root,j,paths,key,-1,-1,'root'))
    return docs,rows+cells
