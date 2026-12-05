"""Inherited interface dispatch, original diamond identity, and incremental contract recovery."""
from source_suffix import source_suffix
import argparse
import sys
from pathlib import Path
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions
from interfaces_native import forms


def prove(work, flavor):
    s, evaluate, _, _, interface, implementation = forms(flavor)
    def derived(name, parents, body=''):
        edges = ' : ' + ', '.join('public '+p for p in parents) if flavor == 'cpp' else ' extends '+','.join(parents)
        return 'interface '+name+edges+' {'+body+'}'
    def signature(default):
        return interface(default=default).split('{', 1)[1].rsplit('}', 1)[0]
    def reader(name, kind):
        return s['function'](name,'int',[('x',kind)],'return '+s['v']+'x'+s['access']+'evaluate();')
    root = interface('Root')
    left, right = derived('Left',['Root']), derived('Right',['Root'])
    both = derived('Both',['Left','Right'])
    leaf = implementation('Leaf', evaluate('override','10+'+s['v']+'delta',default='4'),interfaces=('Both',))
    api = reader('rootRead','Root')+reader('childRead','Both')
    api += s['function']('asRoot','Root',[('x','Both')],'return '+s['v']+'x;')
    main = s['infer']('x','new Leaf()')+'echo rootRead(asRoot('+s['v']+'x)),childRead('+s['v']+'x);return 8;'
    idle = interface('IdleContract')+implementation('Idle',evaluate('override','3',default='2'),interfaces=('IdleContract',))
    sources = dict(root=root,left=left,right=right,both=both,leaf=leaf,api=api,main=main,idle=idle)
    edits = [
        (None,None,b'1111'),(None,None,b'1111'),('root',interface('Root',default='2'),b'1212'),
        ('root',None,'interface'),(None,None,'interface'),('root',root,b'1111'),
        ('left',derived('Left',['Both']),'Recursive interface inheritance'),('left',left,b'1111'),
        ('right',derived('Right',['Root'],signature('5')),b'1115'),
        ('left',derived('Left',['Root'],signature('6')),'Ambiguous inherited interface method'),
        ('api',api.replace('return '+s['v']+'x'+s['access']+'evaluate();','return 9;'),b'99'),
        ('api',api,'Ambiguous inherited interface method'),
        ('both',derived('Both',['Left','Right'],signature('3')),b'1113'),
        ('right',derived('Right',['Root'],signature('5').replace('int','float')),'match exactly'),
        ('right',right,b'1113'),('both',both,b'1116'),('left',left,b'1111'),
        ('right',interface('Right',default='7'),'Ambiguous inherited interface method'),
        ('both',derived('Both',['Left','Right'],signature('8')),b'1118'),
        ('right',right,b'1118'),('both',both,b'1111'),
    ]
    if llvm:
        # All 21 revisions took 3.05–3.06 seconds per flavor in isolation. Keep the diamond edits in the default suite.
        full = sys.argv[2].endswith('-full')
        selected = edits if full else [edits[i] for i in (0, 1, 2, 3, 5, 8, 9, 12, 13, 14, 15, 16)]
        revisions(work, flavor, sources, selected, unaffected_source='idle.'+source_suffix(flavor),
                  restart_before=(5, 12, 18) if full else (4, 7), rebuilt={1: []})
        return
    revisions(work, flavor, sources, edits, unaffected_source='idle.'+source_suffix(flavor))


if __name__ == '__main__':
    if llvm:
        with tempfile.TemporaryDirectory() as work:
            prove(Path(work), sys.argv[2].split('-')[0])
        sys.exit(0)
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output', type=Path)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-interface-ancestry-') as tmp:
        work=args.output or Path(tmp)
        work.mkdir(exist_ok=True)
        for flavor in ('php','cpp','js'):
            prove(work,flavor)
