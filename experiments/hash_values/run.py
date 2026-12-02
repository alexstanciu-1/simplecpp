"""Run from a configured repository with the qualified Clang/libc++ toolchain."""
import argparse
import json
from pathlib import Path
import statistics
import subprocess as sp
import tempfile
import time

from lookup import equality_variants, fused_find, lookup_variants
from replace import replacement_variants
from reservation import MODES, reserve_factory
from prototype import transform
from spare import current_reuse, reuse_hash, spare_variants

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
FLAGS = ['clang++','-std=c++23','-stdlib=libc++','-O2','-ffunction-sections','-fdata-sections']


def run(folder, count, repeats, fields, study):
    extra = "".join(f" public int $part{j};" for j in range(1, fields))
    phs = folder/'models.phs'
    phs.write_text(''.join(f'struct Row{i} {{ public int $id;{extra} }}\n'
                           f'function make{i}():hash<Row{i},string> {{ $h hash<Row{i},string> = []; return $h; }}\n'
                           for i in range(count))+'return 0;\n')
    current = sp.check_output(['php','-d','memory_limit=-1',ROOT/'tests/vector_storage/emit.php',
                               ROOT/'compiler',phs],text=True).split('int main(int argc, char** argv)')[0]
    values = ', '.join(['n'] + [f'n + {j}' for j in range(1, fields)])
    tail = 'id' if fields == 1 else f'part{fields-1}'
    prefix = (f'template<class V> V payload(long long n) {{ static_assert(sizeof(V)=={8*fields});'
              f' return V{{{values}}}; }}\n'
              f'template<class V> bool valid(const V& v) {{ return v.{tail}==v.id+{fields-1}; }}\n')
    driver = prefix + (HERE/'bench.inc').read_text() + '\nint main(){static constexpr actions models[]={\n'
    driver += ',\n'.join(f'bind_hash<decltype(App::make{i}_()), App::scpp_records::Row{i}>()' for i in range(count))
    driver += f'}}; measure(models,{count});}}\n'
    results = {}
    if study == "production":
        variants = [('production', current)]
    elif study in ("reserve","reserve_order"):
        base = dict(replacement_variants(current,count))["index"]
        modes = MODES if study=="reserve" else ("none","both","index_first")
        variants = [(m,reserve_factory(base,m)) for m in modes]
    elif study == "replace":
        variants = replacement_variants(current,count)
    elif study == "equality":
        variants=equality_variants(current,count)
    elif study == "fused":
        base = reuse_hash(transform(current,count,True))
        variants = [('current',current),('reuse',base),('fused',fused_find(base))]
    elif study == "lookup":
        variants = lookup_variants(current,count)
    elif study == "matched":
        variants = [('current_reuse', current_reuse(current)), ('reuse', reuse_hash(transform(current,count,True)))]
    elif study == "spare":
        variants = spare_variants(current,count)
    else:
        variants = [('current',current),('shared',transform(current,count)),('range',transform(current,count,True))]
    for mode,body in variants:
        src=folder/(mode+'.cpp')
        candidate_driver = driver
        if (study == 'production' and 'void set_stable(' in body) or mode in ('stable','index') or study in ('reserve','reserve_order'):
            candidate_driver = driver.replace('static_cast<H*>(h)->set(k,payload<V>(n))',
                                              'static_cast<H*>(h)->set_stable(k,payload<V>(n))')
        if study in ('reserve','reserve_order') and mode!='none':
            candidate_driver=candidate_driver.replace('return new H;', 'return new H(H::reserved_empty(32));')
        src.write_text(body+candidate_driver)
        obj=src.with_suffix('.o')
        start=time.monotonic()
        sp.run([*FLAGS,'-I',ROOT/'runtime/generated/public','-ftime-trace','-c',src,'-o',obj],check=True)
        elapsed=time.monotonic()-start
        trace=json.loads(obj.with_suffix('.json').read_text())['traceEvents']
        exe=folder/mode
        sp.run([*FLAGS,'-fuse-ld=mold','-Wl,--gc-sections',obj,ROOT/'build/clang/libscpp_runtime.a','-o',exe],check=True)
        sizes=sp.check_output(['size','-A',exe],text=True)
        results[mode]=dict(clang=elapsed, frontend=next(x['dur']/1e6 for x in trace if x['name']=='Total Frontend'),
                           generated=len(body.encode()),text=int(next(l.split()[1] for l in sizes.splitlines() if l.startswith('.text '))),
                           elf=exe.stat().st_size,samples=[])
    for r in range(repeats):
        order = list(results)
        for mode in order[r%len(order):] + order[:r%len(order)]:
            results[mode]['samples'].append(list(map(float,sp.check_output([folder/mode],text=True).split())))
    for values in results.values():
        values['median_ns']=list(map(statistics.median,zip(*values['samples'])))
    print(json.dumps(dict(count=count,fields=fields,results=results)),flush=True)


if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--counts',nargs='+',type=int,default=[1,64,320])
    parser.add_argument('--samples',type=int,default=9)
    parser.add_argument('--fields',nargs='+',type=int,default=[1,8])
    modes = parser.add_mutually_exclusive_group()
    for study in ('production', 'spare', 'matched', 'lookup', 'fused', 'equality', 'replace', 'reserve', 'reserve_order'):
        modes.add_argument('--'+study, action='store_const', dest='study', const=study)
    args=parser.parse_args()
    for n in args.counts:
        for fields in args.fields:
            with tempfile.TemporaryDirectory() as work:
                run(Path(work),n,args.samples,fields,args.study)
