"""Native Hotel model adapter and selector writer emitters for the benchmark."""
import random
from check import bind, fields, root, short, wide

def catalog():
    # Fixed nested catalogs; sample whole root branches to retain realistic subtrees.
    branches = sorted({p.split('.')[0] for p in wide})
    result = [['Name', 'Master.Name'], wide]
    rng = random.Random(417)
    while len(result) < 40:
        subset = set(rng.sample(branches, rng.randrange(3, len(branches))))
        paths = [p for p in wide if p.split('.')[0] in subset]
        if paths not in result:
            result.append(paths)
    return result

def schema(work):
    lines = [f'struct {short(c)};' for c in fields]
    init = []
    for number,(cls,props) in enumerate(fields.items(),1):
        m = short(cls)
        lines.append(f'struct {m} {{ int id;')
        entries = []
        for name,p in props.items():
            t = p['type']
            slot = int(p['ordinal'])
            multi = p['collection']=='1'
            target = short(t)
            n = number*200+slot
            if t in fields:
                decl = target+'*'
                val = (f'{{&data_{target}[0],&data_{target}[1],&data_{target}[0]}}' if multi
                       else f'&data_{target}[0]')
                init.append(f'if(j!=1) data_{m}[j].{name}={val};')
                entries.append(f'R({name},{slot},{target})')
            else:
                entries.append(f'L({name},{slot})')
                decl = {'boolean':'bool','integer':'I','int':'I','float':'double'}.get(t,'scpp::string')
                val = {'bool':f'bool(({n}+j)%2)','I':f'I({n}*j)','double':f'({n}*j+0.5)'}.get(decl)
                if val is None:
                    val=f'scpp::string{{"v{n}",{len(str(n))+1}}}'
                if cls==root and name=='Stars':
                    decl='std::optional<I>'
                    val=f'j==1 ? std::nullopt : std::optional<I>(I({n}*j))'
                if multi:
                    val=f'{{0,I({n})}}'
                init.append(f'{"if(j!=1) " if multi else ""}data_{m}[j].{name}={val};')
            if multi:
                decl = f'std::vector<{decl}>'
            lines.append(f'  {decl} {name};')
        lines += [f'}}; static {m} data_{m}[3];',f'#define FIELDS_{m}(L,R) '+' '.join(entries)]
        init.append(f'data_{m}[j].id={number}*10+j;')
    lines += ['#define MODELS(F) '+' '.join('F('+short(c)+')' for c in fields),
              'static void fill(){for(int j=0;j<3;++j){',*init,'}}']
    (work/'models.hpp').write_text('\n'.join(lines))

def plans(work, paths, use_masks, fields=fields):
    shapes = []
    roots = []
    index = {}
    def add(cls, tree):
        entries = tuple((name,add(p['type'],tree[name]) if tree[name] else -1)
                        for name,p in fields[cls].items() if name in tree)
        key = cls,entries
        if key not in index:
            index[key] = len(shapes)
            shapes.append(key)
        return index[key]
    for row in paths:
        tree = {}
        for path in row['paths'][1:]:
            node = tree
            for part in path.split('.'):
                node = node.setdefault(part,{})
        roots.append(add(root,tree))
    edges = []
    nodes = []
    for cls,entries in shapes:
        bits = [0,0]
        first = len(edges)
        for name,target in entries:
            slot=int(fields[cls][name]['ordinal'])
            bits[slot//64] |= 1<<(slot%64)
            if target>=0:
                edges.append(f'{{{slot},{target}}}')
        edges.append('{-1,-1}')
        nodes.append('{{%dULL,%dULL},%d}'%(*bits,first))
    if not use_masks:
        (work/'plans.hpp').write_text(f'constexpr int catalog_size={len(roots)};')
        return shapes,roots
    (work/'plans.hpp').write_text('#define HOTEL_USES_MASKS\nstatic constexpr Plan plans[]={'+','.join(nodes)+'};\n'
        +'static constexpr Edge edges[]={'+','.join(edges)+'};\n'
        +'static constexpr int roots[]={'+','.join(map(str,roots))+'};\n'
        +f'constexpr int catalog_size={len(roots)};')
    return shapes,roots

def writers(work, actor, shapes, roots, fields=fields, native_model=False):
    code=[]
    def header(fn,m,mode,masked):
        prefix = 'template<Mode M> ' if mode=='M' else ''
        return f'{prefix}static void {fn}(Sink<{mode}>& s,const {m}& x,Context c'+(',int p)' if masked else ')')
    modes={'hand':['M'],'masked':['Both'],'methods':['Save','Json'],'visitor':['M'],'named':['Save','Json']}[actor]
    for mode in modes:
        masked=actor in ('hand','masked') or (actor=='methods' and mode=='Save')
        if masked:
            shapes_used=[(cls,[(f,-1) for f in props]) for cls,props in fields.items()]
            fname=lambda m,i: 'reference' if actor=='hand' else 'write_'+mode+'_'+m
        else:
            shapes_used=shapes
            fname=lambda m,i: 'walk_'+mode+str(i)
        if masked:
            for cls in fields:
                code.append(header(fname(short(cls),0),short(cls),mode,True)+';')
        if actor=='hand':
            code.append('#include "hand.hpp"')
        if actor=='named':
            # Non-template consumer callbacks with native model and field types.
            for cls,props in fields.items():
                m=short(cls)
                for f,p in props.items():
                    fn=f'{mode}_{m}_{f}'
                    if p['type'] in fields:
                        target=short(p['type'])
                        code.append(f'static void {fn}(Sink<{mode}>& s,const {m}& x,Context c,'
                                    f'void (*next)(Sink<{mode}>&, const {target}&, Context))'
                                    f'{{ relation(s,c,"{f}",x.{f},next); }}')
                    else:
                        code.append(f'static void {fn}(Sink<{mode}>& s,const {m}& x,int row)'
                                    f'{{ leaf(s,row,"{f}",x.{f}); }}')
        for i,(cls,entries) in enumerate(shapes_used):
            if actor=='hand':
                break
            m=short(cls)
            code.append(header(fname(m,i),m,mode,masked)+' {')
            identity = '&x' if native_model else 'x.id'
            code.append(f'int row=s.begin(c,{identity},"{m}");')
            for f,idx in entries:
                prop=fields[cls][f]
                slot=int(prop['ordinal'])
                if masked:
                    code.append(f'if (selected(p,{slot})) {{')
                if prop['type'] in fields:
                    target=short(prop['type'])
                    ctx=f'Context{{c.root,row,-1,"{f}"}}'
                    nextfn=fname(target,idx)
                    if masked:
                        cb=f'[q=child(p,{slot})](auto& sink,const {target}& obj,Context ctx){{{nextfn}(sink,obj,ctx,q);}}'
                    else:
                        cb=nextfn+('<M>' if mode=='M' else '')
                    stmt=(f'{mode}_{m}_{f}(s,x,{ctx},{cb});' if actor=='named'
                          else f'relation(s,{ctx},"{f}",x.{f},{cb});')
                else:
                    stmt=f'{mode}_{m}_{f}(s,x,row);' if actor=='named' else f'leaf(s,row,"{f}",x.{f});'
                code.append(stmt)
                if masked:
                    code.append('}')
            code.append('s.end();}')
        for op,kind in [('save','Save'),('json','Json')]:
            if mode not in (kind,'Both','M'):
                continue
            sink_type=kind if mode=='M' else mode
            variable='Batch& b' if kind=='Save' else 'scpp::Encoder& out'
            value='{&b,nullptr}' if kind=='Save' else '{nullptr,&out}'
            code.append(f'static void run_{op}(int k,const Hotel& x,Context c,{variable}) {{ Sink<{sink_type}> s{value};')
            if masked:
                code.append(fname('Hotel',0)+'(s,x,c,roots[k]);}')
            else:
                code.append('switch(k){')
                for k,r in enumerate(roots):
                    code.append(f'case {k}: {fname("Hotel",r)}(s,x,c); return;')
                code.append('default:std::abort();}}')
    (work/'writer.hpp').write_text('\n'.join(code))

def emit(work,n,actor):
    cases=catalog()[:n]
    bound=bind(cases)
    schema(work)
    shapes,roots=plans(work,bound,actor in ('masked','methods','hand'))
    writers(work,actor,shapes,roots)
    return cases
