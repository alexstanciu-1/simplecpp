"""Checked class casts and ownership through the IR C++ native export, with retained recovery."""
from source_suffix import source_suffix
import argparse
import json
import subprocess
import tempfile
from pathlib import Path

from app_namespace_native import artifacts, invoke, service
from extends_native import runtime, source_edit
from inline_adapters_native import incremental_native_build
from virtual_methods_native import forms
from native_owner_probe import publish_owners, run_owner_probe

ROOT = Path(__file__).resolve().parents[2]


EXPORTS = ('down', 'same', 'up', 'test', 'other', 'notTest', 'precedence', 'once',
           'testOnce', 'fresh', 'makeToken', 'makeLeaf', 'makeOther', 'holdToken',
           'setX', 'readX', 'asOtherNode')

def syntax(flavor):
    s, method, klass = forms(flavor)
    marker = lambda name: name + ('.class' if flavor == 'js' else '::class')
    cast = lambda value, name='Leaf': f'object_cast({value},{marker(name)})'
    return s, method, klass, cast


def publish(app, out, sources, flavor):
    app.mkdir()
    (app/'module.json').write_text(json.dumps({'entry':'main.'+source_suffix(flavor)}))
    for name, text in sources.items(): source_edit(app/(name+'.'+source_suffix(flavor)), text)
    process = service(app, out)
    try:
        result = invoke(process)
        assert 'error' not in result, result
    finally: process.stdin.close(); process.wait()


def behavior(work, flavor, libraries, memcheck, *, flags=('-O1',)):
    s, method, klass, cast = syntax(flavor)
    v, access, fn = s['v'], s['access'], s['function']
    base = klass('Node', s['field']('x','int','3')+method('virtual','7'))
    leaf = klass('Leaf', s['field']('hold','?Token'), 'Node')
    definitions = base+klass('Token')+leaf+klass('Twig','','Leaf')+klass('Other','','Node')
    api = fn('down','Leaf',[('n','?Node')], 'return '+cast(v+'n')+';')
    api += fn('same','Node',[('n','?Node')], 'return '+cast(v+'n','Node')+';')
    api += fn('up','Node',[('n','?Leaf')], 'return '+cast(v+'n','Node')+';')
    api += fn('test','bool',[('n','?Node')],f'return {v}n instanceof Leaf;')
    api += fn('other','bool',[('n','?Node')],f'return {v}n instanceof Other;')
    api += fn('notTest','bool',[('n','?Node')],f'return !{v}n instanceof Leaf;')
    api += fn('precedence','bool',[('n','?Node')],f'return {v}n instanceof Leaf && true || false;')
    api += fn('produce','?Node',[('n','?Node')],f'echo "P"; return {v}n;')
    api += fn('once','Leaf',[('n','?Node')],'return '+cast('produce('+v+'n)')+';')
    api += fn('testOnce','bool',[('n','?Node')],f'return produce({v}n) instanceof Leaf;')
    api += fn('makeNode','Node',[],'return new Twig();')
    api += fn('fresh','Leaf',[],'return '+cast('makeNode()')+';')
    for name, record in [('makeToken', 'Token'), ('makeLeaf', 'Leaf'), ('makeOther', 'Other')]:
        api += fn(name, record, [], f'return new {record}();')
    api += fn('holdToken', 'void', [('leaf', 'Leaf'), ('token', 'Token')], f'{v}leaf{access}hold={v}token;')
    api += fn('setX', 'void', [('leaf', 'Leaf'), ('x', 'int')], f'{v}leaf{access}x={v}x;')
    api += fn('readX', 'int', [('n', 'Node')], f'return {v}n{access}x;')
    api += fn('asOtherNode', 'Node', [('n', 'Other')], f'return {v}n;')
    app, out = work/(flavor+'-behavior'), work/(flavor+'-behavior-out')
    app.mkdir()
    suffix = source_suffix(flavor)
    (app/'module.json').write_text(json.dumps({'entry': 'main.' + suffix}))
    for name, text in {'types': definitions, 'api': api, 'main': 'return 8;'}.items():
        source_edit(app/(name + '.' + suffix), text)
    result = publish_owners(app, out, EXPORTS)
    assert 'error' not in result, result
    run_owner_probe(work, flavor, out, 'object_access_probe', libraries, memcheck, flags, b'PPPPPP')
    print(flavor, 'ownership, checked casts and single evaluation passed', flush=True)

def incremental(work, flavor, libraries):
    s,method,klass,cast=syntax(flavor)
    v,fn=s['v'],s['function']
    base=klass('Node',method('virtual','7'))
    leaf=klass('Leaf','','Middle')
    # Both bodies depend on a cast target that is absent from their signatures.
    first=fn('first','bool',[('n','?Middle')],f'return {v}n instanceof Leaf;')
    second=fn('second','bool',[('n','?Middle')],f'return {v}n instanceof Leaf;')
    main='if (first(new Leaf())) {echo 1;} return 8;'
    sources={'node':base,'middle':klass('Middle','','Node'),'leaf':leaf,'first':first,'second':second,'main':main,
             'idle':fn('idle','int',[],'return 11;')}
    app,out=work/flavor,work/(flavor+'-out')
    publish(app,out,sources,flavor)
    changes=[(None,None,None), (None,None,None),
        ('node',klass('Node',method('virtual','9')),None),('node',base,None),
        ('node',klass('Node'), 'polymorphic'),(None,None,'polymorphic'),('node',base,None),
        ('leaf',klass('Leaf'),'related classes'),('leaf',leaf,None),
        ('leaf',None,'target must be a class'),(None,None,'target must be a class'),('leaf',leaf,None),
        ('node',klass('Node',s['field']('extra','int','17')+method('virtual','7')),None),('node',base,None),
        ('first',fn('first','bool',[('n','?Middle')],'return true;'),None),
        ('second',None,None),('second',second,None),('first',first,None)]
    resident=service(app,out)
    try:
        for revision,(name,text,error) in enumerate(changes):
            before=artifacts(out)
            if name:
                path=app/(name+'.'+source_suffix(flavor))
                if text is None:path.unlink()
                else:source_edit(path,text)
            current=invoke(resident)
            fresh_out=work/f'{flavor}-fresh-{revision}'
            fresh=service(app,fresh_out)
            try:comparison=invoke(fresh)
            finally:fresh.stdin.close();fresh.wait()
            if error:
                assert error.lower() in current.get('error','').lower(),(revision,current)
                assert current['error']==comparison.get('error'),(revision,current,comparison)
                assert artifacts(out)==before
                continue
            assert 'error' not in current and 'error' not in comparison,(revision,current,comparison)
            assert artifacts(out)==artifacts(fresh_out),(revision,'retained/fresh differs')
            if revision == 14:
                assert not any(p.endswith('/second.' + source_suffix(flavor)) for p in current['emitted_sources']), current
            if revision == 15:
                assert not any(path.stem == 'second' for path in artifacts(out)), current
            if revision == 16:
                assert not any(p.endswith('/first.' + source_suffix(flavor)) for p in current['emitted_sources']), current
            manifest=json.loads((out/'manifest.json').read_text())
            units={Path(p).stem:u for p,u in manifest['sources'].items()}
            if revision==1:
                assert current['preparation']['prepared']==0 and current['emitted_sources']==[],current
            for cc,library in libraries.items():
                native=work/(flavor+'-native-'+cc)
                changed=incremental_native_build(out,native,cc,library,b'1')
                if revision==1:assert changed==set(),changed
                if revision in [2,3]:assert changed=={units['node']},(revision,changed)
                if revision in [12,13]:
                    assert changed == {units['node'], units['main']}, changed
                if revision == 0:
                    incremental_native_build(out, work/(flavor+'-no-rtti-'+cc), cc, library, b'1',
                                             cxx_flags=('-fno-rtti',))
            print(flavor,revision,'incremental/native passed',flush=True)
    finally:resident.stdin.close();resident.wait()


def syntax_and_recovery(work, flavor, libraries):
    """Namespace/import targets, unsupported operands, standalone emission and RTTI-free upward views."""
    s,method,klass,cast=syntax(flavor)
    v,fn=s['v'],s['function']
    sep={'cpp':'::','php':'\\','js':'.'}[flavor]
    wrap=lambda body: ('namespace Forest; '+body if flavor=='php' else 'namespace Forest {'+body+'}')
    classes=klass('Node',method('virtual','7'))+klass('Leaf','','Node')+klass('Other','','Node')+klass('Unrelated')
    classes+=s['record']('Point','')+klass('Plain')+klass('PlainLeaf','','Plain')
    check=fn('check','bool',[('n','?Node')],f'return {v}n instanceof Target;')
    checked=fn('checked','Leaf',[('n','?Node')],'return '+cast(v+'n','Target')+';')
    main='if (check(new Leaf())) {echo 1;} return 8;'
    body=f'use Forest{sep}Leaf as Target;'+classes+check+checked+main
    source=wrap(body)
    app,out=work/(flavor+'-syntax'),work/(flavor+'-syntax-out')
    publish(app,out,{'main':source},flavor)
    facts=work/'facts.json'
    facts.write_text(json.dumps({'schema':1,'native_integers':{'int':{'signed':True,'digits':31}}}))
    def standalone(text, label, no_rtti=False):
        path=work/(flavor+'-'+label+'.'+source_suffix(flavor))
        source_edit(path,text)
        cpp=work/(flavor+'-'+label+'-single.cpp')
        result=subprocess.run(['php',ROOT/'compiler/main.php','cpp',flavor,path,facts,cpp],capture_output=True,text=True)
        assert result.returncode==0,result.stderr
        for cc,library in libraries.items():
            exe=work/(flavor+'-'+label+'-'+cc)
            result=subprocess.run([cc,'-std=c++23','-O1','-Wall','-Wextra','-Werror',*(['-fno-rtti'] if no_rtti else []),
                '-I',ROOT/'runtime/generated/public',cpp,library,'-o',exe],capture_output=True,text=True)
            assert result.returncode==0,result.stderr
            result=subprocess.run([exe],capture_output=True)
            assert (result.returncode,result.stdout,result.stderr)==(8,b'1',b''),result
    standalone(source,'qualified')
    nonpoly=klass('Base')+klass('Derived','','Base')
    nonpoly+=fn('up','Base',[('n','?Derived')],'return '+cast(v+'n','Base')+';')
    nonpoly+=fn('same','Base',[('n','?Base')],'return '+cast(v+'n','Base')+';')
    nonpoly+='if (same(up(new Derived())) instanceof Base) {echo 1;} return 8;'
    standalone(nonpoly,'nonpoly',True)
    valid=fn('check','bool',[('n','?Node')],f'return {v}n instanceof Leaf;')
    cases=[
        (fn('check','bool',[('n','?Node')],s['local']('p','Point')+f'return {v}p instanceof Node;'),'operand must be a shared class'),
        (fn('check','bool',[('n','?Node')],'return '+cast('new Plain()','PlainLeaf')+' instanceof PlainLeaf;'),'polymorphic'),
        (fn('check','bool',[('n','?Node')],f'return {v}n instanceof Unrelated;'),'related classes'),
        (fn('check','bool',[('n','?Node')],'return null instanceof Leaf;'),'operand must be a shared class'),
        (fn('check','bool',[('n','?Node')],f'return weak({v}n) instanceof Leaf;'),'operand must be a shared class'),
        (fn('check','bool',[('n','?Node')],f'return {v}n instanceof Point;'),'related structs'),
        (fn('check','bool',[('n','?Node')],'return 1 instanceof Leaf;'),'operand must be a shared class'),
        (fn('check','bool',[('n','?Node')],f'return {v}n instanceof shared<Leaf>;'),'bare class, struct or interface name'),
        (fn('check','bool',[('n','?Node')],f'return object_cast({v}n,"Leaf") instanceof Leaf;'),'Expected'),
        (fn('check','bool',[('n','?Node')],f'return object_cast({v}n,{v}n) instanceof Leaf;'),'class type marker'),
        # No implicit narrowing from a successful test.
        (fn('takeLeaf','bool',[('n','Leaf')],'return true;')+fn('check','bool',[('n','?Node')],
            f'if ({v}n instanceof Leaf) {{return takeLeaf({v}n);}} return false;'),'conversion'),
    ]
    resident=service(app,out)
    try:
        assert 'error' not in invoke(resident)
        revisions=[]
        for bad,error in cases:
            revisions.extend([(wrap(classes+bad+main),error),(wrap(classes+bad+main),error),(source,None)])
        # Editing the import retargets a body-only type test without altering its signature.
        alternate=wrap(body.replace('Leaf as Target','Other as Target').replace(checked,''))
        revisions.extend([(alternate,None),(source,None)])
        for revision,(text,error) in enumerate(revisions):
            before=artifacts(out)
            source_edit(app/('main.'+source_suffix(flavor)),text)
            result=invoke(resident)
            fresh_out=work/f'{flavor}-syntax-fresh-{revision}'
            fresh=service(app,fresh_out)
            try:comparison=invoke(fresh)
            finally:fresh.stdin.close();fresh.wait()
            if error:
                assert error.lower() in result.get('error','').lower(),(revision,result)
                assert result['error']==comparison.get('error'),(revision,result,comparison)
                assert artifacts(out)==before
            else:
                assert 'error' not in result and 'error' not in comparison,(revision,result,comparison)
                assert artifacts(out)==artifacts(fresh_out)
                if revision>=len(revisions)-2:
                    for cc,library in libraries.items():
                        incremental_native_build(out,work/(flavor+'-syntax-native-'+cc),cc,library,b'' if text==alternate else b'1')
    finally:resident.stdin.close();resident.wait()
    print(flavor,'namespace/import, standalone, RTTI-free upward and rejection recovery passed',flush=True)


if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output',type=Path)
    parser.add_argument('--memcheck',action='store_true')
    parser.add_argument('--quick-runtime', type=Path)
    args=parser.parse_args()
    with tempfile.TemporaryDirectory() as directory:
        work=(args.output or Path(directory)).resolve();work.mkdir(exist_ok=True)
        if args.quick_runtime:
            libraries = {'clang++': args.quick_runtime}
            behavior(work, 'php', libraries, False, flags=('-O0', '-stdlib=libc++'))
        else:
            libraries={cc:runtime(work,cc) for cc in ['clang++','g++']}
            for flavor in ['cpp','php','js']:
                behavior(work,flavor,libraries,args.memcheck)
                incremental(work,flavor,libraries)
                syntax_and_recovery(work,flavor,libraries)
