"""Build matched versions from the saved Stage 4 IR and native objects on dev002."""
import json
from pathlib import Path
import re
import subprocess as sp
import sys
fresh, repo, out = map(Path, sys.argv[1:])
out.mkdir(exist_ok=True)
here = Path(__file__).resolve().parent
state = json.loads((fresh/'native/native-state.json').read_text())['state']
compiler = state['toolchain']['driver']
unit = state['objects']['package-desk/invoice_items.phs']['name']
original = (fresh/Path(unit).with_suffix('.ll')).read_text()
descriptor, = re.findall(r'^@(vector_record_layout_\w+) = linkonce_odr constant', original, re.M)
needle = r'invoke void @fresh_vector_record_append\((ptr %\w+, ptr %\w+)\)'
transfer, count = re.subn(needle, rf'invoke void @experiment_append_move(\1, ptr @{descriptor})', original)
assert count == 2
transfer += '\ndeclare void @experiment_append_move(ptr, ptr, ptr)\n'
def run(*args):
    sp.run([compiler, *map(str,args)], check=True)
run('-O2','-stdlib=libc++','-I'+str(repo/'runtime/src/sequence'),'-c',here/'append.cpp','-o',out/'append.o')
for name, ir in [('copy',original),('move',transfer),('fail',transfer)]:
    if name == 'fail':
        # Force the first returned item to own heap storage before vector growth.
        key, = re.findall(r'^@(\w+) = private constant \[4 x i8\] c"\\72\\61\\69\\6[cC]"',ir,re.M)
        ir = ir.replace(f'@{key} = private constant [4 x i8] c"\\72\\61\\69\\6c"',f'@{key} = private constant [64 x i8] c"'+'r'*64+'"')
        ir = ir.replace(f'ptr @{key}, i64 4)',f'ptr @{key}, i64 64)')
        assert f'@{key} = private constant [64' in ir
    p=out/(name+'.ll');p.write_text(ir)
    obj=p.with_suffix('.o')
    run('-O2','-w','-c',p,'-o',obj)
    objs=[obj if x['name']==unit else fresh/'native'/x['name'] for x in state['objects'].values()]
    extra=[]
    if name=='fail':
        run('-O2','-stdlib=libc++','-c',here/'failure.cpp','-o',out/'failure.o')
        extra=[out/'failure.o','-Wl,--wrap=_Znwm','-Wl,--wrap=experiment_append_move']
    run('-stdlib=libc++',*objs,out/'append.o',*extra,*[a[0] for a in state['archives']],'-o',out/name)
