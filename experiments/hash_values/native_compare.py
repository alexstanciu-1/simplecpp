"""Equivalent 1024-key workloads using each language's native API."""
import argparse
import json
import os
from pathlib import Path
import shutil
import statistics
import subprocess as sp
import tempfile

from lookup import equality_variants, fused_find
from prototype import change
from replace import replacement_variants
from run import FLAGS, HERE, ROOT

NATIVE = HERE/'native'


def run(work, width, replacement=False, decompose=False, sized=False):
    phs = work/'model.phs'
    fields = ''.join(f'public int $part{i}; ' for i in range(1,width))
    phs.write_text('struct Row0 { public int $id; ' + fields + '}\nfunction make0():hash<Row0,string> '
                   '{ $h hash<Row0,string> = []; return $h; }\nreturn 0;')
    current = sp.check_output(['php',ROOT/'tests/vector_storage/emit.php',ROOT/'compiler',phs],text=True).split('int main(int argc, char** argv)')[0]
    bench = (NATIVE/'bench.cpp').read_text()
    if decompose:
        bench = '#include <cstring>\n'+bench.split('int main()')[0]+(NATIVE/'assign.inc').read_text()
    commands = {}
    if replacement:
        variants = replacement_variants(current,1)
        accepted = dict(variants)['equal']
        variants.append(('forward', change(accepted, 'void set(key_type key, V value)', 'void set(key_type&& key, V&& value)')))
    elif sized:
        variants = replacement_variants(current,1)[-1:]
    else:
        variants = equality_variants(current, 1)[:3]
        variants.append(('fused',fused_find(dict(variants)['reuse'])))
    variants += [('unordered','')]
    if sized:
        variants += [(mode+'_reserved',body) for mode,body in variants]
    for mode,body in variants:
        src=work/(mode+'.cpp')
        candidate_bench = bench
        if mode in ('stable','index','index_reserved'):
            candidate_bench = change(bench, 'm.set(k,r);', 'm.set_stable(k,r);')
        if mode=='index_reserved':
            # Extract the same checked reserve/rehash setup used by keyed initializers.
            method = body.index('::from_owned_entries(keyed_entry* values, ::scpp::int64 count) {')
            begin = body.rindex('inline ',0,method)
            end = body.index('    for (::scpp::int64 i = 0; i < count; ++i)',method)
            reserve = body[begin:end].replace('from_owned_entries(keyed_entry* values, ', 'reserved_empty(')
            body = body[:begin] + reserve + '    return result;\n}\n' + body[begin:]
            decl = body.index(' from_owned_entries(keyed_entry* values, ::scpp::int64 count);')
            name = body[body.rindex('static ',0,decl)+7:decl]
            body=change(body,'    static '+name+' from_owned_entries(', '    static '+name+' reserved_empty(::scpp::int64 count);\n    static '+name+' from_owned_entries(')
            candidate_bench=change(candidate_bench,'auto t0=clock::now();','auto t0=clock::now();\n        table=Map::reserved_empty(n);')
        elif mode=='unordered_reserved':
            candidate_bench=change(candidate_bench,'auto t0=clock::now();','auto t0=clock::now();\n        table.reserve(n);')
        src.write_text(body+candidate_bench)
        flags=[] if mode.startswith('unordered') else ['-DUSE_SCPP','-I',ROOT/'runtime/generated/public']
        libs=[] if mode.startswith('unordered') else [ROOT/'build/clang/libscpp_runtime.a']
        exe=work/mode
        sp.run([*FLAGS,*flags,'-DWIDTH='+str(width),src,*libs,'-fuse-ld=mold','-Wl,--gc-sections','-o',exe],check=True)
        commands[mode]=[exe]
    if not decompose and not sized:
        shutil.copy(NATIVE/'bench.rs',work/'bench.rs')
        (work/'width.rs').write_text(str(width))
        sp.run([os.environ.get('RUSTC','rustc'),'-C','opt-level=3',work/'bench.rs','-o',work/'rust'],check=True)
        commands['rust']=[work/'rust']
        commands['php']=['php','-d','opcache.enable_cli=0',NATIVE/'bench.php',str(width)]
    samples={mode:[] for mode in commands}
    order=list(commands)
    for r in range(len(order)):
        for mode in order[r:]+order[:r]:
            samples[mode].append(list(map(float,sp.check_output(commands[mode],text=True).split())))
    print(json.dumps(dict(width=width,samples=samples,median={k:list(map(statistics.median,zip(*v))) for k,v in samples.items()})),flush=True)


if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--replace',action='store_true')
    parser.add_argument('--decompose',action='store_true')
    parser.add_argument('--sized',action='store_true')
    args=parser.parse_args()
    for width in (1,8):
        with tempfile.TemporaryDirectory() as work:
            run(Path(work),width,args.replace or args.decompose,args.decompose,args.sized)
