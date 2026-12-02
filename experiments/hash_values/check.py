"""Inject an over-aligned, nontrivial native payload into a one-model qualification build."""
from pathlib import Path
import subprocess as sp
import tempfile

from lookup import equality_variants, fused_find, lookup_variants
from run import FLAGS, HERE, ROOT
from spare import current_reuse, spare_variants
from prototype import change, transform
from reservation import reserve_factory
from replace import replacement_variants

with tempfile.TemporaryDirectory() as work:
    path = Path(work)
    phs = path/'proof.phs'
    phs.write_text('struct Row0 { public int $id; }\nfunction make0():hash<Row0,string> '
                   '{ $h hash<Row0,string> = []; return $h; }\nreturn 0;')
    baseline = sp.check_output(['php',ROOT/'tests/vector_storage/emit.php',ROOT/'compiler',phs],text=True)
    baseline = baseline.split('int main(int argc, char** argv)')[0]
    baseline = change(baseline, 'struct Row0 {', (HERE/'lifetime.inc').read_text()+'\nstruct Row0 {')
    baseline = change(baseline, '::scpp::int64 id{};', 'tracked id{};')
    baseline = '#include <stdexcept>\n'+baseline
    variants = dict(spare_variants(baseline, 1))
    variants.update(replacement_variants(baseline, 1))
    variants.update(lookup_variants(baseline, 1))
    variants.update(equality_variants(baseline, 1))
    variants['fused'] = fused_find(variants['reuse'])
    variants['shared'] = transform(baseline, 1)
    variants['current_reuse'] = current_reuse(baseline)
    reserve_modes=('entries','buckets','both','index_first')
    for mode in reserve_modes:
        variants[mode]=reserve_factory(variants['index'],mode)
    for name, body in variants.items():
        src=path/(name+'.cpp')
        counted = change(body, 'return ::scpp::detail::hash_string_bytes(',
                         '++hash_calls; return ::scpp::detail::hash_string_bytes(')
        expected = 1 if name in ('reuse','current_reuse','inline','stride','fused','equal','stable','index',*reserve_modes) else 2
        proof=(HERE/'proof.inc').read_text()
        if name in ('stable','index'):
            proof=proof.replace('.set(', '.set_stable(')
        if name in ('stable','index'):
            counted=change(counted, 'tracked id{};', 'tracked id{}; ::scpp::string text{};')
            proof=proof.replace('    assert(T::live==0);', (HERE/'native/key-alias.inc').read_text()+'    assert(T::live==0);')
        if name in reserve_modes:
            proof='#include <array>\n'+proof.replace('    assert(T::live==0);', (HERE/'native/reserve-proof.inc').read_text()+'    assert(T::live==0);')
        if name=='index':
            proof=proof.replace('    assert(T::live==0);', (HERE/'native/index-proof.inc').read_text()+'    assert(T::live==0);')
        src.write_text(f'static int hash_calls;\nconstexpr int expected_insert_hashes={expected};\n'
                       + counted + proof)
        exe=path/name
        builds=[['-DSCPP_SANITIZED_PROOF','-fsanitize=address,undefined']]
        if name in reserve_modes:
            builds.append([])
        for flags in builds:
            sp.run([*FLAGS,*flags,'-I',ROOT/'runtime/generated/public',
                    src,ROOT/'build/clang/libscpp_runtime.a','-fuse-ld=mold','-Wl,--gc-sections','-o',exe],check=True)
            sp.run([exe],check=True)
        print(name, 'passed aligned lifetime and copy-failure checks')
